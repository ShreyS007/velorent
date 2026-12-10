<?php
/**
 * VeloRent Admin Bookings & Reservations Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$banner   = consumeFlashNotice();
$vehicles = [];
$listData = ['items' => [], 'total' => 0, 'page' => 1, 'total_pages' => 1, 'filters' => ['bookingStatus' => 'all', 'paymentStatus' => 'all', 'vehicleId' => 'all', 'customerQ' => '', 'dateFrom' => '', 'dateTo' => '']];
$dbError  = '';

try {
    $pdo      = getDBConnection();
    $vehicles = $pdo->query('SELECT vehicle_id, vehicle_name, registration_number FROM vehicles ORDER BY vehicle_name ASC')->fetchAll();
    $listData = vr_admin_list_bookings($pdo, $_GET, 15);
} catch (Throwable $e) {
    vr_log_error('admin_bookings', $e);
    $dbError = 'Unable to load bookings right now.';
}

$filters     = $listData['filters'];
$bookings    = $listData['items'];
$total       = (int) $listData['total'];
$currentPage = (int) $listData['page'];
$totalPages  = (int) $listData['total_pages'];

$buildPageUrl = static function (int $p) use ($filters): string {
    $q = ['page' => $p];
    if ($filters['bookingStatus'] !== 'all') $q['booking_status'] = $filters['bookingStatus'];
    if ($filters['paymentStatus'] !== 'all') $q['payment_status'] = $filters['paymentStatus'];
    if ($filters['vehicleId'] !== 'all') $q['vehicle_id'] = $filters['vehicleId'];
    if ($filters['customerQ'] !== '') $q['customer'] = $filters['customerQ'];
    if ($filters['dateFrom'] !== '') $q['date_from'] = $filters['dateFrom'];
    if ($filters['dateTo'] !== '') $q['date_to'] = $filters['dateTo'];
    return vr_url('admin/bookings.php?' . http_build_query($q));
};

$pageTitle     = 'Manage Bookings — VeloRent Admin';
$activeNav     = 'admin-bookings';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <span class="section-eyebrow">Reservations</span>
        <h1>Bookings Management</h1>
        <p>Filter reservations and manage validated lifecycle transitions.</p>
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
            <form action="<?= vr_e(vr_url('admin/bookings.php')) ?>" method="GET">
                <div class="filter-grid filter-grid--expanded">
                    <div class="form-field">
                        <label for="bkCust" class="form-label">Customer / Reference</label>
                        <input type="search" id="bkCust" name="customer" class="form-control" placeholder="Name, email, VR-..." value="<?= vr_e($filters['customerQ']) ?>">
                    </div>
                    <div class="form-field">
                        <label for="bkStatus" class="form-label">Booking Status</label>
                        <select id="bkStatus" name="booking_status" class="form-control">
                            <option value="all">All Statuses</option>
                            <?php foreach (['confirmed', 'active', 'completed', 'cancelled', 'pending', 'rejected'] as $bs): ?>
                                <option value="<?= vr_e($bs) ?>" <?= $filters['bookingStatus'] === $bs ? 'selected' : '' ?>><?= vr_e(ucfirst($bs)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="bkPayStatus" class="form-label">Payment Status</label>
                        <select id="bkPayStatus" name="payment_status" class="form-control">
                            <option value="all">All Payment Statuses</option>
                            <?php foreach (['pending', 'paid', 'failed', 'refund_pending', 'not_due', 'refunded'] as $ps): ?>
                                <option value="<?= vr_e($ps) ?>" <?= $filters['paymentStatus'] === $ps ? 'selected' : '' ?>><?= vr_e(ucwords(str_replace('_', ' ', $ps))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="bkVehicle" class="form-label">Vehicle</label>
                        <select id="bkVehicle" name="vehicle_id" class="form-control">
                            <option value="all">All Vehicles</option>
                            <?php foreach ($vehicles as $v): ?>
                                <option value="<?= (int) $v['vehicle_id'] ?>" <?= (string) $v['vehicle_id'] === $filters['vehicleId'] ? 'selected' : '' ?>>
                                    <?= vr_e($v['vehicle_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="bkFrom" class="form-label">Pickup From</label>
                        <input type="date" id="bkFrom" name="date_from" class="form-control" value="<?= vr_e($filters['dateFrom']) ?>">
                    </div>
                    <div class="form-field">
                        <label for="bkTo" class="form-label">Pickup To</label>
                        <input type="date" id="bkTo" name="date_to" class="form-control" value="<?= vr_e($filters['dateTo']) ?>">
                    </div>
                    <div class="form-field" style="display:flex;flex-direction:row;gap:0.5rem;grid-column:span 2;align-items:end;">
                        <button type="submit" class="btn btn-primary" style="height:44px;">Apply Filters</button>
                        <a href="<?= vr_e(vr_url('admin/bookings.php')) ?>" class="btn btn-ghost" style="height:44px;">Reset</a>
                    </div>
                </div>
            </form>
        </div>

        <?php if (!empty($bookings)): ?>
            <p style="color:var(--color-text-secondary);margin-bottom:var(--space-4);">
                Showing <?= count($bookings) ?> of <?= $total ?> bookings (Page <?= $currentPage ?> of <?= $totalPages ?>)
            </p>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Reference</th>
                            <th>Customer</th>
                            <th>Vehicle</th>
                            <th>Dates</th>
                            <th>Amount</th>
                            <th>Booking</th>
                            <th>Payment</th>
                            <th>Created</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookings as $bk): ?>
                            <?php
                            $bMeta = vr_booking_status_meta((string) $bk['booking_status']);
                            $pMeta = vr_payment_status_meta((string) ($bk['payment_status'] ?? 'pending'));
                            ?>
                            <tr>
                                <td><strong><?= vr_e($bk['booking_reference']) ?></strong></td>
                                <td>
                                    <div><?= vr_e($bk['customer_name']) ?></div>
                                    <div style="font-size:0.78rem;color:var(--color-text-muted);"><?= vr_e($bk['customer_email']) ?></div>
                                </td>
                                <td><?= vr_e($bk['vehicle_name']) ?></td>
                                <td>
                                    <div><?= vr_e($bk['pickup_date']) ?></div>
                                    <div style="font-size:0.8rem;color:var(--color-text-muted);">to <?= vr_e($bk['return_date']) ?> (<?= (int) $bk['total_days'] ?>d)</div>
                                </td>
                                <td><strong><?= vr_e(vr_format_inr($bk['total_amount'])) ?></strong></td>
                                <td><span class="status-badge <?= vr_e($bMeta['class']) ?>"><?= vr_e($bMeta['label']) ?></span></td>
                                <td><span class="status-badge <?= vr_e($pMeta['class']) ?>"><?= vr_e($pMeta['label']) ?></span></td>
                                <td><?= vr_e(date('d M Y', strtotime((string) $bk['created_at']))) ?></td>
                                <td>
                                    <a href="<?= vr_e(vr_url('admin/booking-details.php?id=' . (int) $bk['booking_id'])) ?>" class="btn btn-outline btn-sm">Manage</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination-bar" aria-label="Admin bookings pagination">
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
                <h3>No bookings found</h3>
                <p>No reservations matched the selected filters.</p>
                <a href="<?= vr_e(vr_url('admin/bookings.php')) ?>" class="btn btn-outline">Reset Filters</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
