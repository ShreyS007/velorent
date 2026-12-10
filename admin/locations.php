<?php
/**
 * VeloRent Admin Pickup Locations Management
 * Blocks deactivation while confirmed or active bookings reference the location.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$banner    = consumeFlashNotice();
$locations = [];
$editLoc   = null;
$errors    = [];
$dbError   = '';

try {
    $pdo = getDBConnection();
} catch (Throwable $e) {
    vr_log_error('admin_locations_db', $e);
    $pdo     = null;
    $dbError = 'Unable to connect to database.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $_SESSION['flash_notice'] = ['type' => 'error', 'message' => 'Invalid or expired security token.'];
        vr_redirect('admin/locations.php');
    }

    $action = trim((string) ($_POST['action'] ?? ''));

    try {
        if ($action === 'save') {
            $lid      = (int) ($_POST['location_id'] ?? 0);
            $locName  = trim((string) ($_POST['location_name'] ?? ''));
            $city     = trim((string) ($_POST['city'] ?? ''));
            $address  = trim((string) ($_POST['address'] ?? ''));
            $phone    = trim((string) ($_POST['phone'] ?? ''));
            $isActive = !empty($_POST['is_active']) ? 1 : 0;

            if ($locName === '' || mb_strlen($locName) > 120) {
                $errors['location_name'] = 'Location hub name is required (max 120 chars).';
            }
            if ($city === '' || mb_strlen($city) > 80) {
                $errors['city'] = 'City is required.';
            }
            if ($address === '' || mb_strlen($address) > 255) {
                $errors['address'] = 'Address is required.';
            }

            if ($lid > 0 && $isActive === 0 && vr_admin_location_has_blocking_bookings($pdo, $lid)) {
                $errors['is_active'] = 'Cannot deactivate this location while confirmed or active bookings reference it.';
            }

            if (empty($errors)) {
                $dupSql = 'SELECT location_id FROM locations WHERE city = :c AND address = :a' . ($lid > 0 ? ' AND location_id <> :lid' : '') . ' LIMIT 1';
                $dup = $pdo->prepare($dupSql);
                $params = [':c' => $city, ':a' => $address];
                if ($lid > 0) $params[':lid'] = $lid;
                $dup->execute($params);

                if ($dup->fetchColumn() !== false) {
                    $errors['address'] = 'A location with this city and address already exists.';
                } elseif ($lid > 0) {
                    $upd = $pdo->prepare('UPDATE locations SET location_name = :ln, city = :c, address = :a, phone = :p, is_active = :act WHERE location_id = :lid');
                    $upd->execute([':ln' => $locName, ':c' => $city, ':a' => $address, ':p' => $phone !== '' ? $phone : null, ':act' => $isActive, ':lid' => $lid]);
                    $_SESSION['flash_notice'] = ['type' => 'success', 'message' => 'Location "' . $locName . '" updated.'];
                    vr_redirect('admin/locations.php');
                } else {
                    $ins = $pdo->prepare('INSERT INTO locations (location_name, city, address, phone, is_active) VALUES (:ln, :c, :a, :p, :act)');
                    $ins->execute([':ln' => $locName, ':c' => $city, ':a' => $address, ':p' => $phone !== '' ? $phone : null, ':act' => $isActive]);
                    $_SESSION['flash_notice'] = ['type' => 'success', 'message' => 'Location "' . $locName . '" added.'];
                    vr_redirect('admin/locations.php');
                }
            }
        } elseif ($action === 'toggle') {
            $lid   = (int) ($_POST['location_id'] ?? 0);
            $newSt = !empty($_POST['new_state']) ? 1 : 0;
            if ($newSt === 0 && vr_admin_location_has_blocking_bookings($pdo, $lid)) {
                $_SESSION['flash_notice'] = ['type' => 'error', 'message' => 'Cannot deactivate this location while confirmed or active bookings exist.'];
            } else {
                $upd = $pdo->prepare('UPDATE locations SET is_active = :st WHERE location_id = :lid');
                $upd->execute([':st' => $newSt, ':lid' => $lid]);
                $_SESSION['flash_notice'] = [
                    'type'    => 'success',
                    'message' => $newSt === 1 ? 'Location activated.' : 'Location deactivated (vehicles at this hub are hidden from customer listings and bookings).',
                ];
            }
            vr_redirect('admin/locations.php');
        }
    } catch (Throwable $e) {
        vr_log_error('admin_locations_post', $e);
        $_SESSION['flash_notice'] = ['type' => 'error', 'message' => 'Unable to process location change right now.'];
        vr_redirect('admin/locations.php');
    }
}

if ($pdo !== null && $dbError === '') {
    try {
        $locations = vr_admin_list_locations($pdo);
        $editId    = isset($_GET['edit']) && ctype_digit((string) $_GET['edit']) ? (int) $_GET['edit'] : 0;
        if ($editId > 0) {
            foreach ($locations as $l) {
                if ((int) $l['location_id'] === $editId) {
                    $editLoc = $l;
                    break;
                }
            }
        }
    } catch (Throwable $e) {
        vr_log_error('admin_locations_list', $e);
        $dbError = 'Unable to load locations.';
    }
}

$pageTitle     = 'Locations — VeloRent Admin';
$activeNav     = 'admin-locations';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <span class="section-eyebrow">Mobility Network</span>
        <h1>Pickup Locations</h1>
        <p>Manage city hubs. Locations with confirmed or active bookings cannot be deactivated.</p>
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
        <?php else: ?>
            <div class="admin-split-grid">
                <div class="details-card">
                    <h2><?= $editLoc ? 'Edit Location' : 'Add Location' ?></h2>
                    <form action="<?= vr_e(vr_url('admin/locations.php')) ?>" method="POST" novalidate>
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="location_id" value="<?= $editLoc ? (int) $editLoc['location_id'] : 0 ?>">

                        <div class="auth-form">
                            <div class="form-field">
                                <label for="locName" class="form-label">Hub Name</label>
                                <input type="text" id="locName" name="location_name" class="form-control <?= isset($errors['location_name']) ? 'is-invalid' : '' ?>" value="<?= vr_e($_POST['location_name'] ?? $editLoc['location_name'] ?? '') ?>" required>
                                <span class="field-error"><?= vr_e($errors['location_name'] ?? '') ?></span>
                            </div>

                            <div class="form-field">
                                <label for="locCity" class="form-label">City</label>
                                <input type="text" id="locCity" name="city" class="form-control <?= isset($errors['city']) ? 'is-invalid' : '' ?>" value="<?= vr_e($_POST['city'] ?? $editLoc['city'] ?? '') ?>" required>
                                <span class="field-error"><?= vr_e($errors['city'] ?? '') ?></span>
                            </div>

                            <div class="form-field">
                                <label for="locAddr" class="form-label">Street Address</label>
                                <input type="text" id="locAddr" name="address" class="form-control <?= isset($errors['address']) ? 'is-invalid' : '' ?>" value="<?= vr_e($_POST['address'] ?? $editLoc['address'] ?? '') ?>" required>
                                <span class="field-error"><?= vr_e($errors['address'] ?? '') ?></span>
                            </div>

                            <div class="form-field">
                                <label for="locPhone" class="form-label">Desk Phone</label>
                                <input type="text" id="locPhone" name="phone" class="form-control" value="<?= vr_e($_POST['phone'] ?? $editLoc['phone'] ?? '') ?>">
                            </div>

                            <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="is_active" value="1" <?= (isset($_POST['location_name']) ? !empty($_POST['is_active']) : ($editLoc ? (int) $editLoc['is_active'] === 1 : true)) ? 'checked' : '' ?>>
                                <span>Location Active</span>
                            </label>
                            <?php if (isset($errors['is_active'])): ?>
                                <span class="field-error"><?= vr_e($errors['is_active']) ?></span>
                            <?php endif; ?>

                            <div style="display:flex;gap:0.5rem;">
                                <button type="submit" class="btn btn-amber"><?= $editLoc ? 'Update Location' : 'Add Location' ?></button>
                                <?php if ($editLoc): ?>
                                    <a href="<?= vr_e(vr_url('admin/locations.php')) ?>" class="btn btn-outline">Cancel</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </div>

                <div>
                    <?php if (!empty($locations)): ?>
                        <div class="admin-table-wrap">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Hub &amp; Address</th>
                                        <th>Vehicles</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($locations as $l): ?>
                                        <?php $isAct = (int) $l['is_active'] === 1; ?>
                                        <tr>
                                            <td>
                                                <strong><?= vr_e($l['city'] . ' — ' . $l['location_name']) ?></strong>
                                                <div style="font-size:0.78rem;color:var(--color-text-muted);"><?= vr_e($l['address']) ?></div>
                                            </td>
                                            <td><?= (int) $l['total_vehicles'] ?></td>
                                            <td>
                                                <span class="status-badge <?= $isAct ? 'badge-available' : 'badge-danger' ?>">
                                                    <?= $isAct ? 'Active' : 'Inactive' ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="admin-actions-cell">
                                                    <a href="<?= vr_e(vr_url('admin/locations.php?edit=' . (int) $l['location_id'])) ?>" class="btn btn-outline btn-sm">Edit</a>
                                                    <form action="<?= vr_e(vr_url('admin/locations.php')) ?>" method="POST" class="inline-logout-form">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="action" value="toggle">
                                                        <input type="hidden" name="location_id" value="<?= (int) $l['location_id'] ?>">
                                                        <input type="hidden" name="new_state" value="<?= $isAct ? 0 : 1 ?>">
                                                        <button type="submit" class="btn btn-ghost btn-sm"><?= $isAct ? 'Deactivate' : 'Activate' ?></button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state"><h3>No locations found</h3></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
