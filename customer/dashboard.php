<?php
/**
 * VeloRent Customer Dashboard (Protected — Customer Role Only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/booking-repository.php';

requireCustomer();

$banner = consumeFlashNotice();
$profile = null;
$recentBookings = [];
$profileError = '';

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
        ':role' => 'customer',
    ]);
    $profile = $stmt->fetch();

    if (!$profile || $profile['status'] !== 'active') {
        logoutUser();
        vr_redirect('login.php');
    }

    $allCustomerBookings = vr_db_get_customer_bookings($pdo, (int) $_SESSION['user_id'], 'all');
    $recentBookings = array_slice($allCustomerBookings, 0, 3);
} catch (Throwable $e) {
    vr_log_error('customer_dashboard', $e);
    $profileError = 'Unable to load your account details right now. Please refresh or try again shortly.';
}

$pageTitle       = 'My Account — VeloRent';
$pageDescription = 'Customer account profile and reservation overview on VeloRent.';
$activeNav       = 'customer-dashboard';

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('index.php')) ?>">Home</a>
            <span aria-hidden="true">/</span>
            <span>My Account</span>
        </nav>
        <div class="dashboard-banner-row">
            <div>
                <h1>Welcome back, <?= vr_e($profile['name'] ?? $_SESSION['user_name'] ?? 'Customer') ?></h1>
                <p>Manage your VeloRent profile and review your upcoming mobility reservations.</p>
            </div>
            <div class="dashboard-banner-actions">
                <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-amber">
                    <span>Explore Vehicles</span>
                    <?= vr_icon('arrow-right', 16) ?>
                </a>
                <form action="<?= vr_e(vr_url('logout.php')) ?>" method="POST" class="inline-logout-form">
                    <?= csrfField() ?>
                    <button type="submit" class="btn btn-outline">Logout</button>
                </form>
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

        <?php if ($profileError !== ''): ?>
            <div class="form-status-banner form-status-banner--error" role="alert">
                <?= vr_e($profileError) ?>
            </div>
        <?php endif; ?>

        <div class="dashboard-grid">
            <article class="details-card">
                <div class="dashboard-card-header">
                    <h2>Account &amp; Profile Details</h2>
                    <span class="status-badge badge-available">Active Customer</span>
                </div>

                <?php if ($profile): ?>
                    <div class="specs-table-grid">
                        <div class="spec-item">
                            <span class="spec-label">Full Name</span>
                            <span class="spec-value"><?= vr_e($profile['name']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Email Address</span>
                            <span class="spec-value"><?= vr_e($profile['email']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Phone Number</span>
                            <span class="spec-value"><?= vr_e($profile['phone']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Account Role</span>
                            <span class="spec-value"><?= vr_e(ucfirst((string) $profile['role'])) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Member Since</span>
                            <span class="spec-value"><?= vr_e(date('d M Y', strtotime((string) $profile['created_at']))) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Customer ID</span>
                            <span class="spec-value">#<?= (int) $profile['user_id'] ?></span>
                        </div>
                    </div>
                <?php endif; ?>
            </article>

            <article class="details-card">
                <div class="dashboard-card-header">
                    <h2>My Bookings</h2>
                    <a href="<?= vr_e(vr_url('customer/my-bookings.php')) ?>" class="btn btn-outline btn-sm">View All</a>
                </div>

                <?php if (!empty($recentBookings)): ?>
                    <?php $todayKolkata = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d'); ?>
                    <div class="dashboard-bookings-mini">
                        <?php foreach ($recentBookings as $bk): ?>
                            <?php
                            $eff = vr_effective_booking_status($bk, $todayKolkata);
                            $bMeta = vr_booking_status_meta($eff);
                            ?>
                            <div class="dashboard-booking-item">
                                <div>
                                    <strong><?= vr_e($bk['vehicle_name']) ?></strong>
                                    <div style="font-size:0.84rem;color:var(--color-text-muted);">
                                        <?= vr_e($bk['booking_reference']) ?> &middot; <?= vr_e($bk['pickup_date']) ?> to <?= vr_e($bk['return_date']) ?>
                                    </div>
                                </div>
                                <div style="display:flex;align-items:center;gap:0.5rem;">
                                    <span class="status-badge <?= vr_e($bMeta['class']) ?>"><?= vr_e($bMeta['label']) ?></span>
                                    <a href="<?= vr_e(vr_url('customer/invoice.php?ref=' . urlencode((string) $bk['booking_reference']))) ?>" class="btn btn-ghost btn-sm">Invoice</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state" style="padding:2rem 1.25rem;border-style:dashed;">
                        <div class="empty-state-icon">
                            <?= vr_icon('calendar', 24) ?>
                        </div>
                        <h3>No bookings yet</h3>
                        <p>
                            You have no vehicle reservations on your account yet. Browse the fleet to check dates and book.
                        </p>
                        <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-primary btn-sm">
                            <span>Explore Fleet Catalog</span>
                            <?= vr_icon('arrow-right', 15) ?>
                        </a>
                    </div>
                <?php endif; ?>
            </article>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
