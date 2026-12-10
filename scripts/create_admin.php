<?php
/**
 * VeloRent CLI Administrator Setup Script
 *
 * Creates (or securely provisions) an administrator account from the command line.
 * Refuses execution from any web/browser SAPI.
 *
 * Usage:
 *   php scripts/create_admin.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Forbidden: This setup script may only be executed from the command line.\n");
}

require_once __DIR__ . '/../config/database.php';

function cliPrompt(string $label): string
{
    fwrite(STDOUT, $label);
    $line = fgets(STDIN);
    return $line === false ? '' : trim($line);
}

function cliPromptHidden(string $label): string
{
    fwrite(STDOUT, $label);
    if (DIRECTORY_SEPARATOR === '\\') {
        // Attempt PowerShell secure masked read on Windows
        $psCmd = 'powershell -NoProfile -Command "$p = Read-Host -AsSecureString; $b = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($p); [Runtime.InteropServices.Marshal]::PtrToStringAuto($b)"';
        $output = @shell_exec($psCmd);
        fwrite(STDOUT, "\n");
        if (is_string($output)) {
            return trim($output);
        }
    } elseif (function_exists('exec')) {
        @exec('stty -echo');
        $line = fgets(STDIN);
        @exec('stty echo');
        fwrite(STDOUT, "\n");
        return $line === false ? '' : trim($line);
    }

    $fallback = fgets(STDIN);
    return $fallback === false ? '' : trim($fallback);
}

fwrite(STDOUT, "=== VeloRent CLI Administrator Setup ===\n");

$name  = cliPrompt('Admin Full Name [VeloRent Operations Admin]: ');
if ($name === '') {
    $name = 'VeloRent Operations Admin';
}

$email = strtolower(cliPrompt('Admin Email: '));
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "[ERROR] A valid email address is required.\n");
    exit(1);
}

$phoneRaw = cliPrompt('Admin Phone (10 digits, optional) [9800000001]: ');
$phone    = $phoneRaw === '' ? '9800000001' : (preg_replace('/[\s-]+/', '', $phoneRaw) ?? '');
if (!preg_match('/^\d{10}$/', $phone)) {
    fwrite(STDERR, "[ERROR] Phone must be 10 digits.\n");
    exit(1);
}

$password = cliPromptHidden('Admin Password (min 8 chars, include letter + number): ');
if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
    fwrite(STDERR, "[ERROR] Password must be at least 8 characters and contain both a letter and a number.\n");
    exit(1);
}

$confirm = cliPromptHidden('Confirm Password: ');
if ($password !== $confirm) {
    fwrite(STDERR, "[ERROR] Passwords do not match.\n");
    exit(1);
}

try {
    $pdo  = getDBConnection();
    $hash = password_hash($password, PASSWORD_DEFAULT);
    // Clear plaintext references immediately after hashing
    $password = '';
    $confirm  = '';

    $check = $pdo->prepare('SELECT user_id, role FROM users WHERE email = :email LIMIT 1');
    $check->execute([':email' => $email]);
    $existing = $check->fetch();

    if ($existing) {
        fwrite(STDERR, "[ERROR] A user with email '{$email}' already exists (user_id={$existing['user_id']}, role={$existing['role']}). Aborting without modifying existing data.\n");
        exit(1);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, phone, password, role, status)
         VALUES (:name, :email, :phone, :password, :role, :status)'
    );
    $stmt->execute([
        ':name'     => $name,
        ':email'    => $email,
        ':phone'    => $phone,
        ':password' => $hash,
        ':role'     => 'admin',
        ':status'   => 'active',
    ]);

    fwrite(STDOUT, "[SUCCESS] Administrator account created for '{$email}' (password stored as bcrypt/default hash).\n");
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, "[ERROR] Database error while creating administrator: " . $e->getMessage() . "\n");
    exit(1);
}
