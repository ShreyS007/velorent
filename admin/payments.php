<?php
/**
 * VeloRent Admin Payments & Demo Ledger
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$banner   = consumeFlashNotice();
$listData = ['items' => [], 'total' => 0, 'page' => 1, 'total_pages' => 1, 'filters' => ['method' => 'all', 'status' => 'all']];
$dbError  = '';

try {
    $pdo      = getDBConnection();
    $listData = vr_admin_list_payments($pdo, $_GET, 15);
} catch (Throwable $e) {
    vr_log_error('admin_payments', $e);
    $dbError = 'Unable to load payment records right now.';
}

$filters     = $listData['filters'];
$payments    = $listData['items'];
$total       = (int) $listData['total'];
$currentPage = (int) $listData['page'];
$totalPages  = (int) $listData['total_pages'];

$buildPageUrl = static function (int $p) use ($filters): string {
    $q = ['page' => $p];
    if ($filters['method'] !== 'all') $q['payment_method'] = $filters['method'];
    if ($filters['status'] !== 'all') $q['payment_status'] = $filters['status'];
    return vr_url('admin/payments.php?' . http_build_query($q));
};

$pageTitle     = 'Payments — VeloRent Admin';
$activeNav     = 'admin-payments';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <span class="section-eyebrow">Ledger</span>
        <h1>Payments Management</h1>
        <p>Inspect demo payment transactions and record cash received at pickup for eligible bookings.</p>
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
        <?php endif; ?>

        <div class="filter-panel">
            <form action="<?= vr_e(vr_url('admin/payments.php')) ?>" method="GET">
                <div class="filter-grid" style="grid-template-columns:1fr 1fr auto;">
                    <div class="form-field">
                        <label for="payMethod" class="form-label">Payment Method</label>
                        <select id="payMethod" name="payment_method" class="form-control">
                            <option value="all">All Methods</option>
                            <?php foreach (['cash_at_pickup', 'demo_upi', 'demo_card', 'demo_netbanking'] as $pm): ?>
                                <option value="<?= vr_e($pm) ?>" <?= $filters['method'] === $pm ? 'selected' : '' ?>>
                                    <?= vr_e(vr_payment_method_label($pm)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="payStatus" class="form-label">Payment Status</label>
                        <select id="payStatus" name="payment_status" class="form-control">
                            <option value="all">All Statuses</option>
                            <?php foreach (['pending', 'paid', 'failed', 'refund_pending', 'not_due', 'refunded'] as $ps): ?>
                                <option value="<?= vr_e($ps) ?>" <?= $filters['status'] === $ps ? 'selected' : '' ?>>
                                    <?= vr_e(ucwords(str_replace('_', ' ', $ps))) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field" style="display:flex;flex-direction:row;gap:0.5rem;">
                        <button type="submit" class="btn btn-primary" style="height:44px;">Filter</button>
                        <a href="<?= vr_e(vr_url('admin/payments.php')) ?>" class="btn btn-ghost" style="height:44px;">Reset</a>
                    </div>
                </div>
            </form>
        </div>

        <?php if (!empty($payments)): ?>
            <p style="color:var(--color-text-secondary);margin-bottom:var(--space-4);">
                Showing <?= count($payments) ?> of <?= $total ?> payment records (Page <?= $currentPage ?> of <?= $totalPages ?>)
            </p>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Transaction Ref</th>
                            <th>Booking</th>
                            <th>Customer</th>
                            <th>Method</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Mode</th>
                            <th>Created</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $p): ?>
                            <?php $pMeta = vr_payment_status_meta((string) $p['payment_status']); ?>
                            <tr>
                                <td><strong><?= vr_e($p['transaction_reference']) ?></strong></td>
                                <td>
                                    <a href="<?= vr_e(vr_url('admin/booking-details.php?id=' . (int) $p['booking_id'])) ?>" style="color:var(--color-primary);font-weight:600;">
                                        <?= vr_e($p['booking_reference']) ?>
                                    </a>
                                </td>
                                <td><?= vr_e($p['customer_name']) ?></td>
                                <td><?= vr_e(vr_payment_method_label((string) $p['payment_method'])) ?></td>
                                <td><strong><?= vr_e(vr_format_inr($p['amount'])) ?></strong></td>
                                <td><span class="status-badge <?= vr_e($pMeta['class']) ?>"><?= vr_e($pMeta['label']) ?></span></td>
                                <td>
                                    <span class="status-badge <?= (int) $p['is_demo'] === 1 ? 'badge-maintenance' : 'badge-available' ?>">
                                        <?= (int) $p['is_demo'] === 1 ? 'Demo' : 'Cash' ?>
                                    </span>
                                </td>
                                <td><?= vr_e(date('d M Y', strtotime((string) $p['created_at']))) ?></td>
                                <td>
                                    <a href="<?= vr_e(vr_url('admin/payment-details.php?id=' . (int) $p['payment_id'])) ?>" class="btn btn-outline btn-sm">Details</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination-bar" aria-label="Admin payments pagination">
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <?php if ($p === $currentPage): ?>
                            <span class="pagination-num is-current"><?= $p ?></span>
                        <?php else: ?>
                            <a href="<?= vr_e($buildPageUrl($p)) ?>" class="pagination-num"><?= $p ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        <?php elseif ($dbError === ''): ?>
            <div class="empty-state">
                <h3>No payment records found</h3>
                <p>No payments match the selected method or status.</p>
                <a href="<?= vr_e(vr_url('admin/payments.php')) ?>" class="btn btn-outline">Reset Filters</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
