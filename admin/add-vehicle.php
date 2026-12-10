<?php
/**
 * VeloRent Admin Add Vehicle
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$errors     = [];
$formError  = '';
$categories = [];
$locations  = [];
$values     = [
    'vehicle_name'        => '',
    'brand'               => '',
    'model'               => '',
    'model_year'          => date('Y'),
    'registration_number' => '',
    'category_id'         => '',
    'location_id'         => '',
    'description'         => '',
    'price_per_day'       => '',
    'fuel_type'           => 'Petrol',
    'transmission'        => 'Automatic',
    'seating_capacity'    => '5',
    'status'              => 'available',
    'is_featured'         => 0,
];

try {
    $pdo        = getDBConnection();
    $categories = vr_admin_list_categories($pdo);
    $locations  = vr_admin_list_locations($pdo);
} catch (Throwable $e) {
    vr_log_error('admin_add_vehicle_init', $e);
    $formError = 'Unable to load categories and locations right now.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($pdo) && $formError === '') {
    foreach (array_keys($values) as $k) {
        if ($k === 'is_featured') {
            $values[$k] = !empty($_POST['is_featured']) ? 1 : 0;
        } else {
            $values[$k] = trim((string) ($_POST[$k] ?? ''));
        }
    }

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $formError = 'Invalid or expired security token. Please try again.';
    } else {
        $upload = vr_admin_handle_vehicle_image_upload($_FILES['image'] ?? [], 'assets/images/vehicles/default-vehicle.jpg');
        if (!$upload['ok']) {
            $errors['image'] = (string) $upload['error'];
        } else {
            try {
                $res = vr_admin_save_vehicle($pdo, $_POST, null, $upload['path']);
                if ($res['success']) {
                    $_SESSION['flash_notice'] = [
                        'type'    => 'success',
                        'message' => 'Vehicle "' . $values['vehicle_name'] . '" added to the fleet.',
                    ];
                    vr_redirect('admin/vehicles.php');
                }
                $errors = $res['errors'];
            } catch (Throwable $e) {
                vr_log_error('admin_add_vehicle_save', $e);
                $formError = 'Unable to save the vehicle right now.';
            }
        }
    }
}

$pageTitle     = 'Add Vehicle — VeloRent Admin';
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
            <span>Add Vehicle</span>
        </nav>
        <h1>Add Fleet Vehicle</h1>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <?php if ($formError !== ''): ?>
            <div class="form-status-banner form-status-banner--error" role="alert"><?= vr_e($formError) ?></div>
        <?php endif; ?>

        <div class="details-card">
            <form action="<?= vr_e(vr_url('admin/add-vehicle.php')) ?>" method="POST" enctype="multipart/form-data" novalidate>
                <?= csrfField() ?>
                <div class="admin-form-grid">
                    <div class="form-field">
                        <label for="vName" class="form-label">Vehicle Name</label>
                        <input type="text" id="vName" name="vehicle_name" class="form-control <?= isset($errors['vehicle_name']) ? 'is-invalid' : '' ?>" value="<?= vr_e($values['vehicle_name']) ?>" required>
                        <span class="field-error"><?= vr_e($errors['vehicle_name'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="vBrand" class="form-label">Brand</label>
                        <input type="text" id="vBrand" name="brand" class="form-control <?= isset($errors['brand']) ? 'is-invalid' : '' ?>" value="<?= vr_e($values['brand']) ?>" required>
                        <span class="field-error"><?= vr_e($errors['brand'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="vModel" class="form-label">Model</label>
                        <input type="text" id="vModel" name="model" class="form-control <?= isset($errors['model']) ? 'is-invalid' : '' ?>" value="<?= vr_e($values['model']) ?>" required>
                        <span class="field-error"><?= vr_e($errors['model'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="vYear" class="form-label">Model Year</label>
                        <input type="number" id="vYear" name="model_year" class="form-control <?= isset($errors['model_year']) ? 'is-invalid' : '' ?>" value="<?= vr_e($values['model_year']) ?>" required>
                        <span class="field-error"><?= vr_e($errors['model_year'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="vReg" class="form-label">Registration Number (Unique)</label>
                        <input type="text" id="vReg" name="registration_number" class="form-control <?= isset($errors['registration_number']) ? 'is-invalid' : '' ?>" placeholder="e.g. KA-01-VR-9901" value="<?= vr_e($values['registration_number']) ?>" required>
                        <span class="field-error"><?= vr_e($errors['registration_number'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="vPrice" class="form-label">Price Per Day (₹, &gt; 0)</label>
                        <input type="number" id="vPrice" name="price_per_day" step="0.01" min="1" class="form-control <?= isset($errors['price_per_day']) ? 'is-invalid' : '' ?>" value="<?= vr_e($values['price_per_day']) ?>" required>
                        <span class="field-error"><?= vr_e($errors['price_per_day'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="vCat" class="form-label">Category</label>
                        <select id="vCat" name="category_id" class="form-control <?= isset($errors['category_id']) ? 'is-invalid' : '' ?>" required>
                            <option value="">Select Category</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int) $cat['category_id'] ?>" <?= (string) $cat['category_id'] === (string) $values['category_id'] ? 'selected' : '' ?>>
                                    <?= vr_e($cat['category_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-error"><?= vr_e($errors['category_id'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="vLoc" class="form-label">Pickup Location</label>
                        <select id="vLoc" name="location_id" class="form-control <?= isset($errors['location_id']) ? 'is-invalid' : '' ?>" required>
                            <option value="">Select Location</option>
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= (int) $loc['location_id'] ?>" <?= (string) $loc['location_id'] === (string) $values['location_id'] ? 'selected' : '' ?>>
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
                                <option value="<?= vr_e($fuel) ?>" <?= $values['fuel_type'] === $fuel ? 'selected' : '' ?>><?= vr_e($fuel) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-error"><?= vr_e($errors['fuel_type'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="vTrans" class="form-label">Transmission</label>
                        <select id="vTrans" name="transmission" class="form-control">
                            <?php foreach (VR_ALLOWED_TRANSMISSIONS as $tr): ?>
                                <option value="<?= vr_e($tr) ?>" <?= $values['transmission'] === $tr ? 'selected' : '' ?>><?= vr_e($tr) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-error"><?= vr_e($errors['transmission'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="vSeats" class="form-label">Seating Capacity</label>
                        <input type="number" id="vSeats" name="seating_capacity" min="1" max="20" class="form-control <?= isset($errors['seating_capacity']) ? 'is-invalid' : '' ?>" value="<?= vr_e($values['seating_capacity']) ?>" required>
                        <span class="field-error"><?= vr_e($errors['seating_capacity'] ?? '') ?></span>
                    </div>

                    <div class="form-field">
                        <label for="vStatus" class="form-label">Status</label>
                        <select id="vStatus" name="status" class="form-control">
                            <?php foreach (VR_ALLOWED_VEHICLE_STATUSES as $st): ?>
                                <option value="<?= vr_e($st) ?>" <?= $values['status'] === $st ? 'selected' : '' ?>><?= vr_e(ucfirst($st)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-error"><?= vr_e($errors['status'] ?? '') ?></span>
                    </div>

                    <div class="form-field admin-form-full">
                        <label for="vImage" class="form-label">Vehicle Image (JPG, PNG, or WebP, max 2 MB)</label>
                        <input type="file" id="vImage" name="image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="form-control <?= isset($errors['image']) ? 'is-invalid' : '' ?>">
                        <span class="field-error"><?= vr_e($errors['image'] ?? '') ?></span>
                    </div>

                    <div class="form-field admin-form-full">
                        <label for="vDesc" class="form-label">Description</label>
                        <textarea id="vDesc" name="description" class="form-control"><?= vr_e($values['description']) ?></textarea>
                    </div>

                    <div class="form-field admin-form-full">
                        <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;">
                            <input type="checkbox" name="is_featured" value="1" <?= !empty($values['is_featured']) ? 'checked' : '' ?>>
                            <span>Feature this vehicle on the homepage</span>
                        </label>
                    </div>
                </div>

                <div style="display:flex;gap:0.75rem;margin-top:1.5rem;">
                    <button type="submit" class="btn btn-amber btn-lg">Save Vehicle</button>
                    <a href="<?= vr_e(vr_url('admin/vehicles.php')) ?>" class="btn btn-outline btn-lg">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
