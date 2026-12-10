<?php
/**
 * VeloRent Admin Schedule / Add Maintenance
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$vehicles  = [];
$errors    = [];
$conflicts = [];
$formError = '';
$todayKolkata = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');

$values = [
    'vehicle_id'       => '',
    'service_type'     => 'Routine Service',
    'description'      => '',
    'maintenance_date' => $todayKolkata,
    'completion_date'  => '',
    'cost'             => '0',
    'status'           => 'scheduled',
];

try {
    $pdo      = getDBConnection();
    $vehicles = $pdo->query("SELECT vehicle_id, vehicle_name, registration_number, status FROM vehicles WHERE status <> 'inactive' ORDER BY vehicle_name ASC")->fetchAll();
} catch (Throwable $e) {
    vr_log_error('admin_add_maintenance_init', $e);
    $formError = 'Unable to load vehicles right now.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo) && $formError === '') {
    foreach (array_keys($values) as $k) {
        $values[$k] = trim((string) ($_POST[$k] ?? ''));
    }

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $formError = 'Invalid or expired security token.';
    } else {
        try {
            $res = vr_admin_save_maintenance($pdo, $_POST, null);
            if ($res['success']) {
                $_SESSION['flash_notice'] = [
                    'type'    => 'success',
                    'message' => 'Maintenance record scheduled successfully.',
                ];
                vr_redirect('admin/maintenance.php');
            }
            $errors    = $res['errors'];
            $conflicts = $res['conflicts'];
        } catch (Throwable $e) {
            vr_log_error('admin_add_maintenance_save', $e);
            $formError = 'Unable to save maintenance record right now.';
        }
    }
}

$pageTitle     = 'Schedule Maintenance — VeloRent Admin';
$activeNav     = 'admin-maintenance';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('admin/dashboard.php')) ?>">Dashboard</a>
            <span aria-hidden="true">/</span>
            <a href="<?= vr_e(vr_url('admin/maintenance.php')) ?>">Maintenance</a>
            <span aria-hidden="true">/</span>
            <span>Schedule</span>
        </nav>
        <h1>Schedule Vehicle Maintenance</h1>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <?php if ($formError !== ''): ?>
            <div class="form-status-banner form-status-banner--error" role="alert"><?= vr_e($formError) ?></div>
        <?php endif; ?>

        <?php if (!empty($conflicts)): ?>
            <div class="form-status-banner form-status-banner--error" role="alert">
                <strong>Booking Overlap Detected:</strong> Maintenance cannot be scheduled over existing confirmed or active bookings:
                <ul style="margin-top:8px;">
                    <?php foreach ($conflicts as $c): ?>
                        <li><?= vr_e($c['booking_reference'] . ': ' . $c['pickup_date'] . ' to ' . $c['return_date'] . ' (' . ucfirst((string) $c['booking_status']) . ')') ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <div class="details-card">
            <form action="<?= vr_e(vr_url('admin/add-maintenance.php')) ?>" method="POST" novalidate>
                <?= csrfField() ?>
                <div class="admin-form-grid">
                    <div class="form-field">
                        <label for="mVeh" class="form-label">Vehicle</label>
                        <select id="mVeh" name="vehicle_id" class="form-control <?= isset($errors['vehicle_id']) ? 'is-invalid' : '' ?>" required>
                            <option value="">Select Vehicle</option>
                            <?php foreach ($vehicles as $v): ?>
                                <option value="<?= (int) $v['vehicle_id'] ?>" <?= (string) $v['vehicle_id'] === (string) $values['vehicle_id'] ? 'selected' : '' ?>>
                                    <?= vr_e($v['vehicle_name'] . ' (' . $v['registration_number'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-error"><?= vr_e($errors['vehicle_id'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="mType" class="form-label">Service Type</label>
                        <input type="text" id="mType" name="service_type" class="form-control <?= isset($errors['service_type']) ? 'is-invalid' : '' ?>" value="<?= vr_e($values['service_type']) ?>" required>
                        <span class="field-error"><?= vr_e($errors['service_type'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="mStart" class="form-label">Maintenance Date</label>
                        <input type="date" id="mStart" name="maintenance_date" class="form-control <?= isset($errors['maintenance_date']) ? 'is-invalid' : '' ?>" value="<?= vr_e($values['maintenance_date']) ?>" required>
                        <span class="field-error"><?= vr_e($errors['maintenance_date'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="mEnd" class="form-label">Completion Date (Optional unless bounded)</label>
                        <input type="date" id="mEnd" name="completion_date" class="form-control <?= isset($errors['completion_date']) ? 'is-invalid' : '' ?>" value="<?= vr_e($values['completion_date']) ?>">
                        <span class="field-error"><?= vr_e($errors['completion_date'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="mCost" class="form-label">Cost (₹)</label>
                        <input type="number" id="mCost" name="cost" min="0" step="0.01" class="form-control <?= isset($errors['cost']) ? 'is-invalid' : '' ?>" value="<?= vr_e($values['cost']) ?>" required>
                        <span class="field-error"><?= vr_e($errors['cost'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="mStat" class="form-label">Status</label>
                        <select id="mStat" name="status" class="form-control">
                            <?php foreach (VR_ALLOWED_MAINTENANCE_STATUSES as $st): ?>
                                <option value="<?= vr_e($st) ?>" <?= $values['status'] === $st ? 'selected' : '' ?>>
                                    <?= vr_e(ucwords(str_replace('_', ' ', $st))) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-error"><?= vr_e($errors['status'] ?? '') ?></span>
                    </div>

                    <div class="form-field admin-form-full">
                        <label for="mDesc" class="form-label">Description</label>
                        <textarea id="mDesc" name="description" class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>" required><?= vr_e($values['description']) ?></textarea>
                        <span class="field-error"><?= vr_e($errors['description'] ?? '') ?></span>
                    </div>
                </div>

                <div style="display:flex;gap:0.75rem;margin-top:1.5rem;">
                    <button type="submit" class="btn btn-amber btn-lg">Save Maintenance Record</button>
                    <a href="<?= vr_e(vr_url('admin/maintenance.php')) ?>" class="btn btn-outline btn-lg">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
