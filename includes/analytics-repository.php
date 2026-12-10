<?php
/**
 * VeloRent Phase 7 Analytics & Historical Export Repository
 *
 * Designed strictly for MySQL 5.7 compatibility (no CTEs or window functions),
 * using native PDO prepared statements with unique named placeholders.
 * Never exposes customer PII (names, emails, phones, addresses, passwords) in analytics.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

/**
 * Determine overall dataset min/max booking dates (fallback to today Asia/Kolkata).
 *
 * @return array{min_date: string, max_date: string, today: string}
 */
function vr_analytics_date_bounds(PDO $pdo): array
{
    $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    $stmt = $pdo->prepare(
        'SELECT
            LEAST(
                COALESCE(MIN(b.pickup_date), CAST(:d1 AS DATE)),
                COALESCE(CAST(MIN(b.created_at) AS DATE), CAST(:d2 AS DATE)),
                COALESCE((SELECT CAST(MIN(COALESCE(p.paid_at, p.created_at)) AS DATE) FROM payments p), CAST(:d3 AS DATE)),
                COALESCE((SELECT CAST(MIN(u.created_at) AS DATE) FROM users u WHERE u.role = \'customer\'), CAST(:d4 AS DATE))
            ) AS min_d,
            GREATEST(
                COALESCE(MAX(b.return_date), CAST(:d5 AS DATE)),
                COALESCE(CAST(MAX(b.created_at) AS DATE), CAST(:d6 AS DATE)),
                COALESCE((SELECT CAST(MAX(COALESCE(p2.paid_at, p2.created_at)) AS DATE) FROM payments p2), CAST(:d7 AS DATE)),
                CAST(:d8 AS DATE)
            ) AS max_d
         FROM bookings b'
    );
    $stmt->execute([
        ':d1' => $today, ':d2' => $today, ':d3' => $today, ':d4' => $today,
        ':d5' => $today, ':d6' => $today, ':d7' => $today, ':d8' => $today,
    ]);
    $boundsRow = $stmt->fetch() ?: [];

    $minDate = !empty($boundsRow['min_d']) ? (string) $boundsRow['min_d'] : $today;
    $maxDate = !empty($boundsRow['max_d']) ? (string) $boundsRow['max_d'] : $today;
    if ($minDate > $maxDate) {
        $minDate = $maxDate;
    }

    return [
        'min_date' => $minDate,
        'max_date' => $maxDate,
        'today'    => $today,
    ];
}

/**
 * Validate and normalize requested [start_date, end_date] filter parameters.
 *
 * @return array{start_date: string, end_date: string, error: string, window_days: int, is_custom: bool}
 */
function vr_analytics_resolve_date_range(PDO $pdo, string $rawStart, string $rawEnd): array
{
    $bounds    = vr_analytics_date_bounds($pdo);
    $startDate = trim($rawStart);
    $endDate   = trim($rawEnd);
    $error     = '';
    $isCustom  = ($startDate !== '' || $endDate !== '');

    if (!$isCustom) {
        $startDate = $bounds['min_date'];
        $endDate   = $bounds['max_date'];
    } else {
        if ($startDate === '') {
            $startDate = $bounds['min_date'];
        }
        if ($endDate === '') {
            $endDate = $bounds['max_date'];
        }

        $sDt = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate);
        $eDt = DateTimeImmutable::createFromFormat('!Y-m-d', $endDate);
        if (!$sDt || $sDt->format('Y-m-d') !== $startDate || !$eDt || $eDt->format('Y-m-d') !== $endDate) {
            $error     = 'Invalid date format. Showing full recorded date range instead.';
            $startDate = $bounds['min_date'];
            $endDate   = $bounds['max_date'];
            $isCustom  = false;
        } elseif ($endDate < $startDate) {
            $error     = 'End date cannot be earlier than start date. Showing full recorded date range instead.';
            $startDate = $bounds['min_date'];
            $endDate   = $bounds['max_date'];
            $isCustom  = false;
        }
    }

    $sObj = new DateTimeImmutable($startDate);
    $eObj = new DateTimeImmutable($endDate);
    $windowDays = max(1, (int) $sObj->diff($eObj)->days + 1);

    return [
        'start_date'  => $startDate,
        'end_date'    => $endDate,
        'error'       => $error,
        'window_days' => $windowDays,
        'is_custom'   => $isCustom,
        'bounds'      => $bounds,
    ];
}

/**
 * Fetch complete database-driven Phase 7 analytics metrics and series for admin/analytics.php & api/analytics.php.
 */
function vr_analytics_get_dashboard(PDO $pdo, string $startDate, string $endDate, int $windowDays): array
{
    $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');

    // 1. Booking KPIs & Status Distribution (filtered by bookings.pickup_date within [startDate, endDate])
    $bkStmt = $pdo->prepare(
        "SELECT
            COUNT(*) AS total_bookings,
            SUM(CASE WHEN booking_status = 'confirmed' THEN 1 ELSE 0 END) AS confirmed_count,
            SUM(CASE WHEN booking_status = 'active'    THEN 1 ELSE 0 END) AS active_count,
            SUM(CASE WHEN booking_status = 'completed' THEN 1 ELSE 0 END) AS completed_count,
            SUM(CASE WHEN booking_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count,
            SUM(CASE WHEN booking_status = 'pending'   THEN 1 ELSE 0 END) AS pending_count,
            SUM(CASE WHEN booking_status = 'rejected'  THEN 1 ELSE 0 END) AS rejected_count
         FROM bookings
         WHERE pickup_date BETWEEN :b_start AND :b_end"
    );
    $bkStmt->execute([':b_start' => $startDate, ':b_end' => $endDate]);
    $bk = $bkStmt->fetch() ?: [];

    $totalBookings    = (int) ($bk['total_bookings'] ?? 0);
    $confirmedCount   = (int) ($bk['confirmed_count'] ?? 0);
    $activeCount      = (int) ($bk['active_count'] ?? 0);
    $completedCount   = (int) ($bk['completed_count'] ?? 0);
    $cancelledCount   = (int) ($bk['cancelled_count'] ?? 0);
    $pendingCount     = (int) ($bk['pending_count'] ?? 0);
    $rejectedCount    = (int) ($bk['rejected_count'] ?? 0);
    $cancellationRate = $totalBookings > 0 ? round(($cancelledCount / $totalBookings) * 100, 1) : 0.0;

    // 2. Payment KPIs (filtered by COALESCE(DATE(p.paid_at), DATE(p.created_at)) within [startDate, endDate])
    $payStmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount ELSE 0 END), 0) AS total_paid,
            COALESCE(SUM(CASE WHEN p.payment_status = 'paid' AND p.payment_method <> 'cash_at_pickup' THEN p.amount ELSE 0 END), 0) AS demo_digital_paid,
            COALESCE(SUM(CASE WHEN p.payment_status = 'paid' AND p.payment_method = 'cash_at_pickup' THEN p.amount ELSE 0 END), 0) AS cash_recorded_paid,
            COALESCE(SUM(CASE WHEN p.payment_status = 'pending' AND b.booking_status NOT IN ('cancelled', 'rejected') THEN p.amount ELSE 0 END), 0) AS pending_receivable,
            COALESCE(SUM(CASE WHEN p.payment_status = 'refund_pending' THEN p.amount ELSE 0 END), 0) AS refund_pending_amount,
            COALESCE(SUM(CASE WHEN p.payment_status = 'refunded' THEN p.amount ELSE 0 END), 0) AS refunded_amount,
            COALESCE(SUM(CASE WHEN p.payment_status = 'failed' THEN p.amount ELSE 0 END), 0) AS failed_amount,
            SUM(CASE WHEN p.payment_status = 'paid' THEN 1 ELSE 0 END) AS paid_count,
            SUM(CASE WHEN p.payment_status = 'paid' AND p.payment_method = 'cash_at_pickup' THEN 1 ELSE 0 END) AS cash_recorded_count
         FROM payments p
         INNER JOIN bookings b ON b.booking_id = p.booking_id
         WHERE CAST(COALESCE(p.paid_at, p.created_at) AS DATE) BETWEEN CAST(:p_start AS DATE) AND CAST(:p_end AS DATE)"
    );
    $payStmt->execute([':p_start' => $startDate, ':p_end' => $endDate]);
    $pay = $payStmt->fetch() ?: [];

    // 3. Vehicle Inventory Snapshot & Today Point-in-Time Utilization
    $vehRow = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) AS available_count,
            SUM(CASE WHEN status = 'maintenance' THEN 1 ELSE 0 END) AS maintenance_count,
            SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) AS inactive_count,
            SUM(CASE WHEN status <> 'inactive' THEN 1 ELSE 0 END) AS active_fleet_count
         FROM vehicles"
    )->fetch() ?: [];

    $rentedTodayStmt = $pdo->prepare(
        "SELECT COUNT(DISTINCT v.vehicle_id)
         FROM vehicles v
         LEFT JOIN bookings b
           ON b.vehicle_id = v.vehicle_id
          AND b.booking_status IN ('active', 'confirmed')
          AND b.pickup_date <= :t1
          AND b.return_date >= :t2
         WHERE v.status <> 'inactive'
           AND (v.status = 'rented' OR b.booking_id IS NOT NULL)"
    );
    $rentedTodayStmt->execute([':t1' => $today, ':t2' => $today]);
    $rentedToday = (int) $rentedTodayStmt->fetchColumn();

    $activeFleetCount = (int) ($vehRow['active_fleet_count'] ?? 0);
    $pointUtilPct     = $activeFleetCount > 0 ? round(($rentedToday / $activeFleetCount) * 100, 1) : 0.0;

    // Period Fleet Utilization = SUM(clipped overlapping rental days in [startDate, endDate + 1)) / (active_fleet * window_days) * 100
    // Counts confirmed, active, and completed bookings overlapping [startDate, endDate]
    $endPlusOne = (new DateTimeImmutable($endDate))->modify('+1 day')->format('Y-m-d');
    $utilStmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(
                GREATEST(0, (LEAST(b.return_date, CAST(:u_end1 AS DATE)) - GREATEST(b.pickup_date, CAST(:u_start1 AS DATE))))
            ), 0) AS booked_days_exclusive
         FROM bookings b
         WHERE b.booking_status IN ('confirmed', 'active', 'completed')
           AND b.pickup_date < CAST(:u_end2 AS DATE)
           AND b.return_date > CAST(:u_start2 AS DATE)"
    );
    $utilStmt->execute([
        ':u_end1'   => $endPlusOne,
        ':u_start1' => $startDate,
        ':u_end2'   => $endPlusOne,
        ':u_start2' => $startDate,
    ]);
    $bookedVehicleDays   = (int) $utilStmt->fetchColumn();
    $capacityVehicleDays = $activeFleetCount * $windowDays;
    $periodUtilPct       = $capacityVehicleDays > 0 ? round(min(100.0, ($bookedVehicleDays / $capacityVehicleDays) * 100), 1) : 0.0;

    // 4. Booking Trends: Monthly, Weekly, Daily (by pickup_date)
    $monthlyStmt = $pdo->prepare(
        "SELECT
            TO_CHAR(pickup_date, 'YYYY-MM') AS bucket,
            COUNT(*) AS total_count,
            SUM(CASE WHEN booking_status IN ('confirmed', 'active', 'completed') THEN 1 ELSE 0 END) AS fulfilled_count,
            SUM(CASE WHEN booking_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count
         FROM bookings
         WHERE pickup_date BETWEEN CAST(:m_start AS DATE) AND CAST(:m_end AS DATE)
         GROUP BY bucket
         ORDER BY bucket ASC"
    );
    $monthlyStmt->execute([':m_start' => $startDate, ':m_end' => $endDate]);
    $monthlyBookings = $monthlyStmt->fetchAll();

    $weeklyStmt = $pdo->prepare(
        "SELECT
            TO_CHAR(pickup_date, 'IYYY-\"W\"IW') AS bucket,
            MIN(pickup_date) AS week_start_sample,
            COUNT(*) AS total_count,
            SUM(CASE WHEN booking_status IN ('confirmed', 'active', 'completed') THEN 1 ELSE 0 END) AS fulfilled_count,
            SUM(CASE WHEN booking_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count
         FROM bookings
         WHERE pickup_date BETWEEN CAST(:w_start AS DATE) AND CAST(:w_end AS DATE)
         GROUP BY bucket
         ORDER BY bucket ASC"
    );
    $weeklyStmt->execute([':w_start' => $startDate, ':w_end' => $endDate]);
    $weeklyBookings = $weeklyStmt->fetchAll();

    $dailyStmt = $pdo->prepare(
        "SELECT
            pickup_date AS bucket,
            COUNT(*) AS total_count,
            SUM(CASE WHEN booking_status IN ('confirmed', 'active', 'completed') THEN 1 ELSE 0 END) AS fulfilled_count,
            SUM(CASE WHEN booking_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_count
         FROM bookings
         WHERE pickup_date BETWEEN :d_start AND :d_end
         GROUP BY bucket
         ORDER BY bucket ASC"
    );
    $dailyStmt->execute([':d_start' => $startDate, ':d_end' => $endDate]);
    $dailyBookings = $dailyStmt->fetchAll();

    // 5. Bookings & Vehicles by Category
    $catStmt = $pdo->prepare(
        "SELECT
            c.category_id,
            c.category_name,
            c.is_active,
            COUNT(DISTINCT CASE WHEN v.status <> 'inactive' THEN v.vehicle_id END) AS active_vehicles,
            COUNT(DISTINCT b.booking_id) AS total_bookings,
            SUM(CASE WHEN b.booking_status IN ('confirmed', 'active', 'completed') THEN 1 ELSE 0 END) AS confirmed_or_done_bookings,
            COALESCE(SUM(CASE WHEN b.booking_status IN ('confirmed', 'active', 'completed') THEN b.total_days ELSE 0 END), 0) AS total_booked_days
         FROM categories c
         LEFT JOIN vehicles v ON v.category_id = c.category_id
         LEFT JOIN bookings b ON b.vehicle_id = v.vehicle_id AND b.pickup_date BETWEEN :c_start AND :c_end
         GROUP BY c.category_id, c.category_name, c.is_active
         ORDER BY total_bookings DESC, c.category_id ASC"
    );
    $catStmt->execute([':c_start' => $startDate, ':c_end' => $endDate]);
    $byCategory = $catStmt->fetchAll();

    // 6. Most Frequently Booked Vehicles (top 8 within window)
    $topVehStmt = $pdo->prepare(
        "SELECT
            v.vehicle_id,
            v.vehicle_name,
            v.brand,
            c.category_name,
            COUNT(b.booking_id) AS booking_count,
            SUM(CASE WHEN b.booking_status IN ('confirmed', 'active', 'completed') THEN 1 ELSE 0 END) AS valid_booking_count,
            COALESCE(SUM(CASE WHEN b.booking_status IN ('confirmed', 'active', 'completed') THEN b.total_days ELSE 0 END), 0) AS booked_days,
            COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount ELSE 0 END), 0) AS paid_amount
         FROM bookings b
         INNER JOIN vehicles v ON v.vehicle_id = b.vehicle_id
         INNER JOIN categories c ON c.category_id = v.category_id
         LEFT JOIN payments p ON p.booking_id = b.booking_id
         WHERE b.pickup_date BETWEEN :tv_start AND :tv_end
         GROUP BY v.vehicle_id, v.vehicle_name, v.brand, c.category_name
         ORDER BY valid_booking_count DESC, booking_count DESC, booked_days DESC
         LIMIT 8"
    );
    $topVehStmt->execute([':tv_start' => $startDate, ':tv_end' => $endDate]);
    $topVehicles = $topVehStmt->fetchAll();

    // 7. Monthly Payment Trends (Paid Demo Digital vs Cash Recorded)
    $monthlyPayStmt = $pdo->prepare(
        "SELECT
            TO_CHAR(COALESCE(p.paid_at, p.created_at), 'YYYY-MM') AS bucket,
            COALESCE(SUM(CASE WHEN p.payment_status = 'paid' AND p.payment_method <> 'cash_at_pickup' THEN p.amount ELSE 0 END), 0) AS demo_digital_paid,
            COALESCE(SUM(CASE WHEN p.payment_status = 'paid' AND p.payment_method = 'cash_at_pickup' THEN p.amount ELSE 0 END), 0) AS cash_recorded_paid,
            COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount ELSE 0 END), 0) AS total_paid
         FROM payments p
         WHERE CAST(COALESCE(p.paid_at, p.created_at) AS DATE) BETWEEN CAST(:mp_start AS DATE) AND CAST(:mp_end AS DATE)
         GROUP BY bucket
         ORDER BY bucket ASC"
    );
    $monthlyPayStmt->execute([':mp_start' => $startDate, ':mp_end' => $endDate]);
    $monthlyPayments = $monthlyPayStmt->fetchAll();

    // 8. Payment Method Distribution (within date window)
    $payMethodStmt = $pdo->prepare(
        "SELECT
            p.payment_method,
            COUNT(*) AS total_tx,
            SUM(CASE WHEN p.payment_status = 'paid' THEN 1 ELSE 0 END) AS paid_tx,
            COALESCE(SUM(CASE WHEN p.payment_status = 'paid' THEN p.amount ELSE 0 END), 0) AS paid_sum,
            COALESCE(SUM(CASE WHEN p.payment_status = 'pending' THEN p.amount ELSE 0 END), 0) AS pending_sum
         FROM payments p
         WHERE CAST(COALESCE(p.paid_at, p.created_at) AS DATE) BETWEEN CAST(:pm_start AS DATE) AND CAST(:pm_end AS DATE)
         GROUP BY p.payment_method
         ORDER BY paid_sum DESC, total_tx DESC"
    );
    $payMethodStmt->execute([':pm_start' => $startDate, ':pm_end' => $endDate]);
    $paymentMethods = $payMethodStmt->fetchAll();

    // 9. Location Analytics (pickup bookings + vehicles + utilization share)
    $locStmt = $pdo->prepare(
        "SELECT
            l.location_id,
            l.city,
            l.location_name,
            l.is_active,
            (SELECT COUNT(*) FROM vehicles v2 WHERE v2.location_id = l.location_id AND v2.status <> 'inactive') AS active_vehicles,
            COUNT(b.booking_id) AS pickup_bookings,
            SUM(CASE WHEN b.booking_status IN ('confirmed', 'active', 'completed') THEN 1 ELSE 0 END) AS valid_pickup_bookings,
            COALESCE(SUM(CASE WHEN b.booking_status IN ('confirmed', 'active', 'completed') THEN b.total_days ELSE 0 END), 0) AS pickup_days
         FROM locations l
         LEFT JOIN bookings b ON b.pickup_location_id = l.location_id AND b.pickup_date BETWEEN :l_start AND :l_end
         GROUP BY l.location_id, l.city, l.location_name, l.is_active
         ORDER BY pickup_bookings DESC, l.city ASC"
    );
    $locStmt->execute([':l_start' => $startDate, ':l_end' => $endDate]);
    $byLocation = $locStmt->fetchAll();

    // 10. Customer Analytics (NO PII — counts and engagement buckets only)
    $totalCustomers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();

    $custRegStmt = $pdo->prepare(
        "SELECT
            TO_CHAR(created_at, 'YYYY-MM') AS bucket,
            COUNT(*) AS new_customers
         FROM users
         WHERE role = 'customer'
           AND CAST(created_at AS DATE) BETWEEN CAST(:cr_start AS DATE) AND CAST(:cr_end AS DATE)
         GROUP BY bucket
         ORDER BY bucket ASC"
    );
    $custRegStmt->execute([':cr_start' => $startDate, ':cr_end' => $endDate]);
    $customerRegistrations = $custRegStmt->fetchAll();

    // Anonymized booking-activity tiers per customer (MySQL 5.7 derived table — no CTEs)
    $tierStmt = $pdo->prepare(
        "SELECT
            SUM(CASE WHEN cnt = 0 THEN 1 ELSE 0 END) AS zero_bookings,
            SUM(CASE WHEN cnt = 1 THEN 1 ELSE 0 END) AS one_booking,
            SUM(CASE WHEN cnt >= 2 THEN 1 ELSE 0 END) AS repeat_customers,
            SUM(CASE WHEN cnt >= 1 THEN 1 ELSE 0 END) AS active_customers_in_range
         FROM (
             SELECT u.user_id, COUNT(b.booking_id) AS cnt
             FROM users u
             LEFT JOIN bookings b
               ON b.user_id = u.user_id
              AND b.pickup_date BETWEEN :ct_start AND :ct_end
             WHERE u.role = 'customer'
             GROUP BY u.user_id
         ) AS cust_counts"
    );
    $tierStmt->execute([':ct_start' => $startDate, ':ct_end' => $endDate]);
    $customerTiers = $tierStmt->fetch() ?: [];

    // 11. Overall historical readiness count (across entire bookings table, unfiltered)
    $histRow = $pdo->query(
        "SELECT
            COUNT(*) AS total_rows,
            SUM(CASE WHEN booking_status IN ('confirmed', 'active', 'completed') THEN 1 ELSE 0 END) AS fulfilled_rows,
            SUM(CASE WHEN booking_status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_rows,
            MIN(pickup_date) AS min_pickup,
            MAX(pickup_date) AS max_pickup
         FROM bookings"
    )->fetch() ?: [];

    return [
        'range' => [
            'start_date'  => $startDate,
            'end_date'    => $endDate,
            'window_days' => $windowDays,
        ],
        'bookings' => [
            'total'             => $totalBookings,
            'confirmed'         => $confirmedCount,
            'active'            => $activeCount,
            'completed'         => $completedCount,
            'cancelled'         => $cancelledCount,
            'pending'           => $pendingCount,
            'rejected'          => $rejectedCount,
            'cancellation_rate' => $cancellationRate,
        ],
        'payments' => [
            'total_paid'          => (float) ($pay['total_paid'] ?? 0),
            'demo_digital_paid'   => (float) ($pay['demo_digital_paid'] ?? 0),
            'cash_recorded_paid'  => (float) ($pay['cash_recorded_paid'] ?? 0),
            'pending_receivable'  => (float) ($pay['pending_receivable'] ?? 0),
            'refund_pending'      => (float) ($pay['refund_pending_amount'] ?? 0),
            'refunded'            => (float) ($pay['refunded_amount'] ?? 0),
            'failed'              => (float) ($pay['failed_amount'] ?? 0),
            'paid_count'          => (int) ($pay['paid_count'] ?? 0),
            'cash_recorded_count' => (int) ($pay['cash_recorded_count'] ?? 0),
        ],
        'fleet' => [
            'total'                  => (int) ($vehRow['total'] ?? 0),
            'available'              => (int) ($vehRow['available_count'] ?? 0),
            'rented_today'           => $rentedToday,
            'maintenance'            => (int) ($vehRow['maintenance_count'] ?? 0),
            'inactive'               => (int) ($vehRow['inactive_count'] ?? 0),
            'active_fleet'           => $activeFleetCount,
            'point_utilization_pct'  => $pointUtilPct,
            'period_utilization_pct' => $periodUtilPct,
            'booked_vehicle_days'    => $bookedVehicleDays,
            'capacity_vehicle_days'  => $capacityVehicleDays,
        ],
        'trends' => [
            'monthly' => $monthlyBookings,
            'weekly'  => $weeklyBookings,
            'daily'   => $dailyBookings,
        ],
        'by_category'            => $byCategory,
        'top_vehicles'           => $topVehicles,
        'monthly_payments'       => $monthlyPayments,
        'payment_methods'        => $paymentMethods,
        'by_location'            => $byLocation,
        'customers' => [
            'total_registered'   => $totalCustomers,
            'registrations'      => $customerRegistrations,
            'zero_bookings'      => (int) ($customerTiers['zero_bookings'] ?? 0),
            'one_booking'        => (int) ($customerTiers['one_booking'] ?? 0),
            'repeat_customers'   => (int) ($customerTiers['repeat_customers'] ?? 0),
            'active_in_range'    => (int) ($customerTiers['active_customers_in_range'] ?? 0),
        ],
        'historical_readiness' => [
            'total_rows'     => (int) ($histRow['total_rows'] ?? 0),
            'fulfilled_rows' => (int) ($histRow['fulfilled_rows'] ?? 0),
            'cancelled_rows' => (int) ($histRow['cancelled_rows'] ?? 0),
            'min_pickup'     => (string) ($histRow['min_pickup'] ?? ''),
            'max_pickup'     => (string) ($histRow['max_pickup'] ?? ''),
        ],
        'low_data_warning' => ($totalBookings < 30 || count($monthlyBookings) < 3),
    ];
}

