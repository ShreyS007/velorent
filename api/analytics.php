<?php
/**
 * VeloRent Protected Admin Analytics JSON Endpoint
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/analytics-repository.php';

startSecureSession();
sendNoStoreHeaders();

if (!isLoggedIn() || currentUserRole() !== 'admin' || !vr_session_user_is_active('admin')) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Administrator authentication required.']);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo      = getDBConnection();
    $range    = vr_analytics_resolve_date_range($pdo, (string) ($_GET['start_date'] ?? ''), (string) ($_GET['end_date'] ?? ''));
    $data     = vr_analytics_get_dashboard($pdo, $range['start_date'], $range['end_date'], $range['window_days']);
    $mlStatus = vr_analytics_load_offline_ml();

    echo json_encode([
        'range_error' => $range['error'],
        'analytics'   => $data,
        'ml'          => [
            'available' => $mlStatus['available'],
            'error'     => $mlStatus['error'],
            'metadata'  => $mlStatus['metadata'],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    vr_log_error('api_analytics', $e);
    http_response_code(500);
    echo json_encode(['error' => 'Unable to compute analytics from the database right now.']);
}
