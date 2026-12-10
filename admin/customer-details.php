<?php
/**
 * VeloRent Admin Customer Details, History & Account Activation/Deactivation
 * Strictly restricted to role='customer' accounts; never modifies admin accounts.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$rawId      = $_GET['id'] ?? $_POST['user_id'] ?? '';
$customerId = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;

$data    = null;
$banner  = consumeFlashNotice();
$dbError = '';

try {
    $pdo = getDBConnection();
} catch (Throwable $e) {
    vr_log_error('admin_customer_details_db', $e);
    $pdo     = null;
    $dbError = 'Unable to connect to database.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $_SESSION['flash_notice'] = ['type' => 'error', 'message' => 'Invalid or expired security token.'];
    } else {
        $newStatus = strtolower(trim((string) ($_POST['status'] ?? '')));
        if (!in_array($newStatus, ['active', 'inactive'], true)) {
            $_SESSION['flash_notice'] = ['type' => 'error', 'message' => 'Invalid account status requested.'];
        } else {
            try {
                // Strictly restrict update to role = 'customer'
                $upd = $pdo->prepare("UPDATE users SET status = :st WHERE user_id = :uid AND role = 'customer'");
                $upd->execute([':st' => $newStatus, ':uid' => $customerId]);
                if ($upd->rowCount() > 0) {
                    $_SESSION['flash_notice'] = [
                        'type'    => 'success',
                        'message' => 'Customer account status updated to ' . ucfirst($newStatus) . '.',
                    ];
                } else {
                    $_SESSION['flash_notice'] = [
                        'type'    => 'info',
                        'message' => 'No change applied (customer not found or status already ' . ucfirst($newStatus) . ').',
                    ];
                }
            } catch (Throwable $e) {
                vr_log_error('admin_customer_status', $e);
                $_SESSION['flash_notice'] = ['type' => 'error', 'message' => 'Unable to update customer status.'];
            }
        }
    }
    vr_redirect('admin/customer-details.php?id=' . $customerId);
}

if ($pdo !== null && $dbError === '') {
    try {
        $data = vr_admin_get_customer_details($pdo, $customerId);
    } catch (Throwable $e) {
        vr_log_error('admin_customer_details_fetch', $e);
        $dbError = 'Unable to load customer details.';
    }
}

$pageTitle     = ($data ? $data['customer']['name'] : 'Customer Not Found') . ' — VeloRent Admin';
$activeNav     = 'admin-customers';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('admin/dashboard.php')) ?>">Dashboard</a>
            <span aria-hidden="true">/</span>
            <a href="<?= vr_e(vr_url('admin/customers.php')) ?>">Customers</a>
            <span aria-hidden="true">/</span>
            <span><?= $data ? vr_e($data['customer']['name']) : 'Details' ?></span>
        </nav>
        <h1><?= $data ? vr_e($data['customer']['name']) : 'Customer Not Found' ?></h1>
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
        <?php elseif (!$data): ?>
            <div class="empty-state">
                <h2>Customer not found</h2>
                <p>No customer account matches that ID (admin accounts cannot be modified here).</p>
                <a href="<?= vr_e(vr_url('admin/customers.php')) ?>" class="btn btn-primary">Back to Customers</a>
            </div>
        <?php else: ?>
            <?php
            $cust     = $data['customer'];
            $bookings = $data['bookings'];
            $payments = $data['payments'];
            $isActive = $cust['status'] === 'active';
            ?>
            <div class="details-card">
                <div class="dashboard-card-header">
                    <div>
                        <h2>Customer Profile</h2>
                        <span class="status-badge <?= $isActive ? 'badge-available' : 'badge-danger' ?>">
                            Account <?= vr_e(ucfirst((string) $cust['status'])) ?>
                        </span>
                    </div>
                    <form action="<?= vr_e(vr_url('admin/customer-details.php?id=' . $customerId)) ?>" method="POST" onsubmit="return confirm('<?= $isActive ? 'Deactivate this customer? Active sessions will be logged out immediately.' : 'Reactivate this customer account?' ?>');">
                        <?= csrfField() ?>
                        <input type="hidden" name="user_id" value="<?= $customerId ?>">
                        <input type="hidden" name="status" value="<?= $isActive ? 'inactive' : 'active' ?>">
                        <button type="submit" class="btn <?= $isActive ? 'btn-danger-outline' : 'btn-primary' ?> btn-sm">
                            <?= $isActive ? 'Deactivate Account' : 'Activate Account' ?>
                        </button>
                    </form>
                </div>

                <div class="specs-table-grid">
                    <div class="spec-item">
                        <span class="spec-label">Customer ID</span>
                        <span class="spec-value">#<?= (int) $cust['user_id'] ?></span>
                    </div>
                    <div class="spec-item">
                        <span class="spec-label">Full Name</span>
                        <span class="spec-value"><?= vr_e($cust['name']) ?></span>
                    </div>
                    <div class="spec-item">
                        <span class="spec-label">Email Address</span>
                        <span class="spec-value"><?= vr_e($cust['email']) ?></span>
                    </div>
                    <div class="spec-item">
                        <span class="spec-label">Phone Number</span>
                        <span class="spec-value"><?= vr_e($cust['phone']) ?></span>
                    </div>
                    <div class="spec-item">
                        <span class="spec-label">Joined Date</span>
                        <span class="spec-value"><?= vr_e(date('d M Y, h:i A', strtotime((string) $cust['created_at']))) ?></span>
                    </div>
                </div>
            </div>

            <div class="admin-lists-grid">
                <article class="details-card" style="margin-bottom:0;">
                    <h2>Booking History (<?= count($bookings) ?>)</h2>
                    <?php if (!empty($bookings)): ?>
                        <div class="admin-table-wrap" style="border:none;box-shadow:none;">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Reference</th>
                                        <th>Vehicle</th>
                                        <th>Dates</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($bookings as $bk): ?>
                                        <?php $bMeta = vr_booking_status_meta((string) $bk['booking_status']); ?>
                                        <tr>
                                            <td>
                                                <a href="<?= vr_e(vr_url('admin/booking-details.php?id=' . (int) $bk['booking_id'])) ?>" style="color:var(--color-primary);font-weight:700;">
                                                    <?= vr_e($bk['booking_reference']) ?>
                                                </a>
                                            </td>
                                            <td><?= vr_e($bk['vehicle_name']) ?></td>
                                            <td><?= vr_e($bk['pickup_date'] . ' to ' . $bk['return_date']) ?></td>
                                            <td><?= vr_e(vr_format_inr($bk['total_amount'])) ?></td>
                                            <td><span class="status-badge <?= vr_e($bMeta['class']) ?>"><?= vr_e($bMeta['label']) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p style="color:var(--color-text-muted);margin-bottom:0;">No bookings placed by this customer.</p>
                    <?php endif; ?>
                </article>

                <article class="details-card" style="margin-bottom:0;">
                    <h2>Payment History (<?= count($payments) ?>)</h2>
                    <?php if (!empty($payments)): ?>
                        <div class="admin-table-wrap" style="border:none;box-shadow:none;">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Transaction Ref</th>
                                        <th>Method</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($payments as $p): ?>
                                        <?php $pMeta = vr_payment_status_meta((string) $p['payment_status']); ?>
                                        <tr>
                                            <td>
                                                <a href="<?= vr_e(vr_url('admin/payment-details.php?id=' . (int) $p['payment_id'])) ?>" style="color:var(--color-primary);font-weight:700;">
                                                    <?= vr_e($p['transaction_reference']) ?>
                                                </a>
                                            </td>
                                            <td><?= vr_e(vr_payment_method_label((string) $p['payment_method'])) ?></td>
                                            <td><?= vr_e(vr_format_inr($p['amount'])) ?></td>
                                            <td><span class="status-badge <?= vr_e($pMeta['class']) ?>"><?= vr_e($pMeta['label']) ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p style="color:var(--color-text-muted);margin-bottom:0;">No payments recorded for this customer.</p>
                    <?php endif; ?>
                </article>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
