<?php
/**
 * VeloRent Admin Fleet Maintenance Log
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$banner   = consumeFlashNotice();
$vehicles = [];
$listData = ['items' => [], 'total' => 0, 'page' => 1, 'total_pages' => 1, 'filters' => ['status' => 'all', 'vehicleId' => 'all']];
$dbError  = '';

try {
    $pdo      = getDBConnection();
    $vehicles = $pdo->query("SELECT vehicle_id, vehicle_name, registration_number FROM vehicles WHERE status <> 'inactive' ORDER BY vehicle_name ASC")->fetchAll();
    $listData = vr_admin_list_maintenance($pdo, $_GET, 15);
} catch (Throwable $e) {
    vr_log_error('admin_maintenance', $e);
    $dbError = 'Unable to load maintenance records right now.';
}

$filters     = $listData['filters'];
$records     = $listData['items'];
$total       = (int) $listData['total'];
$currentPage = (int) $listData['page'];
$totalPages  = (int) $listData['total_pages'];

$buildPageUrl = static function (int $p) use ($filters): string {
    $q = ['page' => $p];
    if ($filters['status'] !== 'all') $q['status'] = $filters['status'];
    if ($filters['vehicleId'] !== 'all') $q['vehicle_id'] = $filters['vehicleId'];
    return vr_url('admin/maintenance.php?' . http_build_query($q));
};

$pageTitle     = 'Maintenance — VeloRent Admin';
$activeNav     = 'admin-maintenance';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <div class="dashboard-banner-row">
            <div>
                <span class="section-eyebrow">Fleet Care</span>
                <h1>Maintenance Records</h1>
                <p>Schedule inspections, track in-progress repairs, and release vehicles upon completion.</p>
            </div>
            <div class="dashboard-banner-actions">
                <a href="<?= vr_e(vr_url('admin/add-maintenance.php')) ?>" class="btn btn-amber">Schedule Maintenance</a>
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
            <div class="form-status-banner form-status-banner--error" role="alert"><?= vr_e($dbError) ?></div>
        <?php endif; ?>

        <div class="filter-panel">
            <form action="<?= vr_e(vr_url('admin/maintenance.php')) ?>" method="GET">
                <div class="filter-grid" style="grid-template-columns:1fr 1fr auto;">
                    <div class="form-field">
                        <label for="mVehicle" class="form-label">Vehicle</label>
                        <select id="mVehicle" name="vehicle_id" class="form-control">
                            <option value="all">All Vehicles</option>
                            <?php foreach ($vehicles as $v): ?>
                                <option value="<?= (int) $v['vehicle_id'] ?>" <?= (string) $v['vehicle_id'] === $filters['vehicleId'] ? 'selected' : '' ?>>
                                    <?= vr_e($v['vehicle_name'] . ' (' . $v['registration_number'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="mStatus" class="form-label">Status</label>
                        <select id="mStatus" name="status" class="form-control">
                            <option value="all">All Statuses</option>
                            <?php foreach (VR_ALLOWED_MAINTENANCE_STATUSES as $st): ?>
                                <option value="<?= vr_e($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>>
                                    <?= vr_e(ucwords(str_replace('_', ' ', $st))) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field" style="display:flex;flex-direction:row;gap:0.5rem;">
                        <button type="submit" class="btn btn-primary" style="height:44px;">Filter</button>
                        <a href="<?= vr_e(vr_url('admin/maintenance.php')) ?>" class="btn btn-ghost" style="height:44px;">Reset</a>
                    </div>
                </div>
            </form>
        </div>

        <?php if (!empty($records)): ?>
            <p style="color:var(--color-text-secondary);margin-bottom:var(--space-4);">
                Showing <?= count($records) ?> of <?= $total ?> maintenance records (Page <?= $currentPage ?> of <?= $totalPages ?>)
            </p>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th>Service Type</th>
                            <th>Start Date</th>
                            <th>Completion Date</th>
                            <th>Cost</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($records as $m): ?>
                            <?php
                            $mSt = strtolower((string) $m['status']);
                            $badgeCls = match ($mSt) {
                                'completed'   => 'badge-available',
                                'in_progress' => 'badge-danger',
                                'scheduled'   => 'badge-maintenance',
                                default       => 'badge-unavailable',
                            };
                            ?>
                            <tr>
                                <td>
                                    <strong><?= vr_e($m['vehicle_name']) ?></strong>
                                    <div style="font-size:0.78rem;color:var(--color-text-muted);"><?= vr_e($m['registration_number']) ?></div>
                                </td>
                                <td>
                                    <strong><?= vr_e($m['service_type']) ?></strong>
                                    <div style="font-size:0.8rem;color:var(--color-text-muted);"><?= vr_e(mb_strimwidth((string) $m['description'], 0, 70, '...')) ?></div>
                                </td>
                                <td><?= vr_e($m['maintenance_date']) ?></td>
                                <td><?= !empty($m['completion_date']) ? vr_e($m['completion_date']) : '—' ?></td>
                                <td><?= vr_e(vr_format_inr($m['cost'])) ?></td>
                                <td><span class="status-badge <?= vr_e($badgeCls) ?>"><?= vr_e(ucwords(str_replace('_', ' ', $mSt))) ?></span></td>
                                <td>
                                    <a href="<?= vr_e(vr_url('admin/edit-maintenance.php?id=' . (int) $m['maintenance_id'])) ?>" class="btn btn-outline btn-sm">Edit / Update</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination-bar" aria-label="Maintenance pagination">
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
                <h3>No maintenance records found</h3>
                <p>No maintenance entries match the selected filters.</p>
                <a href="<?= vr_e(vr_url('admin/maintenance.php')) ?>" class="btn btn-outline">Reset Filters</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
