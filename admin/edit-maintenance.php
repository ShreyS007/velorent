<?php
/**
 * VeloRent Admin Edit / Complete Maintenance Record
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$rawId         = $_GET['id'] ?? $_POST['maintenance_id'] ?? '';
$maintenanceId = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;

$record    = null;
$vehicles  = [];
$errors    = [];
$conflicts = [];
$formError = '';

try {
    $pdo      = getDBConnection();
    $record   = vr_admin_get_maintenance($pdo, $maintenanceId);
    $vehicles = $pdo->query("SELECT vehicle_id, vehicle_name, registration_number FROM vehicles WHERE status <> 'inactive' ORDER BY vehicle_name ASC")->fetchAll();
} catch (Throwable $e) {
    vr_log_error('admin_edit_maintenance_init', $e);
    $formError = 'Unable to load maintenance record right now.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo) && $record !== null && $formError === '') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $formError = 'Invalid or expired security token.';
    } else {
        try {
            $res = vr_admin_save_maintenance($pdo, $_POST, $maintenanceId);
            if ($res['success']) {
                $_SESSION['flash_notice'] = [
                    'type'    => 'success',
                    'message' => 'Maintenance record updated and vehicle availability status synchronized.',
                ];
                vr_redirect('admin/maintenance.php');
            }
            $errors    = $res['errors'];
            $conflicts = $res['conflicts'];
        } catch (Throwable $e) {
            vr_log_error('admin_edit_maintenance_save', $e);
            $formError = 'Unable to update maintenance record right now.';
        }
    }

    foreach (['vehicle_id', 'service_type', 'description', 'maintenance_date', 'completion_date', 'cost', 'status'] as $k) {
        if (isset($_POST[$k])) {
            $record[$k] = trim((string) $_POST[$k]);
        }
    }
}

$pageTitle     = 'Edit Maintenance — VeloRent Admin';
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
            <span>Edit #<?= $maintenanceId ?></span>
        </nav>
        <h1><?= $record ? 'Edit Maintenance: ' . vr_e($record['vehicle_name']) : 'Record Not Found' ?></h1>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <?php if ($formError !== ''): ?>
            <div class="form-status-banner form-status-banner--error" role="alert"><?= vr_e($formError) ?></div>
        <?php elseif (!$record): ?>
            <div class="empty-state">
                <h2>Maintenance record not found</h2>
                <a href="<?= vr_e(vr_url('admin/maintenance.php')) ?>" class="btn btn-primary">Back to Maintenance</a>
            </div>
        <?php else: ?>
            <?php if (!empty($conflicts)): ?>
                <div class="form-status-banner form-status-banner--error" role="alert">
                    <strong>Booking Overlap Detected:</strong> Cannot apply active/scheduled dates overlapping confirmed or active bookings:
                    <ul style="margin-top:8px;">
                        <?php foreach ($conflicts as $c): ?>
                            <li><?= vr_e($c['booking_reference'] . ': ' . $c['pickup_date'] . ' to ' . $c['return_date']) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="details-card">
                <form action="<?= vr_e(vr_url('admin/edit-maintenance.php?id=' . $maintenanceId)) ?>" method="POST" novalidate>
                    <?= csrfField() ?>
                    <input type="hidden" name="maintenance_id" value="<?= $maintenanceId ?>">

                    <div class="admin-form-grid">
                        <div class="form-field">
                            <label for="mVeh" class="form-label">Vehicle</label>
                            <select id="mVeh" name="vehicle_id" class="form-control">
                                <?php foreach ($vehicles as $v): ?>
                                    <option value="<?= (int) $v['vehicle_id'] ?>" <?= (int) $v['vehicle_id'] === (int) $record['vehicle_id'] ? 'selected' : '' ?>>
                                        <?= vr_e($v['vehicle_name'] . ' (' . $v['registration_number'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="mType" class="form-label">Service Type</label>
                            <input type="text" id="mType" name="service_type" class="form-control <?= isset($errors['service_type']) ? 'is-invalid' : '' ?>" value="<?= vr_e($record['service_type']) ?>" required>
                            <span class="field-error"><?= vr_e($errors['service_type'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="mStart" class="form-label">Maintenance Date</label>
                            <input type="date" id="mStart" name="maintenance_date" class="form-control <?= isset($errors['maintenance_date']) ? 'is-invalid' : '' ?>" value="<?= vr_e($record['maintenance_date']) ?>" required>
                            <span class="field-error"><?= vr_e($errors['maintenance_date'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="mEnd" class="form-label">Completion Date</label>
                            <input type="date" id="mEnd" name="completion_date" class="form-control <?= isset($errors['completion_date']) ? 'is-invalid' : '' ?>" value="<?= vr_e((string) ($record['completion_date'] ?? '')) ?>">
                            <span class="field-error"><?= vr_e($errors['completion_date'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="mCost" class="form-label">Cost (₹)</label>
                            <input type="number" id="mCost" name="cost" min="0" step="0.01" class="form-control <?= isset($errors['cost']) ? 'is-invalid' : '' ?>" value="<?= vr_e($record['cost']) ?>" required>
                            <span class="field-error"><?= vr_e($errors['cost'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="mStat" class="form-label">Status</label>
                            <select id="mStat" name="status" class="form-control">
                                <?php foreach (VR_ALLOWED_MAINTENANCE_STATUSES as $st): ?>
                                    <option value="<?= vr_e($st) ?>" <?= $record['status'] === $st ? 'selected' : '' ?>>
                                        <?= vr_e(ucwords(str_replace('_', ' ', $st))) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-field admin-form-full">
                            <label for="mDesc" class="form-label">Description</label>
                            <textarea id="mDesc" name="description" class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>" required><?= vr_e($record['description']) ?></textarea>
                            <span class="field-error"><?= vr_e($errors['description'] ?? '') ?></span>
                        </div>
                    </div>

                    <div style="display:flex;gap:0.75rem;margin-top:1.5rem;">
                        <button type="submit" class="btn btn-amber btn-lg">Update Maintenance</button>
                        <a href="<?= vr_e(vr_url('admin/maintenance.php')) ?>" class="btn btn-outline btn-lg">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