/**
 * Fetch non-personal operational booking history for Stage 6 own-data readiness export.
 * Explicitly excludes all customer PII (no user_id, name, email, phone, address, or notes).
 */
function vr_analytics_export_anonymized_bookings(PDO $pdo): array
{
    $sql = "
        SELECT
            b.booking_reference AS record_ref,
            c.category_name,
            c.slug AS category_slug,
            pl.city AS pickup_city,
            pl.location_name AS pickup_hub,
            rl.city AS return_city,
            b.pickup_date,
            b.return_date,
            b.total_days,
            b.daily_rate,
            b.total_amount,
            b.booking_status,
            CAST(b.created_at AS DATE) AS booking_created_date
        FROM bookings b
        INNER JOIN vehicles v ON v.vehicle_id = b.vehicle_id
        INNER JOIN categories c ON c.category_id = v.category_id
        INNER JOIN locations pl ON pl.location_id = b.pickup_location_id
        INNER JOIN locations rl ON rl.location_id = b.return_location_id
        ORDER BY b.pickup_date ASC, b.booking_id ASC
    ";

    return $pdo->query($sql)->fetchAll();
}

/**
 * Safely load offline UCI Bike Sharing ML evaluation metadata & precomputed predictions.
 * Never throws or disrupts the dashboard if files are missing or malformed.
 *
 * @return array{available: bool, error: string, metadata: ?array, scenarios: array, test_samples: array}
 */
