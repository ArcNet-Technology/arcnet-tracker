<?php
// ArcNet Tracker — server check. Safe to leave in place: it shows no data.
// Open https://your-subdomain/check.php after uploading.
header('Content-Type: text/plain; charset=utf-8');
header('X-Robots-Tag: noindex');
define('ARC', 1);
$ok = true;
$line = function ($good, $msg) use (&$ok) { if (!$good) $ok = false; echo ($good ? '[ OK ] ' : '[FAIL] ') . $msg . "\n"; };
echo "ArcNet Tracker server check\n\n";
$line(version_compare(PHP_VERSION, '7.4', '>='), 'PHP ' . PHP_VERSION . ' (7.4 or newer needed; 8.2+ ideal)');
$line(extension_loaded('pdo'), 'PDO extension');
$cfgFile = __DIR__ . '/app/config.php';
$cfg = is_file($cfgFile) ? (require $cfgFile) : [];
$driver = $cfg['db']['driver'] ?? 'sqlite';
echo "       Settings file: " . (is_file($cfgFile) ? 'app/config.php' : 'none (using defaults)') . "\n";
echo "       Database: $driver\n";
if ($driver === 'mysql') $line(extension_loaded('pdo_mysql'), 'pdo_mysql extension');
else $line(extension_loaded('pdo_sqlite'), 'pdo_sqlite extension (if this fails, switch to MySQL in app/config.php)');
$line(extension_loaded('mbstring'), 'mbstring extension');
$dir = rtrim(getenv('ARC_TRACKER_DATA') ?: ($cfg['data_dir'] ?? __DIR__ . '/data'), '/\\');
if (!is_dir($dir)) @mkdir($dir, 0750, true);
$line(is_dir($dir) && is_writable($dir), 'Data folder can be written' . (isset($cfg['data_dir']) ? ' (custom location)' : ' (data/ beside index.php)'));
try {
    if ($driver === 'mysql') {
        new PDO('mysql:host=' . $cfg['db']['mysql_host'] . ';dbname=' . $cfg['db']['mysql_name'] . ';charset=utf8mb4', $cfg['db']['mysql_user'], $cfg['db']['mysql_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } else {
        $pdo = new PDO('sqlite:' . $dir . '/tracker.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->query('SELECT 1');
    }
    $line(true, 'Database connection');
} catch (Throwable $e) { $line(false, 'Database connection: ' . preg_replace('/\s+/', ' ', $e->getMessage())); }
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$line($https, 'Served over HTTPS' . ($https ? '' : ' (turn on SSL for the subdomain before real use)'));
echo "       Max upload: " . ini_get('upload_max_filesize') . " (post_max_size " . ini_get('post_max_size') . ")\n";
echo "\n" . ($ok ? "Ready. Open index.php to create the first admin." : "Fix the [FAIL] lines above, then reload.") . "\n";
echo "Next: check that /data/ and /app/config.sample.php show 'Forbidden' in the browser.\n";
