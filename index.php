<?php
/**
 * VeloRent Homepage (Database-Driven Featured Vehicles, Categories & Locations)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/vehicle-repository.php';

$pageTitle       = 'VeloRent — Rent Cars, Bikes & Scooters Across Metro Hubs';
$pageDescription = 'Browse curated cars, motorcycles, and electric scooters across Bengaluru, Mumbai, New Delhi, Hyderabad, and Pune with transparent daily pricing.';
$activeNav       = 'home';

$categories       = [];
$locations        = [];
$featuredVehicles = [];
$dbLoadError      = '';

try {
    $pdo              = getDBConnection();
    $categories       = vr_db_get_categories($pdo);
    $locations        = vr_db_get_locations($pdo);
    $featuredVehicles = vr_db_get_featured_vehicles($pdo, 6);
} catch (Throwable $e) {
    vr_log_error('homepage_load', $e);
    $dbLoadError = 'Unable to load live fleet records from the database right now. Please ensure MySQL is running and velorent_db is imported.';
}

$todayKolkata = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');

require __DIR__ . '/includes/header.php';
?>

<section class="hero-section">
    <div class="container">
        <div class="hero-grid">
            <div class="hero-copy">
                <span class="hero-eyebrow">
                    <?= vr_icon('shield', 15) ?>
                    <span>Inspected Multi-Category Fleet</span>
                </span>
                <h1 class="hero-title">
                    Mobility engineered for <span>city streets</span> and open highways.
                </h1>
                <p class="hero-subtitle">
                    Reserve executive cars, touring motorcycles, and urban electric scooters across metro pickup hubs
                    with clear per-day pricing and zero hidden surcharges.
                </p>

                <div class="hero-cta-row">
                    <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-amber btn-lg">
                        <span>Explore Vehicles</span>
                        <?= vr_icon('arrow-right', 18) ?>
                    </a>
                    <a href="#how-it-works" class="btn btn-outline btn-lg">
                        <span>How It Works</span>
                    </a>
                </div>

                <ul class="hero-highlights">
                    <li><?= vr_icon('check-circle', 16) ?> <span>Cars, Bikes &amp; Scooters</span></li>
                    <li><?= vr_icon('check-circle', 16) ?> <span>Transparent ₹/day Rates</span></li>
                    <li><?= vr_icon('check-circle', 16) ?> <span><?= count($locations) > 0 ? count($locations) : '6' ?> Metro Pickup Hubs</span></li>
                </ul>
            </div>

            <div class="hero-visual">
                <img
                    src="<?= vr_e(vr_asset('images/hero-mobility.svg')) ?>"
                    alt="VeloRent multi-category fleet illustration showing a modern SUV, touring motorcycle, and electric scooter"
                >
            </div>
        </div>

        <div class="search-bar-wrapper" aria-label="Vehicle availability search">
            <form id="homeSearchForm" action="<?= vr_e(vr_url('customer/vehicles.php')) ?>" method="GET" novalidate>
                <div class="search-form-grid">
                    <div class="form-field">
                        <label for="homeCategory" class="form-label">
                            <?= vr_icon('tag', 14) ?>
                            <span>Category</span>
                        </label>
                        <select id="homeCategory" name="category" class="form-control">
                            <option value="all">All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= vr_e($cat['slug']) ?>">
                                    <?= vr_e($cat['category_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="homeLocation" class="form-label">
                            <?= vr_icon('map-pin', 14) ?>
                            <span>Pickup Location</span>
                        </label>
                        <select id="homeLocation" name="location" class="form-control">
                            <option value="all">All Metro Hubs</option>
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= (int) $loc['location_id'] ?>">
                                    <?= vr_e($loc['city'] . ' — ' . $loc['location_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="homePickupDate" class="form-label">
                            <?= vr_icon('calendar', 14) ?>
                            <span>Pickup Date</span>
                        </label>
                        <input type="date" id="homePickupDate" name="pickup_date" min="<?= vr_e($todayKolkata) ?>" class="form-control">
                    </div>

                    <div class="form-field">
                        <label for="homeReturnDate" class="form-label">
                            <?= vr_icon('calendar', 14) ?>
                            <span>Return Date</span>
                        </label>
                        <input type="date" id="homeReturnDate" name="return_date" min="<?= vr_e($todayKolkata) ?>" class="form-control">
                    </div>

                    <div class="search-submit-cell">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <?= vr_icon('search', 17) ?>
                            <span>Search</span>
                        </button>
                    </div>
                </div>

                <div id="homeSearchError" class="search-error-banner" role="alert" hidden></div>
            </form>
        </div>
    </div>
</section>

<?php if ($dbLoadError !== ''): ?>
    <section class="section" style="padding-bottom:0;">
        <div class="container">
            <div class="form-status-banner form-status-banner--error" role="alert">
                <?= vr_e($dbLoadError) ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<section class="section" id="categories">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="section-eyebrow">Fleet Categories</span>
                <h2 class="section-title">Choose the right format for your trip</h2>
                <p class="section-subtitle">
                    From seven-seat hybrid tourers to nimble electric scooters, each category is maintained to strict safety checklists.
                </p>
            </div>
            <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-outline">
                <span>Browse Full Catalog</span>
                <?= vr_icon('arrow-right', 16) ?>
            </a>
        </div>

        <?php if (!empty($categories)): ?>
            <div class="categories-grid">
                <?php foreach ($categories as $cat): ?>
                    <article class="category-card">
                        <div class="category-card-media">
                            <img
                                src="<?= vr_e(vr_url(vr_category_image_path((string) $cat['slug']))) ?>"
                                alt="<?= vr_e($cat['category_name'] . ' fleet category') ?>"
                                loading="lazy"
                            >
                        </div>
                        <div class="category-card-body">
                            <div class="category-card-top">
                                <h3><?= vr_e($cat['category_name']) ?></h3>
                                <span class="category-count"><?= (int) $cat['vehicle_count'] ?> Models</span>
                            </div>
                            <p><?= vr_e($cat['description']) ?></p>
                            <a href="<?= vr_e(vr_url('customer/vehicles.php?category=' . urlencode((string) $cat['slug']))) ?>" class="btn btn-primary btn-sm">
                                <span>Explore <?= vr_e($cat['category_name']) ?></span>
                                <?= vr_icon('arrow-right', 15) ?>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="section section--alt" id="featured-fleet">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="section-eyebrow">Featured Fleet</span>
                <h2 class="section-title">Popular vehicles ready across hubs</h2>
                <p class="section-subtitle">
                    Live fleet listings retrieved from MySQL showing specifications, pickup cities, and daily rates in Indian Rupees.
                </p>
            </div>
            <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-amber">
                <span>View All Vehicles</span>
                <?= vr_icon('arrow-right', 16) ?>
            </a>
        </div>

        <?php if (!empty($featuredVehicles)): ?>
            <div class="vehicles-grid">
                <?php foreach ($featuredVehicles as $vehicle): ?>
                    <?php require __DIR__ . '/includes/vehicle-card.php'; ?>
                <?php endforeach; ?>
            </div>
        <?php elseif ($dbLoadError === ''): ?>
            <div class="empty-state">
                <h3>No featured vehicles available right now</h3>
                <p>Explore the full catalog to view all active fleet listings.</p>
                <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-primary">Explore Vehicles</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<section class="section" id="how-it-works">
    <div class="container">
        <div class="section-header section-header--center">
            <span class="section-eyebrow">How It Works</span>
            <h2 class="section-title">From search to pickup in three straightforward steps</h2>
            <p class="section-subtitle">
                Designed to eliminate paperwork friction and keep booking clarity front and center.
            </p>
        </div>

        <div class="steps-grid">
            <article class="step-card">
                <span class="step-number">01</span>
                <h3>Choose a Vehicle</h3>
                <p>Compare cars, motorcycles, and scooters by category, transmission, seating, fuel type, and daily ₹ rate.</p>
            </article>
            <article class="step-card">
                <span class="step-number">02</span>
                <h3>Select Dates &amp; Hub</h3>
                <p>Pick your rental window and preferred city pickup location to verify real-time availability and estimated cost.</p>
            </article>
            <article class="step-card">
                <span class="step-number">03</span>
                <h3>Confirm Your Reservation</h3>
                <p>Review transparent daily charges, confirm your booking reference, and collect your inspected vehicle at the hub.</p>
            </article>
        </div>
    </div>
</section>

<section class="section section--alt" id="why-velorent">
    <div class="container">
        <div class="section-header section-header--center">
            <span class="section-eyebrow">Why Choose VeloRent</span>
            <h2 class="section-title">Built around reliability and clarity</h2>
        </div>

        <div class="benefits-grid">
            <article class="benefit-card">
                <span class="benefit-icon"><?= vr_icon('sliders', 20) ?></span>
                <h3>Wide Selection</h3>
                <p>Cars for intercity comfort, bikes for highway touring, and scooters for rapid urban commutes under one platform.</p>
            </article>
            <article class="benefit-card">
                <span class="benefit-icon"><?= vr_icon('tag', 20) ?></span>
                <h3>Transparent Pricing</h3>
                <p>Clear per-day ₹ tariffs displayed upfront with zero confusing tiers or surprise last-minute markups.</p>
            </article>
            <article class="benefit-card">
                <span class="benefit-icon"><?= vr_icon('clock', 20) ?></span>
                <h3>Easy Reservations</h3>
                <p>Fast filtering by hub, budget, and vehicle specs takes you from discovery to availability checks in seconds.</p>
            </article>
            <article class="benefit-card">
                <span class="benefit-icon"><?= vr_icon('map-pin', 20) ?></span>
                <h3>Convenient Pickup</h3>
                <p>Strategically positioned hubs across Bengaluru, Mumbai, New Delhi, Hyderabad, and Pune.</p>
            </article>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
