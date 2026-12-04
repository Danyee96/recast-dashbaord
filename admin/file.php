<?php
/**
 * Serves a creator's uploaded file to signed-in team members who are allowed
 * to see the question it was uploaded to (same rule as the profile page).
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

require_login();
$c = find_visible_creator((int)($_GET['id'] ?? 0));
$index = (int)($_GET['i'] ?? -1);
$file = null;
$group = null;
foreach ($c ? creator_answers($c) : [] as $a) {
    foreach ($a['files'] as $f) {
        if ($f['index'] === $index) {
            $file = $f;
            $group = $a['group'];
        }
    }
}
if ($file && !can_see_group($group)) {
    http_response_code(403);
    exit('No access.');
}
$path = $file ? realpath(APP_ROOT . '/' . $file['path']) : false;
$root = realpath(APP_ROOT . '/storage/uploads');

if (!$path || !$root || strpos($path, $root) !== 0 || !is_file($path)) {
    http_response_code(404);
    exit('File not found.');
}

header('Content-Type: ' . $file['mime']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="' . str_replace('"', '', $file['name']) . '"');
header('Cache-Control: private, max-age=3600');
readfile($path);
