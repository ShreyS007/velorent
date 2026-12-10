<?php
/**
 * VeloRent Admin Operations Dashboard (Database-Driven Metrics & Activity Lists)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$banner       = consumeFlashNotice();
$adminProfile = null;
$dashboard    = null;
$loadError    = '';

try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare(
        'SELECT user_id, name, email, phone, role, status, created_at
         FROM users
         WHERE user_id = :id AND role = :role
         LIMIT 1'
    );
    $stmt->execute([
        ':id'   => (int) $_SESSION['user_id'],
        ':role' => 'admin',
    ]);
    $adminProfile = $stmt->fetch();

    if (!$adminProfile || $adminProfile['status'] !== 'active') {
        logoutUser();
        vr_redirect('admin/login.php?deactivated=1');
    }

    $dashboard = vr_admin_get_dashboard_data($pdo);
} catch (Throwable $e) {
    vr_log_error('admin_dashboard', $e);
    $loadError = 'Unable to load dashboard figures from MySQL right now.';
}

$pageTitle     = 'Operations Dashboard — VeloRent Admin';
$activeNav     = 'admin-dashboard';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <div class="dashboard-banner-row">
            <div>
                <span class="section-eyebrow">Operations Console</span>
                <h1>Welcome, <?= vr_e($adminProfile['name'] ?? $_SESSION['user_name'] ?? 'Administrator') ?></h1>
                <p>Live fleet, reservation, customer, maintenance, and demo revenue figures queried from MySQL.</p>
            </div>
            <div class="dashboard-banner-actions">
                <a href="<?= vr_e(vr_url('admin/analytics.php')) ?>" class="btn btn-primary btn-sm">Analytics &amp; Demand</a>
                <a href="<?= vr_e(vr_url('admin/add-vehicle.php')) ?>" class="btn btn-amber btn-sm">Add Vehicle</a>
                <a href="<?= vr_e(vr_url('admin/bookings.php')) ?>" class="btn btn-outline btn-sm">Manage Bookings</a>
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

        <?php if ($loadError !== ''): ?>
            <div class="form-status-banner form-status-banner--error" role="alert">
                <?= vr_e($loadError) ?>
            </div>
        <?php elseif ($dashboard !== null): ?>
            <div class="admin-kpi-grid">
                <article class="kpi-card">
                    <span class="kpi-label">Customers</span>
                    <div class="kpi-value"><?= (int) $dashboard['customers_total'] ?></div>
                    <p class="kpi-sub"><a href="<?= vr_e(vr_url('admin/customers.php')) ?>">View customer directory</a></p>
                </article>

                <article class="kpi-card">
                    <span class="kpi-label">Fleet Vehicles</span>
                    <div class="kpi-value"><?= (int) $dashboard['vehicles']['total'] ?></div>
                    <p class="kpi-sub">
                        Available: <strong><?= (int) $dashboard['vehicles']['available'] ?></strong> &middot;
                        Rented today: <strong><?= (int) $dashboard['vehicles']['rented'] ?></strong> &middot;
                        Maint: <strong><?= (int) $dashboard['vehicles']['maintenance'] ?></strong>
                    </p>
                </article>

                <article class="kpi-card">
                    <span class="kpi-label">Bookings</span>
                    <div class="kpi-value"><?= (int) $dashboard['bookings']['total'] ?></div>
                    <p class="kpi-sub">
                        Conf: <strong><?= (int) $dashboard['bookings']['confirmed'] ?></strong> &middot;
                        Act: <strong><?= (int) $dashboard['bookings']['active'] ?></strong> &middot;
                        Comp: <strong><?= (int) $dashboard['bookings']['completed'] ?></strong> &middot;
                        Canc: <strong><?= (int) $dashboard['bookings']['cancelled'] ?></strong>
                    </p>
                </article>

                <article class="kpi-card">
                    <span class="kpi-label">Demo Revenue (Paid)</span>
                    <div class="kpi-value" style="color:var(--color-primary);"><?= vr_e(vr_format_inr($dashboard['revenue']['total_paid'])) ?></div>
                    <p class="kpi-sub">
                        Pending (non-cancelled): <strong><?= vr_e(vr_format_inr($dashboard['revenue']['pending_receivable'])) ?></strong>
                    </p>
                </article>
            </div>

            <div class="admin-lists-grid">
                <article class="details-card" style="margin-bottom:0;">
                    <div class="dashboard-card-header">
                        <h2>Recent Bookings</h2>
                        <a href="<?= vr_e(vr_url('admin/bookings.php')) ?>" class="btn btn-ghost btn-sm">All Bookings</a>
                    </div>
                    <?php if (!empty($dashboard['recent_bookings'])): ?>
                        <div class="admin-table-wrap" style="border:none;box-shadow:none;">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Reference</th>
                                        <th>Customer &amp; Vehicle</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($dashboard['recent_bookings'] as $rb): ?>
                                        <?php $bMeta = vr_booking_status_meta((string) $rb['booking_status']); ?>
                                        <tr>
                                            <td>
                                                <a href="<?= vr_e(vr_url('admin/booking-details.php?id=' . (int) $rb['booking_id'])) ?>" style="font-weight:700;color:var(--color-primary);">
                                                    <?= vr_e($rb['booking_reference']) ?>
                                                </a>
                                            </td>
                                            <td>
                                                <div><?= vr_e($rb['customer_name']) ?></div>
                                                <div style="font-size:0.8rem;color:var(--color-text-muted);"><?= vr_e($rb['vehicle_name']) ?></div>
                                            </td>
                                            <td><?= vr_e(vr_format_inr($rb['total_amount'])) ?></td>
                                            <td><span class="status-badge <?= vr_e($bMeta['class']) ?>"><?= vr_e($bMeta['label']) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p style="color:var(--color-text-muted);margin-bottom:0;">No bookings recorded yet.</p>
                    <?php endif; ?>
                </article>

                <article class="details-card" style="margin-bottom:0;">
                    <div class="dashboard-card-header">
                        <h2>New Customers</h2>
                        <a href="<?= vr_e(vr_url('admin/customers.php')) ?>" class="btn btn-ghost btn-sm">All Customers</a>
                    </div>
                    <?php if (!empty($dashboard['new_customers'])): ?>
                        <div class="admin-table-wrap" style="border:none;box-shadow:none;">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Customer</th>
                                        <th>Phone</th>
                                        <th>Joined</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($dashboard['new_customers'] as $nc): ?>
                                        <tr>
                                            <td>
                                                <a href="<?= vr_e(vr_url('admin/customer-details.php?id=' . (int) $nc['user_id'])) ?>" style="font-weight:700;color:var(--color-primary);">
                                                    <?= vr_e($nc['name']) ?>
                                                </a>
                                                <div style="font-size:0.8rem;color:var(--color-text-muted);"><?= vr_e($nc['email']) ?></div>
                                            </td>
                                            <td><?= vr_e($nc['phone']) ?></td>
                                            <td><?= vr_e(date('d M Y', strtotime((string) $nc['created_at']))) ?></td>
                                            <td>
                                                <span class="status-badge <?= $nc['status'] === 'active' ? 'badge-available' : 'badge-danger' ?>">
                                                    <?= vr_e(ucfirst((string) $nc['status'])) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p style="color:var(--color-text-muted);margin-bottom:0;">No customer accounts found.</p>
                    <?php endif; ?>
                </article>

                <article class="details-card" style="margin-bottom:0;">
                    <div class="dashboard-card-header">
                        <h2>Recent Payments (Demo)</h2>
                        <a href="<?= vr_e(vr_url('admin/payments.php')) ?>" class="btn btn-ghost btn-sm">All Payments</a>
                    </div>
                    <?php if (!empty($dashboard['recent_payments'])): ?>
                        <div class="admin-table-wrap" style="border:none;box-shadow:none;">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Tx Ref</th>
                                        <th>Method</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($dashboard['recent_payments'] as $rp): ?>
                                        <?php $pMeta = vr_payment_status_meta((string) $rp['payment_status']); ?>
                                        <tr>
                                            <td>
                                                <a href="<?= vr_e(vr_url('admin/payment-details.php?id=' . (int) $rp['payment_id'])) ?>" style="font-weight:700;color:var(--color-primary);">
                                                    <?= vr_e($rp['transaction_reference']) ?>
                                                </a>
                                                <div style="font-size:0.8rem;color:var(--color-text-muted);"><?= vr_e($rp['booking_reference']) ?></div>
                                            </td>
                                            <td><?= vr_e(vr_payment_method_label((string) $rp['payment_method'])) ?></td>
                                            <td><?= vr_e(vr_format_inr($rp['amount'])) ?></td>
                                            <td><span class="status-badge <?= vr_e($pMeta['class']) ?>"><?= vr_e($pMeta['label']) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p style="color:var(--color-text-muted);margin-bottom:0;">No payment records yet.</p>
                    <?php endif; ?>
                </article>

                <article class="details-card" style="margin-bottom:0;">
                    <div class="dashboard-card-header">
                        <h2>Vehicles Due / Under Maintenance</h2>
                        <a href="<?= vr_e(vr_url('admin/maintenance.php')) ?>" class="btn btn-ghost btn-sm">Maintenance Log</a>
                    </div>
                    <?php if (!empty($dashboard['maintenance_due'])): ?>
                        <div class="admin-table-wrap" style="border:none;box-shadow:none;">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Vehicle</th>
                                        <th>Service</th>
                                        <th>Date</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($dashboard['maintenance_due'] as $md): ?>
                                        <tr>
                                            <td>
                                                <a href="<?= vr_e(vr_url('admin/edit-maintenance.php?id=' . (int) $md['maintenance_id'])) ?>" style="font-weight:700;color:var(--color-primary);">
                                                    <?= vr_e($md['vehicle_name']) ?>
                                                </a>
                                                <div style="font-size:0.8rem;color:var(--color-text-muted);"><?= vr_e($md['registration_number']) ?></div>
                                            </td>
                                            <td><?= vr_e($md['service_type']) ?></td>
                                            <td><?= vr_e($md['maintenance_date']) ?></td>
                                            <td>
                                                <span class="status-badge <?= $md['maintenance_status'] === 'in_progress' ? 'badge-danger' : 'badge-maintenance' ?>">
                                                    <?= vr_e(ucwords(str_replace('_', ' ', (string) $md['maintenance_status']))) ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p style="color:var(--color-text-muted);margin-bottom:0;">No vehicles currently due or under maintenance.</p>
                    <?php endif; ?>
                </article>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
