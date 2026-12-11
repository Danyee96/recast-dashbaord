<?php
/**
 * Shared helpers: config, URLs, security, auth, roles, notifications.
 */

// ---------------------------------------------------------------- config / urls

function cfg(string $key, $default = null)
{
    return $GLOBALS['config'][$key] ?? $default;
}

function base_url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $base = rtrim((string)cfg('base_url', ''), '/');
        if ($base === '') {
            $docRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '';
            $appRoot = realpath(APP_ROOT) ?: APP_ROOT;
            $rel = ($docRoot !== '' && strpos($appRoot, $docRoot) === 0)
                ? substr($appRoot, strlen($docRoot)) : '';
            $base = rtrim(str_replace('\\', '/', $rel), '/');
        }
    }
    return $base . '/' . ltrim($path, '/');
}

function full_url(string $path = ''): string
{
    $url = base_url($path);
    if (preg_match('#^https?://#', $url)) {
        return $url;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $url;
}

function asset(string $path): string
{
    $file = APP_ROOT . '/assets/' . $path;
    $v = is_file($file) ? filemtime($file) : 1;
    return base_url('assets/' . $path) . '?v=' . $v;
}

function redirect(string $path): void
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : base_url($path)));
    exit;
}

// ---------------------------------------------------------------- output

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

function fmt_date(?string $dt, string $format = 'j M Y'): string
{
    return $dt ? date($format, strtotime($dt)) : '—';
}

function random_token(int $bytes = 16): string
{
    return bin2hex(random_bytes($bytes));
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
}

// ---------------------------------------------------------------- flash messages

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------------------------------------------------------------- CSRF

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = random_token(32);
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        exit('Your session expired. Please go back, refresh the page and try again.');
    }
}

// ---------------------------------------------------------------- roles & auth

/**
 * Roles:
 *  owner   – sees and manages everything (Bruno, Garvan, Frazier)
 *  manager – sees only creators assigned to them, no contract/finance info
 *  finance – sees contract & legal details for all creators, no audience stats
 */
const ROLES = [
    'owner'   => 'Owner',
    'manager' => 'Manager',
    'finance' => 'Finance',
];

/** Which question groups each role can see. */
const ROLE_GROUPS = [
    'owner'   => ['basic', 'audience', 'contract'],
    'manager' => ['basic', 'audience'],
    'finance' => ['basic', 'contract'],
];

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['uid'])) {
        $user = q_one('SELECT * FROM users WHERE id = ? AND active = 1', [$_SESSION['uid']]);
    }
    return $user;
}

function require_login(array $roles = []): array
{
    if (!tables_exist()) {
        redirect('admin/setup.php');
    }
    $u = current_user();
    if (!$u) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('admin/login.php');
    }
    if ($roles && !in_array($u['role'], $roles, true)) {
        http_response_code(403);
        exit('You do not have access to this page.');
    }
    return $u;
}

function is_role(string ...$roles): bool
{
    $u = current_user();
    return $u && in_array($u['role'], $roles, true);
}

function can_see_group(string $group): bool
{
    $u = current_user();
    return $u && in_array($group, ROLE_GROUPS[$u['role']] ?? [], true);
}

/**
 * SQL condition limiting which creators the current user may see.
 * Returns [sqlFragment, params].
 */
function creator_scope(): array
{
    $u = current_user();
    if ($u && $u['role'] === 'manager') {
        return ['c.manager_id = ?', [$u['id']]];
    }
    return ['1 = 1', []];
}

