<?php
/**
 * VeloRent Admin Vehicle Categories Management
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/admin-repository.php';

requireAdmin();

$banner     = consumeFlashNotice();
$categories = [];
$editCat    = null;
$errors     = [];
$dbError    = '';

try {
    $pdo = getDBConnection();
} catch (Throwable $e) {
    vr_log_error('admin_categories_db', $e);
    $pdo     = null;
    $dbError = 'Unable to connect to database.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $_SESSION['flash_notice'] = ['type' => 'error', 'message' => 'Invalid or expired security token.'];
        vr_redirect('admin/categories.php');
    }

    $action = trim((string) ($_POST['action'] ?? ''));

    try {
        if ($action === 'save') {
            $cid  = (int) ($_POST['category_id'] ?? 0);
            $name = trim((string) ($_POST['category_name'] ?? ''));
            $slug = strtolower(trim((string) ($_POST['slug'] ?? '')));
            if ($slug === '' && $name !== '') {
                $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
            }
            $desc     = trim((string) ($_POST['description'] ?? ''));
            $isActive = !empty($_POST['is_active']) ? 1 : 0;

            if ($name === '' || mb_strlen($name) > 60) {
                $errors['category_name'] = 'Category name is required (max 60 chars).';
            }
            if ($slug === '' || !preg_match('/^[a-z0-9-]+$/', $slug) || mb_strlen($slug) > 80) {
                $errors['slug'] = 'Slug may only contain lowercase letters, numbers, and hyphens.';
            }

            if (empty($errors)) {
                $dupSql = 'SELECT category_id FROM categories WHERE (category_name = :n OR slug = :s)' . ($cid > 0 ? ' AND category_id <> :cid' : '') . ' LIMIT 1';
                $dup = $pdo->prepare($dupSql);
                $params = [':n' => $name, ':s' => $slug];
                if ($cid > 0) $params[':cid'] = $cid;
                $dup->execute($params);

                if ($dup->fetchColumn() !== false) {
                    $errors['category_name'] = 'Category name or slug already exists.';
                } elseif ($cid > 0) {
                    $upd = $pdo->prepare('UPDATE categories SET category_name = :n, slug = :s, description = :d, is_active = :act WHERE category_id = :cid');
                    $upd->execute([':n' => $name, ':s' => $slug, ':d' => $desc, ':act' => $isActive, ':cid' => $cid]);
                    $_SESSION['flash_notice'] = ['type' => 'success', 'message' => 'Category "' . $name . '" updated.'];
                    vr_redirect('admin/categories.php');
                } else {
                    $ins = $pdo->prepare('INSERT INTO categories (category_name, slug, description, is_active) VALUES (:n, :s, :d, :act)');
                    $ins->execute([':n' => $name, ':s' => $slug, ':d' => $desc, ':act' => $isActive]);
                    $_SESSION['flash_notice'] = ['type' => 'success', 'message' => 'Category "' . $name . '" created.'];
                    vr_redirect('admin/categories.php');
                }
            }
        } elseif ($action === 'toggle') {
            $cid   = (int) ($_POST['category_id'] ?? 0);
            $newSt = !empty($_POST['new_state']) ? 1 : 0;
            $upd   = $pdo->prepare('UPDATE categories SET is_active = :st WHERE category_id = :cid');
            $upd->execute([':st' => $newSt, ':cid' => $cid]);
            $_SESSION['flash_notice'] = [
                'type'    => 'success',
                'message' => $newSt === 1 ? 'Category activated.' : 'Category deactivated (vehicles in it are hidden from customer listings and bookings).',
            ];
            vr_redirect('admin/categories.php');
        } elseif ($action === 'delete') {
            $cid = (int) ($_POST['category_id'] ?? 0);
            $used = $pdo->prepare('SELECT 1 FROM vehicles WHERE category_id = :cid LIMIT 1');
            $used->execute([':cid' => $cid]);
            if ($used->fetchColumn() !== false) {
                $_SESSION['flash_notice'] = ['type' => 'error', 'message' => 'Cannot delete a category that still has vehicles assigned to it.'];
            } else {
                $del = $pdo->prepare('DELETE FROM categories WHERE category_id = :cid');
                $del->execute([':cid' => $cid]);
                $_SESSION['flash_notice'] = ['type' => 'success', 'message' => 'Unused category deleted.'];
            }
            vr_redirect('admin/categories.php');
        }
    } catch (Throwable $e) {
        vr_log_error('admin_categories_post', $e);
        $_SESSION['flash_notice'] = ['type' => 'error', 'message' => 'Unable to process category change right now.'];
        vr_redirect('admin/categories.php');
    }
}

if ($pdo !== null && $dbError === '') {
    try {
        $categories = vr_admin_list_categories($pdo);
        $editId     = isset($_GET['edit']) && ctype_digit((string) $_GET['edit']) ? (int) $_GET['edit'] : 0;
        if ($editId > 0) {
            foreach ($categories as $c) {
                if ((int) $c['category_id'] === $editId) {
                    $editCat = $c;
                    break;
                }
            }
        }
    } catch (Throwable $e) {
        vr_log_error('admin_categories_list', $e);
        $dbError = 'Unable to load categories.';
    }
}

$pageTitle     = 'Categories — VeloRent Admin';
$activeNav     = 'admin-categories';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <span class="section-eyebrow">Taxonomy</span>
        <h1>Vehicle Categories</h1>
        <p>Add, edit, activate, or deactivate categories. Categories with assigned vehicles cannot be deleted.</p>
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
                    <h2><?= $editCat ? 'Edit Category' : 'Add Category' ?></h2>
                    <form action="<?= vr_e(vr_url('admin/categories.php')) ?>" method="POST" novalidate>
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="category_id" value="<?= $editCat ? (int) $editCat['category_id'] : 0 ?>">

                        <div class="auth-form">
                            <div class="form-field">
                                <label for="catName" class="form-label">Category Name</label>
                                <input type="text" id="catName" name="category_name" class="form-control <?= isset($errors['category_name']) ? 'is-invalid' : '' ?>" value="<?= vr_e($_POST['category_name'] ?? $editCat['category_name'] ?? '') ?>" required>
                                <span class="field-error"><?= vr_e($errors['category_name'] ?? '') ?></span>
                            </div>

                            <div class="form-field">
                                <label for="catSlug" class="form-label">Slug (URL identifier)</label>
                                <input type="text" id="catSlug" name="slug" class="form-control <?= isset($errors['slug']) ? 'is-invalid' : '' ?>" placeholder="auto-generated if blank" value="<?= vr_e($_POST['slug'] ?? $editCat['slug'] ?? '') ?>">
                                <span class="field-error"><?= vr_e($errors['slug'] ?? '') ?></span>
                            </div>

                            <div class="form-field">
                                <label for="catDesc" class="form-label">Description</label>
                                <textarea id="catDesc" name="description" class="form-control"><?= vr_e($_POST['description'] ?? $editCat['description'] ?? '') ?></textarea>
                            </div>

                            <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer;">
                                <input type="checkbox" name="is_active" value="1" <?= (isset($_POST['category_name']) ? !empty($_POST['is_active']) : ($editCat ? (int) $editCat['is_active'] === 1 : true)) ? 'checked' : '' ?>>
                                <span>Category Active (visible to customers)</span>
                            </label>

                            <div style="display:flex;gap:0.5rem;">
                                <button type="submit" class="btn btn-amber"><?= $editCat ? 'Update Category' : 'Add Category' ?></button>
                                <?php if ($editCat): ?>
                                    <a href="<?= vr_e(vr_url('admin/categories.php')) ?>" class="btn btn-outline">Cancel</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </div>

                <div>
                    <?php if (!empty($categories)): ?>
                        <div class="admin-table-wrap">
                            <table class="admin-table">
                                <thead>
                                    <tr>
                                        <th>Category</th>
                                        <th>Vehicles</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($categories as $c): ?>
                                        <?php $isAct = (int) $c['is_active'] === 1; ?>
                                        <tr>
                                            <td>
                                                <strong><?= vr_e($c['category_name']) ?></strong>
                                                <div style="font-size:0.78rem;color:var(--color-text-muted);">Slug: <?= vr_e($c['slug']) ?></div>
                                            </td>
                                            <td><?= (int) $c['total_vehicles'] ?></td>
                                            <td>
                                                <span class="status-badge <?= $isAct ? 'badge-available' : 'badge-danger' ?>">
                                                    <?= $isAct ? 'Active' : 'Inactive' ?>
                                                </span>
                                            </td>
                                            <td>
                                                <div class="admin-actions-cell">
                                                    <a href="<?= vr_e(vr_url('admin/categories.php?edit=' . (int) $c['category_id'])) ?>" class="btn btn-outline btn-sm">Edit</a>
                                                    <form action="<?= vr_e(vr_url('admin/categories.php')) ?>" method="POST" class="inline-logout-form">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="action" value="toggle">
                                                        <input type="hidden" name="category_id" value="<?= (int) $c['category_id'] ?>">
                                                        <input type="hidden" name="new_state" value="<?= $isAct ? 0 : 1 ?>">
                                                        <button type="submit" class="btn btn-ghost btn-sm"><?= $isAct ? 'Deactivate' : 'Activate' ?></button>
                                                    </form>
                                                    <?php if ((int) $c['total_vehicles'] === 0): ?>
                                                        <form action="<?= vr_e(vr_url('admin/categories.php')) ?>" method="POST" class="inline-logout-form" onsubmit="return confirm('Delete this unused category?');">
                                                            <?= csrfField() ?>
                                                            <input type="hidden" name="action" value="delete">
                                                            <input type="hidden" name="category_id" value="<?= (int) $c['category_id'] ?>">
                                                            <button type="submit" class="btn btn-danger-outline btn-sm">Delete</button>
                                                        </form>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="empty-state"><h3>No categories found</h3></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
