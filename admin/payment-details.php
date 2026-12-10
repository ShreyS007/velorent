<?php
/**
 * VeloRent Admin Payment Details & Cash Receipt Recording
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$rawId     = $_GET['id'] ?? $_POST['payment_id'] ?? '';
$paymentId = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;

$payment = null;
$banner  = consumeFlashNotice();
$dbError = '';

try {
    $pdo = getDBConnection();
} catch (Throwable $e) {
    vr_log_error('admin_payment_details_db', $e);
    $pdo     = null;
    $dbError = 'Unable to connect to database.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $_SESSION['flash_notice'] = ['type' => 'error', 'message' => 'Invalid or expired security token.'];
    } else {
        try {
            $res = vr_admin_record_cash_received($pdo, $paymentId, (int) $_SESSION['user_id']);
            $_SESSION['flash_notice'] = [
                'type'    => $res['success'] ? 'success' : 'error',
                'message' => $res['message'],
            ];
        } catch (Throwable $e) {
            vr_log_error('admin_record_cash', $e);
            $_SESSION['flash_notice'] = ['type' => 'error', 'message' => 'Unable to record cash receipt right now.'];
        }
    }
    vr_redirect('admin/payment-details.php?id=' . $paymentId);
}

if ($pdo !== null && $dbError === '') {
    try {
        $payment = vr_admin_get_payment_details($pdo, $paymentId);
    } catch (Throwable $e) {
        vr_log_error('admin_payment_details_fetch', $e);
        $dbError = 'Unable to load payment record.';
    }
}

$pageTitle     = 'Payment Details — VeloRent Admin';
$activeNav     = 'admin-payments';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('admin/dashboard.php')) ?>">Dashboard</a>
            <span aria-hidden="true">/</span>
            <a href="<?= vr_e(vr_url('admin/payments.php')) ?>">Payments</a>
            <span aria-hidden="true">/</span>
            <span><?= $payment ? vr_e($payment['transaction_reference']) : 'Details' ?></span>
        </nav>
        <h1><?= $payment ? 'Payment ' . vr_e($payment['transaction_reference']) : 'Payment Not Found' ?></h1>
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
        <?php elseif (!$payment): ?>
            <div class="empty-state">
                <h2>Payment record not found</h2>
                <a href="<?= vr_e(vr_url('admin/payments.php')) ?>" class="btn btn-primary">Back to Payments</a>
            </div>
        <?php else: ?>
            <?php
            $pMeta = vr_payment_status_meta((string) $payment['payment_status']);
            $bMeta = vr_booking_status_meta((string) $payment['booking_status']);
            $canRecordCash = $payment['payment_method'] === 'cash_at_pickup'
                && $payment['payment_status'] === 'pending'
                && !in_array(strtolower((string) $payment['booking_status']), ['cancelled', 'rejected'], true);
            ?>
            <div class="details-layout">
                <div class="details-card">
                    <div class="dashboard-card-header">
                        <h2>Transaction Record</h2>
                        <span class="status-badge <?= vr_e($pMeta['class']) ?>"><?= vr_e($pMeta['label']) ?></span>
                    </div>

                    <?php if ((int) $payment['is_demo'] === 1): ?>
                        <div class="phase-notice">
                            <?= vr_icon('info', 17) ?>
                            <span>Demo payment record — no real gateway transaction or refund occurred.</span>
                        </div>
                    <?php endif; ?>

                    <div class="specs-table-grid">
                        <div class="spec-item">
                            <span class="spec-label">Transaction Reference</span>
                            <span class="spec-value"><?= vr_e($payment['transaction_reference']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Booking Reference</span>
                            <span class="spec-value">
                                <a href="<?= vr_e(vr_url('admin/booking-details.php?id=' . (int) $payment['booking_id'])) ?>" style="color:var(--color-primary);">
                                    <?= vr_e($payment['booking_reference']) ?>
                                </a>
                            </span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Customer</span>
                            <span class="spec-value"><?= vr_e($payment['customer_name'] . ' (' . $payment['customer_email'] . ')') ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Vehicle</span>
                            <span class="spec-value"><?= vr_e($payment['vehicle_name']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Payment Method</span>
                            <span class="spec-value"><?= vr_e(vr_payment_method_label((string) $payment['payment_method'])) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Amount</span>
                            <span class="spec-value" style="color:var(--color-primary);"><?= vr_e(vr_format_inr($payment['amount'])) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Booking Status</span>
                            <span class="spec-value"><span class="status-badge <?= vr_e($bMeta['class']) ?>"><?= vr_e($bMeta['label']) ?></span></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Paid / Recorded Timestamp</span>
                            <span class="spec-value"><?= !empty($payment['paid_at']) ? vr_e($payment['paid_at']) : 'Not paid yet' ?></span>
                        </div>
                        <?php if (!empty($payment['recorded_admin_name'])): ?>
                            <div class="spec-item" style="grid-column:1 / -1;">
                                <span class="spec-label">Cash Receipt Logged By</span>
                                <span class="spec-value">
                                    <?= vr_e($payment['recorded_admin_name'] . ' (' . $payment['recorded_admin_email'] . ') at ' . $payment['recorded_at']) ?>
                                </span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <aside class="booking-sidebar-card">
                    <h2 style="font-size:1.15rem;margin-bottom:var(--space-3);">Cash Reconciliation</h2>
                    <?php if ($canRecordCash): ?>
                        <p style="font-size:0.9rem;color:var(--color-text-secondary);margin-bottom:var(--space-4);">
                            Confirm physical cash collection at the pickup hub. This logs your administrator identity and timestamp.
                        </p>
                        <form action="<?= vr_e(vr_url('admin/payment-details.php?id=' . $paymentId)) ?>" method="POST" onsubmit="return confirm('Record cash payment as received?');">
                            <?= csrfField() ?>
                            <input type="hidden" name="payment_id" value="<?= $paymentId ?>">
                            <button type="submit" class="btn btn-amber btn-block">Record Cash Received</button>
                        </form>
                    <?php else: ?>
                        <p style="font-size:0.9rem;color:var(--color-text-muted);margin-bottom:0;">
                            Manual changes are only allowed for <strong>Pending</strong> cash payments on active or confirmed (non-cancelled) bookings.
                        </p>
                    <?php endif; ?>

                    <a href="<?= vr_e(vr_url('admin/payments.php')) ?>" class="btn btn-outline btn-block" style="margin-top:var(--space-4);">Back to Payments</a>
                </aside>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
