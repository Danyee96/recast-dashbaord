<?php
/**
 * Database helpers. Works with MySQL (Hostinger) and SQLite (local testing).
 */

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $c = cfg('db');
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    if (($c['driver'] ?? 'mysql') === 'sqlite') {
        $pdo = new PDO('sqlite:' . $c['sqlite_path'], null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } else {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $c['host'], (int)($c['port'] ?? 3306), $c['name']);
        $pdo = new PDO($dsn, $c['user'], $c['pass'], $options);
    }
    return $pdo;
}

/** Run a query with parameters and return the statement. */
function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row ?: null;
}

function q_value(string $sql, array $params = [])
{
    return q($sql, $params)->fetchColumn();
}

function db_driver(): string
{
    return cfg('db')['driver'] ?? 'mysql';
}

function table_exists(string $table): bool
{
    try {
        db()->query("SELECT 1 FROM $table LIMIT 1");
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * True once setup has run. Also upgrades an older install (before multiple
 * forms existed) in place, so updating the files never needs a manual SQL step.
 */
function tables_exist(): bool
{
    static $ok = null;
    if ($ok !== null) {
        return $ok;
    }
    $ok = table_exists('users');
    if ($ok) {
        upgrade_schema();
        $type = db_driver() === 'sqlite' ? 'TEXT' : 'MEDIUMTEXT';
        ensure_column('forms', 'terms_body', $type);
        ensure_column('forms', 'terms_template_id', db_driver() === 'sqlite' ? 'INTEGER' : 'INT UNSIGNED');
        ensure_column('creators', 'accepted_terms_body', $type);
        $enabledType = db_driver() === 'sqlite' ? 'INTEGER' : 'TINYINT(1)';
        if (ensure_column('forms', 'expanded_intake', "$enabledType NOT NULL DEFAULT 0", false)) {
            q('UPDATE forms SET expanded_intake = 1 WHERE is_default = 1');
        }
        $shortText = db_driver() === 'sqlite' ? 'TEXT' : 'VARCHAR(30)';
        ensure_column('creators', 'creator_gender', $shortText);
        ensure_column('creators', 'creator_type', $shortText);
    }
    return $ok;
}

/** The table, column, and type come from schema definitions in this file. */
function ensure_column(string $table, string $column, string $type, bool $nullable = true): bool
{
    $probe = "SELECT $column FROM $table WHERE 1 = 0";
    try {
        db()->query($probe);
        return false;
    } catch (PDOException $e) {
        $missing = db_driver() === 'sqlite'
            ? str_contains($e->getMessage(), 'no such column:')
            : ($e->errorInfo[0] ?? '') === '42S22';
        if (!$missing) {
            throw $e;
        }
    }
    try {
        db()->exec("ALTER TABLE $table ADD COLUMN $column $type" . ($nullable ? ' NULL' : ''));
        return true;
    } catch (PDOException $e) {
        // Another request may have added the column between the probe and the ALTER.
        try {
            db()->query($probe);
        } catch (PDOException) {
            throw $e;
        }
        return false;
    }
}

function install_schema(): void
{
    $file = APP_ROOT . '/database/schema.' . (db_driver() === 'sqlite' ? 'sqlite' : 'mysql') . '.sql';
    $sql = file_get_contents($file);
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        db()->exec($stmt);
    }
    seed_default_form();
    seed_contract_template();
}

/** A starter contract template with clearly marked placeholders for Recast's own wording. */
function seed_contract_template(): void
{
    if ((int)q_value('SELECT COUNT(*) FROM contract_templates') > 0) {
        return;
    }
    $body = <<<TXT
This agreement is made on {{date}} between **{{company}}** and **{{legal_name}}** ("the Creator"), contactable at {{email}}.

## 1. Services
[Recast to describe what it will do for the Creator, e.g. sourcing and negotiating brand deals.]

## 2. Fees
[Recast to set out its commission or fee, and when it is paid.]

## 3. Term
[Recast to set how long the agreement lasts and how either side can end it.]

## 4. Confidentiality
[Recast to insert its confidentiality / NDA wording.]

## 5. Signatures
By signing below, the Creator confirms they have read and agree to this agreement.
TXT;
    q('INSERT INTO contract_templates (name, title, body, created_at, updated_at) VALUES (?,?,?,?,?)',
      ['Creator agreement (starter — replace the [bracketed] parts)', '{{company}} Creator Agreement', $body, now(), now()]);
}

function upgrade_schema(): void
{
    $addedFormColumn = false;
    if (table_exists('creators')) {
        try {
            db()->query('SELECT form_id FROM creators LIMIT 1');
        } catch (PDOException $e) {
            if (!in_array($e->errorInfo[0] ?? '', ['HY000', '42S22'], true)) {
                throw $e;
            }
            db()->exec('ALTER TABLE creators ADD COLUMN form_id ' . (db_driver() === 'sqlite' ? 'INTEGER NULL' : 'INT UNSIGNED NULL'));
            $addedFormColumn = true;
        }
    }
    if (!$addedFormColumn && table_exists('forms') && table_exists('contracts') && table_exists('terms_templates')
        && table_exists('creator_social_profiles') && table_exists('creator_insights') && table_exists('deals')) {
        return;
    }
    // The SQLite schema indexes form_id, so add the legacy column before applying it.
    install_schema();
    $default = (int)q_value('SELECT id FROM forms WHERE is_default = 1 LIMIT 1');
    if ($default) {
        q('UPDATE creators SET form_id = ? WHERE form_id IS NULL', [$default]);
    }
}

/** Creates the starter form from includes/questions.php if no forms exist yet. */
function seed_default_form(): void
{
    if ((int)q_value('SELECT COUNT(*) FROM forms') > 0) {
        return;
    }
    $questions = sanitize_questions(require APP_ROOT . '/includes/questions.php');
    q('INSERT INTO forms (name, slug, audience, welcome_title, intro, questions, is_default, active, created_at, updated_at)
       VALUES (?,?,?,?,?,?,1,1,?,?)', [
        'Creator onboarding',
        'creators',
        'All creators',
        'Welcome to Recast.',
        'A few quick questions so we can match you with the right brands and deals.',
        json_encode($questions, JSON_UNESCAPED_UNICODE),
        now(), now(),
    ]);
}
