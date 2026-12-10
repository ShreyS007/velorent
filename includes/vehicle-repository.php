<?php
/**
 * VeloRent Database Vehicle Repository, Availability Engine & Price Calculator
 *
 * All queries use PDO native prepared statements against velorent_db.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

const VR_ALLOWED_FUEL_TYPES    = ['Petrol', 'Diesel', 'Electric', 'Hybrid', 'CNG'];
const VR_ALLOWED_TRANSMISSIONS = ['Manual', 'Automatic', 'CVT', 'Single-Speed'];
const VR_ALLOWED_PUBLIC_STATUS = ['available', 'rented', 'maintenance'];
const VR_ALLOWED_SORTS         = ['featured', 'price_asc', 'price_desc', 'name_asc', 'newest'];

/**
 * Fetch vehicle categories along with active (non-inactive) vehicle counts.
 */
function vr_db_get_categories(PDO $pdo, bool $activeOnly = true): array
{
    $where = $activeOnly ? 'WHERE c.is_active = 1' : '';
    $sql = "
        SELECT
            c.category_id,
            c.category_name,
            c.slug,
            c.description,
            c.is_active,
            COUNT(CASE WHEN v.status <> 'inactive' THEN 1 END) AS vehicle_count
        FROM categories c
        LEFT JOIN vehicles v ON v.category_id = c.category_id
        {$where}
        GROUP BY c.category_id, c.category_name, c.slug, c.description, c.is_active
        ORDER BY c.category_id ASC
    ";
    return $pdo->query($sql)->fetchAll();
}

/**
 * Return local category illustration path by slug.
 */
function vr_category_image_path(string $slug): string
{
    return match (strtolower($slug)) {
        'cars'     => 'assets/images/category-cars.svg',
        'bikes'    => 'assets/images/category-bikes.svg',
        'scooters' => 'assets/images/category-scooters.svg',
        default    => 'assets/images/vehicles/default-vehicle.jpg',
    };
}

/**
 * Fetch active pickup locations.
 */
