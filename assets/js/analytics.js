/**
 * VeloRent Phase 7 Admin Analytics & Offline ML Explorer
 *
 * Strict VeloRent color palette: Forest Green (#1E4D2B), Amber (#E8871E),
 * Slate Neutral (#5C645E), Charcoal (#222222), Terracotta (#A62B1F).
 * Zero blue, violet, or purple defaults.
 */

(function () {
    'use strict';

    const PALETTE = {
        green: '#1E4D2B',
        greenSoft: 'rgba(30, 77, 43, 0.16)',
        greenMid: '#2E6B3E',
        amber: '#E8871E',
        amberSoft: 'rgba(232, 135, 30, 0.20)',
        dark: '#222222',
        slate: '#5C645E',
        sand: '#9C9A8E',
        red: '#A62B1F',
        redSoft: 'rgba(166, 43, 31, 0.16)',
        border: '#E2E2DC',
        surface: '#FFFFFF'
    };

    const dataEl = document.getElementById('analyticsDataJson');
    if (!dataEl) {
        return;
    }

    let payload;
    try {
        payload = JSON.parse(dataEl.textContent || '{}');
    } catch (e) {
        return;
    }

    if (typeof window.Chart === 'function') {
        window.Chart.defaults.color = '#4E4E48';
        window.Chart.defaults.borderColor = PALETTE.border;
        window.Chart.defaults.font.family = "'Segoe UI Variable', 'Segoe UI', system-ui, sans-serif";
        window.Chart.defaults.plugins.legend.labels.boxWidth = 12;
        window.Chart.defaults.plugins.tooltip.backgroundColor = '#19241B';
        window.Chart.defaults.plugins.tooltip.titleColor = '#FFFFFF';
        window.Chart.defaults.plugins.tooltip.bodyColor = '#E5E7E4';
        window.Chart.defaults.plugins.tooltip.borderColor = PALETTE.green;
        window.Chart.defaults.plugins.tooltip.borderWidth = 1;
    }

    const charts = {};

    function renderTrendChart(granularity) {
        const canvas = document.getElementById('bookingTrendsChart');
        if (!canvas || typeof window.Chart !== 'function') return;

        const series = (payload.trends && payload.trends[granularity]) ? payload.trends[granularity] : [];
        const emptyEl = document.getElementById('bookingTrendsEmpty');
        if (!series.length) {
            canvas.hidden = true;
            if (emptyEl) emptyEl.hidden = false;
            return;
        }
        canvas.hidden = false;
        if (emptyEl) emptyEl.hidden = true;

        const labels = series.map(r => r.bucket);
        const total = series.map(r => Number(r.total_count || 0));
        const fulfilled = series.map(r => Number(r.fulfilled_count || 0));
        const cancelled = series.map(r => Number(r.cancelled_count || 0));

        if (charts.trends) {
            charts.trends.destroy();
        }

        charts.trends = new window.Chart(canvas.getContext('2d'), {
            type: 'line',
            data: {
                labels,
                datasets: [
                    {
                        label: 'Total Bookings',
                        data: total,
                        borderColor: PALETTE.green,
                        backgroundColor: PALETTE.greenSoft,
                        borderWidth: 2.5,
                        tension: 0.25,
                        fill: true,
                        pointRadius: 4,
                        pointBackgroundColor: PALETTE.green
                    },
                    {
                        label: 'Confirmed / Active / Completed',
                        data: fulfilled,
                        borderColor: PALETTE.amber,
                        backgroundColor: PALETTE.amberSoft,
                        borderWidth: 2,
                        tension: 0.25,
                        fill: false,
                        pointRadius: 3.5,
                        pointBackgroundColor: PALETTE.amber
                    },
                    {
                        label: 'Cancelled',
                        data: cancelled,
                        borderColor: PALETTE.red,
                        backgroundColor: PALETTE.redSoft,
                        borderWidth: 1.8,
                        borderDash: [4, 4],
                        tension: 0.25,
                        fill: false,
                        pointRadius: 3,
                        pointBackgroundColor: PALETTE.red
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } }
                }
            }
        });
    }

    renderTrendChart('monthly');

    document.querySelectorAll('[data-trend-granularity]').forEach(btn => {
        btn.addEventListener('click', () => {
            document.querySelectorAll('[data-trend-granularity]').forEach(b => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            renderTrendChart(btn.getAttribute('data-trend-granularity') || 'monthly');
        });
    });

    // 2. Booking Status Distribution
    (function () {
        const canvas = document.getElementById('bookingStatusChart');
        if (!canvas || typeof window.Chart !== 'function' || !payload.bookings) return;
        const bk = payload.bookings;
        const vals = [bk.completed, bk.active, bk.confirmed, bk.pending, bk.cancelled, bk.rejected].map(Number);
        if (vals.reduce((a, b) => a + b, 0) === 0) return;

        charts.status = new window.Chart(canvas.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: ['Completed', 'Active', 'Confirmed', 'Pending (Legacy)', 'Cancelled', 'Rejected'],
                datasets: [{
                    data: vals,
                    backgroundColor: [
                        PALETTE.green,
                        PALETTE.greenMid,
                        PALETTE.amber,
                        PALETTE.sand,
                        PALETTE.red,
                        PALETTE.dark
                    ],
                    borderColor: PALETTE.surface,
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    })();

    // 3. Bookings by Category
    (function () {
        const canvas = document.getElementById('categoryBookingsChart');
        const rows = payload.by_category || [];
        if (!canvas || typeof window.Chart !== 'function' || !rows.length) return;

        charts.category = new window.Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: rows.map(r => r.category_name),
                datasets: [
                    {
                        label: 'Total Bookings',
                        data: rows.map(r => Number(r.total_bookings || 0)),
                        backgroundColor: PALETTE.green
                    },
                    {
                        label: 'Confirmed / Active / Completed',
                        data: rows.map(r => Number(r.confirmed_or_done_bookings || 0)),
                        backgroundColor: PALETTE.amber
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });
    })();

    // 4. Most Frequently Booked Vehicles
    (function () {
        const canvas = document.getElementById('topVehiclesChart');
        const rows = payload.top_vehicles || [];
        if (!canvas || typeof window.Chart !== 'function' || !rows.length) return;

        charts.topVehicles = new window.Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: rows.map(r => r.vehicle_name),
                datasets: [{
                    label: 'Bookings',
                    data: rows.map(r => Number(r.booking_count || 0)),
                    backgroundColor: PALETTE.green
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                scales: { x: { beginAtZero: true, ticks: { precision: 0 } } },
                plugins: { legend: { display: false } }
            }
        });
    })();

    // 5. Monthly Payment Trends (Demo Digital vs Cash Recorded)
    (function () {
        const canvas = document.getElementById('monthlyPaymentsChart');
        const rows = payload.monthly_payments || [];
        if (!canvas || typeof window.Chart !== 'function' || !rows.length) return;

        charts.monthlyPay = new window.Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: rows.map(r => r.bucket),
                datasets: [
                    {
                        label: 'Demo Digital Paid (INR)',
                        data: rows.map(r => Number(r.demo_digital_paid || 0)),
                        backgroundColor: PALETTE.amber
                    },
                    {
                        label: 'Admin-Recorded Cash Paid (INR)',
                        data: rows.map(r => Number(r.cash_recorded_paid || 0)),
                        backgroundColor: PALETTE.green
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: { stacked: true },
                    y: { stacked: true, beginAtZero: true }
                }
            }
        });
    })();

    // 6. Payment Method Distribution
    (function () {
        const canvas = document.getElementById('paymentMethodsChart');
        const rows = payload.payment_methods || [];
        if (!canvas || typeof window.Chart !== 'function' || !rows.length) return;

        const labelMap = {
            demo_card: 'Demo Card',
            demo_upi: 'Demo UPI',
            demo_netbanking: 'Demo NetBanking',
            cash_at_pickup: 'Cash at Pickup'
        };

        charts.payMethods = new window.Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: {
                labels: rows.map(r => labelMap[r.payment_method] || r.payment_method),
                datasets: [{
                    label: 'Paid Amount (INR)',
                    data: rows.map(r => Number(r.paid_sum || 0)),
                    backgroundColor: [PALETTE.green, PALETTE.amber, PALETTE.slate, PALETTE.dark]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: { y: { beginAtZero: true } },
                plugins: { legend: { display: false } }
            }
        });
    })();

    // 7. Location Pickup Bookings & Customer Registrations
    (function () {
        const locCanvas = document.getElementById('locationBookingsChart');
        const locs = payload.by_location || [];
        if (locCanvas && typeof window.Chart === 'function' && locs.length) {
            charts.locations = new window.Chart(locCanvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: locs.map(l => l.city),
                    datasets: [
                        {
                            label: 'Pickup Bookings',
                            data: locs.map(l => Number(l.pickup_bookings || 0)),
                            backgroundColor: PALETTE.green
                        },
                        {
                            label: 'Active Fleet Units',
                            data: locs.map(l => Number(l.active_vehicles || 0)),
                            backgroundColor: PALETTE.amber
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                }
            });
        }

        const custCanvas = document.getElementById('customerRegChart');
        const regs = (payload.customers && payload.customers.registrations) ? payload.customers.registrations : [];
        if (custCanvas && typeof window.Chart === 'function' && regs.length) {
            charts.custReg = new window.Chart(custCanvas.getContext('2d'), {
                type: 'line',
                data: {
                    labels: regs.map(r => r.bucket),
                    datasets: [{
                        label: 'New Customer Registrations',
                        data: regs.map(r => Number(r.new_customers || 0)),
                        borderColor: PALETTE.green,
                        backgroundColor: PALETTE.greenSoft,
                        borderWidth: 2.2,
                        fill: true,
                        tension: 0.2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
                }
            });
        }
    })();

    // Offline ML Scenario Explorer (Reads precomputed JSON only)
    const mlEl = document.getElementById('mlScenariosJson');
    const mlDate = document.getElementById('mlDateInput');
    const mlSeason = document.getElementById('mlSeasonSelect');
    const mlDayType = document.getElementById('mlDayTypeSelect');
    const mlWeather = document.getElementById('mlWeatherSelect');
    const mlHour = document.getElementById('mlHourSelect');
    const mlResultNum = document.getElementById('mlPredictedCount');
    const mlResultMeta = document.getElementById('mlPredictedMeta');

    if (mlEl && mlSeason && mlDayType && mlWeather && mlHour && mlResultNum && mlResultMeta) {
        let scenarios = {};
        try {
            scenarios = JSON.parse(mlEl.textContent || '{}');
        } catch (e) {
            scenarios = {};
        }

        function mapDateToUciParams(dateStr) {
            if (!/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return;
            const d = new Date(dateStr + 'T12:00:00');
            if (Number.isNaN(d.getTime())) return;
            const m = d.getMonth() + 1;
            const dow = d.getDay(); // 0=Sun..6=Sat
            let season = 4;
            if (m >= 1 && m <= 3) season = 1;
            else if (m >= 4 && m <= 6) season = 2;
            else if (m >= 7 && m <= 9) season = 3;
            const workingday = (dow === 0 || dow === 6) ? 0 : 1;
            mlSeason.value = String(season);
            mlDayType.value = String(workingday);
        }

        function updateMlPrediction() {
            const key = [mlSeason.value, mlDayType.value, mlWeather.value, mlHour.value].join('_');
            const entry = scenarios[key];
            if (!entry) {
                mlResultNum.textContent = 'N/A';
                mlResultMeta.textContent = 'Scenario combination not found in offline prediction grid.';
                return;
            }
            mlResultNum.textContent = String(entry.predicted_cnt) + ' bikes / hr';
            mlResultMeta.textContent =
                entry.season_label + ' · ' + entry.day_type_label + ' · ' + entry.weather_label +
                ' · Hour ' + String(entry.hr).padStart(2, '0') + ':00 (Typical ' + entry.temp_c + '°C, ' + entry.hum_pct + '% RH)';
        }

        if (mlDate) {
            mlDate.addEventListener('change', () => {
                mapDateToUciParams(mlDate.value);
                updateMlPrediction();
            });
        }
        [mlSeason, mlDayType, mlWeather, mlHour].forEach(sel => {
            sel.addEventListener('change', updateMlPrediction);
        });
        updateMlPrediction();
    }
})();
