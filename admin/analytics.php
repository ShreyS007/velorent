<?php
/**
 * VeloRent Phase 7 Admin Analytics Dashboard, Offline UCI ML Explorer & Own-Data Export
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/analytics-repository.php';

requireAdmin();

$banner       = consumeFlashNotice();
$adminProfile = null;
$range        = null;
$analytics    = null;
$dbError      = '';

try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare(
        'SELECT user_id, name, email, role, status
         FROM users
         WHERE user_id = :id AND role = :role
         LIMIT 1'
    );
    $stmt->execute([
        ':id'   => (int) $_SESSION['user_id'],
        ':role' => 'admin',
    ]);
    $adminProfile = $stmt->fetch();

    if (!$adminProfile || $adminProfile['status'] !== 'active') {
        logoutUser();
        vr_redirect('admin/login.php?deactivated=1');
    }

    $range     = vr_analytics_resolve_date_range($pdo, (string) ($_GET['start_date'] ?? ''), (string) ($_GET['end_date'] ?? ''));
    $analytics = vr_analytics_get_dashboard($pdo, $range['start_date'], $range['end_date'], $range['window_days']);
} catch (Throwable $e) {
    vr_log_error('admin_analytics', $e);
    $dbError = 'Unable to load analytics data from MySQL right now.';
}

$mlState = vr_analytics_load_offline_ml();

$pageTitle     = 'Analytics & Demand Intelligence — VeloRent Admin';
$activeNav     = 'admin-analytics';
$headerVariant = 'admin';
$extraCss      = ['auth.css'];
$extraJs       = ['chart.umd.min.js', 'analytics.js'];

require __DIR__ . '/../includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <div class="dashboard-banner-row">
            <div>
                <span class="section-eyebrow">Fleet &amp; Revenue Intelligence</span>
                <h1>Operations Analytics &amp; Demand Intelligence</h1>
                <p>Live MySQL metrics for bookings, demo vs. cash payments, fleet utilization, and advisory ML demand inspection.</p>
            </div>
            <div class="dashboard-banner-actions">
                <a href="<?= vr_e(vr_url('admin/dashboard.php')) ?>" class="btn btn-outline btn-sm">Operations Overview</a>
                <form action="<?= vr_e(vr_url('admin/export-rental-history.php')) ?>" method="POST" style="display:inline-block;">
                    <?= csrfField() ?>
                    <button type="submit" class="btn btn-amber btn-sm">Export Anonymized History CSV</button>
                </form>
            </div>
        </div>
    </div>
</section>

<section class="catalog-section">
    <div class="container">
        <?php if ($banner): ?>
            <div class="form-status-banner form-status-banner--<?= vr_e($banner['type'] ?? 'info') ?>" role="status">
                <?= vr_e($banner['message'] ?? '') ?>
            </div>
        <?php endif; ?>

        <?php if ($dbError !== ''): ?>
            <div class="form-status-banner form-status-banner--error" role="alert">
                <?= vr_e($dbError) ?>
            </div>
        <?php elseif ($analytics !== null && $range !== null): ?>

            <!-- Date Range Filter Bar -->
            <div class="details-card analytics-filter-card">
                <form action="<?= vr_e(vr_url('admin/analytics.php')) ?>" method="GET" class="analytics-filter-form">
                    <div class="form-field">
                        <label for="startDate" class="form-label">Start Date</label>
                        <input type="date" id="startDate" name="start_date" class="form-control" value="<?= vr_e($range['start_date']) ?>">
                    </div>
                    <div class="form-field">
                        <label for="endDate" class="form-label">End Date</label>
                        <input type="date" id="endDate" name="end_date" class="form-control" value="<?= vr_e($range['end_date']) ?>">
                    </div>
                    <div class="analytics-filter-actions">
                        <button type="submit" class="btn btn-primary btn-sm">Apply Date Range</button>
                        <a href="<?= vr_e(vr_url('admin/analytics.php')) ?>" class="btn btn-outline btn-sm">Reset (Full Span)</a>
                    </div>
                    <p class="analytics-filter-meta">
                        Showing <strong><?= (int) $range['window_days'] ?></strong> days (<?= vr_e($range['start_date']) ?> to <?= vr_e($range['end_date']) ?>).
                        Booking charts group by <code>pickup_date</code>; payments group by <code>COALESCE(paid_at, created_at)</code>.
                    </p>
                </form>
                <?php if ($range['error'] !== ''): ?>
                    <div class="form-status-banner form-status-banner--warning" role="alert" style="margin-top:0.9rem;margin-bottom:0;">
                        <?= vr_e($range['error']) ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($analytics['bookings']['total'] === 0): ?>
                <div class="empty-state" style="margin-bottom:1.5rem;">
                    <div class="empty-state-icon"><?= vr_icon('info', 24) ?></div>
                    <h2>No bookings in selected date range</h2>
                    <p>No reservations match <code>pickup_date</code> between <?= vr_e($range['start_date']) ?> and <?= vr_e($range['end_date']) ?>. Reset the filter to inspect the full dataset.</p>
                    <a href="<?= vr_e(vr_url('admin/analytics.php')) ?>" class="btn btn-primary btn-sm">Reset Date Range</a>
                </div>
            <?php elseif ($analytics['low_data_warning']): ?>
                <div class="phase-notice" role="note">
                    <?= vr_icon('info', 18) ?>
                    <div>
                        <strong>Low-Data Advisory:</strong>
                        The current period contains <strong><?= (int) $analytics['bookings']['total'] ?></strong> booking(s) across
                        <strong><?= count($analytics['trends']['monthly']) ?></strong> month bucket(s). Small or seed datasets cannot establish long-term seasonal trends.
                    </div>
                </div>
            <?php endif; ?>

            <!-- KPI Cards -->
            <div class="admin-kpi-grid">
                <article class="kpi-card">
                    <span class="kpi-label">Total Bookings (Window)</span>
                    <div class="kpi-value"><?= (int) $analytics['bookings']['total'] ?></div>
                    <p class="kpi-sub">
                        Comp: <strong><?= (int) $analytics['bookings']['completed'] ?></strong> &middot;
                        Act: <strong><?= (int) $analytics['bookings']['active'] ?></strong> &middot;
                        Conf: <strong><?= (int) $analytics['bookings']['confirmed'] ?></strong>
                    </p>
                </article>

                <article class="kpi-card">
                    <span class="kpi-label">Cancellation Rate</span>
                    <div class="kpi-value"><?= number_format((float) $analytics['bookings']['cancellation_rate'], 1) ?>%</div>
                    <p class="kpi-sub">
                        Cancelled: <strong><?= (int) $analytics['bookings']['cancelled'] ?></strong> of <?= (int) $analytics['bookings']['total'] ?>
                        (Pending: <?= (int) $analytics['bookings']['pending'] ?>, Rejected: <?= (int) $analytics['bookings']['rejected'] ?>)
                    </p>
                </article>

                <article class="kpi-card">
                    <span class="kpi-label">Paid Collected (Demo + Cash)</span>
                    <div class="kpi-value" style="color:var(--color-primary);"><?= vr_e(vr_format_inr($analytics['payments']['total_paid'])) ?></div>
                    <p class="kpi-sub">
                        Demo digital: <strong><?= vr_e(vr_format_inr($analytics['payments']['demo_digital_paid'])) ?></strong> &middot;
                        Cash recorded: <strong><?= vr_e(vr_format_inr($analytics['payments']['cash_recorded_paid'])) ?></strong>
                    </p>
                </article>

                <article class="kpi-card">
                    <span class="kpi-label">Fleet Utilization</span>
                    <div class="kpi-value"><?= number_format((float) $analytics['fleet']['period_utilization_pct'], 1) ?>%</div>
                    <p class="kpi-sub">
                        Period: <?= (int) $analytics['fleet']['booked_vehicle_days'] ?> / <?= (int) $analytics['fleet']['capacity_vehicle_days'] ?> veh-days &middot;
                        Today live: <strong><?= number_format((float) $analytics['fleet']['point_utilization_pct'], 1) ?>%</strong>
                        (<?= (int) $analytics['fleet']['rented_today'] ?>/<?= (int) $analytics['fleet']['active_fleet'] ?>)
                    </p>
                </article>

                <article class="kpi-card">
                    <span class="kpi-label">Pending &amp; Non-Paid Balances</span>
                    <div class="kpi-value"><?= vr_e(vr_format_inr($analytics['payments']['pending_receivable'])) ?></div>
                    <p class="kpi-sub">
                        Pending (non-cancelled) &middot; Refund pending: <strong><?= vr_e(vr_format_inr($analytics['payments']['refund_pending'])) ?></strong>
                    </p>
                </article>

                <article class="kpi-card">
                    <span class="kpi-label">Fleet Inventory Status</span>
                    <div class="kpi-value"><?= (int) $analytics['fleet']['total'] ?></div>
                    <p class="kpi-sub">
                        Avail: <strong><?= (int) $analytics['fleet']['available'] ?></strong> &middot;
                        Rented: <strong><?= (int) $analytics['fleet']['rented_today'] ?></strong> &middot;
                        Maint: <strong><?= (int) $analytics['fleet']['maintenance'] ?></strong> &middot;
                        Inact: <strong><?= (int) $analytics['fleet']['inactive'] ?></strong>
                    </p>
                </article>

                <article class="kpi-card">
                    <span class="kpi-label">Customer Engagement</span>
                    <div class="kpi-value"><?= (int) $analytics['customers']['total_registered'] ?></div>
                    <p class="kpi-sub">
                        Registered &middot; Active in range: <strong><?= (int) $analytics['customers']['active_in_range'] ?></strong> &middot;
                        Repeat (2+): <strong><?= (int) $analytics['customers']['repeat_customers'] ?></strong>
                    </p>
                </article>

                <article class="kpi-card">
                    <span class="kpi-label">Failed / Refunded Demo Tx</span>
                    <div class="kpi-value"><?= vr_e(vr_format_inr($analytics['payments']['failed'] + $analytics['payments']['refunded'])) ?></div>
                    <p class="kpi-sub">
                        Failed: <strong><?= vr_e(vr_format_inr($analytics['payments']['failed'])) ?></strong> &middot;
                        Refunded: <strong><?= vr_e(vr_format_inr($analytics['payments']['refunded'])) ?></strong>
                    </p>
                </article>
            </div>

            <!-- Formula Definitions Panel -->
            <div class="details-card" style="margin-bottom:var(--space-6);">
                <div class="dashboard-card-header">
                    <h2>Metric Definitions &amp; Counted Statuses</h2>
                </div>
                <div class="analytics-formula-grid">
                    <div>
                        <strong>Cancellation Rate</strong>
                        <p><code>COUNT(booking_status = 'cancelled') / COUNT(*) &times; 100</code> within selected <code>pickup_date</code> window.</p>
                    </div>
                    <div>
                        <strong>Paid Payments Separation</strong>
                        <p>Counts only <code>payment_status = 'paid'</code>; separates simulated gateways (<code>demo_card</code>, <code>demo_upi</code>, <code>demo_netbanking</code>) from admin-recorded <code>cash_at_pickup</code>.</p>
                    </div>
                    <div>
                        <strong>Period Fleet Utilization</strong>
                        <p><code>SUM(clipped days) / (active_fleet &times; window_days) &times; 100</code> over <code>confirmed</code>, <code>active</code>, and <code>completed</code> bookings (excludes <code>inactive</code> vehicles).</p>
                    </div>
                    <div>
                        <strong>Point-in-Time Utilization</strong>
                        <p><code>DISTINCT vehicles rented today (Asia/Kolkata) / non-inactive vehicles &times; 100</code>.</p>
                    </div>
                </div>
            </div>

            <!-- Charts Grid Row 1: Booking Trends + Status Distribution -->
            <div class="analytics-charts-grid">
                <article class="details-card analytics-chart-card analytics-chart-wide">
                    <div class="dashboard-card-header">
                        <h2>Bookings Over Time</h2>
                        <div class="analytics-toggle-group" role="group" aria-label="Booking trend granularity">
                            <button type="button" class="btn btn-outline btn-sm is-active" data-trend-granularity="monthly">Monthly</button>
                            <button type="button" class="btn btn-outline btn-sm" data-trend-granularity="weekly">Weekly</button>
                            <button type="button" class="btn btn-outline btn-sm" data-trend-granularity="daily">Daily</button>
                        </div>
                    </div>
                    <div class="analytics-canvas-wrap">
                        <canvas id="bookingTrendsChart"></canvas>
                        <p id="bookingTrendsEmpty" class="text-muted" hidden>No bookings available for the selected date range.</p>
                    </div>
                </article>

                <article class="details-card analytics-chart-card">
                    <div class="dashboard-card-header">
                        <h2>Booking Status Distribution</h2>
                    </div>
                    <div class="analytics-canvas-wrap">
                        <?php if ($analytics['bookings']['total'] > 0): ?>
                            <canvas id="bookingStatusChart"></canvas>
                        <?php else: ?>
                            <p class="text-muted">No bookings in selected range.</p>
                        <?php endif; ?>
                    </div>
                </article>
            </div>

            <!-- Charts Grid Row 2: Category & Top Vehicles -->
            <div class="analytics-charts-grid analytics-charts-2col">
                <article class="details-card analytics-chart-card">
                    <div class="dashboard-card-header">
                        <h2>Bookings by Vehicle Category</h2>
                    </div>
                    <div class="analytics-canvas-wrap">
                        <canvas id="categoryBookingsChart"></canvas>
                    </div>
                </article>

                <article class="details-card analytics-chart-card">
                    <div class="dashboard-card-header">
                        <h2>Most Frequently Booked Vehicles</h2>
                    </div>
                    <div class="analytics-canvas-wrap">
                        <?php if (!empty($analytics['top_vehicles'])): ?>
                            <canvas id="topVehiclesChart"></canvas>
                        <?php else: ?>
                            <p class="text-muted">No vehicle bookings found in selected range.</p>
                        <?php endif; ?>
                    </div>
                </article>
            </div>

            <!-- Charts Grid Row 3: Monthly Payments & Payment Methods -->
            <div class="analytics-charts-grid analytics-charts-2col">
                <article class="details-card analytics-chart-card">
                    <div class="dashboard-card-header">
                        <h2>Monthly Paid Payments (Demo vs. Cash Recorded)</h2>
                    </div>
                    <div class="analytics-canvas-wrap">
                        <?php if (!empty($analytics['monthly_payments'])): ?>
                            <canvas id="monthlyPaymentsChart"></canvas>
                        <?php else: ?>
                            <p class="text-muted">No payment records found in selected range.</p>
                        <?php endif; ?>
                    </div>
                </article>

                <article class="details-card analytics-chart-card">
                    <div class="dashboard-card-header">
                        <h2>Payment Method Distribution (Paid)</h2>
                    </div>
                    <div class="analytics-canvas-wrap">
                        <?php if (!empty($analytics['payment_methods'])): ?>
                            <canvas id="paymentMethodsChart"></canvas>
                        <?php else: ?>
                            <p class="text-muted">No payment methods recorded in selected range.</p>
                        <?php endif; ?>
                    </div>
                </article>
            </div>

            <!-- Charts Grid Row 4: Location Bookings & Customer Registrations -->
            <div class="analytics-charts-grid analytics-charts-2col">
                <article class="details-card analytics-chart-card">
                    <div class="dashboard-card-header">
                        <h2>Pickup Bookings &amp; Fleet by Location</h2>
                    </div>
                    <div class="analytics-canvas-wrap">
                        <canvas id="locationBookingsChart"></canvas>
                    </div>
                </article>

                <article class="details-card analytics-chart-card">
                    <div class="dashboard-card-header">
                        <h2>New Customer Registrations Over Time</h2>
                    </div>
                    <div class="analytics-canvas-wrap">
                        <?php if (!empty($analytics['customers']['registrations'])): ?>
                            <canvas id="customerRegChart"></canvas>
                        <?php else: ?>
                            <p class="text-muted">No customer registrations occurred inside the selected date filter.</p>
                        <?php endif; ?>
                    </div>
                </article>
            </div>

            <!-- Operational Breakdown Tables (Location & Customer Activity Tiers — No PII) -->
            <div class="admin-lists-grid" style="margin-bottom:var(--space-8);">
                <article class="details-card" style="margin-bottom:0;">
                    <div class="dashboard-card-header">
                        <h2>Location Utilization Breakdown</h2>
                    </div>
                    <div class="admin-table-wrap">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>City / Hub</th>
                                    <th>Active Units</th>
                                    <th>Pickups</th>
                                    <th>Booked Days</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($analytics['by_location'] as $loc): ?>
                                    <tr>
                                        <td>
                                            <strong><?= vr_e($loc['city']) ?></strong>
                                            <div class="text-muted" style="font-size:0.8rem;"><?= vr_e($loc['location_name']) ?></div>
                                        </td>
                                        <td><?= (int) $loc['active_vehicles'] ?></td>
                                        <td><?= (int) $loc['pickup_bookings'] ?></td>
                                        <td><?= (int) $loc['pickup_days'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </article>

                <article class="details-card" style="margin-bottom:0;">
                    <div class="dashboard-card-header">
                        <h2>Anonymized Customer Activity Distribution</h2>
                    </div>
                    <div class="admin-table-wrap">
                        <table class="admin-table">
                            <thead>
                                <tr>
                                    <th>Engagement Tier</th>
                                    <th>Customer Count</th>
                                    <th>Share of Registered</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $regTotal = max(1, (int) $analytics['customers']['total_registered']);
                                $tiers = [
                                    ['0 bookings in selected range', (int) $analytics['customers']['zero_bookings']],
                                    ['1 booking in selected range', (int) $analytics['customers']['one_booking']],
                                    ['Repeat customers (2+ bookings)', (int) $analytics['customers']['repeat_customers']],
                                ];
                                foreach ($tiers as [$tLabel, $tCount]):
                                ?>
                                    <tr>
                                        <td><strong><?= vr_e($tLabel) ?></strong></td>
                                        <td><?= $tCount ?></td>
                                        <td><?= number_format(($tCount / $regTotal) * 100, 1) ?>%</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </article>
            </div>

            <!-- STAGE 5: Offline ML Experimental Bike-Share Demand Explorer -->
            <section class="details-card ml-explorer-card" id="mlForecast">
                <div class="dashboard-card-header">
                    <div>
                        <span class="section-eyebrow">Stage 4 &amp; 5 &middot; Experimental ML Module</span>
                        <h2 style="margin-top:4px;">Bike-Share Demand Explorer (Offline JSON Predictions)</h2>
                    </div>
                    <span class="status-badge badge-maintenance">Advisory Only</span>
                </div>

                <div class="form-status-banner form-status-banner--warning" role="note">
                    <strong>Advisory only. Based on 2011–2012 Washington, D.C. bike-share data. Not VeloRent demand. Not applicable to cars or scooters.</strong>
                    Predictions never modify vehicle availability, approve/reject bookings, override maintenance, or adjust rental pricing.
                </div>

                <?php if (!$mlState['available']): ?>
                    <div class="form-status-banner form-status-banner--error" role="status" style="margin-bottom:0;">
                        <strong>Offline ML Predictions Unavailable:</strong>
                        <?= vr_e($mlState['error']) ?> All core VeloRent operations and MySQL analytics remain unaffected.
                    </div>
                <?php else: ?>
                    <?php
                    $meta       = $mlState['metadata'];
                    $split      = $meta['chronological_split'] ?? [];
                    $baseline   = $meta['baseline'] ?? [];
                    $sel        = $meta['selected_models'] ?? [];
                    $lagModels  = $meta['lag_1h_models'] ?? [];
                    $scenModels = $meta['scenario_models'] ?? [];
                    ?>
                    <div class="ml-split-layout">
                        <div class="ml-controls-box">
                            <h3 style="font-size:1.05rem;margin-bottom:var(--space-3);">Inspect Offline Scenario Forecast</h3>
                            <div class="admin-form-grid">
                                <div class="form-field">
                                    <label for="mlDateInput" class="form-label">Calendar Date (Optional Mapper)</label>
                                    <input type="date" id="mlDateInput" class="form-control" value="2026-12-15">
                                </div>
                                <div class="form-field">
                                    <label for="mlHourSelect" class="form-label">Hour of Day</label>
                                    <select id="mlHourSelect" class="form-control">
                                        <?php for ($h = 0; $h <= 23; $h++): ?>
                                            <option value="<?= $h ?>" <?= $h === 9 ? 'selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="form-field">
                                    <label for="mlSeasonSelect" class="form-label">Season (UCI Mapping)</label>
                                    <select id="mlSeasonSelect" class="form-control">
                                        <option value="1">1 — Spring (Jan–Mar)</option>
                                        <option value="2">2 — Summer (Apr–Jun)</option>
                                        <option value="3">3 — Fall (Jul–Sep)</option>
                                        <option value="4" selected>4 — Winter (Oct–Dec)</option>
                                    </select>
                                </div>
                                <div class="form-field">
                                    <label for="mlDayTypeSelect" class="form-label">Day Type</label>
                                    <select id="mlDayTypeSelect" class="form-control">
                                        <option value="1" selected>Working Day</option>
                                        <option value="0">Weekend / Holiday</option>
                                    </select>
                                </div>
                                <div class="form-field admin-form-full">
                                    <label for="mlWeatherSelect" class="form-label">Weather Condition (UCI Observed Categories)</label>
                                    <select id="mlWeatherSelect" class="form-control">
                                        <option value="1" selected>1 — Clear / Few Clouds / Partly Cloudy</option>
                                        <option value="2">2 — Mist / Cloudy</option>
                                        <option value="3">3 — Light Rain / Light Snow</option>
                                    </select>
                                </div>
                            </div>

                            <div class="ml-result-box" aria-live="polite">
                                <span class="kpi-label">Experimental Scenario Estimate (<?= vr_e((string) ($sel['scenario_best'] ?? 'Scenario Model')) ?>)</span>
                                <div class="kpi-value" id="mlPredictedCount" style="color:var(--color-primary);">—</div>
                                <p id="mlPredictedMeta" class="kpi-sub">Loading offline scenario grid...</p>
                                <p class="ml-disclaimer-inline">
                                    <strong>Advisory only. Based on 2011–2012 Washington, D.C. bike-share data. Not VeloRent demand. Not applicable to cars or scooters.</strong>
                                </p>
                            </div>
                        </div>

                        <div class="ml-eval-box">
                            <h3 style="font-size:1.05rem;margin-bottom:var(--space-2);">Model Evaluation (Chronological Holdout Test Set)</h3>
                            <p style="font-size:0.86rem;color:var(--color-text-secondary);margin-bottom:var(--space-3);">
                                Source: <code><?= vr_e((string) ($meta['dataset']['source_file'] ?? 'ml/dataset/hour.csv')) ?></code>
                                (<?= (int) ($meta['dataset']['rows_raw'] ?? 0) ?> rows, target <code>cnt</code>; <code>casual</code> &amp; <code>registered</code> excluded).
                                Train: <code><?= vr_e((string) ($split['train_period'] ?? '')) ?></code> &middot;
                                Val: <code><?= vr_e((string) ($split['validation_period'] ?? '')) ?></code> &middot;
                                Test: <code><?= vr_e((string) ($split['test_period'] ?? '')) ?></code>.
                            </p>
                            <div class="admin-table-wrap">
                                <table class="admin-table">
                                    <thead>
                                        <tr>
                                            <th>Model / Baseline</th>
                                            <th>Test MAE</th>
                                            <th>Test RMSE</th>
                                            <th>Test R&sup2;</th>
                                            <th>Beats Baseline?</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td><strong><?= vr_e((string) ($baseline['name'] ?? 'Baseline')) ?></strong></td>
                                            <td><?= number_format((float) ($baseline['test']['mae'] ?? 0), 2) ?></td>
                                            <td><?= number_format((float) ($baseline['test']['rmse'] ?? 0), 2) ?></td>
                                            <td><?= number_format((float) ($baseline['test']['r2'] ?? 0), 4) ?></td>
                                            <td>Reference</td>
                                        </tr>
                                        <?php foreach (array_merge($scenModels, $lagModels) as $mRow): ?>
                                            <tr>
                                                <td><?= vr_e((string) $mRow['name']) ?></td>
                                                <td><?= number_format((float) $mRow['test']['mae'], 2) ?></td>
                                                <td><?= number_format((float) $mRow['test']['rmse'], 2) ?></td>
                                                <td><?= number_format((float) $mRow['test']['r2'], 4) ?></td>
                                                <td><?= !empty($mRow['beats_baseline_on_test']) ? 'Yes' : 'No' ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <p style="font-size:0.82rem;color:var(--color-text-muted);margin-top:var(--space-3);margin-bottom:0;">
                                <strong>Disclosures:</strong>
                                (1) <?= vr_e((string) ($meta['features']['lag_horizon_note'] ?? '')) ?>
                                (2) <?= vr_e((string) ($meta['features']['weather_disclosure'] ?? '')) ?>
                            </p>
                        </div>
                    </div>

                    <script id="mlScenariosJson" type="application/json"><?= json_encode($mlState['scenarios'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
                <?php endif; ?>
            </section>

            <!-- STAGE 6: VeloRent Own-Data Readiness -->
            <section class="details-card" style="margin-top:var(--space-6);">
                <div class="dashboard-card-header">
                    <div>
                        <span class="section-eyebrow">Stage 6 &middot; Own-Data Readiness</span>
                        <h2 style="margin-top:4px;">Preparing VeloRent Production Data for Future Retraining</h2>
                    </div>
                    <form action="<?= vr_e(vr_url('admin/export-rental-history.php')) ?>" method="POST">
                        <?= csrfField() ?>
                        <button type="submit" class="btn btn-primary btn-sm">Download Non-Personal CSV</button>
                    </form>
                </div>

                <div class="analytics-formula-grid">
                    <div>
                        <strong>Current Volume vs. Retraining Threshold</strong>
                        <p>
                            <code>velorent_db</code> currently stores <strong><?= (int) $analytics['historical_readiness']['total_rows'] ?></strong> total booking rows
                            (<strong><?= (int) $analytics['historical_readiness']['fulfilled_rows'] ?></strong> confirmed/active/completed,
                            <strong><?= (int) $analytics['historical_readiness']['cancelled_rows'] ?></strong> cancelled) across
                            <?= vr_e($analytics['historical_readiness']['min_pickup']) ?> to <?= vr_e($analytics['historical_readiness']['max_pickup']) ?>.
                            At least <strong>12–24 months</strong> of real production logs (~<strong>1,000+ bookings per category &amp; hub</strong>) are needed before retraining; we never train models on seed/test records as if they were real demand.
                        </p>
                    </div>
                    <div>
                        <strong>Cancelled Bookings &amp; Capacity Censoring</strong>
                        <p>
                            The anonymized CSV export includes <code>booking_status</code> so future pipelines can separate fulfilled demand (<code>confirmed</code>, <code>active</code>, <code>completed</code>) from <code>cancelled</code>/<code>rejected</code> booking intent. Note that historical bookings are capped by active fleet count at each hub and therefore understate unconstrained peak demand when vehicles are sold out.
                        </p>
                    </div>
                </div>
            </section>

            <script id="analyticsDataJson" type="application/json"><?= json_encode($analytics, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
        <?php endif; ?>
    </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
