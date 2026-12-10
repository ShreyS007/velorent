<?php
/**
 * VeloRent Vehicle Details, Server-Side Availability Check & Rental Price Estimate
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/vehicle-repository.php';

startSecureSession();

$rawId     = $_GET['id'] ?? '';
$vehicleId = (is_string($rawId) && ctype_digit($rawId)) ? (int) $rawId : 0;

$vehicle         = null;
$similarVehicles = [];
$dbError         = '';

try {
    $pdo     = getDBConnection();
    $vehicle = vr_db_get_vehicle_by_id($pdo, $vehicleId);
    if ($vehicle !== null) {
        $similarVehicles = vr_db_get_similar_vehicles($pdo, (int) $vehicle['category_id'], (int) $vehicle['vehicle_id'], 3);
    }
} catch (Throwable $e) {
    vr_log_error('vehicle_details', $e);
    $dbError = 'Unable to load vehicle details right now. Please try again shortly.';
}

$activeNav = 'vehicles';

if ($dbError === '' && $vehicle === null) {
    http_response_code(404);
    $pageTitle       = 'Vehicle Not Found — VeloRent';
    $pageDescription = 'The requested vehicle could not be found in the VeloRent fleet.';
    require __DIR__ . '/../includes/header.php';
    ?>
    <section class="catalog-section">
        <div class="container">
            <div class="empty-state">
                <div class="empty-state-icon">
                    <?= vr_icon('info', 26) ?>
                </div>
                <h1>Vehicle not found</h1>
                <p>
                    The vehicle ID provided is missing, invalid, or no longer active in our fleet.
                </p>
                <div style="display:flex;gap:0.75rem;justify-content:center;flex-wrap:wrap;">
                    <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-primary">
                        <?= vr_icon('arrow-left', 16) ?>
                        <span>Browse All Vehicles</span>
                    </a>
                    <a href="<?= vr_e(vr_url('index.php')) ?>" class="btn btn-ghost">Return Home</a>
                </div>
            </div>
        </div>
    </section>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

if ($dbError !== '') {
    $pageTitle = 'Vehicle Details — VeloRent';
    require __DIR__ . '/../includes/header.php';
    ?>
    <section class="catalog-section">
        <div class="container">
            <div class="form-status-banner form-status-banner--error" role="alert">
                <?= vr_e($dbError) ?>
            </div>
            <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-outline">
                <?= vr_icon('arrow-left', 16) ?>
                <span>Back to Fleet</span>
            </a>
        </div>
    </section>
    <?php
    require __DIR__ . '/../includes/footer.php';
    exit;
}

$pickupInput      = trim((string) ($_GET['pickup_date'] ?? ''));
$returnInput      = trim((string) ($_GET['return_date'] ?? ''));
$checkRequested   = isset($_GET['check_availability']) && (string) $_GET['check_availability'] === '1';

$loggedIn   = isLoggedIn();
$userRole   = currentUserRole();
$isCustomer = $loggedIn && $userRole === 'customer';
$isAdmin    = $loggedIn && $userRole === 'admin';

// Guests checking availability must sign in as customers first, then return to this vehicle with chosen dates
if ($checkRequested && !$loggedIn) {
    $returnParams = ['id' => (int) $vehicle['vehicle_id']];
    if ($pickupInput !== '') {
        $returnParams['pickup_date'] = $pickupInput;
    }
    if ($returnInput !== '') {
        $returnParams['return_date'] = $returnInput;
    }
    $returnParams['check_availability'] = '1';

    $safeTarget = vr_sanitize_internal_redirect('customer/vehicle-details.php?' . http_build_query($returnParams));
    $_SESSION['flash_notice'] = [
        'type'    => 'info',
        'message' => 'Please sign in as a customer to check live date availability and rental pricing.',
    ];
    $loginUrl = 'login.php' . ($safeTarget !== null ? '?redirect=' . urlencode($safeTarget) : '');
    vr_redirect($loginUrl);
}

$availabilityResult = null;
$roleNotice         = '';

if ($checkRequested && $isAdmin) {
    $roleNotice = 'Availability checks and customer reservations require a customer account. You are currently signed in as an administrator.';
} elseif ($isCustomer && ($checkRequested || ($pickupInput !== '' && $returnInput !== ''))) {
    try {
        $availabilityResult = vr_check_vehicle_availability($pdo, $vehicle, $pickupInput, $returnInput);
    } catch (Throwable $e) {
        vr_log_error('availability_check', $e);
        $availabilityResult = [
            'valid_dates'     => false,
            'available'       => false,
            'conflict_type'   => 'error',
            'message'         => 'Unable to verify availability right now. Please try again shortly.',
            'days'            => 0,
            'price_per_day'   => (float) $vehicle['price_per_day'],
            'estimated_total' => 0.0,
        ];
    }
}

$todayKolkata = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$pageTitle       = $vehicle['vehicle_name'] . ' — VeloRent';
$pageDescription = (string) $vehicle['description'];

$statusMeta  = vr_status_meta((string) $vehicle['status']);
$imageUrl    = vr_vehicle_image_url((string) $vehicle['image']);
$fallbackUrl = vr_vehicle_image_url('assets/images/vehicles/default-vehicle.jpg');
$isCar       = strtolower((string) $vehicle['category_slug']) === 'cars';

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('index.php')) ?>">Home</a>
            <span aria-hidden="true">/</span>
            <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>">Explore Vehicles</a>
            <span aria-hidden="true">/</span>
            <a href="<?= vr_e(vr_url('customer/vehicles.php?category=' . urlencode((string) $vehicle['category_slug']))) ?>">
                <?= vr_e($vehicle['category_name']) ?>
            </a>
            <span aria-hidden="true">/</span>
            <span><?= vr_e($vehicle['vehicle_name']) ?></span>
        </nav>

        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:1rem;">
            <div>
                <h1><?= vr_e($vehicle['vehicle_name']) ?></h1>
                <p><?= vr_e($vehicle['brand'] . ' ' . $vehicle['model'] . ' (' . (int) $vehicle['model_year'] . ')') ?></p>
            </div>
            <span class="status-badge <?= vr_e($statusMeta['class']) ?>">
                <?= vr_e($statusMeta['label']) ?>
            </span>
        </div>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <div class="details-layout">
            <div>
                <div class="details-gallery">
                    <img
                        src="<?= vr_e($imageUrl) ?>"
                        alt="<?= vr_e($vehicle['brand'] . ' ' . $vehicle['vehicle_name']) ?>"
                        onerror="this.onerror=null;this.src='<?= vr_e($fallbackUrl) ?>';"
                    >
                </div>

                <div class="details-card">
                    <h2>Vehicle Overview</h2>
                    <p style="margin-bottom:0;color:var(--color-text-secondary);">
                        <?= vr_e($vehicle['description']) ?>
                    </p>
                </div>

                <div class="details-card">
                    <h2>Technical Specifications</h2>
                    <div class="specs-table-grid">
                        <div class="spec-item">
                            <span class="spec-label">Category</span>
                            <span class="spec-value"><?= vr_e($vehicle['category_name']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Brand &amp; Model</span>
                            <span class="spec-value"><?= vr_e($vehicle['brand'] . ' ' . $vehicle['model']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Fuel / Powertrain</span>
                            <span class="spec-value"><?= vr_e($vehicle['fuel_type']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Transmission</span>
                            <span class="spec-value"><?= vr_e($vehicle['transmission']) ?></span>
                        </div>
                        <?php if ($isCar || (int) $vehicle['seating_capacity'] > 0): ?>
                            <div class="spec-item">
                                <span class="spec-label">Seating Capacity</span>
                                <span class="spec-value"><?= (int) $vehicle['seating_capacity'] ?> <?= (int) $vehicle['seating_capacity'] === 1 ? 'Person' : 'Persons' ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="spec-item">
                            <span class="spec-label">Model Year</span>
                            <span class="spec-value"><?= (int) $vehicle['model_year'] ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Current Fleet Status</span>
                            <span class="spec-value"><?= vr_e($statusMeta['label']) ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <aside class="booking-sidebar-card" aria-label="Availability check and rental estimate">
                <div class="details-price-header">
                    <div>
                        <span class="spec-label">Daily Tariff</span>
                        <div class="details-price-amount"><?= vr_e(vr_format_inr($vehicle['price_per_day'])) ?></div>
                    </div>
                    <span style="color:var(--color-text-muted);font-size:0.9rem;">per day</span>
                </div>

                <div class="pickup-hub-box">
                    <strong><?= vr_icon('map-pin', 15) ?> Pickup Hub: <?= vr_e($vehicle['location_name']) ?> (<?= vr_e($vehicle['city']) ?>)</strong>
                    <span><?= vr_e($vehicle['address']) ?></span>
                    <?php if (!empty($vehicle['hub_phone'])): ?>
                        <span>Hub Desk: <?= vr_e($vehicle['hub_phone']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="availability-panel">
                    <h2 style="font-size:1.15rem;margin-bottom:var(--space-2);">Check Availability</h2>
                    <p style="font-size:0.875rem;color:var(--color-text-secondary);margin-bottom:var(--space-4);">
                        Select your pickup and return dates (IST) to verify live booking and maintenance conflicts.
                    </p>

                    <?php if (!$loggedIn): ?>
                        <div class="phase-notice" style="margin-bottom:var(--space-4);">
                            <?= vr_icon('lock', 17) ?>
                            <div>
                                Customer sign-in is required to run an availability check. Submitting dates will take you to login and return you here automatically.
                            </div>
                        </div>
                    <?php elseif ($roleNotice !== ''): ?>
                        <div class="form-status-banner form-status-banner--warning" role="alert">
                            <?= vr_e($roleNotice) ?>
                        </div>
                    <?php endif; ?>

                    <form id="availabilityCheckForm" action="<?= vr_e(vr_url('customer/vehicle-details.php')) ?>" method="GET" novalidate>
                        <input type="hidden" name="id" value="<?= (int) $vehicle['vehicle_id'] ?>">
                        <input type="hidden" name="check_availability" value="1">

                        <div class="availability-dates-grid">
                            <div class="form-field">
                                <label for="availPickupDate" class="form-label">Pickup Date</label>
                                <input
                                    type="date"
                                    id="availPickupDate"
                                    name="pickup_date"
                                    min="<?= vr_e($todayKolkata) ?>"
                                    class="form-control"
                                    value="<?= vr_e($pickupInput) ?>"
                                    required
                                >
                            </div>

                            <div class="form-field">
                                <label for="availReturnDate" class="form-label">Return Date</label>
                                <input
                                    type="date"
                                    id="availReturnDate"
                                    name="return_date"
                                    min="<?= vr_e($todayKolkata) ?>"
                                    class="form-control"
                                    value="<?= vr_e($returnInput) ?>"
                                    required
                                >
                            </div>
                        </div>

                        <button type="submit" class="btn btn-amber btn-lg btn-block" style="margin-top:var(--space-4);">
                            <?= vr_icon('calendar', 17) ?>
                            <span>Check Availability</span>
                        </button>
                    </form>

                    <?php if ($availabilityResult !== null): ?>
                        <div class="availability-result" aria-live="polite">
                            <?php if (!$availabilityResult['valid_dates']): ?>
                                <div class="form-status-banner form-status-banner--error" role="alert" style="margin-top:var(--space-4);margin-bottom:0;">
                                    <?= vr_e($availabilityResult['message']) ?>
                                </div>
                            <?php elseif ($availabilityResult['available']): ?>
                                <div class="form-status-banner form-status-banner--success" role="status" style="margin-top:var(--space-4);">
                                    <strong><?= vr_icon('check-circle', 16) ?> Available</strong>
                                    <p style="margin:4px 0 0;"><?= vr_e($availabilityResult['message']) ?></p>
                                </div>

                                <div class="price-estimate-box">
                                    <div class="price-estimate-row">
                                        <span>Price per day</span>
                                        <strong><?= vr_e(vr_format_inr($availabilityResult['price_per_day'])) ?></strong>
                                    </div>
                                    <div class="price-estimate-row">
                                        <span>Rental duration</span>
                                        <strong><?= (int) $availabilityResult['days'] ?> <?= (int) $availabilityResult['days'] === 1 ? 'day' : 'days' ?></strong>
                                    </div>
                                    <div class="price-estimate-row price-estimate-row--total">
                                        <span>Estimated total</span>
                                        <strong><?= vr_e(vr_format_inr($availabilityResult['estimated_total'])) ?></strong>
                                    </div>
                                    <p class="price-estimate-note">
                                        Calculated server-side from current database tariff.
                                    </p>
                                    <?php
                                    $proceedUrl = vr_url('customer/booking-confirmation.php?' . http_build_query([
                                        'vehicle_id'  => (int) $vehicle['vehicle_id'],
                                        'pickup_date' => $pickupInput,
                                        'return_date' => $returnInput,
                                    ]));
                                    ?>
                                    <a href="<?= vr_e($proceedUrl) ?>" class="btn btn-primary btn-block" style="margin-top:var(--space-3);">
                                        <span>Proceed to Booking Confirmation</span>
                                        <?= vr_icon('arrow-right', 16) ?>
                                    </a>
                                </div>
                            <?php else: ?>
                                <div class="form-status-banner form-status-banner--error" role="alert" style="margin-top:var(--space-4);margin-bottom:0;">
                                    <strong>Unavailable</strong>
                                    <p style="margin:4px 0 0;"><?= vr_e($availabilityResult['message']) ?></p>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-outline btn-block" style="margin-top:var(--space-4);">
                    <?= vr_icon('arrow-left', 16) ?>
                    <span>Back to Vehicle Catalog</span>
                </a>
            </aside>
        </div>

        <?php if (!empty($similarVehicles)): ?>
            <div style="margin-top:4rem;">
                <div class="section-header">
                    <div>
                        <span class="section-eyebrow">More in <?= vr_e($vehicle['category_name']) ?></span>
                        <h2 class="section-title">Similar vehicles in the fleet</h2>
                    </div>
                </div>
                <div class="vehicles-grid">
                    <?php foreach ($similarVehicles as $vehicle): ?>
                        <?php require __DIR__ . '/../includes/vehicle-card.php'; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
