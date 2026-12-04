<?php
/**
 * CSV export (opens in Excel or File → Import in Google Sheets).
 * Respects the same filters as the Creators page and each role's access.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

require_login();
[$scope, $sp] = creator_scope();
$questions = require APP_ROOT . '/includes/questions.php';

$where = [$scope];
$params = $sp;
$q = trim((string)($_GET['q'] ?? ''));
if ($q !== '') {
    $where[] = '(c.full_name LIKE ? OR c.email LIKE ? OR c.discord LIKE ? OR c.country LIKE ? OR c.tags LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
if (isset(CREATOR_STATUSES[$_GET['status'] ?? ''])) { $where[] = 'c.status = ?'; $params[] = $_GET['status']; }
if (($_GET['vertical'] ?? '') !== '') { $where[] = 'c.vertical = ?'; $params[] = $_GET['vertical']; }
if (isset(CONTRACT_STATUSES[$_GET['contract'] ?? ''])) { $where[] = 'c.contract_status = ?'; $params[] = $_GET['contract']; }
if (($_GET['tag'] ?? '') !== '') {
    $wrapped = db_driver() === 'sqlite' ? "(', ' || LOWER(c.tags) || ',')" : "CONCAT(', ', LOWER(c.tags), ',')";
    $where[] = "$wrapped LIKE ?";
    $params[] = '%, ' . mb_strtolower((string)$_GET['tag']) . ',%';
}
$m = (string)($_GET['manager'] ?? '');
if ($m === 'none') { $where[] = 'c.manager_id IS NULL'; }
elseif (ctype_digit($m)) { $where[] = 'c.manager_id = ?'; $params[] = (int)$m; }

$rows = q('SELECT c.*, u.name AS manager_name FROM creators c LEFT JOIN users u ON u.id = c.manager_id WHERE '
          . implode(' AND ', $where) . ' ORDER BY COALESCE(c.onboarded_at, c.created_at) DESC', $params)->fetchAll();

$visibleQs = array_values(array_filter($questions, fn($x) => $x['type'] !== 'file' && can_see_group($x['group'])));

$header = ['ID', 'Status'];
foreach ($visibleQs as $x) {
    $header[] = $x['label'];
}
$header = array_merge($header, ['Tags', 'Manager']);
if (can_see_group('contract')) {
    array_push($header, 'Contract status', 'T&Cs accepted');
}
$header[] = 'Onboarded';

// Neutralise values that spreadsheet apps would treat as formulas.
$safe = function ($v): string {
    $v = (string)$v;
    return ($v !== '' && strpos('=+-@', $v[0]) !== false) ? "'" . $v : $v;
};

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="recast-creators-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel
fputcsv($out, $header);
foreach ($rows as $c) {
    $data = creator_data($c);
    $line = [$c['id'], CREATOR_STATUSES[$c['status']] ?? $c['status']];
    foreach ($visibleQs as $x) {
        $fallback = isset($x['column']) ? ($c[$x['column']] ?? '') : '';
        $line[] = $safe(display_answer($data[$x['key']] ?? $fallback));
    }
    $line[] = $safe($c['tags']);
    $line[] = $safe($c['manager_name']);
    if (can_see_group('contract')) {
        $line[] = CONTRACT_STATUSES[$c['contract_status']] ?? $c['contract_status'];
        $line[] = $c['terms_accepted_at'];
    }
    $line[] = $c['onboarded_at'];
    fputcsv($out, $line);
}
fclose($out);
