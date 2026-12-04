<?php
require dirname(__DIR__) . '/includes/bootstrap.php';

if (hash_equals(csrf_token(), (string)($_GET['_csrf'] ?? ''))) {
    $_SESSION = [];
    session_destroy();
}
redirect('admin/login.php');
