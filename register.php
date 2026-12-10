<?php
/**
 * VeloRent Customer Registration (Database-Driven, Server-Validated)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

startSecureSession();
redirectIfAuthenticated();

$errors = [];
$formData = [
    'name'  => '',
    'email' => '',
    'phone' => '',
];
$generalError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $generalError = 'Your form session expired or the security token was invalid. Please try again.';
    } else {
        $name            = trim((string) ($_POST['name'] ?? ''));
        $email           = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phoneRaw        = trim((string) ($_POST['phone'] ?? ''));
        $phoneClean      = preg_replace('/[\s-]+/', '', $phoneRaw) ?? '';
        $password        = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $formData['name']  = $name;
        $formData['email'] = $email;
        $formData['phone'] = $phoneClean;

        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors['name'] = 'Enter your full name (2 to 100 characters).';
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            $errors['email'] = 'Enter a valid email address.';
        }

        if (!preg_match('/^\d{10}$/', $phoneClean)) {
            $errors['phone'] = 'Enter a valid 10-digit mobile number.';
        }

        if (strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            $errors['password'] = 'Password must be at least 8 characters and include at least one letter and one number.';
        }

        if ($confirmPassword === '') {
            $errors['confirm_password'] = 'Please confirm your password.';
        } elseif ($password !== $confirmPassword) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        if (empty($errors)) {
            try {
                $pdo = getDBConnection();

                $dupStmt = $pdo->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
                $dupStmt->execute([':email' => $email]);
                if ($dupStmt->fetch()) {
                    $errors['email'] = 'An account with this email address already exists.';
                } else {
                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                    // Role is strictly enforced on the server; any submitted role input is ignored.
                    $insertStmt = $pdo->prepare(
                        'INSERT INTO users (name, email, phone, password, role, status)
                         VALUES (:name, :email, :phone, :password, :role, :status)'
                    );
                    $insertStmt->execute([
                        ':name'     => $name,
                        ':email'    => $email,
                        ':phone'    => $phoneClean,
                        ':password' => $passwordHash,
                        ':role'     => 'customer',
                        ':status'   => 'active',
                    ]);

                    $_SESSION['flash_notice'] = [
                        'type'    => 'success',
                        'message' => 'Registration successful. Please sign in with your new account.',
                    ];
                    vr_redirect('login.php');
                }
            } catch (Throwable $e) {
                vr_log_error('register', $e);
                $generalError = 'Unable to complete registration right now. Please try again shortly.';
            }
        }
    }
}

$pageTitle       = 'Register — VeloRent';
$pageDescription = 'Create a VeloRent customer account to reserve cars, bikes, and scooters across metro pickup hubs.';
$activeNav       = 'register';
$extraCss        = ['auth.css'];
$extraJs         = ['validation.js'];

require __DIR__ . '/includes/header.php';
?>

<section class="auth-section">
    <div class="container">
        <div class="auth-shell">
            <aside class="auth-aside">
                <div>
                    <span class="auth-aside-eyebrow">New Customer</span>
                    <h2>Create your VeloRent account</h2>
                    <p>
                        Register once to reserve cars, bikes, and scooters seamlessly across Bengaluru, Mumbai, New Delhi, Hyderabad, and Pune.
                    </p>
                </div>

                <ul class="auth-aside-list">
                    <li><?= vr_icon('check-circle', 16) ?> <span>Fast multi-city vehicle reservations</span></li>
                    <li><?= vr_icon('check-circle', 16) ?> <span>10-digit verified contact details</span></li>
                    <li><?= vr_icon('check-circle', 16) ?> <span>Clear invoice &amp; booking history</span></li>
                </ul>
            </aside>

            <div class="auth-panel">
                <div class="auth-panel-header">
                    <h1>Customer Registration</h1>
                    <p>Complete your details below to create your customer account.</p>
                </div>

                <?php if ($generalError !== ''): ?>
                    <div class="form-status-banner form-status-banner--error" role="alert">
                        <?= vr_e($generalError) ?>
                    </div>
                <?php endif; ?>

                <form id="registerForm" class="auth-form" action="<?= vr_e(vr_url('register.php')) ?>" method="POST" data-server-submit="true" novalidate>
                    <?= csrfField() ?>

                    <div class="form-field">
                        <label for="regName" class="form-label">Full Name</label>
                        <input
                            type="text"
                            id="regName"
                            name="name"
                            class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                            placeholder="e.g., Aarav Sharma"
                            autocomplete="name"
                            value="<?= vr_e($formData['name']) ?>"
                            required
                        >
                        <span id="regNameError" class="field-error" role="alert"><?= vr_e($errors['name'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="regEmail" class="form-label">Email Address</label>
                        <input
                            type="email"
                            id="regEmail"
                            name="email"
                            class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                            placeholder="name@example.com"
                            autocomplete="email"
                            value="<?= vr_e($formData['email']) ?>"
                            required
                        >
                        <span id="regEmailError" class="field-error" role="alert"><?= vr_e($errors['email'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="regPhone" class="form-label">Phone Number (10 digits)</label>
                        <input
                            type="tel"
                            id="regPhone"
                            name="phone"
                            class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>"
                            placeholder="9845011001"
                            inputmode="numeric"
                            maxlength="14"
                            value="<?= vr_e($formData['phone']) ?>"
                            required
                        >
                        <span id="regPhoneError" class="field-error" role="alert"><?= vr_e($errors['phone'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="regPassword" class="form-label">Password (min 8 chars, letter + number)</label>
                        <div class="password-input-wrap">
                            <input
                                type="password"
                                id="regPassword"
                                name="password"
                                class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                                placeholder="Minimum 8 characters with letter &amp; number"
                                autocomplete="new-password"
                                minlength="8"
                                required
                            >
                            <button
                                type="button"
                                class="password-toggle-btn"
                                data-toggle-password="regPassword"
                                aria-label="Show password"
                                aria-pressed="false"
                            >
                                <span class="icon-eye"><?= vr_icon('eye', 18) ?></span>
                                <span class="icon-eye-off" hidden><?= vr_icon('eye-off', 18) ?></span>
                            </button>
                        </div>
                        <span id="regPasswordError" class="field-error" role="alert"><?= vr_e($errors['password'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="regConfirmPassword" class="form-label">Confirm Password</label>
                        <div class="password-input-wrap">
                            <input
                                type="password"
                                id="regConfirmPassword"
                                name="confirm_password"
                                class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                                placeholder="Re-enter your password"
                                autocomplete="new-password"
                                required
                            >
                            <button
                                type="button"
                                class="password-toggle-btn"
                                data-toggle-password="regConfirmPassword"
                                aria-label="Show password"
                                aria-pressed="false"
                            >
                                <span class="icon-eye"><?= vr_icon('eye', 18) ?></span>
                                <span class="icon-eye-off" hidden><?= vr_icon('eye-off', 18) ?></span>
                            </button>
                        </div>
                        <span id="regConfirmPasswordError" class="field-error" role="alert"><?= vr_e($errors['confirm_password'] ?? '') ?></span>
                    </div>

                    <button type="submit" class="btn btn-amber btn-lg btn-block">
                        <span>Create Customer Account</span>
                        <?= vr_icon('arrow-right', 17) ?>
                    </button>
                </form>

                <div class="auth-footer-links">
                    <span>Already registered? <a href="<?= vr_e(vr_url('login.php')) ?>">Sign in to your account</a></span>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
