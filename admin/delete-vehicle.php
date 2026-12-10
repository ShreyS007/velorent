<?php
/**
 * VeloRent Admin Safe Vehicle Delete / Deactivate Handler (POST + CSRF)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    vr_redirect('admin/vehicles.php');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    $_SESSION['flash_notice'] = [
        'type'    => 'error',
        'message' => 'Action rejected: invalid or expired security token.',
    ];
    vr_redirect('admin/vehicles.php');
}

$rawId     = $_POST['vehicle_id'] ?? '';
$vehicleId = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;

if ($vehicleId <= 0) {
    $_SESSION['flash_notice'] = [
        'type'    => 'error',
        'message' => 'Invalid vehicle selected.',
    ];
    vr_redirect('admin/vehicles.php');
}

try {
    $pdo = getDBConnection();
    $res = vr_admin_delete_or_deactivate_vehicle($pdo, $vehicleId);

    $msg = $res['message'];
    if (!$res['success'] && !empty($res['conflicts'])) {
        $refs = array_map(static fn(array $c): string => $c['booking_reference'] . ' (' . $c['pickup_date'] . ' to ' . $c['return_date'] . ')', $res['conflicts']);
        $msg .= ' Blocking bookings: ' . implode(', ', $refs) . '.';
    }

    $_SESSION['flash_notice'] = [
        'type'    => $res['success'] ? 'success' : 'error',
        'message' => $msg,
    ];
} catch (Throwable $e) {
    vr_log_error('admin_delete_vehicle', $e);
    $_SESSION['flash_notice'] = [
        'type'    => 'error',
        'message' => 'Unable to process vehicle removal right now.',
    ];
}

vr_redirect('admin/vehicles.php');