function vr_db_get_locations(PDO $pdo): array
{
    $stmt = $pdo->prepare(
        'SELECT location_id, location_name, city, address, phone
         FROM locations
         WHERE is_active = 1
         ORDER BY city ASC, location_name ASC'
    );
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Fetch featured vehicles from MySQL for the homepage.
 */
function vr_db_get_featured_vehicles(PDO $pdo, int $limit = 6): array
{
    $stmt = $pdo->prepare(
        "SELECT
            v.vehicle_id, v.category_id, v.location_id, v.vehicle_name, v.brand, v.model,
            v.model_year, v.description, v.price_per_day, v.fuel_type, v.transmission,
            v.seating_capacity, v.image, v.status, v.is_featured,
            c.category_name, c.slug AS category_slug,
            l.location_name, l.city, l.address, l.phone AS hub_phone
         FROM vehicles v
         INNER JOIN categories c ON c.category_id = v.category_id
         INNER JOIN locations l ON l.location_id = v.location_id
         WHERE v.is_featured = 1
           AND v.status <> 'inactive'
           AND c.is_active = 1
           AND l.is_active = 1
         ORDER BY v.vehicle_id ASC
         LIMIT :lim"
    );
    $stmt->bindValue(':lim', max(1, $limit), PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Validate pickup and return dates strictly in Asia/Kolkata timezone.
 *
 * Rules:
 * - Both dates are required and must match YYYY-MM-DD.
 * - Pickup date must be today or later.
 * - Return date must be strictly after pickup date.
 *
 * @return array{valid: bool, error: ?string, pickup: ?DateTimeImmutable, return: ?DateTimeImmutable, days: int}
 */
function vr_validate_rental_dates(?string $pickupRaw, ?string $returnRaw): array
{
    $pickupStr = trim((string) ($pickupRaw ?? ''));
    $returnStr = trim((string) ($returnRaw ?? ''));

    if ($pickupStr === '' && $returnStr === '') {
        return ['valid' => false, 'error' => 'Please select both a pickup date and a return date.', 'pickup' => null, 'return' => null, 'days' => 0];
    }
    if ($pickupStr === '' || $returnStr === '') {
        return ['valid' => false, 'error' => 'Both pickup and return dates are required.', 'pickup' => null, 'return' => null, 'days' => 0];
    }

    $tz = new DateTimeZone('Asia/Kolkata');
    $pickupDt = DateTimeImmutable::createFromFormat('!Y-m-d', $pickupStr, $tz);
    $returnDt = DateTimeImmutable::createFromFormat('!Y-m-d', $returnStr, $tz);

    if (!$pickupDt || $pickupDt->format('Y-m-d') !== $pickupStr) {
        return ['valid' => false, 'error' => 'Pickup date must be a valid date (YYYY-MM-DD).', 'pickup' => null, 'return' => null, 'days' => 0];
    }
    if (!$returnDt || $returnDt->format('Y-m-d') !== $returnStr) {
        return ['valid' => false, 'error' => 'Return date must be a valid date (YYYY-MM-DD).', 'pickup' => null, 'return' => null, 'days' => 0];
    }

    $today = new DateTimeImmutable('today', $tz);
    if ($pickupDt < $today) {
        return ['valid' => false, 'error' => 'Pickup date cannot be in the past.', 'pickup' => null, 'return' => null, 'days' => 0];
    }

    if ($returnDt <= $pickupDt) {
        return ['valid' => false, 'error' => 'Return date must be strictly after the pickup date.', 'pickup' => null, 'return' => null, 'days' => 0];
    }

    $days = (int) $pickupDt->diff($returnDt)->days;
    return [
        'valid'  => true,
        'error'  => null,
        'pickup' => $pickupDt,
        'return' => $returnDt,
        'days'   => $days,
    ];
}

/**
 * Shared SQL predicate and unique parameter bindings for blocking maintenance conflicts.
 * Uses distinct named placeholders so native PDO prepared statements (EMULATE_PREPARES=false) succeed.
 * Evaluates maintenance_date, completion_date, and status ('scheduled'|'in_progress').
 * Completed and cancelled maintenance records never block availability.
 *
 * @return array{sql: string, params: array<string, string>}
 */
function vr_maintenance_conflict_sql_params(string $alias, string $pickupDate, string $returnDate, string $prefix = 'm_req'): array
{
    $p1 = ':' . $prefix . '_p1';
    $p2 = ':' . $prefix . '_p2';
    $r1 = ':' . $prefix . '_r1';
    $r2 = ':' . $prefix . '_r2';
    $r3 = ':' . $prefix . '_r3';

    $sql = "(
        {$alias}.status IN ('scheduled', 'in_progress')
        AND (
            ({$alias}.completion_date IS NOT NULL AND {$alias}.maintenance_date < {$r1} AND {$alias}.completion_date >= {$p1})
            OR ({$alias}.completion_date IS NULL AND {$alias}.status = 'scheduled' AND {$alias}.maintenance_date >= {$p2} AND {$alias}.maintenance_date < {$r2})
            OR ({$alias}.completion_date IS NULL AND {$alias}.status = 'in_progress' AND {$alias}.maintenance_date < {$r3})
        )
    )";

    return [
        'sql'    => $sql,
        'params' => [
            $p1 => $pickupDate,
            $p2 => $pickupDate,
            $r1 => $returnDate,
            $r2 => $returnDate,
            $r3 => $returnDate,
        ],
    ];
}

/**
 * Query paginated vehicles with validated search, filters, optional date availability, and sorting.
 *
 * @return array{vehicles: array, total: int, page: int, per_page: int, total_pages: int, filters: array, date_error: ?string}
 */
function vr_db_search_vehicles(PDO $pdo, array $rawParams, int $perPage = 12): array
{
    $q            = trim((string) ($rawParams['q'] ?? ''));
    $category     = strtolower(trim((string) ($rawParams['category'] ?? 'all')));
    $location     = trim((string) ($rawParams['location'] ?? 'all'));
    $minPriceRaw  = trim((string) ($rawParams['min_price'] ?? ''));
    $maxPriceRaw  = trim((string) ($rawParams['max_price'] ?? ''));
    $fuelType     = trim((string) ($rawParams['fuel_type'] ?? 'all'));
    $transmission = trim((string) ($rawParams['transmission'] ?? 'all'));
    $status       = strtolower(trim((string) ($rawParams['status'] ?? 'all')));
    $sort         = trim((string) ($rawParams['sort'] ?? 'featured'));
    $pickupDate   = trim((string) ($rawParams['pickup_date'] ?? ''));
    $returnDate   = trim((string) ($rawParams['return_date'] ?? ''));
    $page         = max(1, (int) ($rawParams['page'] ?? 1));

    if (!in_array($sort, VR_ALLOWED_SORTS, true)) {
        $sort = 'featured';
    }
    if ($fuelType !== 'all' && !in_array($fuelType, VR_ALLOWED_FUEL_TYPES, true)) {
        $fuelType = 'all';
    }
    if ($transmission !== 'all' && !in_array($transmission, VR_ALLOWED_TRANSMISSIONS, true)) {
        $transmission = 'all';
    }
    if ($status !== 'all' && !in_array($status, VR_ALLOWED_PUBLIC_STATUS, true)) {
        $status = 'all';
    }

    $minPrice = ($minPriceRaw !== '' && is_numeric($minPriceRaw) && (float) $minPriceRaw >= 0) ? (float) $minPriceRaw : null;
    $maxPrice = ($maxPriceRaw !== '' && is_numeric($maxPriceRaw) && (float) $maxPriceRaw >= 0) ? (float) $maxPriceRaw : null;
    if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
        [$minPrice, $maxPrice] = [$maxPrice, $minPrice];
    }

    $dateError = null;
    $hasDates  = ($pickupDate !== '' || $returnDate !== '');
    $applyDateFilter = false;

    if ($hasDates) {
        $dateCheck = vr_validate_rental_dates($pickupDate, $returnDate);
        if ($dateCheck['valid']) {
            $applyDateFilter = true;
        } else {
            $dateError = $dateCheck['error'];
        }
    }

    $where  = ["v.status <> 'inactive'", "c.is_active = 1", "l.is_active = 1"];
    $params = [];

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(v.vehicle_name ILIKE :q_name OR v.model ILIKE :q_model OR v.brand ILIKE :q_brand)';
        $params[':q_name']  = $like;
        $params[':q_model'] = $like;
        $params[':q_brand'] = $like;
    }

    if ($category !== '' && $category !== 'all') {
        if (ctype_digit($category)) {
            $where[] = 'c.category_id = :cat_id';
            $params[':cat_id'] = (int) $category;
        } else {
            $where[] = 'c.slug = :cat_slug';
            $params[':cat_slug'] = $category;
        }
    }

    if ($location !== '' && $location !== 'all' && ctype_digit($location)) {
        $where[] = 'v.location_id = :loc_id';
        $params[':loc_id'] = (int) $location;
    }

    if ($minPrice !== null) {
        $where[] = 'v.price_per_day >= :min_price';
        $params[':min_price'] = $minPrice;
    }

    if ($maxPrice !== null) {
        $where[] = 'v.price_per_day <= :max_price';
        $params[':max_price'] = $maxPrice;
    }

    if ($fuelType !== 'all') {
        $where[] = 'v.fuel_type = :fuel_type';
        $params[':fuel_type'] = $fuelType;
    }

    if ($transmission !== 'all') {
        $where[] = 'v.transmission = :transmission';
        $params[':transmission'] = $transmission;
    }

    if ($status !== 'all') {
        $where[] = 'v.status = :v_status';
        $params[':v_status'] = $status;
    }

    if ($applyDateFilter) {
        $where[] = "NOT EXISTS (
            SELECT 1 FROM bookings b
            WHERE b.vehicle_id = v.vehicle_id
              AND b.booking_status IN ('confirmed', 'active')
              AND b.pickup_date < :b_req_return
              AND b.return_date > :b_req_pickup
        )";
        $params[':b_req_return'] = $returnDate;
        $params[':b_req_pickup'] = $pickupDate;

        $maintSpec = vr_maintenance_conflict_sql_params('m', $pickupDate, $returnDate, 'm_req');
        $where[] = "NOT EXISTS (
            SELECT 1 FROM maintenance m
            WHERE m.vehicle_id = v.vehicle_id
              AND {$maintSpec['sql']}
        )";
        foreach ($maintSpec['params'] as $pKey => $pVal) {
            $params[$pKey] = $pVal;
        }

        // If vehicle.status is 'maintenance' with no maintenance row defining a completion_date before pickup, treat as unavailable
        $where[] = "(
            v.status <> 'maintenance'
            OR EXISTS (
                SELECT 1 FROM maintenance mc
                WHERE mc.vehicle_id = v.vehicle_id
                  AND mc.status IN ('scheduled', 'in_progress')
                  AND mc.completion_date IS NOT NULL
                  AND mc.completion_date < :mc_req_pickup
            )
        )";
        $params[':mc_req_pickup'] = $pickupDate;
    }

    $whereSql = implode(' AND ', $where);

    $orderBySql = match ($sort) {
        'price_asc'  => 'v.price_per_day ASC, v.vehicle_id ASC',
        'price_desc' => 'v.price_per_day DESC, v.vehicle_id ASC',
        'name_asc'   => 'v.vehicle_name ASC, v.vehicle_id ASC',
        'newest'     => 'v.created_at DESC, v.vehicle_id DESC',
        default      => 'v.is_featured DESC, v.vehicle_id ASC',
    };

    $countSql = "
        SELECT COUNT(*) AS total
        FROM vehicles v
        INNER JOIN categories c ON c.category_id = v.category_id
        INNER JOIN locations l ON l.location_id = v.location_id
        WHERE {$whereSql}
    ";
    $countStmt = $pdo->prepare($countSql);
    foreach ($params as $key => $val) {
        $countStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $countStmt->execute();
    $total = (int) $countStmt->fetch()['total'];

    $totalPages = max(1, (int) ceil($total / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $listSql = "
        SELECT
            v.vehicle_id, v.category_id, v.location_id, v.vehicle_name, v.brand, v.model,
            v.model_year, v.description, v.price_per_day, v.fuel_type, v.transmission,
            v.seating_capacity, v.image, v.status, v.is_featured, v.created_at,
            c.category_name, c.slug AS category_slug,
            l.location_name, l.city, l.address, l.phone AS hub_phone
        FROM vehicles v
        INNER JOIN categories c ON c.category_id = v.category_id
        INNER JOIN locations l ON l.location_id = v.location_id
        WHERE {$whereSql}
        ORDER BY {$orderBySql}
        LIMIT :lim OFFSET :off
    ";
    $listStmt = $pdo->prepare($listSql);
    foreach ($params as $key => $val) {
        $listStmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $listStmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $listStmt->execute();

    return [
        'vehicles'    => $listStmt->fetchAll(),
        'total'       => $total,
        'page'        => $page,
        'per_page'    => $perPage,
        'total_pages' => $totalPages,
        'date_error'  => $dateError,
        'filters'     => [
            'q'            => $q,
            'category'     => $category,
            'location'     => $location,
            'min_price'    => $minPrice !== null ? (string) $minPrice : '',
            'max_price'    => $maxPrice !== null ? (string) $maxPrice : '',
            'fuel_type'    => $fuelType,
            'transmission' => $transmission,
            'status'       => $status,
            'sort'         => $sort,
            'pickup_date'  => $pickupDate,
            'return_date'  => $returnDate,
        ],
    ];
}

/**
 * Fetch a single active (non-inactive) vehicle by ID with category & pickup hub details.
 */
function vr_db_get_vehicle_by_id(PDO $pdo, int $vehicleId): ?array
{
    if ($vehicleId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT
            v.vehicle_id, v.category_id, v.location_id, v.vehicle_name, v.brand, v.model,
            v.model_year, v.description, v.price_per_day, v.fuel_type, v.transmission,
            v.seating_capacity, v.image, v.status, v.is_featured,
            c.category_name, c.slug AS category_slug,
            l.location_name, l.city, l.address, l.phone AS hub_phone
         FROM vehicles v
         INNER JOIN categories c ON c.category_id = v.category_id
         INNER JOIN locations l ON l.location_id = v.location_id
         WHERE v.vehicle_id = :id
           AND v.status <> 'inactive'
           AND c.is_active = 1
           AND l.is_active = 1
         LIMIT 1"
    );
    $stmt->execute([':id' => $vehicleId]);
    $row = $stmt->fetch();

    return $row ?: null;
}

/**
 * Fetch up to 3 similar vehicles in the same category.
 */
function vr_db_get_similar_vehicles(PDO $pdo, int $categoryId, int $excludeVehicleId, int $limit = 3): array
{
    $stmt = $pdo->prepare(
        "SELECT
            v.vehicle_id, v.category_id, v.location_id, v.vehicle_name, v.brand, v.model,
            v.model_year, v.description, v.price_per_day, v.fuel_type, v.transmission,
            v.seating_capacity, v.image, v.status, v.is_featured,
            c.category_name, c.slug AS category_slug,
            l.location_name, l.city, l.address, l.phone AS hub_phone
         FROM vehicles v
         INNER JOIN categories c ON c.category_id = v.category_id
         INNER JOIN locations l ON l.location_id = v.location_id
         WHERE v.category_id = :cat_id
           AND v.vehicle_id <> :exclude_id
           AND v.status <> 'inactive'
           AND c.is_active = 1
           AND l.is_active = 1
         ORDER BY v.is_featured DESC, v.vehicle_id ASC
         LIMIT :lim"
    );
    $stmt->bindValue(':cat_id', $categoryId, PDO::PARAM_INT);
    $stmt->bindValue(':exclude_id', $excludeVehicleId, PDO::PARAM_INT);
    $stmt->bindValue(':lim', max(1, $limit), PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Server-side availability check & rental price estimate for a single vehicle.
 * Never reveals other customers' identities or booking details.
 *
 * @return array{
 *   valid_dates: bool,
 *   available: bool,
 *   conflict_type: ?string,
 *   message: string,
 *   days: int,
 *   price_per_day: float,
 *   estimated_total: float
 * }
 */
function vr_check_vehicle_availability(PDO $pdo, array $vehicle, string $pickupDate, string $returnDate): array
{
    $pricePerDay = (float) $vehicle['price_per_day'];
    $dateCheck   = vr_validate_rental_dates($pickupDate, $returnDate);

    if (!$dateCheck['valid']) {
        return [
            'valid_dates'     => false,
            'available'       => false,
            'conflict_type'   => 'validation',
            'message'         => (string) $dateCheck['error'],
            'days'            => 0,
            'price_per_day'   => $pricePerDay,
            'estimated_total' => 0.0,
        ];
    }

    $days           = (int) $dateCheck['days'];
    $estimatedTotal = round($days * $pricePerDay, 2);

    if (strtolower((string) $vehicle['status']) === 'inactive') {
        return [
            'valid_dates'     => true,
            'available'       => false,
            'conflict_type'   => 'inactive',
            'message'         => 'This vehicle is currently inactive and unavailable for booking.',
            'days'            => $days,
            'price_per_day'   => $pricePerDay,
            'estimated_total' => $estimatedTotal,
        ];
    }

    $vehicleId = (int) $vehicle['vehicle_id'];

    // 1. Check overlapping confirmed or active bookings (same-day return/pickup allowed)
    $bookingStmt = $pdo->prepare(
        "SELECT 1
         FROM bookings
         WHERE vehicle_id = :vid
           AND booking_status IN ('confirmed', 'active')
           AND pickup_date < :req_return
           AND return_date > :req_pickup
         LIMIT 1"
    );
    $bookingStmt->execute([
        ':vid'        => $vehicleId,
        ':req_return' => $returnDate,
        ':req_pickup' => $pickupDate,
    ]);

    if ($bookingStmt->fetchColumn() !== false) {
        return [
            'valid_dates'     => true,
            'available'       => false,
            'conflict_type'   => 'booking',
            'message'         => 'Unavailable for the selected dates due to an existing confirmed or active booking conflict.',
            'days'            => $days,
            'price_per_day'   => $pricePerDay,
            'estimated_total' => $estimatedTotal,
        ];
    }

    // 2. Check overlapping scheduled or in-progress maintenance records
    $maintSpec = vr_maintenance_conflict_sql_params('m', $pickupDate, $returnDate, 'm_req');
    $maintStmt = $pdo->prepare(
        "SELECT 1
         FROM maintenance m
         WHERE m.vehicle_id = :vid
           AND {$maintSpec['sql']}
         LIMIT 1"
    );
    $maintStmt->execute(array_merge([':vid' => $vehicleId], $maintSpec['params']));

    if ($maintStmt->fetchColumn() !== false) {
        return [
            'valid_dates'     => true,
            'available'       => false,
            'conflict_type'   => 'maintenance',
            'message'         => 'Unavailable for the selected dates due to scheduled or ongoing vehicle maintenance.',
            'days'            => $days,
            'price_per_day'   => $pricePerDay,
            'estimated_total' => $estimatedTotal,
        ];
    }

    // Fallback: if vehicle status itself is flagged 'maintenance' and has no scheduled/in_progress completion_date before pickup
    if (strtolower((string) $vehicle['status']) === 'maintenance') {
        $clearedStmt = $pdo->prepare(
            "SELECT 1
             FROM maintenance
             WHERE vehicle_id = :vid
               AND status IN ('scheduled', 'in_progress')
               AND completion_date IS NOT NULL
               AND completion_date < :req_pickup
             LIMIT 1"
        );
        $clearedStmt->execute([
            ':vid'        => $vehicleId,
            ':req_pickup' => $pickupDate,
        ]);

        if ($clearedStmt->fetchColumn() === false) {
            return [
                'valid_dates'     => true,
                'available'       => false,
                'conflict_type'   => 'maintenance',
                'message'         => 'Unavailable because this vehicle is currently marked in maintenance.',
                'days'            => $days,
                'price_per_day'   => $pricePerDay,
                'estimated_total' => $estimatedTotal,
            ];
        }
    }

    return [
        'valid_dates'     => true,
        'available'       => true,
        'conflict_type'   => null,
        'message'         => 'Available for your selected dates.',
        'days'            => $days,
        'price_per_day'   => $pricePerDay,
        'estimated_total' => $estimatedTotal,
    ];
}
