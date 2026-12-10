<?php
/**
 * VeloRent Admin Customer Directory
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$q        = trim((string) ($_GET['q'] ?? ''));
$page     = max(1, (int) ($_GET['page'] ?? 1));
$banner   = consumeFlashNotice();
$listData = ['items' => [], 'total' => 0, 'page' => 1, 'total_pages' => 1];
$dbError  = '';

try {
    $pdo      = getDBConnection();
    $listData = vr_admin_list_customers($pdo, $q, $page, 15);
} catch (Throwable $e) {
    vr_log_error('admin_customers', $e);
    $dbError = 'Unable to load customer directory right now.';
}

$customers   = $listData['items'];
$total       = (int) $listData['total'];
$currentPage = (int) $listData['page'];
$totalPages  = (int) $listData['total_pages'];

$buildPageUrl = static function (int $p) use ($q): string {
    $params = ['page' => $p];
    if ($q !== '') $params['q'] = $q;
    return vr_url('admin/customers.php?' . http_build_query($params));
};

$pageTitle     = 'Customers — VeloRent Admin';
$activeNav     = 'admin-customers';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <span class="section-eyebrow">Directory</span>
        <h1>Customers</h1>
        <p>Search registered customers, review booking/payment histories, and manage account status.</p>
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
            <form action="<?= vr_e(vr_url('admin/customers.php')) ?>" method="GET">
                <div class="filter-grid" style="grid-template-columns:1fr auto;">
                    <div class="form-field">
                        <label for="custQ" class="form-label">Search by Name, Email, or Phone</label>
                        <input type="search" id="custQ" name="q" class="form-control" placeholder="e.g. Aarav, example.com, 9845..." value="<?= vr_e($q) ?>">
                    </div>
                    <div class="form-field" style="display:flex;flex-direction:row;gap:0.5rem;">
                        <button type="submit" class="btn btn-primary" style="height:44px;">Search</button>
                        <a href="<?= vr_e(vr_url('admin/customers.php')) ?>" class="btn btn-ghost" style="height:44px;">Reset</a>
                    </div>
                </div>
            </form>
        </div>

        <?php if (!empty($customers)): ?>
            <p style="color:var(--color-text-secondary);margin-bottom:var(--space-4);">
                Showing <?= count($customers) ?> of <?= $total ?> customers (Page <?= $currentPage ?> of <?= $totalPages ?>)
            </p>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                            <th>Bookings</th>
                            <th>Joined</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($customers as $c): ?>
                            <tr>
                                <td><strong><?= vr_e($c['name']) ?></strong></td>
                                <td><?= vr_e($c['email']) ?></td>
                                <td><?= vr_e($c['phone']) ?></td>
                                <td><?= (int) $c['booking_count'] ?></td>
                                <td><?= vr_e(date('d M Y', strtotime((string) $c['created_at']))) ?></td>
                                <td>
                                    <span class="status-badge <?= $c['status'] === 'active' ? 'badge-available' : 'badge-danger' ?>">
                                        <?= vr_e(ucfirst((string) $c['status'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="<?= vr_e(vr_url('admin/customer-details.php?id=' . (int) $c['user_id'])) ?>" class="btn btn-outline btn-sm">Details</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination-bar" aria-label="Customers pagination">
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
                <h3>No customers found</h3>
                <p>No customer accounts match your search query.</p>
                <a href="<?= vr_e(vr_url('admin/customers.php')) ?>" class="btn btn-outline">Show All Customers</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