function vr_analytics_load_offline_ml(): array
{
    $metaPath = __DIR__ . '/../ml/models/model_metadata.json';
    $predPath = __DIR__ . '/../ml/models/offline_predictions.json';

    if (!is_file($metaPath) || !is_file($predPath)) {
        return [
            'available'    => false,
            'error'        => 'Offline prediction artifacts are not generated yet. Run ml/train_model.py to build model_metadata.json and offline_predictions.json.',
            'metadata'     => null,
            'scenarios'    => [],
            'test_samples' => [],
        ];
    }

    $metaRaw = @file_get_contents($metaPath);
    $predRaw = @file_get_contents($predPath);
    if ($metaRaw === false || $predRaw === false) {
        return [
            'available'    => false,
            'error'        => 'Unable to read offline ML JSON files.',
            'metadata'     => null,
            'scenarios'    => [],
            'test_samples' => [],
        ];
    }

    $meta = json_decode($metaRaw, true);
    $pred = json_decode($predRaw, true);
    if (!is_array($meta) || !is_array($pred) || empty($pred['scenarios']) || !is_array($pred['scenarios'])) {
        return [
            'available'    => false,
            'error'        => 'Offline ML JSON files are malformed or incomplete.',
            'metadata'     => null,
            'scenarios'    => [],
            'test_samples' => [],
        ];
    }

    return [
        'available'    => true,
        'error'        => '',
        'metadata'     => $meta,
        'scenarios'    => $pred['scenarios'],
        'test_samples' => is_array($pred['test_samples'] ?? null) ? $pred['test_samples'] : [],
    ];
}
