<?php
/** Dashboard entry point and compatibility for previously shared creator links. */
require __DIR__ . '/includes/bootstrap.php';

$onboarding = array_intersect_key($_GET, array_flip(['t', 'f', 'preview']));
if (isset($onboarding['t']) || isset($onboarding['f']) || $_SERVER['REQUEST_METHOD'] === 'POST') {
    $query = http_build_query($onboarding);
    header('Location: ' . base_url('onboard.php') . ($query === '' ? '' : '?' . $query), true, 307);
    exit;
}

redirect('admin/index.php');
