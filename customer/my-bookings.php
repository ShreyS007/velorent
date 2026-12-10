<?php
/**
 * VeloRent Customer Bookings History & Self-Cancellation
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/booking-repository.php';

requireCustomer();

$customerId   = (int) $_SESSION['user_id'];
$filter       = strtolower(trim((string) ($_GET['filter'] ?? 'all')));
$validFilters = [
    'all'       => 'All',
    'upcoming'  => 'Upcoming',
    'active'    => 'Active',
    'completed' => 'Completed',
    'cancelled' => 'Cancelled',
];
if (!array_key_exists($filter, $validFilters)) {
    $filter = 'all';
}

$banner   = consumeFlashNotice();
$bookings = [];
$dbError  = '';

try {
    $pdo      = getDBConnection();
    $bookings = vr_db_get_customer_bookings($pdo, $customerId, $filter);
} catch (Throwable $e) {
    vr_log_error('my_bookings', $e);
    $dbError = 'Unable to load your bookings right now. Please try again shortly.';
}

$todayKolkata = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$pageTitle    = 'My Bookings — VeloRent';
$activeNav    = 'my-bookings';
$extraJs      = ['booking.js'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('index.php')) ?>">Home</a>
            <span aria-hidden="true">/</span>
            <a href="<?= vr_e(vr_url('customer/dashboard.php')) ?>">My Account</a>
            <span aria-hidden="true">/</span>
            <span>My Bookings</span>
        </nav>
        <div class="dashboard-banner-row">
            <div>
                <h1>My Bookings</h1>
                <p>Track upcoming, active, completed, and cancelled reservations. Demo payments do not charge real funds.</p>
            </div>
            <div class="dashboard-banner-actions">
                <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-amber">
                    <span>Book Another Vehicle</span>
                    <?= vr_icon('arrow-right', 16) ?>
                </a>
            </div>
        </div>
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
            <div class="form-status-banner form-status-banner--error" role="alert">
                <?= vr_e($dbError) ?>
            </div>
        <?php endif; ?>

        <div class="filter-tabs" role="navigation" aria-label="Booking status filter">
            <?php foreach ($validFilters as $key => $label): ?>
                <a
                    href="<?= vr_e(vr_url('customer/my-bookings.php' . ($key === 'all' ? '' : '?filter=' . $key))) ?>"
                    class="filter-tab <?= $filter === $key ? 'is-active' : '' ?>"
                >
                    <?= vr_e($label) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($bookings)): ?>
            <div class="bookings-list">
                <?php foreach ($bookings as $bk): ?>
                    <?php
                    $effectiveStatus = vr_effective_booking_status($bk, $todayKolkata);
                    $bMeta           = vr_booking_status_meta($effectiveStatus);
                    $pMeta           = vr_payment_status_meta((string) ($bk['payment_status'] ?? 'pending'));
                    $canCancel       = vr_can_cancel_booking($bk, $customerId, $todayKolkata);
                    $invoiceUrl      = vr_url('customer/invoice.php?ref=' . urlencode((string) $bk['booking_reference']));
                    $vehicleUrl      = vr_url('customer/vehicle-details.php?id=' . (int) $bk['vehicle_id']);
                    ?>
                    <article class="booking-row-card">
                        <div class="booking-row-header">
                            <div>
                                <span class="spec-label">Reference</span>
                                <strong style="font-size:1.08rem;"><?= vr_e($bk['booking_reference']) ?></strong>
                                <span style="color:var(--color-text-muted);font-size:0.85rem;margin-left:8px;">
                                    Booked <?= vr_e(date('d M Y', strtotime((string) $bk['created_at']))) ?>
                                </span>
                            </div>
                            <div style="display:flex;flex-wrap:wrap;gap:0.45rem;">
                                <span class="status-badge <?= vr_e($bMeta['class']) ?>">Booking: <?= vr_e($bMeta['label']) ?></span>
                                <span class="status-badge <?= vr_e($pMeta['class']) ?>">Payment: <?= vr_e($pMeta['label']) ?></span>
                            </div>
                        </div>

                        <div class="booking-row-grid">
                            <div>
                                <span class="spec-label">Vehicle</span>
                                <a href="<?= vr_e($vehicleUrl) ?>" class="booking-vehicle-link">
                                    <?= vr_e($bk['vehicle_name']) ?>
                                </a>
                                <div style="font-size:0.85rem;color:var(--color-text-muted);">
                                    <?= vr_e($bk['category_name'] . ' · ' . $bk['pickup_city']) ?>
                                </div>
                            </div>

                            <div>
                                <span class="spec-label">Rental Window</span>
                                <div class="spec-value"><?= vr_e($bk['pickup_date']) ?> to <?= vr_e($bk['return_date']) ?></div>
                                <div style="font-size:0.85rem;color:var(--color-text-muted);">
                                    <?= (int) $bk['total_days'] ?> <?= (int) $bk['total_days'] === 1 ? 'day' : 'days' ?>
                                </div>
                            </div>

                            <div>
                                <span class="spec-label">Total Amount</span>
                                <div class="spec-value" style="color:var(--color-primary);font-size:1.1rem;">
                                    <?= vr_e(vr_format_inr($bk['total_amount'])) ?>
                                </div>
                                <div style="font-size:0.85rem;color:var(--color-text-muted);">
                                    <?= vr_e(vr_payment_method_label((string) ($bk['payment_method'] ?? ''))) ?>
                                </div>
                            </div>

                            <div class="booking-row-actions">
                                <?php if (in_array($effectiveStatus, ['confirmed', 'active', 'completed', 'cancelled'], true)): ?>
                                    <a href="<?= vr_e($invoiceUrl) ?>" class="btn btn-outline btn-sm">
                                        <span><?= $effectiveStatus === 'cancelled' ? 'Cancelled Notice' : 'View Invoice' ?></span>
                                    </a>
                                <?php endif; ?>

                                <?php if ($canCancel): ?>
                                    <form
                                        action="<?= vr_e(vr_url('customer/cancel-booking.php')) ?>"
                                        method="POST"
                                        class="inline-logout-form cancel-booking-form"
                                        data-booking-ref="<?= vr_e($bk['booking_reference']) ?>"
                                    >
                                        <?= csrfField() ?>
                                        <input type="hidden" name="booking_id" value="<?= (int) $bk['booking_id'] ?>">
                                        <input type="hidden" name="return_filter" value="<?= vr_e($filter) ?>">
                                        <button type="submit" class="btn btn-danger-outline btn-sm">Cancel Booking</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php elseif ($dbError === ''): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><?= vr_icon('calendar', 24) ?></div>
                <h3>No <?= $filter === 'all' ? '' : vr_e($filter) . ' ' ?>bookings found</h3>
                <p>
                    <?= $filter === 'all'
                        ? 'You have not placed any reservations yet. Browse our fleet to check dates and book a vehicle.'
                        : 'No bookings match the selected status filter.' ?>
                </p>
                <div style="display:flex;gap:0.75rem;justify-content:center;flex-wrap:wrap;">
                    <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-amber">Explore Vehicles</a>
                    <?php if ($filter !== 'all'): ?>
                        <a href="<?= vr_e(vr_url('customer/my-bookings.php')) ?>" class="btn btn-outline">Show All Bookings</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
