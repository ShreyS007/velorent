<?php
/**
 * VeloRent Secure POST-Only CSRF-Verified Logout Handler
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

startSecureSession();
sendNoStoreHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectIfAuthenticated();
    vr_redirect('login.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    $_SESSION['flash_notice'] = [
        'type'    => 'error',
        'message' => 'Logout rejected: invalid security token.',
    ];
    redirectIfAuthenticated();
    vr_redirect('login.php');
}

$wasAdmin = ($_SESSION['role'] ?? '') === 'admin';
logoutUser();

vr_redirect($wasAdmin ? 'admin/login.php?logged_out=1' : 'login.php?logged_out=1');
