<?php
/**
 * VeloRent Session, CSRF, Authorization & Login Throttling Middleware
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

const VR_SESSION_TIMEOUT_SECONDS = 1800; // 30 minutes of inactivity
const VR_MAX_LOGIN_ATTEMPTS      = 5;
const VR_LOCKOUT_MINUTES         = 15;

/**
 * Initialize a secure PHP session with HttpOnly, SameSite=Lax, and inactivity timeout.
 */
function startSecureSession(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443)
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

    session_name('VELORENT_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();

    // Enforce 30-minute inactivity timeout for authenticated sessions
    if (isset($_SESSION['user_id'], $_SESSION['last_activity'])) {
        if ((time() - (int) $_SESSION['last_activity']) > VR_SESSION_TIMEOUT_SECONDS) {
            $wasAdmin = ($_SESSION['role'] ?? '') === 'admin';
            logoutUser();
            vr_redirect($wasAdmin ? 'admin/login.php?expired=1' : 'login.php?expired=1');
        }
        $_SESSION['last_activity'] = time();
    }
}

/**
 * Prevent browser/proxy caching on authenticated pages so Back button cannot reveal protected views.
 */
function sendNoStoreHeaders(): void
{
    if (headers_sent()) {
        return;
    }
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Cache-Control: post-check=0, pre-check=0', false);
    header('Pragma: no-cache');
    header('Expires: Sat, 01 Jan 2000 00:00:00 GMT');
}

/**
 * Return (and lazily generate) the per-session CSRF token.
 */
function getCsrfToken(): string
{
    startSecureSession();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Render a hidden CSRF form input.
 */
function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . vr_e(getCsrfToken()) . '">';
}

/**
 * Validate a submitted CSRF token using constant-time comparison.
 */
function verifyCsrfToken(?string $submittedToken): bool
{
    startSecureSession();
    if (!is_string($submittedToken) || $submittedToken === '') {
        return false;
    }
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '') {
        return false;
    }
    return hash_equals($sessionToken, $submittedToken);
}

/**
 * Check whether an authenticated user session exists.
 */
function isLoggedIn(): bool
{
    startSecureSession();
    return isset($_SESSION['user_id'], $_SESSION['role'])
        && (int) $_SESSION['user_id'] > 0
        && in_array($_SESSION['role'], ['customer', 'admin'], true);
}

/**
 * Return the authenticated user's role or null.
 */
function currentUserRole(): ?string
{
    return isLoggedIn() ? (string) $_SESSION['role'] : null;
}

/**
 * Establish an authenticated session and regenerate the session ID against fixation.
 */
function loginUserSession(array $user): void
{
    startSecureSession();
    session_regenerate_id(true);

    $_SESSION['user_id']       = (int) $user['user_id'];
    $_SESSION['user_name']     = (string) $user['name'];
    $_SESSION['user_email']    = (string) $user['email'];
    $_SESSION['role']          = (string) $user['role'];
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf_token']    = bin2hex(random_bytes(32));
}

/**
 * Destroy all session state and expire the session cookie.
 */
function logoutUser(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        startSecureSession();
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires'  => time() - 42000,
                'path'     => $params['path'] ?? '/',
                'domain'   => $params['domain'] ?? '',
                'secure'   => (bool) ($params['secure'] ?? false),
                'httponly' => (bool) ($params['httponly'] ?? true),
                'samesite' => $params['samesite'] ?? 'Lax',
            ]
        );
    }

    session_destroy();
}

/**
 * Require any authenticated user.
 */
function requireLogin(string $loginPath = 'login.php'): void
{
    startSecureSession();
    sendNoStoreHeaders();

    if (!isLoggedIn()) {
        $_SESSION['flash_notice'] = [
            'type'    => 'warning',
            'message' => 'Please sign in to access your account.',
        ];
        vr_redirect($loginPath);
    }
}

/**
 * Verify in MySQL that the authenticated session's user still exists, matches role, and is active.
 */
function vr_session_user_is_active(string $expectedRole): bool
{
    if (!isLoggedIn() || ($_SESSION['role'] ?? '') !== $expectedRole) {
        return false;
    }

    try {
        $pdo  = getDBConnection();
        $stmt = $pdo->prepare('SELECT status, role FROM users WHERE user_id = :uid LIMIT 1');
        $stmt->execute([':uid' => (int) $_SESSION['user_id']]);
        $row = $stmt->fetch();

        return $row
            && ($row['status'] === 'active')
            && ($row['role'] === $expectedRole);
    } catch (Throwable $e) {
        vr_log_error('session_active_check', $e);
        return false;
    }
}

/**
 * Restrict a page strictly to authenticated active customers.
 * Guests go to login.php; admins are redirected to admin/dashboard.php.
 * Deactivated customers are logged out immediately even on existing sessions.
 */
function requireCustomer(): void
{
    startSecureSession();
    sendNoStoreHeaders();

    if (!isLoggedIn()) {
        $_SESSION['flash_notice'] = [
            'type'    => 'warning',
            'message' => 'Please sign in as a customer to continue.',
        ];
        vr_redirect('login.php');
    }

    if ($_SESSION['role'] === 'admin') {
        $_SESSION['flash_notice'] = [
            'type'    => 'warning',
            'message' => 'Administrator accounts cannot open customer-only pages.',
        ];
        vr_redirect('admin/dashboard.php');
    }

    if (!vr_session_user_is_active('customer')) {
        logoutUser();
        vr_redirect('login.php?deactivated=1');
    }
}

