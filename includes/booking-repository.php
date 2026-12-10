<?php
/**
 * VeloRent Phase 5 Booking, Transaction Locking, Cancellation & Invoice Repository
 *
 * Pending Booking Policy:
 *   - Phase 5 never creates unpaid 'pending' bookings.
 *   - Existing legacy 'pending' records do not block vehicle availability; only
 *     'confirmed' and 'active' bookings block overlapping rental dates.
 *   - Demo payment failure creates a 'cancelled' booking with 'failed' payment so
 *     the dates remain free for other customers.
 */

declare(strict_types=1);

require_once __DIR__ . '/vehicle-repository.php';

const VR_ALLOWED_PAYMENT_METHODS = ['cash_at_pickup', 'demo_upi', 'demo_card'];
const VR_ALLOWED_DEMO_OUTCOMES   = ['success', 'failure'];

/**
 * Generate and store a single-use booking form submission token bound to customer, vehicle, and dates.
 */
function vr_issue_booking_submission_token(int $userId, int $vehicleId, string $pickupDate, string $returnDate): string
{
    if (!isset($_SESSION['booking_submission_tokens']) || !is_array($_SESSION['booking_submission_tokens'])) {
        $_SESSION['booking_submission_tokens'] = [];
    }
    // Bound stored tokens in session to avoid bloat
    if (count($_SESSION['booking_submission_tokens']) > 20) {
        $_SESSION['booking_submission_tokens'] = array_slice($_SESSION['booking_submission_tokens'], -10, 10, true);
    }

    $token = bin2hex(random_bytes(24));
    $_SESSION['booking_submission_tokens'][$token] = [
        'user_id'     => $userId,
        'vehicle_id'  => $vehicleId,
        'pickup_date' => $pickupDate,
        'return_date' => $returnDate,
        'issued_at'   => time(),
    ];
    return $token;
}

/**
 * Consume a single-use booking submission token atomically and verify its binding.
 */
function vr_consume_booking_submission_token(?string $token, int $userId, int $vehicleId, string $pickupDate, string $returnDate): bool
{
    if (!is_string($token) || !preg_match('/^[a-f0-9]{48}$/', $token)) {
        return false;
    }
    if (!isset($_SESSION['booking_submission_tokens'][$token]) || !is_array($_SESSION['booking_submission_tokens'][$token])) {
        return false;
    }

    $meta = $_SESSION['booking_submission_tokens'][$token];
    unset($_SESSION['booking_submission_tokens'][$token]);

    return (int) ($meta['user_id'] ?? 0) === $userId
        && (int) ($meta['vehicle_id'] ?? 0) === $vehicleId
        && (string) ($meta['pickup_date'] ?? '') === $pickupDate
        && (string) ($meta['return_date'] ?? '') === $returnDate;
}

/**
 * Return stored booking status (Phase 6 transitions drive status changes explicitly).
 */
function vr_effective_booking_status(array $booking, ?string $todayKolkata = null): string
{
    return strtolower((string) ($booking['booking_status'] ?? ''));
}

/**
 * Map booking status to display label & CSS class (strictly green/amber/grey/terracotta palette).
 */
function vr_booking_status_meta(string $effectiveStatus): array
{
    return match (strtolower($effectiveStatus)) {
        'confirmed' => ['label' => 'Confirmed', 'class' => 'badge-available'],
        'active'    => ['label' => 'Active',    'class' => 'badge-available'],
        'completed' => ['label' => 'Completed', 'class' => 'badge-completed'],
        'pending'   => ['label' => 'Pending',   'class' => 'badge-maintenance'],
        'cancelled' => ['label' => 'Cancelled', 'class' => 'badge-danger'],
        'rejected'  => ['label' => 'Rejected',  'class' => 'badge-danger'],
        default     => ['label' => ucfirst($effectiveStatus), 'class' => 'badge-unavailable'],
    };
}

/**
 * Map payment status and method to human-readable labels.
 */