function find_visible_creator(int $id): ?array
{
    [$scope, $params] = creator_scope();
    return q_one("SELECT c.*, u.name AS manager_name FROM creators c
                  LEFT JOIN users u ON u.id = c.manager_id
                  WHERE c.id = ? AND $scope", array_merge([$id], $params));
}

// ---------------------------------------------------------------- creators

const CREATOR_STATUSES = [
    'invited'   => 'Pending',
    'onboarded' => 'Onboarded',
];

const CONTRACT_STATUSES = [
    'not_sent' => 'Not sent',
    'sent'     => 'Sent',
    'signed'   => 'Signed',
];

function parse_tags(string $raw): array
{
    $tags = [];
    foreach (preg_split('/[,\n]+/', $raw) as $t) {
        $t = trim(preg_replace('/\s+/', ' ', $t));
        if ($t !== '' && mb_strlen($t) <= 40) {
            $tags[mb_strtolower($t)] = $t;
        }
    }
    return array_values($tags);
}

function tags_to_string(array $tags): string
{
    return implode(', ', $tags);
}

function creator_tags(array $creator): array
{
    return parse_tags((string)($creator['tags'] ?? ''));
}

function all_tags(): array
{
    [$scope, $params] = creator_scope();
    $rows = q("SELECT c.tags FROM creators c WHERE c.tags IS NOT NULL AND c.tags <> '' AND $scope", $params)->fetchAll();
    $tags = [];
    foreach ($rows as $r) {
        foreach (parse_tags($r['tags']) as $t) {
            $tags[mb_strtolower($t)] = $t;
        }
    }
    natcasesort($tags);
    return array_values($tags);
}

function creator_data(array $creator): array
{
    $d = json_decode((string)($creator['data'] ?? ''), true);
    return is_array($d) ? $d : [];
}

function creator_files(array $creator): array
{
    $f = json_decode((string)($creator['files'] ?? ''), true);
    return is_array($f) ? $f : [];
}

function display_answer($value): string
{
    if (is_array($value)) {
        return implode(', ', $value);
    }
    return (string)$value;
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $i = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $i .= mb_strtoupper(mb_substr($p, 0, 1));
    }
    return $i !== '' ? $i : '?';
}

// ---------------------------------------------------------------- notifications

function notify_new_creator(array $creator): void
{
    $name = $creator['full_name'] ?: 'A creator';
    notify_team('New creator onboarded: ' . $name, [
        "$name just completed onboarding.",
        'Vertical: ' . ($creator['vertical'] ?: '—'),
        'Discord: ' . ($creator['discord'] ?: '—'),
    ], full_url('admin/creator.php?id=' . $creator['id']));
}

/** Sends a team notification by email and/or Discord webhook (both optional, set in config.php). */
function notify_team(string $title, array $lines, string $link): void
{
    $to = trim((string)cfg('notify_email', ''));
    if ($to !== '') {
        $headers = 'From: ' . cfg('site_name') . ' Portal <' . cfg('mail_from') . ">\r\n"
                 . "Content-Type: text/plain; charset=UTF-8\r\n";
        @mail($to, $title, implode("\n", array_merge($lines, ['', 'Open: ' . $link])), $headers);
    }

    $hook = trim((string)cfg('discord_webhook', ''));
    if ($hook !== '' && preg_match('#^https://(discord|discordapp)\.com/api/webhooks/#', $hook)) {
        $payload = json_encode([
            'username' => cfg('site_name') . ' Portal',
            'embeds'   => [[
                'title'       => mb_substr($title, 0, 250),
                'url'         => $link,
                'color'       => 0x2B7CEE,
                'description' => implode("\n", array_slice($lines, 1)),
            ]],
        ]);
        $ctx = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\n",
            'content'       => $payload,
            'timeout'       => 5,
            'ignore_errors' => true,
        ]]);
        @file_get_contents($hook, false, $ctx);
    }
}

// ---------------------------------------------------------------- creator list filters

/**
 * Reads the Creators page filters from $_GET and builds the WHERE clause.
 * Shared by the Creators page and the CSV export so both always match.
 * Returns [filters, whereSql, params].
 */
