<?php
/**
 * VeloRent Printable Booking Invoice (Owner Customer or Admin Only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/booking-repository.php';

requireLogin('login.php');
sendNoStoreHeaders();

$userId   = (int) $_SESSION['user_id'];
$userRole = (string) $_SESSION['role'];
$isAdmin  = $userRole === 'admin';

$ref     = trim((string) ($_GET['ref'] ?? ''));
$booking = null;
$dbError = '';

try {
    $pdo     = getDBConnection();
    $booking = vr_db_get_booking_by_reference($pdo, $ref, $isAdmin ? null : $userId);
} catch (Throwable $e) {
    vr_log_error('invoice_view', $e);
    $dbError = 'Unable to load invoice details right now.';
}

$pageTitle     = ($booking ? 'Invoice ' . ($booking['invoice_number'] ?: ('INV-' . $booking['booking_reference'])) : 'Invoice Not Found') . ' — VeloRent';
$headerVariant = $isAdmin ? 'admin' : 'public';
$activeNav     = $isAdmin ? 'admin-dashboard' : 'my-bookings';
$extraCss      = $isAdmin ? ['auth.css'] : [];

if ($dbError === '' && !$booking) {
    http_response_code(404);
}

require __DIR__ . '/../includes/header.php';
?>

<section class="catalog-section invoice-page-section">
    <div class="container">
        <?php if ($dbError !== ''): ?>
            <div class="form-status-banner form-status-banner--error" role="alert"><?= vr_e($dbError) ?></div>
        <?php elseif (!$booking): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><?= vr_icon('lock', 24) ?></div>
                <h1>Invoice not found</h1>
                <p>This invoice does not exist or you do not have permission to view it.</p>
                <a href="<?= vr_e(vr_url($isAdmin ? 'admin/dashboard.php' : 'customer/my-bookings.php')) ?>" class="btn btn-primary">
                    <span>Return to Dashboard</span>
                </a>
            </div>
        <?php else: ?>
            <?php
            $todayKolkata    = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
            $effectiveStatus = vr_effective_booking_status($booking, $todayKolkata);
            $bMeta           = vr_booking_status_meta($effectiveStatus);
            $pMeta           = vr_payment_status_meta((string) ($booking['payment_status'] ?? 'pending'));
            $invoiceNumber   = !empty($booking['invoice_number']) ? (string) $booking['invoice_number'] : ('INV-' . (string) $booking['booking_reference']);
            $generatedAt     = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('d M Y, h:i A \I\S\T');
            ?>

            <div class="invoice-toolbar no-print">
                <a href="<?= vr_e(vr_url($isAdmin ? 'admin/dashboard.php' : 'customer/my-bookings.php')) ?>" class="btn btn-outline btn-sm">
                    <?= vr_icon('arrow-left', 15) ?>
                    <span><?= $isAdmin ? 'Admin Dashboard' : 'Back to My Bookings' ?></span>
                </a>
                <?php if (in_array($effectiveStatus, ['confirmed', 'active', 'completed'], true)): ?>
                    <button type="button" class="btn btn-amber btn-sm" onclick="window.print();">
                        <span>Print / Save as PDF</span>
                    </button>
                <?php endif; ?>
            </div>

            <?php if ($effectiveStatus === 'pending'): ?>
                <div class="form-status-banner form-status-banner--warning" role="alert">
                    <strong>Invoice Unavailable:</strong>
                    This reservation (<?= vr_e($booking['booking_reference']) ?>) is currently pending. Invoices are available once a booking is confirmed or completed.
                </div>
            <?php elseif (in_array($effectiveStatus, ['cancelled', 'rejected'], true)): ?>
                <div class="form-status-banner form-status-banner--error" role="alert">
                    <strong>Booking Cancelled:</strong>
                    This reservation (<?= vr_e($booking['booking_reference']) ?>) is <?= vr_e(strtolower($bMeta['label'])) ?>.
                    No active rental invoice applies.
                    <?php if (!empty($booking['cancelled_at'])): ?>
                        Cancelled on <?= vr_e(date('d M Y, h:i A', strtotime((string) $booking['cancelled_at']))) ?>.
                    <?php endif; ?>
                    Payment status: <strong><?= vr_e($pMeta['label']) ?></strong> (demo payment — no real money was charged or refunded).
                </div>
            <?php endif; ?>

            <article class="invoice-sheet">
                <header class="invoice-header">
                    <div>
                        <div class="invoice-brand">VeloRent</div>
                        <p class="invoice-brand-sub">Vehicle Rental &amp; Intelligence Platform</p>
                        <p class="invoice-meta-muted">Demo payment — no real money is charged</p>
                    </div>
                    <div class="invoice-header-right">
                        <span class="spec-label">Invoice Number</span>
                        <h1 class="invoice-number"><?= vr_e($invoiceNumber) ?></h1>
                        <div style="margin-top:6px;display:flex;gap:6px;justify-content:flex-end;flex-wrap:wrap;">
                            <span class="status-badge <?= vr_e($bMeta['class']) ?>">Booking: <?= vr_e($bMeta['label']) ?></span>
                            <span class="status-badge <?= vr_e($pMeta['class']) ?>">Payment: <?= vr_e($pMeta['label']) ?></span>
                        </div>
                    </div>
                </header>

                <div class="invoice-parties-grid">
                    <div>
                        <span class="spec-label">Billed To (Customer)</span>
                        <strong><?= vr_e($booking['customer_name']) ?></strong>
                        <p><?= vr_e($booking['customer_email']) ?></p>
                        <p><?= vr_e($booking['customer_phone']) ?></p>
                    </div>
                    <div>
                        <span class="spec-label">Reservation Details</span>
                        <p><strong>Booking Ref:</strong> <?= vr_e($booking['booking_reference']) ?></p>
                        <p><strong>Generated:</strong> <?= vr_e($generatedAt) ?></p>
                        <p><strong>Booked On:</strong> <?= vr_e(date('d M Y, h:i A', strtotime((string) $booking['created_at']))) ?></p>
                    </div>
                </div>

                <div class="invoice-parties-grid" style="border-top:none;padding-top:0;">
                    <div>
                        <span class="spec-label">Pickup Hub</span>
                        <strong><?= vr_e($booking['pickup_location_name']) ?> (<?= vr_e($booking['pickup_city']) ?>)</strong>
                        <p><?= vr_e($booking['pickup_address']) ?></p>
                    </div>
                    <div>
                        <span class="spec-label">Return Hub</span>
                        <strong><?= vr_e($booking['return_location_name']) ?> (<?= vr_e($booking['return_city']) ?>)</strong>
                        <p><?= vr_e($booking['return_address']) ?></p>
                    </div>
                </div>

                <div class="invoice-table-wrap">
                    <table class="invoice-table">
                        <thead>
                            <tr>
                                <th>Vehicle &amp; Category</th>
                                <th>Rental Window</th>
                                <th>Days</th>
                                <th>Daily Rate</th>
                                <th style="text-align:right;">Line Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    <strong><?= vr_e($booking['vehicle_name']) ?></strong>
                                    <div class="invoice-meta-muted">
                                        <?= vr_e($booking['category_name'] . ' · ' . $booking['fuel_type'] . ' · ' . $booking['transmission']) ?>
                                    </div>
                                </td>
                                <td><?= vr_e($booking['pickup_date']) ?> to <?= vr_e($booking['return_date']) ?></td>
                                <td><?= (int) $booking['total_days'] ?></td>
                                <td><?= vr_e(vr_format_inr($booking['daily_rate'])) ?></td>
                                <td style="text-align:right;"><strong><?= vr_e(vr_format_inr($booking['total_amount'])) ?></strong></td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" style="text-align:right;"><strong>Total Amount (Saved Snapshot)</strong></td>
                                <td style="text-align:right;"><strong class="invoice-grand-total"><?= vr_e(vr_format_inr($booking['total_amount'])) ?></strong></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <footer class="invoice-footer">
                    <div>
                        <p><strong>Payment Method:</strong> <?= vr_e(vr_payment_method_label((string) ($booking['payment_method'] ?? ''))) ?></p>
                        <p><strong>Payment Status:</strong> <?= vr_e($pMeta['label']) ?> &middot; <strong>Demo Tx Ref:</strong> <?= vr_e($booking['transaction_reference'] ?? '—') ?></p>
                    </div>
                    <p class="invoice-meta-muted" style="margin-top:0.75rem;">
                        Demo payment — no real money is charged. Generated from VeloRent MySQL booking records using saved tariff snapshot.
                    </p>
                </footer>
            </article>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
