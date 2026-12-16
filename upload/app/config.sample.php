<?php
// ArcNet Tracker settings.
// Copy this file to config.php (same folder) and change what you need.
// Anything you leave out uses the default shown here.
defined('ARC') or exit;

return [
    'app_name' => 'ArcNet Tracker',

    // Only people with these email domains can be given accounts ("ArcNet only").
    // Add more domains, or set to [] to allow any address.
    'allowed_email_domains' => ['arcnet-technology.com'],

    // Database. SQLite needs no setup: one file in the data folder.
    // To use MySQL instead (Fasthosts control panel > Databases), set driver to 'mysql'
    // and fill in the four MySQL values.
    'db' => [
        'driver' => 'sqlite',
        // 'driver' => 'mysql',
        'mysql_host' => 'localhost',
        'mysql_name' => '',
        'mysql_user' => '',
        'mysql_pass' => '',
    ],

    // Where the database file, attachments and sessions are kept.
    // Best: a folder ABOVE the web folder, e.g. '/home/youraccount/arcnet-tracker-data'.
    // Default: the protected 'data' folder beside index.php.
    // 'data_dir' => '/home/youraccount/arcnet-tracker-data',

    'timezone' => 'Europe/London',
    'max_upload_mb' => 10,
    'session_hours' => 12,

    // Send http:// visitors to https:// (turn on once the subdomain has its SSL certificate).
    'force_https' => false,
];