function creator_filters(array $get): array
{
    [$scope, $sp] = creator_scope();
    $f = [
        'q'        => trim((string)($get['q'] ?? '')),
        'status'   => (string)($get['status'] ?? ''),
        'vertical' => (string)($get['vertical'] ?? ''),
        'contract' => (string)($get['contract'] ?? ''),
        'tag'      => (string)($get['tag'] ?? ''),
        'manager'  => (string)($get['manager'] ?? ''),
        'form'     => (string)($get['form'] ?? ''),
    ];
    $where = [$scope];
    $params = $sp;
    if ($f['q'] !== '') {
        $where[] = '(c.full_name LIKE ? OR c.email LIKE ? OR c.discord LIKE ? OR c.country LIKE ? OR c.tags LIKE ?)';
        $like = '%' . $f['q'] . '%';
        array_push($params, $like, $like, $like, $like, $like);
    }
    if (isset(CREATOR_STATUSES[$f['status']])) { $where[] = 'c.status = ?'; $params[] = $f['status']; }
    if ($f['vertical'] !== '') { $where[] = 'c.vertical = ?'; $params[] = $f['vertical']; }
    if (isset(CONTRACT_STATUSES[$f['contract']]) && can_see_group('contract')) { $where[] = 'c.contract_status = ?'; $params[] = $f['contract']; }
    if ($f['tag'] !== '') {
        // Tags are stored as "UK, Gambling, VIP" — match one whole tag, case-insensitive.
        $wrapped = db_driver() === 'sqlite' ? "(', ' || LOWER(c.tags) || ',')" : "CONCAT(', ', LOWER(c.tags), ',')";
        $where[] = "$wrapped LIKE ?";
        $params[] = '%, ' . mb_strtolower($f['tag']) . ',%';
    }
    if ($f['manager'] === 'none') { $where[] = 'c.manager_id IS NULL'; }
    elseif (ctype_digit($f['manager'])) { $where[] = 'c.manager_id = ?'; $params[] = (int)$f['manager']; }
    if (ctype_digit($f['form'])) { $where[] = 'c.form_id = ?'; $params[] = (int)$f['form']; }
    if (can_see_group('audience')) {
        foreach (['country' => 'country', 'creator_gender' => 'creator_gender', 'creator_type' => 'creator_type'] as $key => $column) {
            $f[$key] = trim((string)($get[$key] ?? ''));
            if ($f[$key] !== '') {
                if ($key === 'country') {
                    $countries = country_filter_values($f[$key]);
                    $where[] = 'LOWER(TRIM(c.country)) IN (' . implode(',', array_fill(0, count($countries), '?')) . ')';
                    array_push($params, ...$countries);
                    continue;
                }
                $where[] = $key === 'creator_type' && $f[$key] !== 'Both'
                    ? "LOWER(c.$column) IN (?, 'both')" : "LOWER(c.$column) = ?";
                $params[] = mb_strtolower($f[$key]);
            }
        }
        if (($f['audience_country'] = trim((string)($get['audience_country'] ?? ''))) !== '') {
            $countries = country_filter_values($f['audience_country']);
            $where[] = 'EXISTS (SELECT 1 FROM creator_insights i WHERE i.creator_id = c.id AND LOWER(TRIM(i.audience_country)) IN ('
                . implode(',', array_fill(0, count($countries), '?')) . '))';
            array_push($params, ...$countries);
        }
        foreach (['male_percent', 'avg_ccv', 'instagram', 'x'] as $metric) {
            $key = 'min_' . $metric;
            $value = (string)($get[$key] ?? '');
            $f[$key] = ctype_digit($value) && (int)$value <= ($metric === 'male_percent' ? 100 : 2147483647) ? $value : '';
            if ($f[$key] === '') continue;
            if (in_array($metric, ['instagram', 'x'], true)) {
                $where[] = 'EXISTS (SELECT 1 FROM creator_social_profiles p WHERE p.creator_id = c.id AND p.platform = ? AND p.followers >= ?)';
                $params[] = $metric;
            } else {
                $where[] = "EXISTS (SELECT 1 FROM creator_insights i WHERE i.creator_id = c.id AND i.$metric >= ?)";
            }
            $params[] = (int)$f[$key];
        }
    }
    return [$f, implode(' AND ', $where), $params];
}

function upload_ini_bytes(string $key): int
{
    $value = trim((string)ini_get($key));
    $scale = match (strtoupper(substr($value, -1))) {
        'K' => 1024,
        'M' => 1048576,
        'G' => 1073741824,
        default => 1,
    };
    return (int)$value * $scale;
}