/**
 * Restrict a page strictly to authenticated active administrators.
 * Guests go to admin/login.php; customers are redirected to customer/dashboard.php.
 */
function requireAdmin(): void
{
    startSecureSession();
    sendNoStoreHeaders();

    if (!isLoggedIn()) {
        $_SESSION['flash_notice'] = [
            'type'    => 'warning',
            'message' => 'Administrator authentication is required.',
        ];
        vr_redirect('admin/login.php');
    }

    if ($_SESSION['role'] === 'customer') {
        $_SESSION['flash_notice'] = [
            'type'    => 'warning',
            'message' => 'Access denied: administrative privileges are required.',
        ];
        vr_redirect('customer/dashboard.php');
    }

    if (!vr_session_user_is_active('admin')) {
        logoutUser();
        vr_redirect('admin/login.php?deactivated=1');
    }
}

/**
 * Redirect already-authenticated users to their own dashboard.
 */
function redirectIfAuthenticated(): void
{
    if (!isLoggedIn()) {
        return;
    }
    if ($_SESSION['role'] === 'admin') {
        vr_redirect('admin/dashboard.php');
    }
    vr_redirect('customer/dashboard.php');
}

/**
 * Consume and return one-time session flash message if present.
 */
function consumeFlashNotice(): ?array
{
    startSecureSession();
    if (!isset($_SESSION['flash_notice']) || !is_array($_SESSION['flash_notice'])) {
        return null;
    }
    $flash = $_SESSION['flash_notice'];
    unset($_SESSION['flash_notice']);
    return $flash;
}

/**
 * Resolve normalized client IP address for login throttling.
 */
function vr_client_ip(): string
{
    $ip = trim((string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    return substr($ip !== '' ? $ip : '127.0.0.1', 0, 45);
}

/**
 * Check if (email, ip, portal) is currently locked out in database.
 * Returns remaining lockout seconds if blocked, or 0 if allowed.
 */
function getLoginLockoutRemainingSeconds(PDO $pdo, string $email, string $portal): int
{
    $stmt = $pdo->prepare(
        'SELECT locked_until FROM login_attempts
         WHERE email = :email AND ip_address = :ip AND portal = :portal
         LIMIT 1'
    );
    $stmt->execute([
        ':email'  => strtolower($email),
        ':ip'     => vr_client_ip(),
        ':portal' => $portal,
    ]);
    $row = $stmt->fetch();

    if (!$row || empty($row['locked_until'])) {
        return 0;
    }

    $lockedUntilTs = strtotime((string) $row['locked_until']);
    if ($lockedUntilTs === false) {
        return 0;
    }

    $remaining = $lockedUntilTs - time();
    return $remaining > 0 ? $remaining : 0;
}

/**
 * Record a failed login attempt in MySQL and enforce 15-minute lockout after 5 failures.
 */
function recordFailedLoginAttempt(PDO $pdo, string $email, string $portal): int
{
    $normalizedEmail = strtolower($email);
    $ip = vr_client_ip();

    $select = $pdo->prepare(
        'SELECT attempt_id, failed_count, first_failed_at, locked_until
         FROM login_attempts
         WHERE email = :email AND ip_address = :ip AND portal = :portal
         LIMIT 1'
    );
    $select->execute([
        ':email'  => $normalizedEmail,
        ':ip'     => $ip,
        ':portal' => $portal,
    ]);
    $row = $select->fetch();

    $windowCutoff = time() - (VR_LOCKOUT_MINUTES * 60);

    if (!$row) {
        $insert = $pdo->prepare(
            'INSERT INTO login_attempts (email, ip_address, portal, failed_count, first_failed_at, locked_until)
             VALUES (:email, :ip, :portal, 1, NOW(), NULL)'
        );
        $insert->execute([
            ':email'  => $normalizedEmail,
            ':ip'     => $ip,
            ':portal' => $portal,
        ]);
        return 1;
    }

    $firstFailedTs = !empty($row['first_failed_at']) ? strtotime((string) $row['first_failed_at']) : false;
    $expiredLock   = !empty($row['locked_until']) && strtotime((string) $row['locked_until']) <= time();
    $staleWindow   = $firstFailedTs !== false && $firstFailedTs < $windowCutoff;

    if ($expiredLock || $staleWindow) {
        $newCount = 1;
        $reset = $pdo->prepare(
            'UPDATE login_attempts
             SET failed_count = 1, first_failed_at = NOW(), locked_until = NULL
             WHERE attempt_id = :id'
        );
        $reset->execute([':id' => (int) $row['attempt_id']]);
        return $newCount;
    }

    $newCount = (int) $row['failed_count'] + 1;
    $lockSql  = $newCount >= VR_MAX_LOGIN_ATTEMPTS
        ? "(NOW() + INTERVAL '" . VR_LOCKOUT_MINUTES . " minutes')"
        : 'NULL';

    $update = $pdo->prepare(
        "UPDATE login_attempts
         SET failed_count = :cnt, locked_until = {$lockSql}
         WHERE attempt_id = :id"
    );
    $update->execute([
        ':cnt' => $newCount,
        ':id'  => (int) $row['attempt_id'],
    ]);

    return $newCount;
}

/**
 * Clear login attempts after successful authentication.
 */
function clearFailedLoginAttempts(PDO $pdo, string $email, string $portal): void
{
    $stmt = $pdo->prepare(
        'DELETE FROM login_attempts
         WHERE email = :email AND ip_address = :ip AND portal = :portal'
    );
    $stmt->execute([
        ':email'  => strtolower($email),
        ':ip'     => vr_client_ip(),
        ':portal' => $portal,
    ]);
}
