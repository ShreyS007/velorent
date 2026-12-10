<?php
/**
 * VeloRent Administrator Portal Login (Database-Driven Role Authentication)
 * Public admin registration is disabled.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

startSecureSession();
redirectIfAuthenticated();

$errors = [];
$emailInput = '';
$banner = consumeFlashNotice();

if (!$banner) {
    if (isset($_GET['logged_out'])) {
        $banner = [
            'type'    => 'success',
            'message' => 'Administrator session ended securely.',
        ];
    } elseif (isset($_GET['expired'])) {
        $banner = [
            'type'    => 'warning',
            'message' => 'Your session expired after 30 minutes of inactivity. Please sign in again.',
        ];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $banner = [
            'type'    => 'error',
            'message' => 'Your form session expired or the security token was invalid. Please try again.',
        ];
    } else {
        $emailInput = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password   = (string) ($_POST['password'] ?? '');

        if ($emailInput === '' || !filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid administrator email address.';
        }
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }

        if (empty($errors)) {
            try {
                $pdo = getDBConnection();
                $remainingLock = getLoginLockoutRemainingSeconds($pdo, $emailInput, 'admin');

                if ($remainingLock > 0) {
                    $mins = (int) ceil($remainingLock / 60);
                    $banner = [
                        'type'    => 'error',
                        'message' => sprintf('Too many failed login attempts. Please try again in %d minute%s.', $mins, $mins === 1 ? '' : 's'),
                    ];
                } else {
                    $stmt = $pdo->prepare(
                        'SELECT user_id, name, email, password, role, status
                         FROM users
                         WHERE email = :email
                         LIMIT 1'
                    );
                    $stmt->execute([':email' => $emailInput]);
                    $user = $stmt->fetch();

                    $valid = $user
                        && ($user['status'] === 'active')
                        && ($user['role'] === 'admin')
                        && password_verify($password, $user['password']);

                    if ($valid) {
                        clearFailedLoginAttempts($pdo, $emailInput, 'admin');

                        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                            $rehash = $pdo->prepare('UPDATE users SET password = :pw WHERE user_id = :id');
                            $rehash->execute([
                                ':pw' => password_hash($password, PASSWORD_DEFAULT),
                                ':id' => (int) $user['user_id'],
                            ]);
                        }

                        loginUserSession($user);
                        vr_redirect('admin/dashboard.php');
                    }

                    $attempts = recordFailedLoginAttempt($pdo, $emailInput, 'admin');
                    if ($attempts >= VR_MAX_LOGIN_ATTEMPTS) {
                        $banner = [
                            'type'    => 'error',
                            'message' => 'Too many failed login attempts. Login is temporarily locked for 15 minutes.',
                        ];
                    } else {
                        $banner = [
                            'type'    => 'error',
                            'message' => 'Invalid email or password.',
                        ];
                    }
                }
            } catch (Throwable $e) {
                vr_log_error('admin_login', $e);
                $banner = [
                    'type'    => 'error',
                    'message' => 'Unable to verify credentials right now. Please try again shortly.',
                ];
            }
        }
    }
}

$pageTitle       = 'Admin Operations Login — VeloRent';
$pageDescription = 'Restricted administrative sign-in for VeloRent fleet, reservation, analytics, and demand prediction management.';
$activeNav       = 'admin-login';
$headerVariant   = 'admin';
$extraCss        = ['auth.css'];
$extraJs         = ['validation.js'];

require __DIR__ . '/../includes/header.php';
?>

<section class="auth-section">
    <div class="container">
        <div class="admin-auth-shell">
            <aside class="admin-auth-aside">
                <div>
                    <span class="auth-aside-eyebrow">Operations &amp; Fleet Control</span>
                    <h1>Administrator Sign In</h1>
                    <p>
                        Manage vehicles, pickup hubs, customer reservations, payment records, maintenance schedules,
                        and demand prediction insights from one secure console.
                    </p>
                </div>

                <div class="admin-security-box">
                    <strong><?= vr_icon('lock', 16) ?> Restricted Role Access</strong>
                    <span>
                        Public administrator registration is disabled. Accounts are provisioned via the command-line setup
                        script and protected by server-side role verification.
                    </span>
                </div>
            </aside>

            <div class="auth-panel">
                <div class="auth-panel-header">
                    <h1>Console Authentication</h1>
                    <p>Sign in with your VeloRent administrator credentials.</p>
                </div>

                <?php if ($banner): ?>
                    <div id="adminLoginFormStatus" class="form-status-banner form-status-banner--<?= vr_e($banner['type'] ?? 'info') ?>" role="alert">
                        <?= vr_e($banner['message'] ?? '') ?>
                    </div>
                <?php else: ?>
                    <div id="adminLoginFormStatus" class="form-status-banner" role="status" hidden></div>
                <?php endif; ?>

                <form id="adminLoginForm" class="auth-form" action="<?= vr_e(vr_url('admin/login.php')) ?>" method="POST" data-server-submit="true" novalidate>
                    <?= csrfField() ?>

                    <div class="form-field">
                        <label for="adminEmail" class="form-label">Administrator Email</label>
                        <input
                            type="email"
                            id="adminEmail"
                            name="email"
                            class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                            placeholder="admin@velorent.com"
                            autocomplete="email"
                            value="<?= vr_e($emailInput) ?>"
                            required
                        >
                        <span id="adminEmailError" class="field-error" role="alert"><?= vr_e($errors['email'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="adminPassword" class="form-label">Password</label>
                        <div class="password-input-wrap">
                            <input
                                type="password"
                                id="adminPassword"
                                name="password"
                                class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                                placeholder="Enter administrator password"
                                autocomplete="current-password"
                                required
                            >
                            <button
                                type="button"
                                class="password-toggle-btn"
                                data-toggle-password="adminPassword"
                                aria-label="Show password"
                                aria-pressed="false"
                            >
                                <span class="icon-eye"><?= vr_icon('eye', 18) ?></span>
                                <span class="icon-eye-off" hidden><?= vr_icon('eye-off', 18) ?></span>
                            </button>
                        </div>
                        <span id="adminPasswordError" class="field-error" role="alert"><?= vr_e($errors['password'] ?? '') ?></span>
                    </div>

                    <button type="submit" class="btn btn-primary btn-lg btn-block">
                        <?= vr_icon('shield', 17) ?>
                        <span>Sign In to Operations Console</span>
                    </button>
                </form>

                <div class="auth-footer-links">
                    <span>Looking for vehicle rentals? <a href="<?= vr_e(vr_url('login.php')) ?>">Switch to Customer Login</a></span>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
