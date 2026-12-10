<?php
/**
 * VeloRent Admin Booking Details & Strict Status Transition Handler
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$rawId     = $_GET['id'] ?? $_POST['booking_id'] ?? '';
$bookingId = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;

$booking = null;
$banner  = consumeFlashNotice();
$dbError = '';

try {
    $pdo = getDBConnection();
} catch (Throwable $e) {
    vr_log_error('admin_booking_details_db', $e);
    $pdo     = null;
    $dbError = 'Unable to connect to database.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $_SESSION['flash_notice'] = [
            'type'    => 'error',
            'message' => 'Action rejected: invalid or expired security token.',
        ];
    } else {
        $targetStatus = trim((string) ($_POST['target_status'] ?? ''));
        try {
            $res = vr_admin_transition_booking($pdo, $bookingId, $targetStatus);
            $_SESSION['flash_notice'] = [
                'type'    => $res['success'] ? 'success' : 'error',
                'message' => $res['message'],
            ];
        } catch (Throwable $e) {
            vr_log_error('admin_booking_transition', $e);
            $_SESSION['flash_notice'] = [
                'type'    => 'error',
                'message' => 'Unable to update booking status right now.',
            ];
        }
    }
    vr_redirect('admin/booking-details.php?id=' . $bookingId);
}

if ($pdo !== null && $dbError === '') {
    try {
        $booking = vr_admin_get_booking_details($pdo, $bookingId);
    } catch (Throwable $e) {
        vr_log_error('admin_booking_details_fetch', $e);
        $dbError = 'Unable to load booking details.';
    }
}

$todayKolkata = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$pageTitle     = ($booking ? 'Booking ' . $booking['booking_reference'] : 'Booking Not Found') . ' — VeloRent Admin';
$activeNav     = 'admin-bookings';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('admin/dashboard.php')) ?>">Dashboard</a>
            <span aria-hidden="true">/</span>
            <a href="<?= vr_e(vr_url('admin/bookings.php')) ?>">Bookings</a>
            <span aria-hidden="true">/</span>
            <span><?= $booking ? vr_e($booking['booking_reference']) : 'Details' ?></span>
        </nav>
        <h1><?= $booking ? 'Booking ' . vr_e($booking['booking_reference']) : 'Booking Not Found' ?></h1>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <?php if ($banner): ?>
            <div class="form-status-banner form-status-banner--<?= vr_e($banner['type'] ?? 'info') ?>" role="status">
                <?= vr_e($banner['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <?php if ($dbError !== ''): ?>
            <div class="form-status-banner form-status-banner--error" role="alert"><?= vr_e($dbError) ?></div>
        <?php elseif (!$booking): ?>
            <div class="empty-state">
                <h2>Booking not found</h2>
                <a href="<?= vr_e(vr_url('admin/bookings.php')) ?>" class="btn btn-primary">Back to Bookings</a>
            </div>
        <?php else: ?>
            <?php
            $bStatus = strtolower((string) $booking['booking_status']);
            $bMeta   = vr_booking_status_meta($bStatus);
            $pMeta   = vr_payment_status_meta((string) ($booking['payment_status'] ?? 'pending'));
            ?>
            <div class="details-layout">
                <div>
                    <div class="details-card">
                        <div class="dashboard-card-header">
                            <h2>Reservation Summary</h2>
                            <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
                                <span class="status-badge <?= vr_e($bMeta['class']) ?>">Booking: <?= vr_e($bMeta['label']) ?></span>
                                <span class="status-badge <?= vr_e($pMeta['class']) ?>">Payment: <?= vr_e($pMeta['label']) ?></span>
                            </div>
                        </div>

                        <div class="specs-table-grid">
                            <div class="spec-item">
                                <span class="spec-label">Customer</span>
                                <span class="spec-value">
                                    <a href="<?= vr_e(vr_url('admin/customer-details.php?id=' . (int) $booking['user_id'])) ?>" style="color:var(--color-primary);">
                                        <?= vr_e($booking['customer_name']) ?>
                                    </a>
                                </span>
                            </div>
                            <div class="spec-item">
                                <span class="spec-label">Customer Contact</span>
                                <span class="spec-value"><?= vr_e($booking['customer_email'] . ' · ' . $booking['customer_phone']) ?></span>
                            </div>
                            <div class="spec-item">
                                <span class="spec-label">Vehicle</span>
                                <span class="spec-value"><?= vr_e($booking['vehicle_name'] . ' (' . $booking['registration_number'] . ')') ?></span>
                            </div>
                            <div class="spec-item">
                                <span class="spec-label">Rental Dates</span>
                                <span class="spec-value"><?= vr_e($booking['pickup_date']) ?> to <?= vr_e($booking['return_date']) ?> (<?= (int) $booking['total_days'] ?> days)</span>
                            </div>
                            <div class="spec-item">
                                <span class="spec-label">Pickup Hub</span>
                                <span class="spec-value"><?= vr_e($booking['pickup_city'] . ' — ' . $booking['pickup_location_name']) ?></span>
                            </div>
                            <div class="spec-item">
                                <span class="spec-label">Return Hub</span>
                                <span class="spec-value"><?= vr_e($booking['return_city'] . ' — ' . $booking['return_location_name']) ?></span>
                            </div>
                            <div class="spec-item">
                                <span class="spec-label">Saved Daily Rate</span>
                                <span class="spec-value"><?= vr_e(vr_format_inr($booking['daily_rate'])) ?></span>
                            </div>
                            <div class="spec-item">
                                <span class="spec-label">Total Amount</span>
                                <span class="spec-value" style="color:var(--color-primary);"><?= vr_e(vr_format_inr($booking['total_amount'])) ?></span>
                            </div>
                            <div class="spec-item">
                                <span class="spec-label">Payment Method</span>
                                <span class="spec-value"><?= vr_e(vr_payment_method_label((string) ($booking['payment_method'] ?? ''))) ?></span>
                            </div>
                            <div class="spec-item">
                                <span class="spec-label">Transaction Ref</span>
                                <span class="spec-value"><?= vr_e($booking['transaction_reference'] ?? '—') ?></span>
                            </div>
                        </div>

                        <?php if (!empty($booking['notes'])): ?>
                            <div style="margin-top:1rem;padding:0.85rem;background:var(--color-bg);border-radius:var(--radius-md);">
                                <span class="spec-label">Notes</span>
                                <p style="margin:0;"><?= vr_e($booking['notes']) ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <aside class="booking-sidebar-card">
                    <h2 style="font-size:1.15rem;margin-bottom:var(--space-3);">Booking Actions</h2>
                    <p style="font-size:0.88rem;color:var(--color-text-secondary);margin-bottom:var(--space-4);">
                        Only valid lifecycle transitions are accepted on the server.
                    </p>

                    <div style="display:flex;flex-direction:column;gap:0.65rem;">
                        <?php if ($bStatus === 'confirmed'): ?>
                            <?php if ((string) $booking['pickup_date'] <= $todayKolkata): ?>
                                <form action="<?= vr_e(vr_url('admin/booking-details.php?id=' . $bookingId)) ?>" method="POST">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="booking_id" value="<?= $bookingId ?>">
                                    <input type="hidden" name="target_status" value="active">
                                    <button type="submit" class="btn btn-amber btn-block">Mark as Active (Picked Up)</button>
                                </form>
                            <?php else: ?>
                                <div class="phase-notice" style="margin-bottom:0;">
                                    <?= vr_icon('clock', 16) ?>
                                    <span>Can be marked Active starting on pickup date (<?= vr_e($booking['pickup_date']) ?>).</span>
                                </div>
                            <?php endif; ?>

                            <form action="<?= vr_e(vr_url('admin/booking-details.php?id=' . $bookingId)) ?>" method="POST" onsubmit="return confirm('Cancel this confirmed booking? Paid demo payments will become Refund Pending.');">
                                <?= csrfField() ?>
                                <input type="hidden" name="booking_id" value="<?= $bookingId ?>">
                                <input type="hidden" name="target_status" value="cancelled">
                                <button type="submit" class="btn btn-danger-outline btn-block">Cancel Booking</button>
                            </form>
                        <?php elseif ($bStatus === 'active'): ?>
                            <form action="<?= vr_e(vr_url('admin/booking-details.php?id=' . $bookingId)) ?>" method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="booking_id" value="<?= $bookingId ?>">
                                <input type="hidden" name="target_status" value="completed">
                                <button type="submit" class="btn btn-primary btn-block">Mark as Completed (Returned)</button>
                            </form>
                        <?php elseif ($bStatus === 'pending'): ?>
                            <form action="<?= vr_e(vr_url('admin/booking-details.php?id=' . $bookingId)) ?>" method="POST">
                                <?= csrfField() ?>
                                <input type="hidden" name="booking_id" value="<?= $bookingId ?>">
                                <input type="hidden" name="target_status" value="confirmed">
                                <button type="submit" class="btn btn-amber btn-block">Approve &amp; Confirm (Recheck Availability)</button>
                            </form>
                            <form action="<?= vr_e(vr_url('admin/booking-details.php?id=' . $bookingId)) ?>" method="POST" onsubmit="return confirm('Reject this legacy pending booking?');">
                                <?= csrfField() ?>
                                <input type="hidden" name="booking_id" value="<?= $bookingId ?>">
                                <input type="hidden" name="target_status" value="rejected">
                                <button type="submit" class="btn btn-danger-outline btn-block">Reject Pending Booking</button>
                            </form>
                        <?php else: ?>
                            <p style="font-size:0.9rem;color:var(--color-text-muted);margin-bottom:0;">
                                No further transitions are available for <strong><?= vr_e(ucfirst($bStatus)) ?></strong> bookings.
                            </p>
                        <?php endif; ?>

                        <a href="<?= vr_e(vr_url('customer/invoice.php?ref=' . urlencode((string) $booking['booking_reference']))) ?>" class="btn btn-outline btn-block">
                            View Printable Invoice
                        </a>

                        <?php if (!empty($booking['payment_id'])): ?>
                            <a href="<?= vr_e(vr_url('admin/payment-details.php?id=' . (int) $booking['payment_id'])) ?>" class="btn btn-ghost btn-block">
                                View Payment Record
                            </a>
                        <?php endif; ?>
                    </div>
                </aside>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
