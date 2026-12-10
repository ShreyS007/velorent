<?php
/**
 * VeloRent Phase 6 Administrative Repository
 *
 * Centralizes all PDO queries, state-machine transitions, image upload validation,
 * maintenance-booking conflict checks, and transactional rules for admin pages.
 */

declare(strict_types=1);

require_once __DIR__ . '/booking-repository.php';

const VR_ALLOWED_VEHICLE_STATUSES     = ['available', 'rented', 'maintenance', 'inactive'];
const VR_ALLOWED_MAINTENANCE_STATUSES = ['scheduled', 'in_progress', 'completed', 'cancelled'];
const VR_MAX_UPLOAD_BYTES             = 2097152; // 2 MB

/**
 * Compute all Phase 6 Admin Dashboard counts, revenue figures, and live lists from MySQL.
 */
function vr_admin_get_dashboard_data(PDO $pdo): array
{
    $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');

    $customersTotal = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();

    $vehStats = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) AS available_count,
            SUM(CASE WHEN status = 'maintenance' THEN 1 ELSE 0 END) AS maintenance_count
        FROM vehicles
    ")->fetch() ?: [];

    $rentedStmt = $pdo->prepare("
        SELECT COUNT(DISTINCT v.vehicle_id)
        FROM vehicles v
        LEFT JOIN bookings b
          ON b.vehicle_id = v.vehicle_id
         AND b.booking_status IN ('active', 'confirmed')
         AND b.pickup_date <= :t1
         AND b.return_date >= :t2
        WHERE v.status = 'rented'
           OR b.booking_id IS NOT NULL
    ");
    $rentedStmt->execute([':t1' => $today, ':t2' => $today]);
    $rentedToday = (int) $rentedStmt->fetchColumn();

    $bkStats = $pdo->query("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN booking_status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed_count,
            SUM(CASE WHEN booking_status = 'active' THEN 1 ELSE 0 END) AS active_count,
            SUM(CASE WHEN booking_status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
            SUM(CASE WHEN booking_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count
        FROM bookings
    ")->fetch() ?: [];

    $revStats = $pdo->query("
        SELECT
            COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount ELSE 0 END), 0) AS total_paid_revenue,
            COALESCE(SUM(CASE WHEN p.payment_status = 'paid' AND p.is_demo = 1 THEN p.amount ELSE 0 END), 0) AS demo_paid_revenue,
            COALESCE(SUM(CASE WHEN p.payment_status = 'pending' AND b.booking_status NOT IN ('cancelled', 'rejected') THEN p.amount ELSE 0 END), 0) AS pending_receivable
        FROM payments p
        INNER JOIN bookings b ON b.booking_id = p.booking_id
    ")->fetch() ?: [];

    $recentBookings = $pdo->query("
        SELECT b.booking_id, b.booking_reference, b.pickup_date, b.return_date, b.total_amount, b.booking_status, b.created_at,
               u.name AS customer_name, v.vehicle_name, p.payment_status
        FROM bookings b
        INNER JOIN users u ON u.user_id = b.user_id
        INNER JOIN vehicles v ON v.vehicle_id = b.vehicle_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        ORDER BY b.created_at DESC, b.booking_id DESC
        LIMIT 6
    ")->fetchAll();

    $newCustomers = $pdo->query("
        SELECT user_id, name, email, phone, status, created_at
        FROM users
        WHERE role = 'customer'
        ORDER BY created_at DESC, user_id DESC
        LIMIT 6
    ")->fetchAll();

    $recentPayments = $pdo->query("
        SELECT p.payment_id, p.transaction_reference, p.amount, p.payment_method, p.payment_status, p.is_demo, p.created_at,
               b.booking_id, b.booking_reference, u.name AS customer_name
        FROM payments p
        INNER JOIN bookings b ON b.booking_id = p.booking_id
        INNER JOIN users u ON u.user_id = b.user_id
        ORDER BY p.created_at DESC, p.payment_id DESC
        LIMIT 6
    ")->fetchAll();

    $maintenanceList = $pdo->query("
        SELECT m.maintenance_id, m.vehicle_id, m.service_type, m.maintenance_date, m.completion_date, m.status AS maintenance_status,
               v.vehicle_name, v.registration_number, v.status AS vehicle_status
        FROM maintenance m
        INNER JOIN vehicles v ON v.vehicle_id = m.vehicle_id
        WHERE m.status IN ('scheduled', 'in_progress')
        ORDER BY CASE m.status WHEN 'in_progress' THEN 1 WHEN 'scheduled' THEN 2 ELSE 3 END, m.maintenance_date ASC
        LIMIT 8
    ")->fetchAll();

    return [
        'customers_total' => $customersTotal,
        'vehicles' => [
            'total'       => (int) ($vehStats['total'] ?? 0),
            'available'   => (int) ($vehStats['available_count'] ?? 0),
            'rented'      => $rentedToday,
            'maintenance' => (int) ($vehStats['maintenance_count'] ?? 0),
        ],
        'bookings' => [
            'total'     => (int) ($bkStats['total'] ?? 0),
            'confirmed' => (int) ($bkStats['confirmed_count'] ?? 0),
            'active'    => (int) ($bkStats['active_count'] ?? 0),
            'completed' => (int) ($bkStats['completed_count'] ?? 0),
            'cancelled' => (int) ($bkStats['cancelled_count'] ?? 0),
        ],
        'revenue' => [
            'total_paid'         => (float) ($revStats['total_paid_revenue'] ?? 0),
            'demo_paid'          => (float) ($revStats['demo_paid_revenue'] ?? 0),
            'pending_receivable' => (float) ($revStats['pending_receivable'] ?? 0),
        ],
        'recent_bookings'  => $recentBookings,
        'new_customers'    => $newCustomers,
        'recent_payments'  => $recentPayments,
        'maintenance_due'  => $maintenanceList,
    ];
}

/**
 * Paginated admin vehicle catalog search & filters.
 */
function vr_admin_list_vehicles(PDO $pdo, array $rawParams, int $perPage = 12): array
{
    $q        = trim((string) ($rawParams['q'] ?? ''));
    $category = trim((string) ($rawParams['category_id'] ?? 'all'));
    $location = trim((string) ($rawParams['location_id'] ?? 'all'));
    $status   = strtolower(trim((string) ($rawParams['status'] ?? 'all')));
    $page     = max(1, (int) ($rawParams['page'] ?? 1));

    $where  = ['1=1'];
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(v.vehicle_name ILIKE :q1 OR v.brand ILIKE :q2 OR v.model ILIKE :q3 OR v.registration_number ILIKE :q4)';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
        $params[':q4'] = $like;
    }
    if ($category !== 'all' && ctype_digit($category)) {
        $where[] = 'v.category_id = :cid';
        $params[':cid'] = (int) $category;
    }
    if ($location !== 'all' && ctype_digit($location)) {
        $where[] = 'v.location_id = :lid';
        $params[':lid'] = (int) $location;
    }
    if ($status !== 'all' && in_array($status, VR_ALLOWED_VEHICLE_STATUSES, true)) {
        $where[] = 'v.status = :st';
        $params[':st'] = $status;
    }

    $whereSql = implode(' AND ', $where);

    $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM vehicles v WHERE {$whereSql}");
    foreach ($params as $k => $v) {
        $cntStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $cntStmt->execute();
    $total = (int) $cntStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($total / $perPage));
    $page       = min($page, $totalPages);
    $offset     = ($page - 1) * $perPage;

    $stmt = $pdo->prepare("
        SELECT v.*, c.category_name, c.is_active AS category_active, l.location_name, l.city, l.is_active AS location_active
        FROM vehicles v
        INNER JOIN categories c ON c.category_id = v.category_id
        INNER JOIN locations l ON l.location_id = v.location_id
        WHERE {$whereSql}
        ORDER BY v.vehicle_id DESC
        LIMIT :lim OFFSET :off
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'items'       => $stmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'total_pages' => $totalPages,
        'filters'     => compact('q', 'category', 'location', 'status'),
    ];
}

/**
 * Fetch any single vehicle (including inactive) for admin edit/delete checks.
 */
function vr_admin_get_vehicle(PDO $pdo, int $vehicleId): ?array
{
    if ($vehicleId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT v.*, c.category_name, l.location_name, l.city
        FROM vehicles v
        INNER JOIN categories c ON c.category_id = v.category_id
        INNER JOIN locations l ON l.location_id = v.location_id
        WHERE v.vehicle_id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $vehicleId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Return confirmed or active bookings blocking vehicle deactivation/deletion.
 */
function vr_admin_get_vehicle_blocking_bookings(PDO $pdo, int $vehicleId): array
{
    $stmt = $pdo->prepare("
        SELECT b.booking_id, b.booking_reference, b.pickup_date, b.return_date, b.booking_status, u.name AS customer_name
        FROM bookings b
        INNER JOIN users u ON u.user_id = b.user_id
        WHERE b.vehicle_id = :vid
          AND b.booking_status IN ('confirmed', 'active')
        ORDER BY b.pickup_date ASC
    ");
    $stmt->execute([':vid' => $vehicleId]);
    return $stmt->fetchAll();
}

/**
 * Validate & store an uploaded vehicle image (JPG, PNG, or WebP, max 2 MB, randomized filename).
 *
 * @return array{ok: bool, path: string, error: ?string}
 */
function vr_admin_handle_vehicle_image_upload(array $file, string $currentPath = 'assets/images/vehicles/default-vehicle.jpg'): array
{
    $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => $currentPath, 'error' => null];
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => $currentPath, 'error' => 'Image upload failed (code ' . $errCode . ').'];
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > VR_MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'path' => $currentPath, 'error' => 'Image must be 2 MB or smaller.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['ok' => false, 'path' => $currentPath, 'error' => 'Invalid uploaded image file.'];
    }

    if (!class_exists('finfo')) {
        return ['ok' => false, 'path' => $currentPath, 'error' => 'Server fileinfo extension is required to verify uploaded images.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string) $finfo->file($tmpPath);
    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($extMap[$mime])) {
        return ['ok' => false, 'path' => $currentPath, 'error' => 'Only verified JPG, PNG, or WebP images are permitted.'];
    }

    $imgInfo = @getimagesize($tmpPath);
    if ($imgInfo === false) {
        return ['ok' => false, 'path' => $currentPath, 'error' => 'Uploaded file failed image structure verification.'];
    }

    $uploadDir = __DIR__ . '/../assets/images/vehicles/uploads';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        return ['ok' => false, 'path' => $currentPath, 'error' => 'Could not prepare upload directory.'];
    }

    $filename = 'veh_' . bin2hex(random_bytes(16)) . '.' . $extMap[$mime];
    $destPath = $uploadDir . '/' . $filename;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        return ['ok' => false, 'path' => $currentPath, 'error' => 'Failed to save uploaded image.'];
    }

    return ['ok' => true, 'path' => 'assets/images/vehicles/uploads/' . $filename, 'error' => null];
}

/**
 * Create or update a vehicle record. Price changes never modify historical booking snapshots.
 *
 * @return array{success: bool, vehicle_id: ?int, errors: array, conflicts: array}
 */
function vr_admin_save_vehicle(PDO $pdo, array $input, ?int $vehicleId, string $imagePath): array
{
    $errors = [];

    $vehicleName = trim((string) ($input['vehicle_name'] ?? ''));
    $brand       = trim((string) ($input['brand'] ?? ''));
    $model       = trim((string) ($input['model'] ?? ''));
    $modelYear   = (int) ($input['model_year'] ?? date('Y'));
    $regNumber   = strtoupper(trim((string) ($input['registration_number'] ?? '')));
    $categoryId  = (int) ($input['category_id'] ?? 0);
    $locationId  = (int) ($input['location_id'] ?? 0);
    $description = trim((string) ($input['description'] ?? ''));
    $priceRaw    = trim((string) ($input['price_per_day'] ?? ''));
    $fuelType    = trim((string) ($input['fuel_type'] ?? ''));
    $trans       = trim((string) ($input['transmission'] ?? ''));
    $seats       = (int) ($input['seating_capacity'] ?? 0);
    $status      = strtolower(trim((string) ($input['status'] ?? 'available')));
    $isFeatured  = !empty($input['is_featured']) ? 1 : 0;

    if ($vehicleName === '' || mb_strlen($vehicleName) > 120) {
        $errors['vehicle_name'] = 'Vehicle name is required (max 120 chars).';
    }
    if ($brand === '' || mb_strlen($brand) > 60) {
        $errors['brand'] = 'Brand is required.';
    }
    if ($model === '' || mb_strlen($model) > 60) {
        $errors['model'] = 'Model is required.';
    }
    if ($modelYear < 1990 || $modelYear > ((int) date('Y') + 2)) {
        $errors['model_year'] = 'Enter a valid model year.';
    }
    if ($regNumber === '' || mb_strlen($regNumber) > 30) {
        $errors['registration_number'] = 'Registration number is required.';
    }
    if ($categoryId <= 0) {
        $errors['category_id'] = 'Select a valid category.';
    }
    if ($locationId <= 0) {
        $errors['location_id'] = 'Select a valid location.';
    }
    if (!is_numeric($priceRaw) || (float) $priceRaw <= 0) {
        $errors['price_per_day'] = 'Price per day must be greater than zero.';
    }
    if (!in_array($fuelType, VR_ALLOWED_FUEL_TYPES, true)) {
        $errors['fuel_type'] = 'Select a valid fuel type.';
    }
    if (!in_array($trans, VR_ALLOWED_TRANSMISSIONS, true)) {
        $errors['transmission'] = 'Select a valid transmission.';
    }
    if ($seats < 1 || $seats > 20) {
        $errors['seating_capacity'] = 'Seating capacity must be between 1 and 20.';
    }
    if (!in_array($status, VR_ALLOWED_VEHICLE_STATUSES, true)) {
        $errors['status'] = 'Select a valid vehicle status.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'vehicle_id' => $vehicleId, 'errors' => $errors, 'conflicts' => []];
    }

    $price = round((float) $priceRaw, 2);

    // Verify category and location exist
    $catChk = $pdo->prepare('SELECT 1 FROM categories WHERE category_id = :cid LIMIT 1');
    $catChk->execute([':cid' => $categoryId]);
    if ($catChk->fetchColumn() === false) {
        $errors['category_id'] = 'Selected category does not exist.';
    }

    $locChk = $pdo->prepare('SELECT 1 FROM locations WHERE location_id = :lid LIMIT 1');
    $locChk->execute([':lid' => $locationId]);
    if ($locChk->fetchColumn() === false) {
        $errors['location_id'] = 'Selected location does not exist.';
    }

    // Check unique registration number
    $regSql = 'SELECT vehicle_id FROM vehicles WHERE registration_number = :reg' . ($vehicleId ? ' AND vehicle_id <> :vid' : '') . ' LIMIT 1';
    $regStmt = $pdo->prepare($regSql);
    $regParams = [':reg' => $regNumber];
    if ($vehicleId) {
        $regParams[':vid'] = $vehicleId;
    }
    $regStmt->execute($regParams);
    if ($regStmt->fetchColumn() !== false) {
        $errors['registration_number'] = 'Registration number is already assigned to another vehicle.';
    }

    $conflicts = [];
    if ($vehicleId !== null && $status === 'inactive') {
        $conflicts = vr_admin_get_vehicle_blocking_bookings($pdo, $vehicleId);
        if (!empty($conflicts)) {
            $errors['status'] = 'Cannot deactivate this vehicle while it has confirmed or active bookings.';
        }
    }

    if (!empty($errors)) {
        return ['success' => false, 'vehicle_id' => $vehicleId, 'errors' => $errors, 'conflicts' => $conflicts];
    }

    if ($vehicleId === null) {
        $stmt = $pdo->prepare("
            INSERT INTO vehicles
            (category_id, location_id, vehicle_name, brand, model, model_year, registration_number,
             description, price_per_day, fuel_type, transmission, seating_capacity, image, status, is_featured)
            VALUES
            (:cid, :lid, :vname, :brand, :model, :myear, :reg, :descr, :price, :fuel, :trans, :seats, :img, :st, :feat)
            RETURNING vehicle_id
        ");
        $stmt->execute([
            ':cid'   => $categoryId,
            ':lid'   => $locationId,
            ':vname' => $vehicleName,
            ':brand' => $brand,
            ':model' => $model,
            ':myear' => $modelYear,
            ':reg'   => $regNumber,
            ':descr' => $description,
            ':price' => $price,
            ':fuel'  => $fuelType,
            ':trans' => $trans,
            ':seats' => $seats,
            ':img'   => $imagePath,
            ':st'    => $status,
            ':feat'  => $isFeatured,
        ]);
        return ['success' => true, 'vehicle_id' => (int) $stmt->fetchColumn(), 'errors' => [], 'conflicts' => []];
    }

    $stmt = $pdo->prepare("
        UPDATE vehicles SET
            category_id = :cid, location_id = :lid, vehicle_name = :vname, brand = :brand, model = :model,
            model_year = :myear, registration_number = :reg, description = :descr, price_per_day = :price,
            fuel_type = :fuel, transmission = :trans, seating_capacity = :seats, image = :img, status = :st, is_featured = :feat
        WHERE vehicle_id = :vid
    ");
    $stmt->execute([
        ':cid'   => $categoryId,
        ':lid'   => $locationId,
        ':vname' => $vehicleName,
        ':brand' => $brand,
        ':model' => $model,
        ':myear' => $modelYear,
        ':reg'   => $regNumber,
        ':descr' => $description,
        ':price' => $price,
        ':fuel'  => $fuelType,
        ':trans' => $trans,
        ':seats' => $seats,
        ':img'   => $imagePath,
        ':st'    => $status,
        ':feat'  => $isFeatured,
        ':vid'   => $vehicleId,
    ]);
    return ['success' => true, 'vehicle_id' => $vehicleId, 'errors' => [], 'conflicts' => []];
}

/**
 * Safely delete (if zero history) or deactivate (if booking/maintenance history exists).
 * Blocks deactivation/deletion whenever confirmed or active bookings exist.
 *
 * @return array{success: bool, action: string, message: string, conflicts: array}
 */
function vr_admin_delete_or_deactivate_vehicle(PDO $pdo, int $vehicleId): array
{
    $pdo->beginTransaction();
    try {
        $vehStmt = $pdo->prepare('SELECT vehicle_id, vehicle_name, status FROM vehicles WHERE vehicle_id = :vid LIMIT 1 FOR UPDATE');
        $vehStmt->execute([':vid' => $vehicleId]);
        $vehicle = $vehStmt->fetch();

        if (!$vehicle) {
            $pdo->rollBack();
            return ['success' => false, 'action' => 'none', 'message' => 'Vehicle not found.', 'conflicts' => []];
        }

        $conflicts = vr_admin_get_vehicle_blocking_bookings($pdo, $vehicleId);
        if (!empty($conflicts)) {
            $pdo->rollBack();
            return [
                'success'   => false,
                'action'    => 'blocked',
                'message'   => 'Cannot delete or deactivate "' . $vehicle['vehicle_name'] . '" while confirmed or active bookings exist.',
                'conflicts' => $conflicts,
            ];
        }

        $bkHist = $pdo->prepare('SELECT 1 FROM bookings WHERE vehicle_id = :vid LIMIT 1');
        $bkHist->execute([':vid' => $vehicleId]);
        $mHist = $pdo->prepare('SELECT 1 FROM maintenance WHERE vehicle_id = :vid LIMIT 1');
        $mHist->execute([':vid' => $vehicleId]);

        if ($bkHist->fetchColumn() !== false || $mHist->fetchColumn() !== false) {
            $upd = $pdo->prepare("UPDATE vehicles SET status = 'inactive' WHERE vehicle_id = :vid");
            $upd->execute([':vid' => $vehicleId]);
            $pdo->commit();
            return [
                'success'   => true,
                'action'    => 'deactivated',
                'message'   => '"' . $vehicle['vehicle_name'] . '" has booking or maintenance history, so it was marked Inactive to preserve records.',
                'conflicts' => [],
            ];
        }

        $del = $pdo->prepare('DELETE FROM vehicles WHERE vehicle_id = :vid');
        $del->execute([':vid' => $vehicleId]);
        $pdo->commit();
        return [
            'success'   => true,
            'action'    => 'deleted',
            'message'   => '"' . $vehicle['vehicle_name'] . '" had no rental history and was permanently deleted.',
            'conflicts' => [],
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Categories management helpers.
 */
function vr_admin_list_categories(PDO $pdo): array
{
    return $pdo->query("
        SELECT c.*, COUNT(v.vehicle_id) AS total_vehicles
        FROM categories c
        LEFT JOIN vehicles v ON v.category_id = c.category_id
        GROUP BY c.category_id
        ORDER BY c.category_id ASC
    ")->fetchAll();
}

function vr_admin_list_locations(PDO $pdo): array
{
    return $pdo->query("
        SELECT l.*, COUNT(v.vehicle_id) AS total_vehicles
        FROM locations l
        LEFT JOIN vehicles v ON v.location_id = l.location_id
        GROUP BY l.location_id
        ORDER BY l.city ASC, l.location_name ASC
    ")->fetchAll();
}

/**
 * Check if a location has confirmed or active bookings (directly or via vehicles assigned there).
 */
function vr_admin_location_has_blocking_bookings(PDO $pdo, int $locationId): bool
{
    $stmt = $pdo->prepare("
        SELECT 1
        FROM bookings b
        INNER JOIN vehicles v ON v.vehicle_id = b.vehicle_id
        WHERE b.booking_status IN ('confirmed', 'active')
          AND (b.pickup_location_id = :lid1 OR b.return_location_id = :lid2 OR v.location_id = :lid3)
        LIMIT 1
    ");
    $stmt->execute([
        ':lid1' => $locationId,
        ':lid2' => $locationId,
        ':lid3' => $locationId,
    ]);
    return $stmt->fetchColumn() !== false;
}

/**
 * Paginated customer listing (never fetches password hashes; strictly role='customer').
 */
function vr_admin_list_customers(PDO $pdo, string $q = '', int $page = 1, int $perPage = 15): array
{
    $q = trim($q);
    $page = max(1, $page);
    $where = "u.role = 'customer'";
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where .= ' AND (u.name ILIKE :q1 OR u.email ILIKE :q2 OR u.phone ILIKE :q3)';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }

    $cnt = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE {$where}");
    foreach ($params as $k => $v) {
        $cnt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $cnt->execute();
    $total = (int) $cnt->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare("
        SELECT u.user_id, u.name, u.email, u.phone, u.role, u.status, u.created_at,
               COUNT(b.booking_id) AS booking_count
        FROM users u
        LEFT JOIN bookings b ON b.user_id = u.user_id
        WHERE {$where}
        GROUP BY u.user_id, u.name, u.email, u.phone, u.role, u.status, u.created_at
        ORDER BY u.created_at DESC, u.user_id DESC
        LIMIT :lim OFFSET :off
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'items'       => $stmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'total_pages' => $totalPages,
    ];
}

function vr_admin_get_customer_details(PDO $pdo, int $userId): ?array
{
    if ($userId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT user_id, name, email, phone, role, status, created_at, updated_at
        FROM users
        WHERE user_id = :uid AND role = 'customer'
        LIMIT 1
    ");
    $stmt->execute([':uid' => $userId]);
    $customer = $stmt->fetch();
    if (!$customer) {
        return null;
    }

    $bookingsStmt = $pdo->prepare("
        SELECT b.*, v.vehicle_name, p.payment_method, p.payment_status, p.transaction_reference
        FROM bookings b
        INNER JOIN vehicles v ON v.vehicle_id = b.vehicle_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        WHERE b.user_id = :uid
        ORDER BY b.created_at DESC, b.booking_id DESC
    ");
    $bookingsStmt->execute([':uid' => $userId]);

    $paymentsStmt = $pdo->prepare("
        SELECT p.*, b.booking_reference, b.booking_status
        FROM payments p
        INNER JOIN bookings b ON b.booking_id = p.booking_id
        WHERE b.user_id = :uid
        ORDER BY p.created_at DESC, p.payment_id DESC
    ");
    $paymentsStmt->execute([':uid' => $userId]);

    return [
        'customer' => $customer,
        'bookings' => $bookingsStmt->fetchAll(),
        'payments' => $paymentsStmt->fetchAll(),
    ];
}

/**
 * Paginated admin bookings list with filters.
 */
function vr_admin_list_bookings(PDO $pdo, array $rawParams, int $perPage = 15): array
{
    $bookingStatus = strtolower(trim((string) ($rawParams['booking_status'] ?? 'all')));
    $paymentStatus = strtolower(trim((string) ($rawParams['payment_status'] ?? 'all')));
    $vehicleId     = trim((string) ($rawParams['vehicle_id'] ?? 'all'));
    $customerQ     = trim((string) ($rawParams['customer'] ?? ''));
    $dateFrom      = trim((string) ($rawParams['date_from'] ?? ''));
    $dateTo        = trim((string) ($rawParams['date_to'] ?? ''));
    $page          = max(1, (int) ($rawParams['page'] ?? 1));

    $where  = ['1=1'];
    $params = [];

    $allowedBk = ['pending', 'confirmed', 'active', 'completed', 'cancelled', 'rejected'];
    if ($bookingStatus !== 'all' && in_array($bookingStatus, $allowedBk, true)) {
        $where[] = 'b.booking_status = :bs';
        $params[':bs'] = $bookingStatus;
    }

    $allowedPay = ['pending', 'paid', 'failed', 'refund_pending', 'not_due', 'refunded'];
    if ($paymentStatus !== 'all' && in_array($paymentStatus, $allowedPay, true)) {
        $where[] = 'p.payment_status = :ps';
        $params[':ps'] = $paymentStatus;
    }

    if ($vehicleId !== 'all' && ctype_digit($vehicleId)) {
        $where[] = 'b.vehicle_id = :vid';
        $params[':vid'] = (int) $vehicleId;
    }

    if ($customerQ !== '') {
        $like = '%' . $customerQ . '%';
        $where[] = '(u.name ILIKE :cq1 OR u.email ILIKE :cq2 OR b.booking_reference ILIKE :cq3)';
        $params[':cq1'] = $like;
        $params[':cq2'] = $like;
        $params[':cq3'] = $like;
    }

    if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
        $where[] = 'b.pickup_date >= :df';
        $params[':df'] = $dateFrom;
    }
    if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
        $where[] = 'b.pickup_date <= :dt';
        $params[':dt'] = $dateTo;
    }

    $whereSql = implode(' AND ', $where);

    $cnt = $pdo->prepare("
        SELECT COUNT(*)
        FROM bookings b
        INNER JOIN users u ON u.user_id = b.user_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        WHERE {$whereSql}
    ");
    foreach ($params as $k => $v) {
        $cnt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $cnt->execute();
    $total = (int) $cnt->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare("
        SELECT b.*, u.name AS customer_name, u.email AS customer_email,
               v.vehicle_name, p.payment_id, p.payment_method, p.payment_status
        FROM bookings b
        INNER JOIN users u ON u.user_id = b.user_id
        INNER JOIN vehicles v ON v.vehicle_id = b.vehicle_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        WHERE {$whereSql}
        ORDER BY b.created_at DESC, b.booking_id DESC
        LIMIT :lim OFFSET :off
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'items'       => $stmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'total_pages' => $totalPages,
        'filters'     => compact('bookingStatus', 'paymentStatus', 'vehicleId', 'customerQ', 'dateFrom', 'dateTo'),
    ];
}

function vr_admin_get_booking_details(PDO $pdo, int $bookingId): ?array
{
    if ($bookingId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT b.*, u.name AS customer_name, u.email AS customer_email, u.phone AS customer_phone, u.status AS customer_status,
               v.vehicle_name, v.brand, v.model, v.registration_number, v.status AS vehicle_status,
               c.category_name,
               pl.location_name AS pickup_location_name, pl.city AS pickup_city,
               rl.location_name AS return_location_name, rl.city AS return_city,
               p.payment_id, p.amount AS payment_amount, p.payment_method, p.payment_status, p.transaction_reference, p.is_demo, p.paid_at, p.recorded_at,
               adm.name AS recorded_admin_name
        FROM bookings b
        INNER JOIN users u ON u.user_id = b.user_id
        INNER JOIN vehicles v ON v.vehicle_id = b.vehicle_id
        INNER JOIN categories c ON c.category_id = v.category_id
        INNER JOIN locations pl ON pl.location_id = b.pickup_location_id
        INNER JOIN locations rl ON rl.location_id = b.return_location_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        LEFT JOIN users adm ON adm.user_id = p.recorded_by_admin_id
        WHERE b.booking_id = :bid
        LIMIT 1
    ");
    $stmt->execute([':bid' => $bookingId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Enforce strict server-side booking status transitions inside an InnoDB transaction.
 *
 * Allowed transitions:
 *   confirmed -> active    (pickup_date <= today Asia/Kolkata)
 *   active    -> completed (vehicle returned)
 *   confirmed -> cancelled (paid -> refund_pending; pending -> not_due)
 *   pending   -> confirmed (rechecks active vehicle/category/location + booking/maintenance conflicts)
 *   pending   -> rejected  (pending -> not_due)
 *
 * @return array{success: bool, message: string}
 */
function vr_admin_transition_booking(PDO $pdo, int $bookingId, string $targetStatus): array
{
    $targetStatus = strtolower(trim($targetStatus));
    $todayKolkata = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    $nowKolkata   = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            SELECT b.*, p.payment_id, p.payment_status, p.payment_method
            FROM bookings b
            LEFT JOIN payments p ON p.booking_id = b.booking_id
            WHERE b.booking_id = :bid
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([':bid' => $bookingId]);
        $bk = $stmt->fetch();

        if (!$bk) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Booking not found.'];
        }

        $current = strtolower((string) $bk['booking_status']);

        $allowedMap = [
            'confirmed' => ['active', 'cancelled'],
            'active'    => ['completed'],
            'pending'   => ['confirmed', 'rejected'],
        ];

        if (!isset($allowedMap[$current]) || !in_array($targetStatus, $allowedMap[$current], true)) {
            $pdo->rollBack();
            return [
                'success' => false,
                'message' => 'Transition from "' . ucfirst($current) . '" to "' . ucfirst($targetStatus) . '" is not permitted.',
            ];
        }

        if ($current === 'confirmed' && $targetStatus === 'active') {
            if ((string) $bk['pickup_date'] > $todayKolkata) {
                $pdo->rollBack();
                return [
                    'success' => false,
                    'message' => 'Cannot mark Active before pickup date (' . $bk['pickup_date'] . ').',
                ];
            }
        }

        if ($current === 'pending' && $targetStatus === 'confirmed') {
            // Lock vehicle row and recheck availability & maintenance before confirming legacy pending booking
            $vehStmt = $pdo->prepare("
                SELECT v.vehicle_id, v.status, c.is_active AS cat_active, l.is_active AS loc_active
                FROM vehicles v
                INNER JOIN categories c ON c.category_id = v.category_id
                INNER JOIN locations l ON l.location_id = v.location_id
                WHERE v.vehicle_id = :vid
                LIMIT 1
                FOR UPDATE
            ");
            $vehStmt->execute([':vid' => (int) $bk['vehicle_id']]);
            $veh = $vehStmt->fetch();

            if (!$veh || $veh['status'] === 'inactive' || (int) $veh['cat_active'] !== 1 || (int) $veh['loc_active'] !== 1) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Cannot confirm: vehicle, category, or pickup hub is inactive.'];
            }

            $bkConflict = $pdo->prepare("
                SELECT 1 FROM bookings
                WHERE vehicle_id = :vid
                  AND booking_id <> :self_bid
                  AND booking_status IN ('confirmed', 'active')
                  AND pickup_date < :req_return
                  AND return_date > :req_pickup
                LIMIT 1
                FOR UPDATE
            ");
            $bkConflict->execute([
                ':vid'        => (int) $bk['vehicle_id'],
                ':self_bid'   => $bookingId,
                ':req_return' => (string) $bk['return_date'],
                ':req_pickup' => (string) $bk['pickup_date'],
            ]);
            if ($bkConflict->fetchColumn() !== false) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Cannot confirm: dates overlap an existing confirmed or active booking.'];
            }

            $maintSpec = vr_maintenance_conflict_sql_params('m', (string) $bk['pickup_date'], (string) $bk['return_date'], 'm_req');
            $mConflict = $pdo->prepare("
                SELECT 1 FROM maintenance m
                WHERE m.vehicle_id = :vid AND {$maintSpec['sql']}
                LIMIT 1
                FOR UPDATE
            ");
            $mConflict->execute(array_merge([':vid' => (int) $bk['vehicle_id']], $maintSpec['params']));
            if ($mConflict->fetchColumn() !== false) {
                $pdo->rollBack();
                return ['success' => false, 'message' => 'Cannot confirm: dates overlap scheduled or ongoing vehicle maintenance.'];
            }
        }

        $cancelledAt = $targetStatus === 'cancelled' ? $nowKolkata : $bk['cancelled_at'];
        $upd = $pdo->prepare('UPDATE bookings SET booking_status = :st, cancelled_at = :cat WHERE booking_id = :bid');
        $upd->execute([
            ':st'  => $targetStatus,
            ':cat' => $cancelledAt,
            ':bid' => $bookingId,
        ]);

        // Update payment status when cancelling or rejecting
        if (!empty($bk['payment_id'])) {
            $curPay = strtolower((string) $bk['payment_status']);
            $newPay = $curPay;
            if ($targetStatus === 'cancelled') {
                if ($curPay === 'paid') {
                    $newPay = 'refund_pending';
                } elseif ($curPay === 'pending') {
                    $newPay = 'not_due';
                }
            } elseif ($targetStatus === 'rejected' && $curPay === 'pending') {
                $newPay = 'not_due';
            }
            if ($newPay !== $curPay) {
                $updPay = $pdo->prepare('UPDATE payments SET payment_status = :ps WHERE payment_id = :pid');
                $updPay->execute([':ps' => $newPay, ':pid' => (int) $bk['payment_id']]);
            }
        }

        $pdo->commit();
        return [
            'success' => true,
            'message' => 'Booking ' . $bk['booking_reference'] . ' updated to ' . ucfirst($targetStatus) . '.',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Payments listing & cash receipt recording.
 */
function vr_admin_list_payments(PDO $pdo, array $rawParams, int $perPage = 15): array
{
    $method = trim((string) ($rawParams['payment_method'] ?? 'all'));
    $status = strtolower(trim((string) ($rawParams['payment_status'] ?? 'all')));
    $page   = max(1, (int) ($rawParams['page'] ?? 1));

    $where  = ['1=1'];
    $params = [];

    $allowedMethods = ['cash_at_pickup', 'demo_upi', 'demo_card', 'demo_netbanking'];
    if ($method !== 'all' && in_array($method, $allowedMethods, true)) {
        $where[] = 'p.payment_method = :pm';
        $params[':pm'] = $method;
    }

    $allowedStatuses = ['pending', 'paid', 'failed', 'refund_pending', 'not_due', 'refunded'];
    if ($status !== 'all' && in_array($status, $allowedStatuses, true)) {
        $where[] = 'p.payment_status = :ps';
        $params[':ps'] = $status;
    }

    $whereSql = implode(' AND ', $where);
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM payments p WHERE {$whereSql}");
    foreach ($params as $k => $v) {
        $cnt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $cnt->execute();
    $total = (int) $cnt->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare("
        SELECT p.*, b.booking_id, b.booking_reference, b.booking_status, u.name AS customer_name, u.email AS customer_email
        FROM payments p
        INNER JOIN bookings b ON b.booking_id = p.booking_id
        INNER JOIN users u ON u.user_id = b.user_id
        WHERE {$whereSql}
        ORDER BY p.created_at DESC, p.payment_id DESC
        LIMIT :lim OFFSET :off
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'items'       => $stmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'total_pages' => $totalPages,
        'filters'     => compact('method', 'status'),
    ];
}

function vr_admin_get_payment_details(PDO $pdo, int $paymentId): ?array
{
    if ($paymentId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT p.*, b.booking_id, b.booking_reference, b.booking_status, b.pickup_date, b.return_date, b.total_amount,
               u.user_id AS customer_id, u.name AS customer_name, u.email AS customer_email,
               v.vehicle_name, adm.name AS recorded_admin_name, adm.email AS recorded_admin_email
        FROM payments p
        INNER JOIN bookings b ON b.booking_id = p.booking_id
        INNER JOIN users u ON u.user_id = b.user_id
        INNER JOIN vehicles v ON v.vehicle_id = b.vehicle_id
        LEFT JOIN users adm ON adm.user_id = p.recorded_by_admin_id
        WHERE p.payment_id = :pid
        LIMIT 1
    ");
    $stmt->execute([':pid' => $paymentId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Only manual payment action permitted: Record cash received for Pending cash payment on non-cancelled booking.
 */
function vr_admin_record_cash_received(PDO $pdo, int $paymentId, int $adminId): array
{
    $nowKolkata = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare("
            SELECT p.payment_id, p.payment_method, p.payment_status, p.transaction_reference, b.booking_status, b.booking_reference
            FROM payments p
            INNER JOIN bookings b ON b.booking_id = p.booking_id
            WHERE p.payment_id = :pid
            LIMIT 1
            FOR UPDATE
        ");
        $stmt->execute([':pid' => $paymentId]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Payment record not found.'];
        }
        if ($row['payment_method'] !== 'cash_at_pickup' || $row['payment_status'] !== 'pending') {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Cash receipt can only be recorded for Pending cash-at-pickup payments.'];
        }
        if (in_array(strtolower((string) $row['booking_status']), ['cancelled', 'rejected'], true)) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Cannot record cash received on a cancelled or rejected booking.'];
        }

        $upd = $pdo->prepare("
            UPDATE payments
            SET payment_status = 'paid',
                paid_at = :paid_at,
                recorded_by_admin_id = :aid,
                recorded_at = :rec_at
            WHERE payment_id = :pid
        ");
        $upd->execute([
            ':paid_at' => $nowKolkata,
            ':aid'     => $adminId,
            ':rec_at'  => $nowKolkata,
            ':pid'     => $paymentId,
        ]);

        $pdo->commit();
        return [
            'success' => true,
            'message' => 'Cash payment recorded for ' . $row['booking_reference'] . ' (' . $row['transaction_reference'] . ').',
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * Maintenance listing, scheduling, editing, booking-overlap guard & vehicle release logic.
 */
function vr_admin_list_maintenance(PDO $pdo, array $rawParams, int $perPage = 15): array
{
    $status    = strtolower(trim((string) ($rawParams['status'] ?? 'all')));
    $vehicleId = trim((string) ($rawParams['vehicle_id'] ?? 'all'));
    $page      = max(1, (int) ($rawParams['page'] ?? 1));

    $where  = ['1=1'];
    $params = [];

    if ($status !== 'all' && in_array($status, VR_ALLOWED_MAINTENANCE_STATUSES, true)) {
        $where[] = 'm.status = :st';
        $params[':st'] = $status;
    }
    if ($vehicleId !== 'all' && ctype_digit($vehicleId)) {
        $where[] = 'm.vehicle_id = :vid';
        $params[':vid'] = (int) $vehicleId;
    }

    $whereSql = implode(' AND ', $where);
    $cnt = $pdo->prepare("SELECT COUNT(*) FROM maintenance m WHERE {$whereSql}");
    foreach ($params as $k => $v) {
        $cnt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $cnt->execute();
    $total = (int) $cnt->fetchColumn();
    $totalPages = max(1, (int) ceil($total / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare("
        SELECT m.*, v.vehicle_name, v.registration_number, v.status AS vehicle_status
        FROM maintenance m
        INNER JOIN vehicles v ON v.vehicle_id = m.vehicle_id
        WHERE {$whereSql}
        ORDER BY CASE m.status WHEN 'in_progress' THEN 1 WHEN 'scheduled' THEN 2 WHEN 'completed' THEN 3 WHEN 'cancelled' THEN 4 ELSE 5 END, m.maintenance_date DESC, m.maintenance_id DESC
        LIMIT :lim OFFSET :off
    ");
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'items'       => $stmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'total_pages' => $totalPages,
        'filters'     => compact('status', 'vehicleId'),
    ];
}

function vr_admin_get_maintenance(PDO $pdo, int $maintenanceId): ?array
{
    if ($maintenanceId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare("
        SELECT m.*, v.vehicle_name, v.registration_number, v.status AS vehicle_status
        FROM maintenance m
        INNER JOIN vehicles v ON v.vehicle_id = m.vehicle_id
        WHERE m.maintenance_id = :mid
        LIMIT 1
    ");
    $stmt->execute([':mid' => $maintenanceId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Create or update a maintenance record inside an InnoDB transaction.
 * - Blocks scheduling/starting maintenance that overlaps any confirmed or active booking.
 * - Keeps vehicle in 'maintenance' while any 'in_progress' record remains; releases to 'available' only when none remain.
 */
function vr_admin_save_maintenance(PDO $pdo, array $input, ?int $maintenanceId = null): array
{
    $errors = [];

    $vehicleId      = (int) ($input['vehicle_id'] ?? 0);
    $serviceType    = trim((string) ($input['service_type'] ?? ''));
    $description    = trim((string) ($input['description'] ?? ''));
    $maintDate      = trim((string) ($input['maintenance_date'] ?? ''));
    $completionDate = trim((string) ($input['completion_date'] ?? ''));
    $costRaw        = trim((string) ($input['cost'] ?? '0'));
    $status         = strtolower(trim((string) ($input['status'] ?? 'scheduled')));

    if ($vehicleId <= 0) {
        $errors['vehicle_id'] = 'Select a valid vehicle.';
    }
    if ($serviceType === '' || mb_strlen($serviceType) > 80) {
        $errors['service_type'] = 'Service type is required (max 80 chars).';
    }
    if ($description === '') {
        $errors['description'] = 'Maintenance description is required.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $maintDate)) {
        $errors['maintenance_date'] = 'Enter a valid maintenance date (YYYY-MM-DD).';
    }
    if ($completionDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $completionDate)) {
        $errors['completion_date'] = 'Completion date must be YYYY-MM-DD.';
    } elseif ($completionDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $maintDate) && $completionDate < $maintDate) {
        $errors['completion_date'] = 'Completion date cannot be earlier than maintenance date.';
    }
    if (!is_numeric($costRaw) || (float) $costRaw < 0) {
        $errors['cost'] = 'Cost must be 0 or greater.';
    }
    if (!in_array($status, VR_ALLOWED_MAINTENANCE_STATUSES, true)) {
        $errors['status'] = 'Select a valid maintenance status.';
    }

    if (!empty($errors)) {
        return ['success' => false, 'maintenance_id' => $maintenanceId, 'errors' => $errors, 'conflicts' => []];
    }

    $cost = round((float) $costRaw, 2);
    $todayKolkata = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    if ($status === 'completed' && $completionDate === '') {
        $completionDate = $todayKolkata >= $maintDate ? $todayKolkata : $maintDate;
    }

    $pdo->beginTransaction();
    try {
        $vehStmt = $pdo->prepare('SELECT vehicle_id, vehicle_name, status FROM vehicles WHERE vehicle_id = :vid LIMIT 1 FOR UPDATE');
        $vehStmt->execute([':vid' => $vehicleId]);
        $vehicle = $vehStmt->fetch();

        if (!$vehicle) {
            $pdo->rollBack();
            $errors['vehicle_id'] = 'Selected vehicle does not exist.';
            return ['success' => false, 'maintenance_id' => $maintenanceId, 'errors' => $errors, 'conflicts' => []];
        }

        // Block scheduling or running maintenance over confirmed/active bookings
        $conflicts = [];
        if (in_array($status, ['scheduled', 'in_progress'], true)) {
            if ($completionDate !== '') {
                $cSql = "
                    SELECT booking_id, booking_reference, pickup_date, return_date, booking_status
                    FROM bookings
                    WHERE vehicle_id = :vid
                      AND booking_status IN ('confirmed', 'active')
                      AND pickup_date <= :m_end
                      AND return_date > :m_start
                    ORDER BY pickup_date ASC
                    FOR UPDATE
                ";
                $cParams = [':vid' => $vehicleId, ':m_end' => $completionDate, ':m_start' => $maintDate];
            } elseif ($status === 'scheduled') {
                $cSql = "
                    SELECT booking_id, booking_reference, pickup_date, return_date, booking_status
                    FROM bookings
                    WHERE vehicle_id = :vid
                      AND booking_status IN ('confirmed', 'active')
                      AND pickup_date <= :m_start1
                      AND return_date > :m_start2
                    ORDER BY pickup_date ASC
                    FOR UPDATE
                ";
                $cParams = [':vid' => $vehicleId, ':m_start1' => $maintDate, ':m_start2' => $maintDate];
            } else {
                // in_progress with NULL completion_date blocks from maintenance_date onward
                $cSql = "
                    SELECT booking_id, booking_reference, pickup_date, return_date, booking_status
                    FROM bookings
                    WHERE vehicle_id = :vid
                      AND booking_status IN ('confirmed', 'active')
                      AND return_date > :m_start
                    ORDER BY pickup_date ASC
                    FOR UPDATE
                ";
                $cParams = [':vid' => $vehicleId, ':m_start' => $maintDate];
            }

            $cStmt = $pdo->prepare($cSql);
            $cStmt->execute($cParams);
            $conflicts = $cStmt->fetchAll();

            if (!empty($conflicts)) {
                $pdo->rollBack();
                $errors['maintenance_date'] = 'Maintenance window overlaps confirmed or active bookings for this vehicle.';
                return ['success' => false, 'maintenance_id' => $maintenanceId, 'errors' => $errors, 'conflicts' => $conflicts];
            }
        }

        if ($maintenanceId === null) {
            $ins = $pdo->prepare("
                INSERT INTO maintenance (vehicle_id, service_type, description, maintenance_date, completion_date, cost, status)
                VALUES (:vid, :stype, :descr, :mdate, :cdate, :cost, :st)
                RETURNING maintenance_id
            ");
            $ins->execute([
                ':vid'   => $vehicleId,
                ':stype' => $serviceType,
                ':descr' => $description,
                ':mdate' => $maintDate,
                ':cdate' => $completionDate !== '' ? $completionDate : null,
                ':cost'  => $cost,
                ':st'    => $status,
            ]);
            $maintenanceId = (int) $ins->fetchColumn();
        } else {
            $upd = $pdo->prepare("
                UPDATE maintenance
                SET vehicle_id = :vid, service_type = :stype, description = :descr,
                    maintenance_date = :mdate, completion_date = :cdate, cost = :cost, status = :st
                WHERE maintenance_id = :mid
            ");
            $upd->execute([
                ':vid'   => $vehicleId,
                ':stype' => $serviceType,
                ':descr' => $description,
                ':mdate' => $maintDate,
                ':cdate' => $completionDate !== '' ? $completionDate : null,
                ':cost'  => $cost,
                ':st'    => $status,
                ':mid'   => $maintenanceId,
            ]);
        }

        // Sync vehicle status cleanly (never override 'inactive')
        if ($vehicle['status'] !== 'inactive') {
            $activeMaint = $pdo->prepare("SELECT 1 FROM maintenance WHERE vehicle_id = :vid AND status = 'in_progress' LIMIT 1");
            $activeMaint->execute([':vid' => $vehicleId]);
            $hasInProgress = $activeMaint->fetchColumn() !== false;

            if ($hasInProgress && $vehicle['status'] !== 'maintenance') {
                $pdo->prepare("UPDATE vehicles SET status = 'maintenance' WHERE vehicle_id = :vid")->execute([':vid' => $vehicleId]);
            } elseif (!$hasInProgress && $vehicle['status'] === 'maintenance') {
                $pdo->prepare("UPDATE vehicles SET status = 'available' WHERE vehicle_id = :vid")->execute([':vid' => $vehicleId]);
            }
        }

        $pdo->commit();
        return ['success' => true, 'maintenance_id' => $maintenanceId, 'errors' => [], 'conflicts' => []];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
