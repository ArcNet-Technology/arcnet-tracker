<?php
defined('ARC') or exit;

const APP_VERSION = '1.0.0';

// ---------- settings ----------
$defaults = [
    'app_name' => 'ArcNet Tracker',
    'allowed_email_domains' => ['arcnet-technology.com'],
    'db' => ['driver' => 'sqlite', 'mysql_host' => 'localhost', 'mysql_name' => '', 'mysql_user' => '', 'mysql_pass' => ''],
    'data_dir' => dirname(__DIR__) . '/data',
    'timezone' => 'Europe/London',
    'max_upload_mb' => 10,
    'session_hours' => 12,
    'force_https' => false,
];
$cfgFile = getenv('ARC_TRACKER_CONFIG') ?: __DIR__ . '/config.php';
$user_cfg = is_file($cfgFile) ? (require $cfgFile) : [];
if (!is_array($user_cfg)) $user_cfg = [];
if (isset($user_cfg['db']) && is_array($user_cfg['db'])) $user_cfg['db'] = array_merge($defaults['db'], $user_cfg['db']);
$GLOBALS['CFG'] = array_merge($defaults, $user_cfg);
if (getenv('ARC_TRACKER_DATA')) $GLOBALS['CFG']['data_dir'] = getenv('ARC_TRACKER_DATA');

function cfg(string $k) { return $GLOBALS['CFG'][$k] ?? null; }

ini_set('display_errors', '0');
error_reporting(E_ALL);
date_default_timezone_set('UTC'); // stored times are UTC; shown in cfg('timezone')

require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/issues.php';

// ---------- data folder ----------
function data_dir(): string {
    $d = rtrim(cfg('data_dir'), '/\\');
    if (!is_dir($d)) @mkdir($d, 0750, true);
    foreach (['attachments', 'sessions'] as $sub) {
        if (!is_dir("$d/$sub")) @mkdir("$d/$sub", 0750, true);
    }
    if (!is_file("$d/.htaccess")) {
        @file_put_contents("$d/.htaccess", DENY_HTACCESS);
    }
    if (!is_file("$d/index.html")) @file_put_contents("$d/index.html", '');
    return $d;
}

// ---------- HTTPS + headers ----------
function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') == 443);
}
if (cfg('force_https') && !is_https() && PHP_SAPI !== 'cli') {
    header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
if (is_https()) header('Strict-Transport-Security: max-age=31536000');

// ---------- session ----------
$sessDir = data_dir() . '/sessions';
if (is_dir($sessDir) && is_writable($sessDir)) session_save_path($sessDir);
ini_set('session.gc_maxlifetime', (string)(cfg('session_hours') * 3600));
ini_set('session.use_strict_mode', '1');
session_name('arctrk');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
session_start();
if (!empty($_SESSION['uid'])) {
    $idle = time() - ($_SESSION['seen'] ?? 0);
    if ($idle > cfg('session_hours') * 3600) { $_SESSION = []; session_regenerate_id(true); }
}
$_SESSION['seen'] = time();
