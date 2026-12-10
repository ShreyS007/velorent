<?php
/**
 * VeloRent Customer Booking Cancellation Handler (POST + CSRF + Ownership Check)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/booking-repository.php';

requireCustomer();

$allowedFilters = ['all', 'upcoming', 'active', 'completed', 'cancelled'];
$returnFilter   = strtolower(trim((string) ($_POST['return_filter'] ?? 'all')));
if (!in_array($returnFilter, $allowedFilters, true)) {
    $returnFilter = 'all';
}
$redirectBack = 'customer/my-bookings.php' . ($returnFilter === 'all' ? '' : '?filter=' . $returnFilter);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    vr_redirect($redirectBack);
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    $_SESSION['flash_notice'] = [
        'type'    => 'error',
        'message' => 'Cancellation rejected: invalid or expired security token.',
    ];
    vr_redirect($redirectBack);
}

$rawBookingId = $_POST['booking_id'] ?? '';
$bookingId    = (is_string($rawBookingId) && ctype_digit($rawBookingId)) ? (int) $rawBookingId : 0;
$customerId   = (int) $_SESSION['user_id'];

if ($bookingId <= 0) {
    $_SESSION['flash_notice'] = [
        'type'    => 'error',
        'message' => 'Invalid booking selected for cancellation.',
    ];
    vr_redirect($redirectBack);
}

try {
    $pdo    = getDBConnection();
    $result = vr_cancel_customer_booking($pdo, $bookingId, $customerId);
    $_SESSION['flash_notice'] = [
        'type'    => $result['success'] ? 'success' : 'error',
        'message' => $result['message'],
    ];
} catch (Throwable $e) {
    vr_log_error('cancel_booking', $e);
    $_SESSION['flash_notice'] = [
        'type'    => 'error',
        'message' => 'Unable to cancel the booking right now. Please try again shortly.',
    ];
}

vr_redirect($redirectBack);
