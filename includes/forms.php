<?php
/**
 * Forms: each form is a set of questions stored in the database and edited
 * in Admin → Forms. A creator gets a form through its own link (/onboard.php?f=slug) or
 * through a personal invite link that has a form assigned.
 */

const QUESTION_TYPES = [
    'text'     => 'Short answer',
    'email'    => 'Email',
    'textarea' => 'Long answer',
    'choice'   => 'Single choice',
    'multi'    => 'Multiple choice',
    'file'     => 'File upload',
];

/** Who in the team can see an answer. */
const QUESTION_GROUPS = [
    'basic'    => 'Everyone on the team',
    'audience' => 'Owners & managers (stats)',
    'contract' => 'Owners & finance (contract)',
];

/** Answers that are also saved in their own column, for the creators list and filters. */
const QUESTION_COLUMNS = [
    ''          => "Don't map",
    'full_name' => 'Creator name',
    'email'     => 'Email',
    'discord'   => 'Discord username',
    'country'   => 'Country',
    'vertical'  => 'Vertical',
    'followers' => 'Followers',
];

function slugify(string $text, int $max = 60): string
{
    $s = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $text), '-'));
    return substr($s !== '' ? $s : 'form', 0, $max);
}

/**
 * Cleans a list of questions coming from the builder (or questions.php).
 * Drops broken entries, fixes keys, limits sizes.
 */
function sanitize_questions(array $raw): array
{
    $out = [];
    $keys = [];
    $usedColumns = [];
    foreach (array_slice($raw, 0, 60) as $q) {
        if (!is_array($q)) {
            continue;
        }
        $type  = isset(QUESTION_TYPES[$q['type'] ?? '']) ? $q['type'] : 'text';
        $label = trim(mb_substr((string)($q['label'] ?? ''), 0, 240));
        if ($label === '') {
            continue;
        }
        $key = strtolower((string)($q['key'] ?? ''));
        if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) || isset($keys[$key])) {
            $base = trim(substr(preg_replace('/[^a-z0-9]+/', '_', strtolower($label)), 0, 30), '_');
            $base = preg_match('/^[a-z]/', $base) ? $base : 'q_' . $base;
            $key = $base;
            $n = 2;
            while (isset($keys[$key])) {
                $key = $base . '_' . $n++;
            }
        }
        $keys[$key] = true;

        $item = [
            'key'      => $key,
            'type'     => $type,
            'label'    => $label,
            'help'     => trim(mb_substr((string)($q['help'] ?? ''), 0, 300)),
            'required' => !empty($q['required']),
            'group'    => isset(QUESTION_GROUPS[$q['group'] ?? '']) ? $q['group'] : 'basic',
        ];
        if (in_array($type, ['text', 'email', 'textarea'], true)) {
            $item['placeholder'] = trim(mb_substr((string)($q['placeholder'] ?? ''), 0, 160));
        }
        if ($type === 'choice' || $type === 'multi') {
            $opts = is_array($q['options'] ?? null) ? $q['options'] : preg_split('/\r?\n/', (string)($q['options'] ?? ''));
            $opts = array_values(array_unique(array_filter(array_map(fn($o) => trim(mb_substr((string)$o, 0, 120)), $opts), 'strlen')));
            $item['options'] = array_slice($opts, 0, 26);
            if (count($item['options']) < 2) {
                continue; // a choice question needs at least 2 options
            }
        }
        $col = (string)($q['column'] ?? '');
        if ($col !== '' && isset(QUESTION_COLUMNS[$col]) && $type !== 'file' && $type !== 'multi' && !isset($usedColumns[$col])) {
            $item['column'] = $col;
            $usedColumns[$col] = true;
        }
        $out[] = $item;
    }
    return $out;
}

function form_questions(?array $form): array
{
    if (!$form) {
        return [];
    }
    $q = json_decode((string)$form['questions'], true);
    return is_array($q) ? $q : [];
}

function find_form(int $id): ?array
{
    return q_one('SELECT * FROM forms WHERE id = ?', [$id]);
}

function find_form_by_slug(string $slug): ?array
{
    return q_one('SELECT * FROM forms WHERE slug = ?', [$slug]);
}

function default_form(): ?array
{
    return q_one('SELECT * FROM forms WHERE is_default = 1 AND active = 1 LIMIT 1')
        ?: q_one('SELECT * FROM forms WHERE active = 1 ORDER BY id LIMIT 1');
}

function all_forms(bool $activeOnly = false): array
{
    return q('SELECT * FROM forms' . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY is_default DESC, name')->fetchAll();
}

function unique_form_slug(string $wanted, int $ignoreId = 0): string
{
    $base = slugify($wanted);
    $slug = $base;
    $n = 2;
    while (q_value('SELECT COUNT(*) FROM forms WHERE slug = ? AND id <> ?', [$slug, $ignoreId])) {
        $slug = $base . '-' . $n++;
    }
    return $slug;
}

function form_link(array $form): string
{
    return full_url('onboard.php?f=' . rawurlencode($form['slug']));
}

/**
 * A creator's answers as an ordered list:
 * [['key','label','type','group','value','files'=>[]], ...]
 * Answers carry their own label, so editing a form later never breaks old profiles.
 */
function creator_answers(array $creator): array
{
    $data  = creator_data($creator);
    $files = creator_files($creator);
    $form  = !empty($creator['form_id']) ? find_form((int)$creator['form_id']) : null;
    $byKey = [];
    foreach (form_questions($form) as $q) {
        $byKey[$q['key']] = $q;
    }

    $list = [];
    foreach ($data as $key => $entry) {
        if (is_array($entry) && array_key_exists('value', $entry)) {
            $list[$key] = [
                'key'   => $key,
                'label' => $entry['label'] ?? ($byKey[$key]['label'] ?? $key),
                'type'  => $entry['type'] ?? 'text',
                'group' => $entry['group'] ?? 'basic',
                'value' => $entry['value'],
                'files' => [],
            ];
        } else { // older format: key => value
            $q = $byKey[$key] ?? null;
            $list[$key] = [
                'key'   => $key,
                'label' => $q['label'] ?? $key,
                'type'  => $q['type'] ?? 'text',
                'group' => $q['group'] ?? 'basic',
                'value' => $entry,
                'files' => [],
            ];
        }
    }
    foreach ($files as $i => $f) {
        $key = $f['key'] ?? null;
        if (!$key || !isset($list[$key])) {
            $key = $key ?: 'files';
            $list[$key] = $list[$key] ?? ['key' => $key, 'label' => $byKey[$key]['label'] ?? 'Uploaded files',
                'type' => 'file', 'group' => $byKey[$key]['group'] ?? 'audience', 'value' => '', 'files' => []];
        }
        $list[$key]['files'][] = $f + ['index' => $i];
    }
    return array_values($list);
}