function vr_payment_status_meta(string $paymentStatus): array
{
    return match (strtolower($paymentStatus)) {
        'paid'           => ['label' => 'Paid (Demo)',           'class' => 'badge-available'],
        'pending'        => ['label' => 'Pending (Cash)',        'class' => 'badge-maintenance'],
        'failed'         => ['label' => 'Failed (Demo)',         'class' => 'badge-danger'],
        'refund_pending' => ['label' => 'Refund Pending (Demo)', 'class' => 'badge-maintenance'],
        'not_due'        => ['label' => 'Not Due',               'class' => 'badge-unavailable'],
        'refunded'       => ['label' => 'Refunded (Demo)',       'class' => 'badge-completed'],
        default          => ['label' => ucfirst($paymentStatus), 'class' => 'badge-unavailable'],
    };
}

function vr_payment_method_label(string $method): string
{
    return match ($method) {
        'cash_at_pickup'  => 'Cash at Pickup Hub',
        'demo_upi'        => 'Demo UPI',
        'demo_card'       => 'Demo Card',
        'demo_netbanking' => 'Demo NetBanking',
        default           => ucwords(str_replace('_', ' ', $method)),
    };
}

/**
 * Determine whether a booking is eligible for customer self-cancellation.
 * Allowed only for customer's own confirmed booking strictly before pickup_date (Asia/Kolkata).
 */
function vr_can_cancel_booking(array $booking, int $customerId, ?string $todayKolkata = null): bool
{
    if ((int) ($booking['user_id'] ?? 0) !== $customerId) {
        return false;
    }
    if ($todayKolkata === null) {
        $todayKolkata = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    }
    $effective = vr_effective_booking_status($booking, $todayKolkata);
    return $effective === 'confirmed' && ((string) ($booking['pickup_date'] ?? '') > $todayKolkata);
}

/**
 * Generate a unique booking reference (e.g., VR-202612-8F3A2C).
 */
function vr_generate_unique_booking_reference(PDO $pdo): string
{
    $ym = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Ym');
    for ($i = 0; $i < 10; $i++) {
        $suffix = strtoupper(bin2hex(random_bytes(3)));
        $ref = "VR-{$ym}-{$suffix}";
        $chk = $pdo->prepare('SELECT 1 FROM bookings WHERE booking_reference = :ref LIMIT 1');
        $chk->execute([':ref' => $ref]);
        if ($chk->fetchColumn() === false) {
            return $ref;
        }
    }
    throw new RuntimeException('Unable to generate a unique booking reference.');
}

/**
 * Generate a unique demo transaction reference.
 */
function vr_generate_tx_reference(): string
{
    $ym = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Ym');
    return 'TXN-DEMO-' . $ym . '-' . strtoupper(bin2hex(random_bytes(4)));
}

/**
 * Create a booking & payment record inside one InnoDB transaction with SELECT ... FOR UPDATE locking.
 *
 * @return array{
 *   success: bool,
 *   price_changed: bool,
 *   new_daily_rate: float,
 *   error: ?string,
 *   booking_reference: ?string
 * }
 */
