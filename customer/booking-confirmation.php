<?php
/**
 * VeloRent Booking Review, Demo Payment Selection & Transactional Confirmation
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/booking-repository.php';

requireCustomer();

$customerId = (int) $_SESSION['user_id'];
$pageTitle  = 'Booking Confirmation — VeloRent';
$activeNav  = 'bookings';
$extraJs    = ['booking.js'];

$savedRef     = trim((string) ($_GET['ref'] ?? ''));
$savedBooking = null;
$dbError      = '';

try {
    $pdo = getDBConnection();
} catch (Throwable $e) {
    vr_log_error('booking_confirmation_db', $e);
    $pdo     = null;
    $dbError = 'Unable to connect to the booking service right now. Please try again shortly.';
}

// ---------------------------------------------------------------------------
// Mode A: Display Saved Booking Summary (PRG destination ?ref=VR-...)
// ---------------------------------------------------------------------------
if ($pdo !== null && $savedRef !== '') {
    try {
        $savedBooking = vr_db_get_booking_by_reference($pdo, $savedRef, $customerId);
    } catch (Throwable $e) {
        vr_log_error('booking_confirmation_fetch', $e);
        $dbError = 'Unable to load your booking confirmation right now.';
    }

    require __DIR__ . '/../includes/header.php';
    ?>
    <section class="page-banner">
        <div class="container">
            <nav class="breadcrumb" aria-label="Breadcrumb">
                <a href="<?= vr_e(vr_url('index.php')) ?>">Home</a>
                <span aria-hidden="true">/</span>
                <a href="<?= vr_e(vr_url('customer/my-bookings.php')) ?>">My Bookings</a>
                <span aria-hidden="true">/</span>
                <span>Booking Summary</span>
            </nav>
            <h1><?= $savedBooking ? 'Booking Summary' : 'Booking Not Found' ?></h1>
            <p>Demo payment — no real money is charged.</p>
        </div>
    </section>

    <section class="catalog-section">
        <div class="container">
            <?php if ($dbError !== ''): ?>
                <div class="form-status-banner form-status-banner--error" role="alert"><?= vr_e($dbError) ?></div>
            <?php elseif (!$savedBooking): ?>
                <div class="empty-state">
                    <div class="empty-state-icon"><?= vr_icon('info', 24) ?></div>
                    <h2>Booking not found</h2>
                    <p>This booking reference does not exist or belongs to another account.</p>
                    <a href="<?= vr_e(vr_url('customer/my-bookings.php')) ?>" class="btn btn-primary">Go to My Bookings</a>
                </div>
            <?php else: ?>
                <?php
                $todayKolkata    = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
                $effectiveStatus = vr_effective_booking_status($savedBooking, $todayKolkata);
                $bMeta           = vr_booking_status_meta($effectiveStatus);
                $pMeta           = vr_payment_status_meta((string) ($savedBooking['payment_status'] ?? 'pending'));
                ?>
                <div class="phase-notice" role="status">
                    <?= vr_icon('info', 18) ?>
                    <div>
                        <strong>Demo payment — no real money is charged.</strong>
                        <?php if ($effectiveStatus === 'confirmed'): ?>
                            Your reservation is confirmed under reference <strong><?= vr_e($savedBooking['booking_reference']) ?></strong>.
                        <?php else: ?>
                            Demo payment simulation failed, so this booking was recorded as <strong>Cancelled</strong> and does not block the vehicle's calendar.
                        <?php endif; ?>
                    </div>
                </div>

                <div class="details-card">
                    <div class="dashboard-card-header">
                        <div>
                            <span class="spec-label">Booking Reference</span>
                            <h2 style="font-size:1.5rem;margin:0;"><?= vr_e($savedBooking['booking_reference']) ?></h2>
                        </div>
                        <div style="display:flex;flex-wrap:wrap;gap:0.5rem;">
                            <span class="status-badge <?= vr_e($bMeta['class']) ?>">Booking: <?= vr_e($bMeta['label']) ?></span>
                            <span class="status-badge <?= vr_e($pMeta['class']) ?>">Payment: <?= vr_e($pMeta['label']) ?></span>
                        </div>
                    </div>

                    <div class="specs-table-grid">
                        <div class="spec-item">
                            <span class="spec-label">Vehicle</span>
                            <span class="spec-value"><?= vr_e($savedBooking['vehicle_name']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Category</span>
                            <span class="spec-value"><?= vr_e($savedBooking['category_name']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Rental Dates</span>
                            <span class="spec-value"><?= vr_e($savedBooking['pickup_date']) ?> to <?= vr_e($savedBooking['return_date']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Duration</span>
                            <span class="spec-value"><?= (int) $savedBooking['total_days'] ?> <?= (int) $savedBooking['total_days'] === 1 ? 'Day' : 'Days' ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Price Per Day</span>
                            <span class="spec-value"><?= vr_e(vr_format_inr($savedBooking['daily_rate'])) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Total Amount</span>
                            <span class="spec-value" style="color:var(--color-primary);font-size:1.15rem;"><?= vr_e(vr_format_inr($savedBooking['total_amount'])) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Pickup Hub</span>
                            <span class="spec-value"><?= vr_e($savedBooking['pickup_city'] . ' — ' . $savedBooking['pickup_location_name']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Return Hub</span>
                            <span class="spec-value"><?= vr_e($savedBooking['return_city'] . ' — ' . $savedBooking['return_location_name']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Payment Method</span>
                            <span class="spec-value"><?= vr_e(vr_payment_method_label((string) ($savedBooking['payment_method'] ?? ''))) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Demo Transaction Ref</span>
                            <span class="spec-value"><?= vr_e($savedBooking['transaction_reference'] ?? '—') ?></span>
                        </div>
                    </div>

                    <div style="display:flex;flex-wrap:wrap;gap:0.75rem;margin-top:1.5rem;">
                        <a href="<?= vr_e(vr_url('customer/invoice.php?ref=' . urlencode((string) $savedBooking['booking_reference']))) ?>" class="btn btn-amber">
                            <span>View Printable Invoice</span>
                            <?= vr_icon('arrow-right', 16) ?>
                        </a>
                        <a href="<?= vr_e(vr_url('customer/my-bookings.php')) ?>" class="btn btn-primary">
                            <span>Go to My Bookings</span>
                        </a>
                        <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-outline">
                            <span>Browse More Vehicles</span>
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

// ---------------------------------------------------------------------------
// Mode B: Review Summary & Handle POST Confirmation
// ---------------------------------------------------------------------------
$rawVehicleId = $_POST['vehicle_id'] ?? $_GET['vehicle_id'] ?? '';
$vehicleId    = (is_string($rawVehicleId) && ctype_digit($rawVehicleId)) ? (int) $rawVehicleId : 0;
$pickupDate   = trim((string) ($_POST['pickup_date'] ?? $_GET['pickup_date'] ?? ''));
$returnDate   = trim((string) ($_POST['return_date'] ?? $_GET['return_date'] ?? ''));

$selectedReturnLoc = (int) ($_POST['return_location_id'] ?? 0);
$paymentMethod     = trim((string) ($_POST['payment_method'] ?? 'cash_at_pickup'));
$demoOutcome       = trim((string) ($_POST['demo_outcome'] ?? 'success'));
$notes             = trim((string) ($_POST['notes'] ?? ''));

$vehicle            = null;
$locations          = [];
$availabilityResult = null;
$formError          = '';
$priceChangedBanner = '';

if ($pdo !== null) {
    try {
        $vehicle   = vr_db_get_vehicle_by_id($pdo, $vehicleId);
        $locations = vr_db_get_locations($pdo);
        if ($vehicle !== null && $selectedReturnLoc <= 0) {
            $selectedReturnLoc = (int) $vehicle['location_id'];
        }
    } catch (Throwable $e) {
        vr_log_error('booking_review_load', $e);
        $dbError = 'Unable to load vehicle details for booking right now.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null && $vehicle !== null && $dbError === '') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $formError = 'Your form session expired or the security token was invalid. Please review and try again.';
    } else {
        $submittedToken = trim((string) ($_POST['submission_token'] ?? ''));
        if (!vr_consume_booking_submission_token($submittedToken, $customerId, $vehicleId, $pickupDate, $returnDate)) {
            // Check if a duplicate/refresh POST by this same customer already created a booking with this token
            if (preg_match('/^[a-f0-9]{48}$/', $submittedToken)) {
                try {
                    $dupStmt = $pdo->prepare('SELECT booking_reference FROM bookings WHERE submission_token = :tok AND user_id = :uid LIMIT 1');
                    $dupStmt->execute([':tok' => $submittedToken, ':uid' => $customerId]);
                    $existingRef = $dupStmt->fetchColumn();
                    if ($existingRef !== false) {
                        vr_redirect('customer/booking-confirmation.php?ref=' . urlencode((string) $existingRef));
                    }
                } catch (Throwable $e) {
                    vr_log_error('booking_dup_check', $e);
                }
            }
            $formError = 'This booking form was already submitted or expired. Please review the details below and confirm once.';
        } else {
            $expectedRateRaw = $_POST['expected_daily_rate'] ?? null;
            $expectedRate    = is_numeric($expectedRateRaw) ? (float) $expectedRateRaw : null;

            try {
                $txResult = vr_create_booking_transaction(
                    $pdo,
                    $customerId,
                    $vehicleId,
                    $pickupDate,
                    $returnDate,
                    $selectedReturnLoc,
                    $paymentMethod,
                    $demoOutcome,
                    $submittedToken,
                    $expectedRate,
                    $notes
                );

                if ($txResult['success'] && !empty($txResult['booking_reference'])) {
                    vr_redirect('customer/booking-confirmation.php?ref=' . urlencode((string) $txResult['booking_reference']));
                } elseif ($txResult['price_changed']) {
                    $priceChangedBanner = (string) $txResult['error'];
                    $vehicle = vr_db_get_vehicle_by_id($pdo, $vehicleId);
                } else {
                    $formError = (string) ($txResult['error'] ?? 'Could not complete your booking.');
                }
            } catch (Throwable $e) {
                vr_log_error('booking_create_tx', $e);
                $formError = 'A server error occurred while confirming your booking. No reservation was created.';
            }
        }
    }
}

if ($pdo !== null && $vehicle !== null && $dbError === '') {
    try {
        $availabilityResult = vr_check_vehicle_availability($pdo, $vehicle, $pickupDate, $returnDate);
    } catch (Throwable $e) {
        vr_log_error('booking_review_avail', $e);
        $dbError = 'Unable to verify vehicle availability right now.';
    }
}

$submissionToken = vr_issue_booking_submission_token($customerId, $vehicleId, $pickupDate, $returnDate);

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('index.php')) ?>">Home</a>
            <span aria-hidden="true">/</span>
            <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>">Explore Vehicles</a>
            <span aria-hidden="true">/</span>
            <span>Booking Confirmation</span>
        </nav>
        <h1>Review &amp; Confirm Reservation</h1>
        <p>Demo payment — no real money is charged. Review your dates, total tariff in ₹, and payment preference.</p>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <?php if ($dbError !== ''): ?>
            <div class="form-status-banner form-status-banner--error" role="alert"><?= vr_e($dbError) ?></div>
        <?php elseif (!$vehicle): ?>
            <div class="empty-state">
                <div class="empty-state-icon"><?= vr_icon('info', 24) ?></div>
                <h2>Vehicle not found</h2>
                <p>Select an active vehicle from the catalog to start a booking.</p>
                <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-primary">Explore Vehicles</a>
            </div>
        <?php elseif ($availabilityResult === null || !$availabilityResult['valid_dates'] || !$availabilityResult['available']): ?>
            <div class="form-status-banner form-status-banner--error" role="alert">
                <strong>Unable to Proceed:</strong>
                <?= vr_e($formError !== '' ? $formError : ($availabilityResult['message'] ?? 'Invalid dates or vehicle unavailable.')) ?>
            </div>
            <a href="<?= vr_e(vr_url('customer/vehicle-details.php?id=' . (int) $vehicle['vehicle_id'])) ?>" class="btn btn-outline">
                <?= vr_icon('arrow-left', 16) ?>
                <span>Choose Different Dates</span>
            </a>
        <?php else: ?>
            <div class="phase-notice" role="note">
                <?= vr_icon('info', 18) ?>
                <div>
                    <strong>Demo payment — no real money is charged.</strong>
                    Do not enter real card numbers, CVVs, or UPI PINs. Use the demo outcome selector below to test payment success or failure.
                </div>
            </div>

            <?php if ($priceChangedBanner !== ''): ?>
                <div class="form-status-banner form-status-banner--warning" role="alert">
                    <strong>Tariff Updated:</strong> <?= vr_e($priceChangedBanner) ?>
                </div>
            <?php endif; ?>

            <?php if ($formError !== ''): ?>
                <div class="form-status-banner form-status-banner--error" role="alert">
                    <?= vr_e($formError) ?>
                </div>
            <?php endif; ?>

            <div class="details-layout">
                <div class="details-card">
                    <h2>Payment &amp; Return Details</h2>
                    <form id="bookingConfirmForm" action="<?= vr_e(vr_url('customer/booking-confirmation.php')) ?>" method="POST" novalidate>
                        <?= csrfField() ?>
                        <input type="hidden" name="submission_token" value="<?= vr_e($submissionToken) ?>">
                        <input type="hidden" name="vehicle_id" value="<?= (int) $vehicle['vehicle_id'] ?>">
                        <input type="hidden" name="pickup_date" value="<?= vr_e($pickupDate) ?>">
                        <input type="hidden" name="return_date" value="<?= vr_e($returnDate) ?>">
                        <input type="hidden" name="expected_daily_rate" value="<?= vr_e((string) $availabilityResult['price_per_day']) ?>">

                        <div class="form-field" style="margin-bottom:var(--space-5);">
                            <label for="returnLocationSelect" class="form-label">Return Location</label>
                            <select id="returnLocationSelect" name="return_location_id" class="form-control">
                                <?php foreach ($locations as $loc): ?>
                                    <option value="<?= (int) $loc['location_id'] ?>" <?= (int) $loc['location_id'] === $selectedReturnLoc ? 'selected' : '' ?>>
                                        <?= vr_e($loc['city'] . ' — ' . $loc['location_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <fieldset class="payment-fieldset">
                            <legend class="form-label" style="margin-bottom:var(--space-3);">Select Payment Method (Demo)</legend>

                            <label class="payment-option-card">
                                <input type="radio" name="payment_method" value="cash_at_pickup" <?= $paymentMethod === 'cash_at_pickup' ? 'checked' : '' ?>>
                                <div>
                                    <strong>Cash at Pickup Hub</strong>
                                    <span>Booking is Confirmed immediately; payment stays Pending until pickup.</span>
                                </div>
                            </label>

                            <label class="payment-option-card">
                                <input type="radio" name="payment_method" value="demo_upi" <?= $paymentMethod === 'demo_upi' ? 'checked' : '' ?>>
                                <div>
                                    <strong>Demo UPI</strong>
                                    <span>Simulated UPI checkout — no UPI ID or PIN required.</span>
                                </div>
                            </label>

                            <label class="payment-option-card">
                                <input type="radio" name="payment_method" value="demo_card" <?= $paymentMethod === 'demo_card' ? 'checked' : '' ?>>
                                <div>
                                    <strong>Demo Card</strong>
                                    <span>Simulated card checkout — never enter real card numbers or CVV.</span>
                                </div>
                            </label>
                        </fieldset>

                        <div id="demoOutcomeGroup" class="demo-outcome-box" <?= $paymentMethod === 'cash_at_pickup' ? 'hidden' : '' ?>>
                            <span class="form-label" style="margin-bottom:var(--space-2);">Demo Payment Simulation Outcome (For Testing)</span>
                            <div class="demo-outcome-options">
                                <label class="demo-outcome-radio">
                                    <input type="radio" name="demo_outcome" value="success" <?= $demoOutcome === 'success' ? 'checked' : '' ?>>
                                    <span>Simulate Success (Booking: Confirmed, Payment: Paid)</span>
                                </label>
                                <label class="demo-outcome-radio">
                                    <input type="radio" name="demo_outcome" value="failure" <?= $demoOutcome === 'failure' ? 'checked' : '' ?>>
                                    <span>Simulate Failure (Booking: Cancelled, Payment: Failed)</span>
                                </label>
                            </div>
                        </div>

                        <div class="form-field" style="margin-top:var(--space-5);margin-bottom:var(--space-5);">
                            <label for="bookingNotes" class="form-label">Trip Notes (Optional)</label>
                            <textarea id="bookingNotes" name="notes" class="form-control" maxlength="500" placeholder="Optional pickup instructions or trip notes..."><?= vr_e($notes) ?></textarea>
                        </div>

                        <div style="display:flex;flex-wrap:wrap;gap:0.75rem;">
                            <button type="submit" id="confirmBookingBtn" class="btn btn-amber btn-lg">
                                <span><?= $priceChangedBanner !== '' ? 'Confirm Updated Total' : 'Confirm Reservation' ?></span>
                                <?= vr_icon('arrow-right', 17) ?>
                            </button>
                            <a href="<?= vr_e(vr_url('customer/vehicle-details.php?id=' . (int) $vehicle['vehicle_id'] . '&pickup_date=' . urlencode($pickupDate) . '&return_date=' . urlencode($returnDate))) ?>" class="btn btn-outline btn-lg">
                                <span>Back to Vehicle</span>
                            </a>
                        </div>
                    </form>
                </div>

                <aside class="booking-sidebar-card" aria-label="Booking cost summary">
                    <h2 style="font-size:1.2rem;margin-bottom:var(--space-4);">Reservation Summary</h2>

                    <div class="pickup-hub-box" style="margin-bottom:var(--space-4);">
                        <strong><?= vr_e($vehicle['vehicle_name']) ?></strong>
                        <span><?= vr_e($vehicle['category_name'] . ' · ' . $vehicle['fuel_type'] . ' · ' . $vehicle['transmission']) ?></span>
                        <span>Pickup: <?= vr_e($vehicle['city'] . ' — ' . $vehicle['location_name']) ?></span>
                    </div>

                    <div class="price-estimate-box" style="margin-top:0;">
                        <div class="price-estimate-row">
                            <span>Pickup date</span>
                            <strong><?= vr_e($pickupDate) ?></strong>
                        </div>
                        <div class="price-estimate-row">
                            <span>Return date</span>
                            <strong><?= vr_e($returnDate) ?></strong>
                        </div>
                        <div class="price-estimate-row">
                            <span>Rental duration</span>
                            <strong><?= (int) $availabilityResult['days'] ?> <?= (int) $availabilityResult['days'] === 1 ? 'day' : 'days' ?></strong>
                        </div>
                        <div class="price-estimate-row">
                            <span>Price per day</span>
                            <strong><?= vr_e(vr_format_inr($availabilityResult['price_per_day'])) ?></strong>
                        </div>
                        <div class="price-estimate-row price-estimate-row--total">
                            <span>Total payable</span>
                            <strong><?= vr_e(vr_format_inr($availabilityResult['estimated_total'])) ?></strong>
                        </div>
                        <p class="price-estimate-note">
                            Demo payment — no real money is charged. Final availability and price are locked inside a database transaction on confirmation.
                        </p>
                    </div>
                </aside>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
