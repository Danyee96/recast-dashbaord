<?php
/**
 * CSV export (opens in Excel, or File → Import in Google Sheets).
 * Uses the same filters as the Creators page and respects each role's access.
 * Creators from different forms are exported together: each question becomes a column.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

require_login();
[$f, $whereSql, $params] = creator_filters($_GET);

$rows = q("SELECT c.*, u.name AS manager_name, fm.name AS form_name FROM creators c
           LEFT JOIN users u ON u.id = c.manager_id LEFT JOIN forms fm ON fm.id = c.form_id
           WHERE $whereSql ORDER BY COALESCE(c.onboarded_at, c.created_at) DESC", $params)->fetchAll();

// Build the question columns from every visible answer, in order of first appearance.
$columns = [];   // key => label
$perRow  = [];
foreach ($rows as $i => $c) {
    $perRow[$i] = [];
    foreach (creator_answers($c) as $a) {
        if ($a['type'] === 'file' || !can_see_group($a['group'])) {
            continue;
        }
        $columns[$a['key']] = $columns[$a['key']] ?? $a['label'];
        $perRow[$i][$a['key']] = display_answer($a['value']);
    }
}

$header = array_merge(['ID', 'Form', 'Status'], array_values($columns), ['Tags', 'Manager']);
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
foreach ($rows as $i => $c) {
    $line = [$c['id'], $c['form_name'] ?? '', CREATOR_STATUSES[$c['status']] ?? $c['status']];
    foreach (array_keys($columns) as $key) {
        $line[] = $safe($perRow[$i][$key] ?? '');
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
