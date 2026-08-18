<?php
/**
 * config/config.php
 * Central configuration — edit DB credentials here.
 */

// ── Database ────────────────────────────────────────────────
define('DB_HOST',    'localhost');
define('DB_NAME',    'accounting');
define('DB_USER',    'root');
define('DB_PASS',    '');
define('DB_CHARSET', 'utf8mb4');

// ── Application ─────────────────────────────────────────────
define('APP_NAME',    'Daffodil AcBook');
define('APP_VERSION', '1.0.0');
define('BASE_URL',    'http://localhost/accounting/');
define('UPLOAD_PATH', dirname(__DIR__) . '/assets/uploads/');
define('ROOT_PATH',   dirname(__DIR__));
define('BASE_PATH',   dirname(__DIR__) . '/');


// ── Timezone ────────────────────────────────────────────────
date_default_timezone_set('Asia/Dhaka');   // change as needed

// ── Autoload core classes ────────────────────────────────────
$coreFiles = ['Database', 'Auth', 'Currency', 'Company'];
foreach ($coreFiles as $cls) {
    $path = dirname(__DIR__) . "/core/{$cls}.php";
    if (file_exists($path)) require_once $path;
}
