<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));

$configFile = APP_ROOT . '/config.php';
$GLOBALS['config'] = require is_file($configFile) ? $configFile : APP_ROOT . '/config.example.php';

date_default_timezone_set($GLOBALS['config']['timezone'] ?? 'UTC');
error_reporting(E_ALL);
ini_set('display_errors', !empty($GLOBALS['config']['debug']) ? '1' : '0');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

session_name('recast_portal');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

require APP_ROOT . '/includes/functions.php';
require APP_ROOT . '/includes/db.php';
require APP_ROOT . '/includes/forms.php';
require APP_ROOT . '/includes/social.php';
require APP_ROOT . '/includes/contracts.php';
require APP_ROOT . '/includes/icons.php';
