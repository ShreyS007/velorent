<?php
/**
 * VeloRent About Page
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/vehicle-repository.php';

$pageTitle       = 'About VeloRent — Vehicle Rental & Intelligence Platform';
$pageDescription = 'Learn about VeloRent’s mission, multi-category fleet services, and demand-aware mobility operations.';
$activeNav       = 'about';

$categories = [];
$locations  = [];
try {
    $pdo        = getDBConnection();
    $categories = vr_db_get_categories($pdo, true);
    $locations  = vr_db_get_locations($pdo);
} catch (Throwable $e) {
    vr_log_error('about_load', $e);
}

require __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('index.php')) ?>">Home</a>
            <span aria-hidden="true">/</span>
            <span>About</span>
        </nav>
        <h1>About VeloRent</h1>
        <p>
            A unified vehicle rental and demand intelligence platform engineered to make urban and intercity mobility reliable, transparent, and well-maintained.
        </p>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="prose-grid">
            <article class="info-panel">
                <span class="section-eyebrow">Introduction</span>
                <h2>One platform for cars, bikes, and scooters</h2>
                <p style="color:var(--color-text-secondary);">
                    VeloRent was designed to bridge everyday urban commuting and weekend highway travel under a single, structured rental experience.
                    Instead of switching across separate providers for four-wheelers, motorcycles, and scooters, customers can compare real specifications,
                    pickup hubs, and daily ₹ tariffs in one place.
                </p>
                <p style="color:var(--color-text-secondary);margin-bottom:0;">
                    Behind the customer catalog, VeloRent pairs a normalized MySQL fleet ledger with maintenance tracking and machine-learning-based
                    rental demand insights so administrators can plan fleet readiness responsibly.
                </p>
            </article>

            <article class="info-panel">
                <span class="section-eyebrow">Project Objectives</span>
                <h2>Core engineering &amp; service goals</h2>
                <ul class="info-list">
                    <li>
                        <?= vr_icon('check-circle', 18) ?>
                        <span>Provide fast vehicle discovery across <?= count($categories) ?> core categories and <?= count($locations) ?> pickup hubs.</span>
                    </li>
                    <li>
                        <?= vr_icon('check-circle', 18) ?>
                        <span>Guarantee transaction-safe reservation integrity with zero double-bookings once backend workflows activate in Phase 3.</span>
                    </li>
                    <li>
                        <?= vr_icon('check-circle', 18) ?>
                        <span>Maintain rigorous vehicle inspection and preventive maintenance records alongside customer reviews.</span>
                    </li>
                    <li>
                        <?= vr_icon('check-circle', 18) ?>
                        <span>Support data-driven fleet forecasting through transparent analytics and a dedicated Python Scikit-learn module.</span>
                    </li>
                </ul>
            </article>
        </div>
    </div>
</section>

<section class="section section--alt">
    <div class="container">
        <div class="section-header">
            <div>
                <span class="section-eyebrow">Our Services</span>
                <h2 class="section-title">Mobility tailored to every distance</h2>
            </div>
            <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-amber">
                <span>Explore Fleet</span>
                <?= vr_icon('arrow-right', 16) ?>
            </a>
        </div>

        <div class="categories-grid">
            <?php foreach ($categories as $cat): ?>
                <article class="step-card">
                    <span class="step-number">0<?= (int) $cat['category_id'] ?></span>
                    <h3><?= vr_e($cat['category_name']) ?></h3>
                    <p><?= vr_e($cat['description']) ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-header section-header--center">
            <span class="section-eyebrow">Why Choose VeloRent</span>
            <h2 class="section-title">Designed for trust and clarity</h2>
        </div>

        <div class="benefits-grid">
            <article class="benefit-card">
                <span class="benefit-icon"><?= vr_icon('shield', 20) ?></span>
                <h3>Inspected Fleet</h3>
                <p>Vehicles undergoing service are clearly flagged In Maintenance and excluded from active bookings.</p>
            </article>
            <article class="benefit-card">
                <span class="benefit-icon"><?= vr_icon('tag', 20) ?></span>
                <h3>Upfront Daily Tariffs</h3>
                <p>Every listing displays exact ₹/day pricing, fuel type, transmission, and seating details upfront.</p>
            </article>
            <article class="benefit-card">
                <span class="benefit-icon"><?= vr_icon('map-pin', 20) ?></span>
                <h3>Metro Hub Network</h3>
                <p>Convenient hubs in Bengaluru, Mumbai, New Delhi, Hyderabad, and Pune with airport desk coverage.</p>
            </article>
            <article class="benefit-card">
                <span class="benefit-icon"><?= vr_icon('clock', 20) ?></span>
                <h3>Streamlined Pickup</h3>
                <p>Consistent documentation and verified pickup/return locations reduce counter wait times.</p>
            </article>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
