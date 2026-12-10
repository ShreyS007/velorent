
<?php

if (PHP_SAPI !== 'cli') {
    exit("Run this script from the command line only.");
}

require_once __DIR__ . '/config/database.php';
$pdo = getDBConnection();

$newPassword = 'VeloRent@2026#Admin';

// Confirm we are changing the intended VeloRent schema.
$schemaName = $pdo->query("SELECT current_schema()")->fetchColumn();

if ($schemaName !== DB_SCHEMA) {
    exit("Wrong schema selected. No changes made.");
}

$hash = password_hash($newPassword, PASSWORD_DEFAULT);

$stmt = $pdo->prepare(
    "UPDATE users
     SET password = ?
     WHERE user_id = 1 AND role = 'admin'"
);

$stmt->execute([$hash]);

if ($stmt->rowCount() === 1) {
    echo "Admin password reset successfully.\n";
    echo "Temporary password: " . $newPassword . "\n";
} else {
    echo "Reset not confirmed. No further action taken.\n";
}
