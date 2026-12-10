<?php
/**
 * VeloRent Database Configuration & PDO Connection Factory (Supabase PostgreSQL)
 *
 * Uses PostgreSQL PDO (pdo_pgsql) with native prepared statements, SSL,
 * and dedicated `velorent` schema inside Supabase Postgres.
 *
 * Environment variables (VELORENT_DB_*) take precedence for cloud hosts (Render/Railway),
 * falling back to config/database.local.php for local development.
 */

declare(strict_types=1);

$localConfigPath = __DIR__ . '/database.local.php';
$localConfig = file_exists($localConfigPath) ? require $localConfigPath : [];
if (!is_array($localConfig)) {
    $localConfig = [];
}

$envOrLocal = static function (string $envKey, string $localKey, string $default) use ($localConfig): string {
    $envVal = getenv($envKey);
    if ($envVal !== false && trim($envVal) !== '') {
        return trim($envVal);
    }
    $localVal = $localConfig[$localKey] ?? '';
    if (is_string($localVal) && trim($localVal) !== '') {
        return trim($localVal);
    }
    return $default;
};

if (!defined('DB_HOST')) {
    define('DB_HOST', $envOrLocal('VELORENT_DB_HOST', 'host', 'aws-0-ap-south-1.pooler.supabase.com'));
}
if (!defined('DB_PORT')) {
    define('DB_PORT', $envOrLocal('VELORENT_DB_PORT', 'port', '5432'));
}
if (!defined('DB_NAME')) {
    define('DB_NAME', $envOrLocal('VELORENT_DB_NAME', 'dbname', 'postgres'));
}
if (!defined('DB_USER')) {
    define('DB_USER', $envOrLocal('VELORENT_DB_USER', 'user', 'postgres.qwesbgfnpahqhoutpmbr'));
}
if (!defined('DB_PASS')) {
    define('DB_PASS', $envOrLocal('VELORENT_DB_PASS', 'pass', ''));
}
if (!defined('DB_SCHEMA')) {
    define('DB_SCHEMA', $envOrLocal('VELORENT_DB_SCHEMA', 'schema', 'velorent'));
}
if (!defined('DB_SSLMODE')) {
    define('DB_SSLMODE', $envOrLocal('VELORENT_DB_SSLMODE', 'sslmode', 'require'));
}

/**
 * Returns a shared PDO instance connected to Supabase PostgreSQL (`velorent` schema).
 *
 * @throws PDOException When the connection cannot be established.
 */
function getDBConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_SSLMODE
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    $schema = preg_replace('/[^a-zA-Z0-9_]/', '', DB_SCHEMA) ?: 'velorent';
    $pdo->exec("SET search_path TO {$schema}, public");
    $pdo->exec("SET TIME ZONE 'Asia/Kolkata'");

    return $pdo;
}