function vr_create_booking_transaction(
    PDO $pdo,
    int $userId,
    int $vehicleId,
    string $pickupDate,
    string $returnDate,
    int $returnLocationId,
    string $paymentMethod,
    string $demoOutcome,
    string $submissionToken,
    ?float $expectedDailyRate = null,
    string $notes = ''
): array {
    $dateCheck = vr_validate_rental_dates($pickupDate, $returnDate);
    if (!$dateCheck['valid']) {
        return ['success' => false, 'price_changed' => false, 'new_daily_rate' => 0.0, 'error' => $dateCheck['error'], 'booking_reference' => null];
    }

    if (!in_array($paymentMethod, VR_ALLOWED_PAYMENT_METHODS, true)) {
        return ['success' => false, 'price_changed' => false, 'new_daily_rate' => 0.0, 'error' => 'Invalid payment method selected.', 'booking_reference' => null];
    }

    if ($paymentMethod !== 'cash_at_pickup' && !in_array($demoOutcome, VR_ALLOWED_DEMO_OUTCOMES, true)) {
        return ['success' => false, 'price_changed' => false, 'new_daily_rate' => 0.0, 'error' => 'Select a demo payment outcome for testing.', 'booking_reference' => null];
    }

    // Check if an earlier duplicate submit with this submission_token already succeeded
    $dupTok = $pdo->prepare('SELECT booking_reference FROM bookings WHERE submission_token = :tok AND user_id = :uid LIMIT 1');
    $dupTok->execute([':tok' => $submissionToken, ':uid' => $userId]);
    $existingRef = $dupTok->fetchColumn();
    if ($existingRef !== false) {
        return ['success' => true, 'price_changed' => false, 'new_daily_rate' => 0.0, 'error' => null, 'booking_reference' => (string) $existingRef];
    }

    $days = (int) $dateCheck['days'];
    $ownsTx = !$pdo->inTransaction();
    if ($ownsTx) {
        $pdo->beginTransaction();
    }

    try {
        // 1. Lock ONLY the selected vehicle row first (avoid locking shared locations/categories rows across different vehicles)
        $vehStmt = $pdo->prepare(
            "SELECT vehicle_id, category_id, location_id, price_per_day, status
             FROM vehicles
             WHERE vehicle_id = :vid
             LIMIT 1
             FOR UPDATE"
        );
        $vehStmt->execute([':vid' => $vehicleId]);
        $vehicle = $vehStmt->fetch();

        $hubActive = 0;
        $catActive = 0;
        if ($vehicle) {
            $hubStmt = $pdo->prepare('SELECT is_active FROM locations WHERE location_id = :lid LIMIT 1');
            $hubStmt->execute([':lid' => (int) $vehicle['location_id']]);
            $hubActive = (int) ($hubStmt->fetchColumn() ?: 0);

            $catStmt = $pdo->prepare('SELECT is_active FROM categories WHERE category_id = :cid LIMIT 1');
            $catStmt->execute([':cid' => (int) $vehicle['category_id']]);
            $catActive = (int) ($catStmt->fetchColumn() ?: 0);
        }

        // 2. Recheck vehicle exists, is active, and category + hub are active
        if (!$vehicle || strtolower((string) $vehicle['status']) === 'inactive' || $hubActive !== 1 || $catActive !== 1) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['success' => false, 'price_changed' => false, 'new_daily_rate' => 0.0, 'error' => 'This vehicle is no longer active for rental.', 'booking_reference' => null];
        }

        // Validate return location exists & is active
        $retLocStmt = $pdo->prepare('SELECT location_id FROM locations WHERE location_id = :lid AND is_active = 1 LIMIT 1');
        $retLocStmt->execute([':lid' => $returnLocationId]);
        if ($retLocStmt->fetchColumn() === false) {
            $returnLocationId = (int) $vehicle['location_id'];
        }

        $dailyRate = round((float) $vehicle['price_per_day'], 2);

        // If tariff changed since the customer reviewed the summary, require re-confirmation
        if ($expectedDailyRate !== null && abs($dailyRate - round($expectedDailyRate, 2)) > 0.009) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [
                'success'           => false,
                'price_changed'     => true,
                'new_daily_rate'    => $dailyRate,
                'error'             => 'The daily tariff for this vehicle changed while you were reviewing. Please review the updated total and confirm again.',
                'booking_reference' => null,
            ];
        }

        // 3. Recheck confirmed and active overlapping bookings under lock
        $bkConflict = $pdo->prepare(
            "SELECT booking_id
             FROM bookings
             WHERE vehicle_id = :vid
               AND booking_status IN ('confirmed', 'active')
               AND pickup_date < :req_return
               AND return_date > :req_pickup
             LIMIT 1
             FOR UPDATE"
        );
        $bkConflict->execute([
            ':vid'        => $vehicleId,
            ':req_return' => $returnDate,
            ':req_pickup' => $pickupDate,
        ]);

        if ($bkConflict->fetchColumn() !== false) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [
                'success'           => false,
                'price_changed'     => false,
                'new_daily_rate'    => $dailyRate,
                'error'             => 'Sorry, those dates were just reserved by another customer. Please choose different dates.',
                'booking_reference' => null,
            ];
        }

        // 4. Recheck maintenance conflicts under lock
        $maintSpec = vr_maintenance_conflict_sql_params('m', $pickupDate, $returnDate, 'm_req');
        $mConflict = $pdo->prepare(
            "SELECT maintenance_id
             FROM maintenance m
             WHERE m.vehicle_id = :vid
               AND {$maintSpec['sql']}
             LIMIT 1
             FOR UPDATE"
        );
        $mConflict->execute(array_merge([':vid' => $vehicleId], $maintSpec['params']));

        if ($mConflict->fetchColumn() !== false) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [
                'success'           => false,
                'price_changed'     => false,
                'new_daily_rate'    => $dailyRate,
                'error'             => 'This vehicle is scheduled for maintenance during the selected dates.',
                'booking_reference' => null,
            ];
        }

        if (strtolower((string) $vehicle['status']) === 'maintenance') {
            $cleared = $pdo->prepare(
                "SELECT 1 FROM maintenance
                 WHERE vehicle_id = :vid
                   AND status IN ('scheduled', 'in_progress')
                   AND completion_date IS NOT NULL
                   AND completion_date < :req_pickup
                 LIMIT 1"
            );
            $cleared->execute([':vid' => $vehicleId, ':req_pickup' => $pickupDate]);
            if ($cleared->fetchColumn() === false) {
                if ($ownsTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return [
                    'success'           => false,
                    'price_changed'     => false,
                    'new_daily_rate'    => $dailyRate,
                    'error'             => 'This vehicle is currently marked in maintenance and unavailable for those dates.',
                    'booking_reference' => null,
                ];
            }
        }

        // 5. Compute server-side price snapshot and determine server-side statuses
        $totalAmount = round($days * $dailyRate, 2);

        if ($paymentMethod === 'cash_at_pickup') {
            $bookingStatus = 'confirmed';
            $paymentStatus = 'pending';
            $paidAt        = null;
        } elseif ($demoOutcome === 'success') {
            $bookingStatus = 'confirmed';
            $paymentStatus = 'paid';
            $paidAt        = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
        } else {
            $bookingStatus = 'cancelled';
            $paymentStatus = 'failed';
            $paidAt        = null;
        }

        $bookingRef    = vr_generate_unique_booking_reference($pdo);
        $invoiceNumber = 'INV-' . $bookingRef;
        $txRef         = vr_generate_tx_reference();
        $cleanNotes    = mb_substr(trim($notes), 0, 500);

        $insBooking = $pdo->prepare(
            'INSERT INTO bookings
             (booking_reference, submission_token, invoice_number, user_id, vehicle_id, pickup_location_id, return_location_id,
              pickup_date, return_date, total_days, daily_rate, total_amount, booking_status, notes, cancelled_at)
             VALUES
             (:ref, :sub_tok, :inv_no, :uid, :vid, :ploc, :rloc, :pdate, :rdate, :days, :rate, :total, :bstatus, :notes, :cancelled_at)
             RETURNING booking_id'
        );
        $insBooking->execute([
            ':ref'          => $bookingRef,
            ':sub_tok'      => $submissionToken,
            ':inv_no'       => $invoiceNumber,
            ':uid'          => $userId,
            ':vid'          => $vehicleId,
            ':ploc'         => (int) $vehicle['location_id'],
            ':rloc'         => $returnLocationId,
            ':pdate'        => $pickupDate,
            ':rdate'        => $returnDate,
            ':days'         => $days,
            ':rate'         => $dailyRate,
            ':total'        => $totalAmount,
            ':bstatus'      => $bookingStatus,
            ':notes'        => $cleanNotes !== '' ? $cleanNotes : null,
            ':cancelled_at' => $bookingStatus === 'cancelled'
                ? (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s')
                : null,
        ]);

        $bookingId = (int) $insBooking->fetchColumn();

        $insPayment = $pdo->prepare(
            'INSERT INTO payments
             (booking_id, amount, payment_method, payment_status, transaction_reference, is_demo, paid_at)
             VALUES
             (:bid, :amt, :pmethod, :pstatus, :txref, 1, :paid_at)'
        );
        $insPayment->execute([
            ':bid'     => $bookingId,
            ':amt'     => $totalAmount,
            ':pmethod' => $paymentMethod,
            ':pstatus' => $paymentStatus,
            ':txref'   => $txRef,
            ':paid_at' => $paidAt,
        ]);

        if ($ownsTx) {
            $pdo->commit();
        }

        return [
            'success'           => true,
            'price_changed'     => false,
            'new_daily_rate'    => $dailyRate,
            'error'             => null,
            'booking_reference' => $bookingRef,
        ];
    } catch (Throwable $e) {
        if ($ownsTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Handle unique submission_token race condition cleanly (MySQL 23000 / PostgreSQL 23505)
        if ($e instanceof PDOException && in_array((string) $e->getCode(), ['23000', '23505'], true)) {
            $dup = $pdo->prepare('SELECT booking_reference FROM bookings WHERE submission_token = :tok AND user_id = :uid LIMIT 1');
            $dup->execute([':tok' => $submissionToken, ':uid' => $userId]);
            $ref = $dup->fetchColumn();
            if ($ref !== false) {
                return ['success' => true, 'price_changed' => false, 'new_daily_rate' => 0.0, 'error' => null, 'booking_reference' => (string) $ref];
            }
        }
        throw $e;
    }
}

/**
 * Fetch a single booking by reference with ownership enforcement.
 * When $requireOwnerId is non-null (customer), restricts strictly to that user_id.
 */
function vr_db_get_booking_by_reference(PDO $pdo, string $reference, ?int $requireOwnerId = null): ?array
{
    $ref = trim($reference);
    if ($ref === '') {
        return null;
    }

    $sql = "
        SELECT
            b.*,
            u.name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
            v.vehicle_name, v.brand, v.model, v.model_year, v.image, v.fuel_type, v.transmission, v.seating_capacity,
            c.category_name, c.slug AS category_slug,
            pl.location_name AS pickup_location_name, pl.city AS pickup_city, pl.address AS pickup_address, pl.phone AS pickup_phone,
            rl.location_name AS return_location_name, rl.city AS return_city, rl.address AS return_address,
            p.payment_id, p.payment_method, p.payment_status, p.transaction_reference, p.is_demo, p.paid_at
        FROM bookings b
        INNER JOIN users u ON u.user_id = b.user_id
        INNER JOIN vehicles v ON v.vehicle_id = b.vehicle_id
        INNER JOIN categories c ON c.category_id = v.category_id
        INNER JOIN locations pl ON pl.location_id = b.pickup_location_id
        INNER JOIN locations rl ON rl.location_id = b.return_location_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        WHERE b.booking_reference = :ref
    ";

    $params = [':ref' => $ref];
    if ($requireOwnerId !== null) {
        $sql .= ' AND b.user_id = :uid';
        $params[':uid'] = $requireOwnerId;
    }
    $sql .= ' LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();

    return $row ?: null;
}

/**
 * Fetch all bookings belonging to a customer with filter support ('all'|'upcoming'|'active'|'completed'|'cancelled').
 */
function vr_db_get_customer_bookings(PDO $pdo, int $userId, string $filter = 'all'): array
{
    $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    $filter = strtolower(trim($filter));
    if (!in_array($filter, ['all', 'upcoming', 'active', 'completed', 'cancelled'], true)) {
        $filter = 'all';
    }

    $where = ['b.user_id = :uid'];
    $params = [':uid' => $userId];

    if ($filter === 'upcoming') {
        $where[] = "b.booking_status = 'confirmed'";
    } elseif ($filter === 'active') {
        $where[] = "b.booking_status = 'active'";
    } elseif ($filter === 'completed') {
        $where[] = "b.booking_status = 'completed'";
    } elseif ($filter === 'cancelled') {
        $where[] = "b.booking_status IN ('cancelled', 'rejected')";
    }

    $whereSql = implode(' AND ', $where);

    $sql = "
        SELECT
            b.*,
            v.vehicle_name, v.brand, v.model, v.image,
            c.category_name,
            pl.location_name AS pickup_location_name, pl.city AS pickup_city,
            p.payment_method, p.payment_status, p.transaction_reference
        FROM bookings b
        INNER JOIN vehicles v ON v.vehicle_id = b.vehicle_id
        INNER JOIN categories c ON c.category_id = v.category_id
        INNER JOIN locations pl ON pl.location_id = b.pickup_location_id
        LEFT JOIN payments p ON p.booking_id = b.booking_id
        WHERE {$whereSql}
        ORDER BY b.created_at DESC, b.booking_id DESC
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Cancel a customer's own confirmed booking up to the day before pickup (Asia/Kolkata).
 * Updates payment status cleanly ('paid' -> 'refund_pending', 'pending' -> 'not_due').
 *
 * @return array{success: bool, message: string}
 */
function vr_cancel_customer_booking(PDO $pdo, int $bookingId, int $userId): array
{
    $todayKolkata = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
    $nowKolkata   = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            "SELECT b.booking_id, b.booking_reference, b.user_id, b.pickup_date, b.return_date, b.booking_status,
                    p.payment_id, p.payment_method, p.payment_status
             FROM bookings b
             LEFT JOIN payments p ON p.booking_id = b.booking_id
             WHERE b.booking_id = :bid
               AND b.user_id = :uid
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute([
            ':bid' => $bookingId,
            ':uid' => $userId,
        ]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Booking not found or not eligible for cancellation.'];
        }

        if (!vr_can_cancel_booking($row, $userId, $todayKolkata)) {
            $pdo->rollBack();
            return ['success' => false, 'message' => 'Only confirmed bookings scheduled for tomorrow or later can be cancelled.'];
        }

        $updBooking = $pdo->prepare(
            "UPDATE bookings
             SET booking_status = 'cancelled', cancelled_at = :cancelled_at
             WHERE booking_id = :bid AND user_id = :uid"
        );
        $updBooking->execute([
            ':cancelled_at' => $nowKolkata,
            ':bid'          => $bookingId,
            ':uid'          => $userId,
        ]);

        $paymentNote = '';
        if (!empty($row['payment_id'])) {
            $curPayStatus = strtolower((string) $row['payment_status']);
            if ($curPayStatus === 'paid') {
                $newPayStatus = 'refund_pending';
                $paymentNote  = ' Demo payment marked as Refund Pending (demo status only — no real funds were charged or refunded).';
            } elseif ($curPayStatus === 'pending') {
                $newPayStatus = 'not_due';
                $paymentNote  = ' Cash payment marked as Not Due.';
            } else {
                $newPayStatus = $curPayStatus;
            }

            if ($newPayStatus !== $curPayStatus) {
                $updPay = $pdo->prepare('UPDATE payments SET payment_status = :ps WHERE payment_id = :pid');
                $updPay->execute([':ps' => $newPayStatus, ':pid' => (int) $row['payment_id']]);
            }
        }

        $pdo->commit();
        return [
            'success' => true,
            'message' => 'Booking ' . $row['booking_reference'] . ' has been cancelled.' . $paymentNote,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
