<?php
/**
 * VeloRent Customer Login Page (Database-Driven Authentication)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

startSecureSession();
redirectIfAuthenticated();

$errors = [];
$emailInput = '';
$safeRedirect = vr_sanitize_internal_redirect($_POST['redirect'] ?? $_GET['redirect'] ?? null);
$banner = consumeFlashNotice();

if (!$banner) {
    if (isset($_GET['logged_out'])) {
        $banner = [
            'type'    => 'success',
            'message' => 'You have been signed out securely.',
        ];
    } elseif (isset($_GET['expired'])) {
        $banner = [
            'type'    => 'warning',
            'message' => 'Your session expired after 30 minutes of inactivity. Please sign in again.',
        ];
    } elseif (isset($_GET['deactivated'])) {
        $banner = [
            'type'    => 'error',
            'message' => 'Your account has been deactivated. Contact VeloRent support for assistance.',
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
            $errors['email'] = 'Enter a valid email address.';
        }
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }

        if (empty($errors)) {
            try {
                $pdo = getDBConnection();
                $remainingLock = getLoginLockoutRemainingSeconds($pdo, $emailInput, 'customer');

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
                        && ($user['role'] === 'customer')
                        && password_verify($password, $user['password']);

                    if ($valid) {
                        clearFailedLoginAttempts($pdo, $emailInput, 'customer');

                        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                            $rehash = $pdo->prepare('UPDATE users SET password = :pw WHERE user_id = :id');
                            $rehash->execute([
                                ':pw' => password_hash($password, PASSWORD_DEFAULT),
                                ':id' => (int) $user['user_id'],
                            ]);
                        }

                        loginUserSession($user);
                        vr_redirect($safeRedirect ?? 'customer/dashboard.php');
                    }

                    $attempts = recordFailedLoginAttempt($pdo, $emailInput, 'customer');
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
                vr_log_error('customer_login', $e);
                $banner = [
                    'type'    => 'error',
                    'message' => 'Unable to process sign-in right now. Please try again shortly.',
                ];
            }
        }
    }
}

$pageTitle       = 'Customer Login — VeloRent';
$pageDescription = 'Sign in to your VeloRent customer account to manage reservations and view rental history.';
$activeNav       = 'login';
$extraCss        = ['auth.css'];
$extraJs         = ['validation.js'];

require __DIR__ . '/includes/header.php';
?>

<section class="auth-section">
    <div class="container">
        <div class="auth-shell auth-shell--compact">
            <aside class="auth-aside">
                <div>
                    <span class="auth-aside-eyebrow">Customer Portal</span>
                    <h2>Welcome back to VeloRent</h2>
                    <p>
                        Access your profile, upcoming reservations, and transparent daily invoices across every city hub.
                    </p>
                </div>

                <ul class="auth-aside-list">
                    <li><?= vr_icon('check-circle', 16) ?> <span>Manage upcoming &amp; active bookings</span></li>
                    <li><?= vr_icon('check-circle', 16) ?> <span>Instant rental cost summaries in ₹</span></li>
                    <li><?= vr_icon('check-circle', 16) ?> <span>Verified pickup &amp; return schedules</span></li>
                </ul>
            </aside>

            <div class="auth-panel">
                <div class="auth-panel-header">
                    <h1>Customer Sign In</h1>
                    <p>Enter your registered email address and password.</p>
                </div>

                <?php if ($banner): ?>
                    <div id="loginFormStatus" class="form-status-banner form-status-banner--<?= vr_e($banner['type'] ?? 'info') ?>" role="alert">
                        <?= vr_e($banner['message'] ?? '') ?>
                    </div>
                <?php else: ?>
                    <div id="loginFormStatus" class="form-status-banner" role="status" hidden></div>
                <?php endif; ?>

                <form id="customerLoginForm" class="auth-form" action="<?= vr_e(vr_url('login.php')) ?>" method="POST" data-server-submit="true" novalidate>
                    <?= csrfField() ?>
                    <?php if ($safeRedirect !== null): ?>
                        <input type="hidden" name="redirect" value="<?= vr_e($safeRedirect) ?>">
                    <?php endif; ?>

                    <div class="form-field">
                        <label for="loginEmail" class="form-label">Email Address</label>
                        <input
                            type="email"
                            id="loginEmail"
                            name="email"
                            class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                            placeholder="name@example.com"
                            autocomplete="email"
                            value="<?= vr_e($emailInput) ?>"
                            required
                        >
                        <span id="loginEmailError" class="field-error" role="alert"><?= vr_e($errors['email'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="loginPassword" class="form-label">Password</label>
                        <div class="password-input-wrap">
                            <input
                                type="password"
                                id="loginPassword"
                                name="password"
                                class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >
                            <button
                                type="button"
                                class="password-toggle-btn"
                                data-toggle-password="loginPassword"
                                aria-label="Show password"
                                aria-pressed="false"
                            >
                                <span class="icon-eye"><?= vr_icon('eye', 18) ?></span>
                                <span class="icon-eye-off" hidden><?= vr_icon('eye-off', 18) ?></span>
                            </button>
                        </div>
                        <span id="loginPasswordError" class="field-error" role="alert"><?= vr_e($errors['password'] ?? '') ?></span>
                    </div>

                    <div class="auth-form-row">
                        <span style="color:var(--color-text-muted);">Customer access only</span>
                        <button
                            type="button"
                            class="auth-inline-link"
                            data-phase-notice="Available in a later phase — Password reset workflows are scheduled for a later phase."
                            data-notice-target="loginFormStatus"
                        >
                            Forgot password?
                        </button>
                    </div>

                    <button type="submit" class="btn btn-amber btn-lg btn-block">
                        <span>Login to Account</span>
                        <?= vr_icon('arrow-right', 17) ?>
                    </button>
                </form>

                <div class="auth-footer-links">
                    <span>New to VeloRent? <a href="<?= vr_e(vr_url('register.php')) ?>">Create a customer account</a></span>
                    <span>Fleet staff? <a href="<?= vr_e(vr_url('admin/login.php')) ?>">Go to Admin Operations Login</a></span>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
