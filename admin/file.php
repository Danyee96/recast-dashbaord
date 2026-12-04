<?php
/** Serves a creator's uploaded screenshot to signed-in team members who can see audience stats. */
require dirname(__DIR__) . '/includes/bootstrap.php';

require_login();
if (!can_see_group('audience')) {
    http_response_code(403);
    exit('No access.');
}
$c = find_visible_creator((int)($_GET['id'] ?? 0));
$files = $c ? creator_files($c) : [];
$file = $files[(int)($_GET['i'] ?? -1)] ?? null;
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
