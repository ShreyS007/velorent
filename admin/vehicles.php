<?php
/**
 * VeloRent Admin Fleet Vehicles Listing
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$banner     = consumeFlashNotice();
$categories = [];
$locations  = [];
$listData   = ['items' => [], 'total' => 0, 'page' => 1, 'total_pages' => 1, 'filters' => ['q' => '', 'category' => 'all', 'location' => 'all', 'status' => 'all']];
$dbError    = '';

try {
    $pdo        = getDBConnection();
    $categories = vr_admin_list_categories($pdo);
    $locations  = vr_admin_list_locations($pdo);
    $listData   = vr_admin_list_vehicles($pdo, $_GET, 12);
} catch (Throwable $e) {
    vr_log_error('admin_vehicles', $e);
    $dbError = 'Unable to load vehicles list right now.';
}

$filters     = $listData['filters'];
$vehicles    = $listData['items'];
$total       = (int) $listData['total'];
$currentPage = (int) $listData['page'];
$totalPages  = (int) $listData['total_pages'];

$buildPageUrl = static function (int $p) use ($filters): string {
    $q = ['page' => $p];
    if ($filters['q'] !== '') $q['q'] = $filters['q'];
    if ($filters['category'] !== 'all') $q['category_id'] = $filters['category'];
    if ($filters['location'] !== 'all') $q['location_id'] = $filters['location'];
    if ($filters['status'] !== 'all') $q['status'] = $filters['status'];
    return vr_url('admin/vehicles.php?' . http_build_query($q));
};

$pageTitle     = 'Manage Vehicles — VeloRent Admin';
$activeNav     = 'admin-vehicles';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <div class="dashboard-banner-row">
            <div>
                <span class="section-eyebrow">Fleet Management</span>
                <h1>Vehicles</h1>
                <p>Add, edit, deactivate, or safely remove fleet units across categories and hubs.</p>
            </div>
            <div class="dashboard-banner-actions">
                <a href="<?= vr_e(vr_url('admin/add-vehicle.php')) ?>" class="btn btn-amber">Add Vehicle</a>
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
            <form action="<?= vr_e(vr_url('admin/vehicles.php')) ?>" method="GET">
                <div class="filter-grid" style="grid-template-columns:1.5fr 1fr 1fr 1fr auto;">
                    <div class="form-field">
                        <label for="adminVehSearch" class="form-label">Search</label>
                        <input type="search" id="adminVehSearch" name="q" class="form-control" placeholder="Name, model, reg no..." value="<?= vr_e($filters['q']) ?>">
                    </div>
                    <div class="form-field">
                        <label for="adminVehCat" class="form-label">Category</label>
                        <select id="adminVehCat" name="category_id" class="form-control">
                            <option value="all">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['category_id'] ?>" <?= (string) $cat['category_id'] === $filters['category'] ? 'selected' : '' ?>>
                                    <?= vr_e($cat['category_name']) ?><?= (int) $cat['is_active'] === 0 ? ' (Inactive)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="adminVehLoc" class="form-label">Location</label>
                        <select id="adminVehLoc" name="location_id" class="form-control">
                            <option value="all">All Locations</option>
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= (int) $loc['location_id'] ?>" <?= (string) $loc['location_id'] === $filters['location'] ? 'selected' : '' ?>>
                                    <?= vr_e($loc['city'] . ' — ' . $loc['location_name']) ?><?= (int) $loc['is_active'] === 0 ? ' (Inactive)' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="adminVehStatus" class="form-label">Status</label>
                        <select id="adminVehStatus" name="status" class="form-control">
                            <option value="all">All Statuses</option>
                            <?php foreach (VR_ALLOWED_VEHICLE_STATUSES as $st): ?>
                                <option value="<?= vr_e($st) ?>" <?= $filters['status'] === $st ? 'selected' : '' ?>>
                                    <?= vr_e(ucfirst($st)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-field" style="display:flex;flex-direction:row;gap:0.5rem;">
                        <button type="submit" class="btn btn-primary" style="height:44px;">Filter</button>
                        <a href="<?= vr_e(vr_url('admin/vehicles.php')) ?>" class="btn btn-ghost" style="height:44px;">Reset</a>
                    </div>
                </div>
            </form>
        </div>

        <?php if (!empty($vehicles)): ?>
            <p style="color:var(--color-text-secondary);margin-bottom:var(--space-4);">
                Showing <?= count($vehicles) ?> of <?= $total ?> vehicles (Page <?= $currentPage ?> of <?= $totalPages ?>)
            </p>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Vehicle</th>
                            <th>Category</th>
                            <th>Location</th>
                            <th>Tariff / Day</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vehicles as $v): ?>
                            <?php $stMeta = vr_status_meta((string) $v['status']); ?>
                            <tr>
                                <td>
                                    <div style="display:flex;align-items:center;gap:0.75rem;">
                                        <img
                                            src="<?= vr_e(vr_vehicle_image_url((string) $v['image'])) ?>"
                                            alt="<?= vr_e($v['vehicle_name']) ?>"
                                            class="admin-thumb"
                                            onerror="this.onerror=null;this.src='<?= vr_e(vr_vehicle_image_url('assets/images/vehicles/default-vehicle.jpg')) ?>';"
                                        >
                                        <div>
                                            <strong><?= vr_e($v['vehicle_name']) ?></strong>
                                            <div style="font-size:0.8rem;color:var(--color-text-muted);">
                                                <?= vr_e($v['brand'] . ' ' . $v['model'] . ' · ' . $v['registration_number']) ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?= vr_e($v['category_name']) ?>
                                    <?php if ((int) $v['category_active'] === 0): ?>
                                        <span class="status-badge badge-danger">Cat Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= vr_e($v['city'] . ' — ' . $v['location_name']) ?>
                                    <?php if ((int) $v['location_active'] === 0): ?>
                                        <span class="status-badge badge-danger">Loc Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= vr_e(vr_format_inr($v['price_per_day'])) ?></strong></td>
                                <td><span class="status-badge <?= vr_e($stMeta['class']) ?>"><?= vr_e($stMeta['label']) ?></span></td>
                                <td>
                                    <div class="admin-actions-cell">
                                        <a href="<?= vr_e(vr_url('admin/edit-vehicle.php?id=' . (int) $v['vehicle_id'])) ?>" class="btn btn-outline btn-sm">Edit</a>
                                        <form action="<?= vr_e(vr_url('admin/delete-vehicle.php')) ?>" method="POST" class="inline-logout-form" onsubmit="return confirm('Delete or deactivate this vehicle? Vehicles with booking history will be marked Inactive.');">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="vehicle_id" value="<?= (int) $v['vehicle_id'] ?>">
                                            <button type="submit" class="btn btn-danger-outline btn-sm">
                                                <?= $v['status'] === 'inactive' ? 'Delete' : 'Remove / Deactivate' ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination-bar" aria-label="Admin vehicles pagination">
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
                <h3>No vehicles found</h3>
                <p>No vehicles matched your search or filters.</p>
                <a href="<?= vr_e(vr_url('admin/vehicles.php')) ?>" class="btn btn-outline">Reset Filters</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
