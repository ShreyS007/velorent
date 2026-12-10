<?php
/**
 * VeloRent Reusable Vehicle Card Component
 *
 * Expects $vehicle (array) to be defined before inclusion.
 * Optional $cardDateQuery (array with 'pickup_date', 'return_date') appends dates to View Details URL.
 */

declare(strict_types=1);

if (!isset($vehicle) || !is_array($vehicle)) {
    return;
}

$statusMeta = vr_status_meta((string) ($vehicle['status'] ?? 'available'));
$detailsQuery = ['id' => (int) $vehicle['vehicle_id']];
if (!empty($cardDateQuery['pickup_date']) && !empty($cardDateQuery['return_date'])) {
    $detailsQuery['pickup_date'] = (string) $cardDateQuery['pickup_date'];
    $detailsQuery['return_date'] = (string) $cardDateQuery['return_date'];
}
$detailsUrl  = vr_url('customer/vehicle-details.php?' . http_build_query($detailsQuery));
$imageUrl    = vr_vehicle_image_url((string) ($vehicle['image'] ?? 'assets/images/vehicles/default-vehicle.jpg'));
$fallbackUrl = vr_vehicle_image_url('assets/images/vehicles/default-vehicle.jpg');
$isCar       = strtolower((string) ($vehicle['category_slug'] ?? '')) === 'cars';
?>
<article
    class="vehicle-card"
    data-vehicle-id="<?= (int) $vehicle['vehicle_id'] ?>"
>
    <a href="<?= vr_e($detailsUrl) ?>" class="vehicle-card-media" tabindex="-1" aria-hidden="true">
        <img
            src="<?= vr_e($imageUrl) ?>"
            alt="<?= vr_e((string) $vehicle['brand'] . ' ' . (string) $vehicle['vehicle_name'] . ' (' . (string) $vehicle['category_name'] . ')') ?>"
            loading="lazy"
            onerror="this.onerror=null;this.src='<?= vr_e($fallbackUrl) ?>';"
        >
        <span class="vehicle-category-chip"><?= vr_e((string) $vehicle['category_name']) ?></span>
        <span class="status-badge <?= vr_e($statusMeta['class']) ?>"><?= vr_e($statusMeta['label']) ?></span>
    </a>

    <div class="vehicle-card-body">
        <div class="vehicle-card-meta-top">
            <span class="vehicle-brand"><?= vr_e((string) $vehicle['brand'] . ' ' . (string) $vehicle['model']) ?> &middot; <?= (int) $vehicle['model_year'] ?></span>
            <span class="vehicle-city">
                <?= vr_icon('map-pin', 14) ?>
                <span><?= vr_e((string) $vehicle['city']) ?></span>
            </span>
        </div>

        <h3 class="vehicle-card-title">
            <a href="<?= vr_e($detailsUrl) ?>"><?= vr_e((string) $vehicle['vehicle_name']) ?></a>
        </h3>

        <ul class="vehicle-specs-row" aria-label="Vehicle specifications">
            <li>
                <?= vr_icon('fuel', 14) ?>
                <span><?= vr_e((string) $vehicle['fuel_type']) ?></span>
            </li>
            <li>
                <?= vr_icon('settings', 14) ?>
                <span><?= vr_e((string) $vehicle['transmission']) ?></span>
            </li>
            <?php if ($isCar || (int) $vehicle['seating_capacity'] > 0): ?>
                <li>
                    <?= vr_icon('users', 14) ?>
                    <span><?= (int) $vehicle['seating_capacity'] ?> <?= (int) $vehicle['seating_capacity'] === 1 ? 'Seat' : 'Seats' ?></span>
                </li>
            <?php endif; ?>
        </ul>

        <div class="vehicle-card-footer">
            <div class="vehicle-price">
                <strong><?= vr_e(vr_format_inr($vehicle['price_per_day'])) ?></strong>
                <span>/ day</span>
            </div>
            <a href="<?= vr_e($detailsUrl) ?>" class="btn btn-primary btn-sm">
                <span>View Details</span>
                <?= vr_icon('arrow-right', 15) ?>
            </a>
        </div>
    </div>
</article>
