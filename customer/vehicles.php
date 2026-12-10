<?php
/**
 * VeloRent Vehicle Discovery, Search, Filtering & Pagination (MySQL PDO)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/vehicle-repository.php';

$pageTitle       = 'Explore Vehicles — VeloRent';
$pageDescription = 'Search and filter VeloRent cars, bikes, and scooters using live fleet records from MySQL.';
$activeNav       = 'vehicles';
$extraJs         = ['vehicles.js'];

$categories = [];
$locations  = [];
$dbError    = '';
$searchData = [
    'vehicles'    => [],
    'total'       => 0,
    'page'        => 1,
    'per_page'    => 12,
    'total_pages' => 1,
    'date_error'  => null,
    'filters'     => [
        'q'            => '',
        'category'     => 'all',
        'location'     => 'all',
        'min_price'    => '',
        'max_price'    => '',
        'fuel_type'    => 'all',
        'transmission' => 'all',
        'status'       => 'all',
        'sort'         => 'featured',
        'pickup_date'  => '',
        'return_date'  => '',
    ],
];

try {
    $pdo        = getDBConnection();
    $categories = vr_db_get_categories($pdo);
    $locations  = vr_db_get_locations($pdo);
    $searchData = vr_db_search_vehicles($pdo, $_GET, 12);
} catch (Throwable $e) {
    vr_log_error('vehicles_listing', $e);
    $dbError = 'Unable to retrieve vehicles from the database right now. Please try again shortly.';
}

$filters      = $searchData['filters'];
$vehicles     = $searchData['vehicles'];
$totalResults = (int) $searchData['total'];
$currentPage  = (int) $searchData['page'];
$totalPages   = (int) $searchData['total_pages'];
$dateError    = $searchData['date_error'];

$todayKolkata = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');

$cardDateQuery = [];
if ($dateError === null && $filters['pickup_date'] !== '' && $filters['return_date'] !== '') {
    $cardDateQuery = [
        'pickup_date' => $filters['pickup_date'],
        'return_date' => $filters['return_date'],
    ];
}

// Helper to build pagination URLs preserving all active filters
$buildPageUrl = static function (int $targetPage) use ($filters): string {
    $query = ['page' => $targetPage];
    foreach ($filters as $key => $val) {
        if ($val !== '' && $val !== 'all' && !($key === 'sort' && $val === 'featured')) {
            $query[$key] = $val;
        }
    }
    return vr_url('customer/vehicles.php?' . http_build_query($query));
};

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('index.php')) ?>">Home</a>
            <span aria-hidden="true">/</span>
            <span>Explore Vehicles</span>
        </nav>
        <h1>Explore Our Mobility Fleet</h1>
        <p>
            Search and filter cars, motorcycles, and scooters by model, category, hub, tariff range, powertrain, and rental dates.
        </p>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <?php if ($dbError !== ''): ?>
            <div class="form-status-banner form-status-banner--error" role="alert">
                <?= vr_e($dbError) ?>
            </div>
        <?php endif; ?>

        <?php if ($dateError !== null): ?>
            <div class="form-status-banner form-status-banner--warning" role="alert">
                <strong>Date Filter Notice:</strong> <?= vr_e($dateError) ?> Showing fleet results without date filtering.
            </div>
        <?php endif; ?>

        <div class="filter-panel">
            <form id="catalogFilterForm" action="<?= vr_e(vr_url('customer/vehicles.php')) ?>" method="GET" novalidate>
                <input type="hidden" name="page" id="filterPage" value="1">

                <div class="filter-grid filter-grid--expanded">
                    <div class="form-field">
                        <label for="filterSearch" class="form-label">Name or Model</label>
                        <input
                            type="search"
                            id="filterSearch"
                            name="q"
                            class="form-control"
                            placeholder="e.g. Creta, Duke, Activa..."
                            value="<?= vr_e($filters['q']) ?>"
                        >
                    </div>

                    <div class="form-field">
                        <label for="filterCategory" class="form-label">Category</label>
                        <select id="filterCategory" name="category" class="form-control">
                            <option value="all" <?= $filters['category'] === 'all' ? 'selected' : '' ?>>All Categories</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= vr_e($cat['slug']) ?>" <?= $filters['category'] === strtolower((string) $cat['slug']) ? 'selected' : '' ?>>
                                    <?= vr_e($cat['category_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="filterLocation" class="form-label">Location</label>
                        <select id="filterLocation" name="location" class="form-control">
                            <option value="all" <?= $filters['location'] === 'all' ? 'selected' : '' ?>>All Locations</option>
                            <?php foreach ($locations as $loc): ?>
                                <option value="<?= (int) $loc['location_id'] ?>" <?= (string) $loc['location_id'] === $filters['location'] ? 'selected' : '' ?>>
                                    <?= vr_e($loc['city'] . ' — ' . $loc['location_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="filterMinPrice" class="form-label">Min ₹ / Day</label>
                        <input
                            type="number"
                            id="filterMinPrice"
                            name="min_price"
                            class="form-control"
                            min="0"
                            step="50"
                            placeholder="e.g. 500"
                            value="<?= vr_e($filters['min_price']) ?>"
                        >
                    </div>

                    <div class="form-field">
                        <label for="filterMaxPrice" class="form-label">Max ₹ / Day</label>
                        <input
                            type="number"
                            id="filterMaxPrice"
                            name="max_price"
                            class="form-control"
                            min="0"
                            step="50"
                            placeholder="e.g. 4000"
                            value="<?= vr_e($filters['max_price']) ?>"
                        >
                    </div>

                    <div class="form-field">
                        <label for="filterFuel" class="form-label">Fuel Type</label>
                        <select id="filterFuel" name="fuel_type" class="form-control">
                            <option value="all" <?= $filters['fuel_type'] === 'all' ? 'selected' : '' ?>>All Fuels</option>
                            <?php foreach (VR_ALLOWED_FUEL_TYPES as $fuel): ?>
                                <option value="<?= vr_e($fuel) ?>" <?= $filters['fuel_type'] === $fuel ? 'selected' : '' ?>>
                                    <?= vr_e($fuel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="filterTransmission" class="form-label">Transmission</label>
                        <select id="filterTransmission" name="transmission" class="form-control">
                            <option value="all" <?= $filters['transmission'] === 'all' ? 'selected' : '' ?>>All Transmissions</option>
                            <?php foreach (VR_ALLOWED_TRANSMISSIONS as $trans): ?>
                                <option value="<?= vr_e($trans) ?>" <?= $filters['transmission'] === $trans ? 'selected' : '' ?>>
                                    <?= vr_e($trans) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="filterStatus" class="form-label">Status</label>
                        <select id="filterStatus" name="status" class="form-control">
                            <option value="all" <?= $filters['status'] === 'all' ? 'selected' : '' ?>>All Active Statuses</option>
                            <option value="available" <?= $filters['status'] === 'available' ? 'selected' : '' ?>>Available</option>
                            <option value="rented" <?= $filters['status'] === 'rented' ? 'selected' : '' ?>>Rented</option>
                            <option value="maintenance" <?= $filters['status'] === 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="filterPickupDate" class="form-label">Pickup Date</label>
                        <input
                            type="date"
                            id="filterPickupDate"
                            name="pickup_date"
                            min="<?= vr_e($todayKolkata) ?>"
                            class="form-control"
                            value="<?= vr_e($filters['pickup_date']) ?>"
                        >
                    </div>

                    <div class="form-field">
                        <label for="filterReturnDate" class="form-label">Return Date</label>
                        <input
                            type="date"
                            id="filterReturnDate"
                            name="return_date"
                            min="<?= vr_e($todayKolkata) ?>"
                            class="form-control"
                            value="<?= vr_e($filters['return_date']) ?>"
                        >
                    </div>

                    <div class="form-field">
                        <label for="filterSort" class="form-label">Sort By</label>
                        <select id="filterSort" name="sort" class="form-control">
                            <option value="featured" <?= $filters['sort'] === 'featured' ? 'selected' : '' ?>>Featured First</option>
                            <option value="price_asc" <?= $filters['sort'] === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                            <option value="price_desc" <?= $filters['sort'] === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                            <option value="name_asc" <?= $filters['sort'] === 'name_asc' ? 'selected' : '' ?>>Name: A to Z</option>
                            <option value="newest" <?= $filters['sort'] === 'newest' ? 'selected' : '' ?>>Recently Added</option>
                        </select>
                    </div>

                    <div class="form-field">
                        <button type="submit" class="btn btn-primary btn-block" style="height:44px;">
                            <?= vr_icon('search', 16) ?>
                            <span>Apply Filters</span>
                        </button>
                    </div>
                </div>

                <div id="catalogDateError" class="search-error-banner" role="alert" hidden></div>

                <div class="filter-toolbar-bottom">
                    <div class="results-summary">
                        <strong id="resultsCount">
                            <?php if ($totalResults === 0): ?>
                                Showing 0 vehicles
                            <?php else: ?>
                                Showing <?= count($vehicles) ?> of <?= $totalResults ?> <?= $totalResults === 1 ? 'vehicle' : 'vehicles' ?>
                                (Page <?= $currentPage ?> of <?= $totalPages ?>)
                            <?php endif; ?>
                        </strong>

                        <?php if (!empty($cardDateQuery)): ?>
                            <span class="date-window-pill">
                                <?= vr_icon('calendar', 14) ?>
                                <span>Available for: <?= vr_e($cardDateQuery['pickup_date']) ?> to <?= vr_e($cardDateQuery['return_date']) ?></span>
                            </span>
                        <?php endif; ?>
                    </div>

                    <div class="filter-actions">
                        <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-ghost btn-sm">
                            Reset Filters
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <?php if (!empty($vehicles)): ?>
            <div class="vehicles-grid" id="vehiclesGrid">
                <?php foreach ($vehicles as $vehicle): ?>
                    <?php require __DIR__ . '/../includes/vehicle-card.php'; ?>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination-bar" aria-label="Vehicle results pagination">
                    <?php if ($currentPage > 1): ?>
                        <a href="<?= vr_e($buildPageUrl($currentPage - 1)) ?>" class="btn btn-ghost btn-sm">
                            <?= vr_icon('arrow-left', 15) ?>
                            <span>Previous</span>
                        </a>
                    <?php else: ?>
                        <span class="btn btn-ghost btn-sm is-disabled" aria-disabled="true">
                            <?= vr_icon('arrow-left', 15) ?>
                            <span>Previous</span>
                        </span>
                    <?php endif; ?>

                    <div class="pagination-pages">
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <?php if ($p === $currentPage): ?>
                                <span class="pagination-num is-current" aria-current="page"><?= $p ?></span>
                            <?php else: ?>
                                <a href="<?= vr_e($buildPageUrl($p)) ?>" class="pagination-num"><?= $p ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>
                    </div>

                    <?php if ($currentPage < $totalPages): ?>
                        <a href="<?= vr_e($buildPageUrl($currentPage + 1)) ?>" class="btn btn-ghost btn-sm">
                            <span>Next</span>
                            <?= vr_icon('arrow-right', 15) ?>
                        </a>
                    <?php else: ?>
                        <span class="btn btn-ghost btn-sm is-disabled" aria-disabled="true">
                            <span>Next</span>
                            <?= vr_icon('arrow-right', 15) ?>
                        </span>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php elseif ($dbError === ''): ?>
            <div class="empty-state" id="emptyState">
                <div class="empty-state-icon">
                    <?= vr_icon('search', 24) ?>
                </div>
                <h3>No vehicles found</h3>
                <p>No active vehicles matched your selected criteria or date range. Try resetting one or more filters.</p>
                <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="btn btn-primary">Reset Filters</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
