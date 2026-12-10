<?php
/**
 * VeloRent Admin Edit Vehicle (Blocks Inactivation if Confirmed/Active Bookings Exist)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$rawId     = $_GET['id'] ?? $_POST['vehicle_id'] ?? '';
$vehicleId = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;

$vehicle    = null;
$categories = [];
$locations  = [];
$errors     = [];
$conflicts  = [];
$formError  = '';

try {
    $pdo        = getDBConnection();
    $vehicle    = vr_admin_get_vehicle($pdo, $vehicleId);
    $categories = vr_admin_list_categories($pdo);
    $locations  = vr_admin_list_locations($pdo);
} catch (Throwable $e) {
    vr_log_error('admin_edit_vehicle_init', $e);
    $formError = 'Unable to load vehicle record right now.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo) && $vehicle !== null && $formError === '') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $formError = 'Invalid or expired security token. Please try again.';
    } else {
        $upload = vr_admin_handle_vehicle_image_upload($_FILES['image'] ?? [], (string) $vehicle['image']);
        if (!$upload['ok']) {
            $errors['image'] = (string) $upload['error'];
        } else {
            try {
                $res = vr_admin_save_vehicle($pdo, $_POST, $vehicleId, $upload['path']);
                if ($res['success']) {
                    $_SESSION['flash_notice'] = [
                        'type'    => 'success',
                        'message' => 'Vehicle updated. Past booking price snapshots remain preserved.',
                    ];
                    vr_redirect('admin/vehicles.php');
                }
                $errors    = $res['errors'];
                $conflicts = $res['conflicts'];
            } catch (Throwable $e) {
                vr_log_error('admin_edit_vehicle_save', $e);
                $formError = 'Unable to update vehicle right now.';
            }
        }
    }

    // Repopulate submitted values on validation error
    foreach (['vehicle_name', 'brand', 'model', 'model_year', 'registration_number', 'category_id', 'location_id', 'description', 'price_per_day', 'fuel_type', 'transmission', 'seating_capacity', 'status'] as $k) {
        if (isset($_POST[$k])) {
            $vehicle[$k] = trim((string) $_POST[$k]);
        }
    }
    $vehicle['is_featured'] = !empty($_POST['is_featured']) ? 1 : 0;
}

$pageTitle     = 'Edit Vehicle — VeloRent Admin';
$activeNav     = 'admin-vehicles';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('admin/dashboard.php')) ?>">Dashboard</a>
            <span aria-hidden="true">/</span>
            <a href="<?= vr_e(vr_url('admin/vehicles.php')) ?>">Vehicles</a>
            <span aria-hidden="true">/</span>
            <span>Edit Vehicle</span>
        </nav>
        <h1><?= $vehicle ? 'Edit: ' . vr_e($vehicle['vehicle_name']) : 'Vehicle Not Found' ?></h1>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <?php if ($formError !== ''): ?>
            <div class="form-status-banner form-status-banner--error" role="alert"><?= vr_e($formError) ?></div>
        <?php elseif (!$vehicle): ?>
            <div class="empty-state">
                <h2>Vehicle not found</h2>
                <a href="<?= vr_e(vr_url('admin/vehicles.php')) ?>" class="btn btn-primary">Back to Vehicles</a>
            </div>
        <?php else: ?>
            <?php if (!empty($conflicts)): ?>
                <div class="form-status-banner form-status-banner--error" role="alert">
                    <strong>Inactivation Blocked:</strong> This vehicle cannot be marked Inactive while the following confirmed/active bookings exist:
                    <ul style="margin-top:8px;">
                        <?php foreach ($conflicts as $c): ?>
                            <li>
                                <strong><?= vr_e($c['booking_reference']) ?></strong> — <?= vr_e($c['customer_name']) ?>
                                (<?= vr_e($c['pickup_date']) ?> to <?= vr_e($c['return_date']) ?>, <?= vr_e(ucfirst((string) $c['booking_status'])) ?>)
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="details-card">
                <form action="<?= vr_e(vr_url('admin/edit-vehicle.php?id=' . $vehicleId)) ?>" method="POST" enctype="multipart/form-data" novalidate>
                    <?= csrfField() ?>
                    <input type="hidden" name="vehicle_id" value="<?= $vehicleId ?>">

                    <div class="admin-form-grid">
                        <div class="form-field">
                            <label for="vName" class="form-label">Vehicle Name</label>
                            <input type="text" id="vName" name="vehicle_name" class="form-control <?= isset($errors['vehicle_name']) ? 'is-invalid' : '' ?>" value="<?= vr_e($vehicle['vehicle_name']) ?>" required>
                            <span class="field-error"><?= vr_e($errors['vehicle_name'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="vBrand" class="form-label">Brand</label>
                            <input type="text" id="vBrand" name="brand" class="form-control <?= isset($errors['brand']) ? 'is-invalid' : '' ?>" value="<?= vr_e($vehicle['brand']) ?>" required>
                            <span class="field-error"><?= vr_e($errors['brand'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="vModel" class="form-label">Model</label>
                            <input type="text" id="vModel" name="model" class="form-control <?= isset($errors['model']) ? 'is-invalid' : '' ?>" value="<?= vr_e($vehicle['model']) ?>" required>
                            <span class="field-error"><?= vr_e($errors['model'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="vYear" class="form-label">Model Year</label>
                            <input type="number" id="vYear" name="model_year" class="form-control <?= isset($errors['model_year']) ? 'is-invalid' : '' ?>" value="<?= vr_e($vehicle['model_year']) ?>" required>
                            <span class="field-error"><?= vr_e($errors['model_year'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="vReg" class="form-label">Registration Number</label>
                            <input type="text" id="vReg" name="registration_number" class="form-control <?= isset($errors['registration_number']) ? 'is-invalid' : '' ?>" value="<?= vr_e($vehicle['registration_number']) ?>" required>
                            <span class="field-error"><?= vr_e($errors['registration_number'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="vPrice" class="form-label">Price Per Day (₹, &gt; 0)</label>
                            <input type="number" id="vPrice" name="price_per_day" step="0.01" min="1" class="form-control <?= isset($errors['price_per_day']) ? 'is-invalid' : '' ?>" value="<?= vr_e($vehicle['price_per_day']) ?>" required>
                            <span class="field-error"><?= vr_e($errors['price_per_day'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="vCat" class="form-label">Category</label>
                            <select id="vCat" name="category_id" class="form-control">
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int) $cat['category_id'] ?>" <?= (int) $cat['category_id'] === (int) $vehicle['category_id'] ? 'selected' : '' ?>>
                                        <?= vr_e($cat['category_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="field-error"><?= vr_e($errors['category_id'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="vLoc" class="form-label">Pickup Location</label>
                            <select id="vLoc" name="location_id" class="form-control">
                                <?php foreach ($locations as $loc): ?>
                                    <option value="<?= (int) $loc['location_id'] ?>" <?= (int) $loc['location_id'] === (int) $vehicle['location_id'] ? 'selected' : '' ?>>
                                        <?= vr_e($loc['city'] . ' — ' . $loc['location_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="field-error"><?= vr_e($errors['location_id'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="vFuel" class="form-label">Fuel Type</label>
                            <select id="vFuel" name="fuel_type" class="form-control">
                                <?php foreach (VR_ALLOWED_FUEL_TYPES as $fuel): ?>
                                    <option value="<?= vr_e($fuel) ?>" <?= $vehicle['fuel_type'] === $fuel ? 'selected' : '' ?>><?= vr_e($fuel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="vTrans" class="form-label">Transmission</label>
                            <select id="vTrans" name="transmission" class="form-control">
                                <?php foreach (VR_ALLOWED_TRANSMISSIONS as $tr): ?>
                                    <option value="<?= vr_e($tr) ?>" <?= $vehicle['transmission'] === $tr ? 'selected' : '' ?>><?= vr_e($tr) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="vSeats" class="form-label">Seating Capacity</label>
                            <input type="number" id="vSeats" name="seating_capacity" min="1" max="20" class="form-control <?= isset($errors['seating_capacity']) ? 'is-invalid' : '' ?>" value="<?= vr_e($vehicle['seating_capacity']) ?>" required>
                            <span class="field-error"><?= vr_e($errors['seating_capacity'] ?? '') ?></span>
                        </div>

                        <div class="form-field">
                            <label for="vStatus" class="form-label">Status</label>
                            <select id="vStatus" name="status" class="form-control <?= isset($errors['status']) ? 'is-invalid' : '' ?>">
                                <?php foreach (VR_ALLOWED_VEHICLE_STATUSES as $st): ?>
                                    <option value="<?= vr_e($st) ?>" <?= $vehicle['status'] === $st ? 'selected' : '' ?>><?= vr_e(ucfirst($st)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <span class="field-error"><?= vr_e($errors['status'] ?? '') ?></span>
                        </div>

                        <div class="form-field admin-form-full">
                            <label for="vImage" class="form-label">Replace Vehicle Image (JPG, PNG, or WebP, max 2 MB)</label>
                            <div style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap;">
                                <img src="<?= vr_e(vr_vehicle_image_url((string) $vehicle['image'])) ?>" alt="Current vehicle visual" class="admin-thumb">
                                <input type="file" id="vImage" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="form-control <?= isset($errors['image']) ? 'is-invalid' : '' ?>" style="flex:1;min-width:220px;">
                            </div>
                            <span class="field-error"><?= vr_e($errors['image'] ?? '') ?></span>
                        </div>

                        <div class="form-field admin-form-full">
                            <label for="vDesc" class="form-label">Description</label>
                            <textarea id="vDesc" name="description" class="form-control"><?= vr_e($vehicle['description']) ?></textarea>
                        </div>

                        <div class="form-field admin-form-full">
                            <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="is_featured" value="1" <?= !empty($vehicle['is_featured']) ? 'checked' : '' ?>>
                                <span>Feature this vehicle on the homepage</span>
                            </label>
                        </div>
                    </div>

                    <div style="display:flex;gap:0.75rem;margin-top:1.5rem;">
                        <button type="submit" class="btn btn-amber btn-lg">Update Vehicle</button>
                        <a href="<?= vr_e(vr_url('admin/vehicles.php')) ?>" class="btn btn-outline btn-lg">Cancel</a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
