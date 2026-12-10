<?php
/**
 * VeloRent Phase 1 Database Connectivity & Schema Verification Script
 *
 * Run via CLI: php config/verify_db.php
 * Or via browser in development to confirm PDO connectivity and seeded rows.
 */

declare(strict_types=1);

require_once __DIR__ . '/database.php';

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    header('Content-Type: text/plain; charset=utf-8');
}

$expectedTables = [
    'users',
    'login_attempts',
    'categories',
    'locations',
    'vehicles',
    'bookings',
    'payments',
    'reviews',
    'maintenance',
];

try {
    if (!extension_loaded('pdo_pgsql')) {
        throw new RuntimeException('PHP extension pdo_pgsql is not enabled (enable extension=pdo_pgsql in php.ini).');
    }

    $pdo = getDBConnection();
    $version = $pdo->query('SELECT VERSION() AS ver, current_schema() AS sch')->fetch();
    echo "[OK] Connected to Supabase PostgreSQL (" . ($version['ver'] ?? 'unknown') . ") database '" . DB_NAME . "' schema '" . ($version['sch'] ?? DB_SCHEMA) . "'\n";

    foreach ($expectedTables as $table) {
        $stmt = $pdo->query("SELECT COUNT(*) AS total FROM \"{$table}\"");
        $count = (int) $stmt->fetch()['total'];
        echo sprintf("  - Table %-14s : %d rows\n", $table, $count);
    }

    // Verify documented admin account hash
    $adminStmt = $pdo->prepare('SELECT user_id, email, role, password FROM users WHERE email = :email LIMIT 1');
    $adminStmt->execute([':email' => 'admin@velorent.com']);
    $admin = $adminStmt->fetch();

    if (!$admin) {
        throw new RuntimeException('Seeded admin account (admin@velorent.com) not found.');
    }
    if ($admin['role'] !== 'admin' || !password_verify('Admin@VeloRent2026!', $admin['password'])) {
        throw new RuntimeException('Admin role or password hash verification failed.');
    }
    echo "[OK] Admin credential verification passed (admin@velorent.com).\n";

    // Verify sample customer hash
    $custStmt = $pdo->prepare('SELECT user_id, email, role, password FROM users WHERE email = :email LIMIT 1');
    $custStmt->execute([':email' => 'aarav.sharma@example.com']);
    $cust = $custStmt->fetch();
    if (!$cust || $cust['role'] !== 'customer' || !password_verify('Customer@2026!', $cust['password'])) {
        throw new RuntimeException('Sample customer credential verification failed.');
    }
    echo "[OK] Sample customer credential verification passed (aarav.sharma@example.com).\n";
    echo "[SUCCESS] Phase 1 database verification complete.\n";
} catch (Throwable $e) {
    if (!$isCli) {
        http_response_code(500);
    }
    echo "[ERROR] Database verification failed: " . $e->getMessage() . "\n";
    exit(1);
}
