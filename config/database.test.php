<?php
/**
 * VeloRent Isolated Write-Testing Database Configuration (velorent_test ONLY)
 *
 * Loaded ONLY by CLI test harnesses or the isolated localhost /VeloRentTest endpoint.
 * Never redirects or affects production /VeloRent/ (velorent_db).
 */

declare(strict_types=1);

$isCli = PHP_SAPI === 'cli';
$scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
if (!$isCli && !str_starts_with($scriptName, '/VeloRentTest/')) {
    throw new RuntimeException('database.test.php may only be loaded in CLI test harnesses or /VeloRentTest/.');
}
if (!$isCli && !headers_sent()) {
    header('X-VeloRent-Target-DB: velorent_test');
}

$localConfigPath = __DIR__ . '/database.local.php';
$localConfig = file_exists($localConfigPath) ? require $localConfigPath : [];
if (!is_array($localConfig)) {
    $localConfig = [];
}

if (!defined('DB_HOST')) {
    define('DB_HOST', (string) ($localConfig['host'] ?? '127.0.0.1'));
}
if (!defined('DB_PORT')) {
    define('DB_PORT', (string) ($localConfig['port'] ?? '3306'));
}
if (!defined('DB_NAME')) {
    define('DB_NAME', 'velorent_test');
}
if (!defined('DB_USER')) {
    define('DB_USER', (string) ($localConfig['user'] ?? 'velorent_user'));
}
if (!defined('DB_PASS')) {
    define('DB_PASS', (string) ($localConfig['pass'] ?? ''));
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', (string) ($localConfig['charset'] ?? 'utf8mb4'));
}
