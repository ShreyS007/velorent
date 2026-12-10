# VeloRent — Phase 7 Analytics & Machine Learning Intelligence Report

## 1. Phase 1–6 Preservation & Backup Integrity
- **Production Database (`velorent_db`):** Verified unchanged before and after all Phase 7 development and test runs via row counts and MySQL `CHECKSUM TABLE` across all 9 tables (`users=22`, `categories=3`, `locations=6`, `vehicles=32`, `bookings=26`, `payments=26`, `reviews=11`, `maintenance=8`, `login_attempts=0`). Zero schema changes and zero migrations were executed.
- **Verified Phase 6 Backup:** `backups/VeloRent_Phase6_Database_Backup.sql` (`43,623` bytes, SHA256 `BA7797D31C29886CC061A2278C355B5F735671B3BBC95D79D1983D47A8809E8B`) and the external copy `VeloRent_Phase6_Backup` remain untouched.
- **Isolated Write-Test Database (`velorent_test`):** Seeded from the Phase 6 backup with restricted `velorent_user`@`127.0.0.1` DML grants (`SELECT, INSERT, UPDATE, DELETE ON velorent_test.*`), connected only via `config/database.test.php` and localhost-only `/VeloRentTest/`.

---

## 2. Files Created and Modified

### Created in Phase 7 (Plus Stage 2 Pre-Phase Fixes)
- `includes/analytics-repository.php` — MySQL 5.7-compatible PDO queries for analytics KPIs, trends, formula breakdowns, offline ML JSON loading, and non-personal CSV export.
- `admin/analytics.php` — Protected admin analytics dashboard, interactive Chart.js views, offline ML bike-share scenario explorer, and Stage 6 own-data readiness & CSV export UI.
- `admin/export-rental-history.php` — Admin-only, CSRF-protected CSV export of non-personal rental history (`velorent_rental_history_anonymized.csv`).
- `api/analytics.php` — Admin-only JSON analytics & ML status endpoint (`403` for non-admin/guests).
- `assets/js/chart.umd.min.js` — Local Chart.js v4.4.7 (`205,889` bytes; offline XAMPP safe).
- `assets/js/analytics.js` — Chart.js strict palette configuration (`#1E4D2B`, `#E8871E`, `#222222`, `#5C645E`, `#A62B1F`), granularity toggles (`Monthly`/`Weekly`/`Daily`), and offline ML scenario lookup.
- `ml/requirements.txt` — Pinned ML dependency versions (`joblib==1.5.2`, `matplotlib==3.10.6`, `numpy==2.3.5`, `pandas==2.3.3`, `scikit-learn==1.7.2`).
- `ml/train_model.py` — Reproducible chronological UCI Bike Sharing inspection, feature engineering, baseline/model training, evaluation, chart generation, and persistence pipeline (`SEED=42`).
- `ml/predict.py` — Offline CLI prediction helper loading persisted Joblib bundles.
- `ml/dataset/bike_sharing_dataset.zip`, `hour.csv`, `day.csv`, `Readme.txt` — Downloaded official UCI Bike Sharing dataset (`ml/dataset/*.csv` and `*.zip` remain `.gitignore`-excluded).
- `ml/models/bike_demand_lag1h_model.joblib`, `bike_demand_scenario_model.joblib`, `model_metadata.json`, `offline_predictions.json` — Persisted models, evaluation metrics, and 576 precomputed scenario predictions (`4 seasons × 2 day types × 3 weather states × 24 hours`) + 24 holdout test sample comparisons.
- `ml/artifacts/eda_hourly_profile.png`, `model_comparison_test.png`, `test_actual_vs_predicted.png` — Dataset EDA and chronological evaluation plots.
- `config/database.test.php` — Isolated test database configuration strictly bound to `velorent_test` for CLI harnesses and `/VeloRentTest/`.

### Modified
- `includes/vehicle-repository.php`, `includes/booking-repository.php`, `includes/admin-repository.php` — Fixed Stage 2 Defect #1 (`SQLSTATE[HY093]` in `vr_maintenance_conflict_sql_params()` by emitting 5 unique named placeholders for MySQL 5.7 native prepared statements).
- `about.php`, `contact.php` — Fixed Stage 2 Defects #2 & #3 (`/../includes/` -> `/includes/`, switched `about.php` category/location counts to database repository helpers with `try/catch` fallback).
- `includes/header.php`, `admin/dashboard.php`, `includes/footer.php` — Added `Analytics` navigation link, dashboard banner link, and updated footer tagline.
- `assets/css/style.css`, `assets/css/responsive.css` — Added analytics KPI, chart grid, filter form, and ML explorer styles/breakpoints (zero blue, violet, or purple hues).
- `.gitignore` — Added `backups/*.sql`.

---

## 3. Analytics Queries & Metric Formulas (MySQL 5.7 Compatible)

All queries avoid MySQL 8 CTEs (`WITH`) and window functions (`OVER (...)`) and use PDO native prepared statements with distinct placeholders:

1. **Date Range Bounds (`vr_analytics_date_bounds`):** Computes `LEAST(MIN(pickup_date), MIN(DATE(bookings.created_at)), MIN(DATE(COALESCE(payments.paid_at, payments.created_at))), MIN(DATE(users.created_at)))` through `GREATEST(MAX(return_date), MAX(DATE(bookings.created_at)), MAX(DATE(COALESCE(payments.paid_at, payments.created_at))), today)`. Custom `?start_date=&end_date=` filters validate `YYYY-MM-DD` and `end_date >= start_date`.
2. **Booking Metrics & Trends (`bookings.pickup_date BETWEEN :start AND :end`):**
   - Counts total and status breakdowns (`confirmed`, `active`, `completed`, `cancelled`, `pending`, `rejected`).
   - **Cancellation Rate:** `ROUND(COUNT(booking_status = 'cancelled') / COUNT(*) * 100, 1)` (`0.0%` when total is `0`).
   - **Trends:** Monthly (`%Y-%m`), ISO Weekly (`%x-W%v`), and Daily (`pickup_date`) series toggled interactively in Chart.js.
3. **Revenue & Payments (`DATE(COALESCE(p.paid_at, p.created_at)) BETWEEN :start AND :end`):**
   - **Total Paid Collected:** `SUM(p.amount)` where `p.payment_status = 'paid'`.
   - **Simulated Demo Digital Paid:** `SUM(p.amount)` where `p.payment_status = 'paid' AND p.payment_method <> 'cash_at_pickup'`.
   - **Admin-Recorded Cash Paid:** `SUM(p.amount)` where `p.payment_status = 'paid' AND p.payment_method = 'cash_at_pickup'`.
   - **Pending Receivables:** `SUM(p.amount)` where `p.payment_status = 'pending' AND b.booking_status NOT IN ('cancelled', 'rejected')`.
   - `refund_pending`, `refunded`, and `failed` amounts are tracked separately and excluded from Paid totals.
4. **Fleet Utilization:**
   - **Point-in-Time Utilization (Today `Asia/Kolkata`):** `COUNT(DISTINCT vehicles with status='rented' or overlapping confirmed/active booking today) / COUNT(vehicles WHERE status <> 'inactive') * 100`.
   - **Period Booked-Day Utilization:** `SUM(GREATEST(0, DATEDIFF(LEAST(return_date, end_plus_1), GREATEST(pickup_date, start))))` across `confirmed`, `active`, and `completed` bookings overlapping `[start, end]`, divided by `(active_fleet * window_days) * 100`.
5. **Category, Vehicle, Location & Customer Engagement:** Counts active units, pickup bookings, booked days, top 8 vehicles, monthly new customer registrations, and anonymized customer engagement buckets (`0`, `1`, `2+` bookings via MySQL 5.7 derived table — zero PII exposed).

---

## 4. Machine Learning Module Results (UCI Bike Sharing)

- **Dataset & Citation:** Fanaee-T, Hadi, and Joao Gama (2013), *Bike Sharing Dataset*, UCI Machine Learning Repository (`ml/dataset/hour.csv`, `17,379` rows, `2011-01-01` to `2012-12-31`, `0` missing values, `0` duplicate timestamps).
- **Target & Leakage Prevention:** Target is `cnt`. Both `casual` and `registered` were verified to sum strictly to `cnt` and were **dropped** prior to feature engineering, along with `instant` and raw `dteday`.
- **Chronological Split (`SEED = 42`):**
  - **Training:** `2011-01-01` to `2012-05-31` (`12,283` rows; `12,115` after `168`-hour initial lag warm-up).
  - **Validation (model selection):** `2012-06-01` to `2012-08-31` (`2,208` rows).
  - **Holdout Test:** `2012-09-01` to `2012-12-31` (`2,888` rows).
- **Lag Features & Forecast Horizon:** `cnt_lag_1h`, `cnt_lag_2h`, `cnt_lag_24h`, `cnt_lag_168h`, and `cnt_roll_mean_24h` are shifted strictly from past values (`shift >= 1`) and support **only a 1-hour-ahead (`t + 1h`) forecast horizon**. Because planned future lookups in the PHP dashboard lack live `t - 1` bike counts, a separate **Calendar + Weather Scenario Regime** (no `cnt` lags) was also evaluated and used to generate the offline JSON lookup table.

### Actual Chronological Evaluation Metrics (`2012-09-01` to `2012-12-31`, 2,888 Hours)

| Regime & Model | Val MAE | Val RMSE | Val R&sup2; | Test MAE | Test RMSE | Test R&sup2; | Beats Baseline? |
|---|---|---|---|---|---|---|---|
| **Baseline (Train Mean by Hour &times; Weekday)** | `125.021` | `165.289` | `0.4430` | `105.922` | `152.941` | `0.5063` | Reference |
| **Scenario (No Lags):** Ridge Regression | `129.235` | `188.937` | `0.2722` | `115.787` | `188.908` | `0.2468` | **No** |
| **Scenario (No Lags):** Decision Tree | `95.221` | `131.096` | `0.6496` | `96.463` | `139.864` | `0.5871` | Yes |
| **Scenario (No Lags):** Random Forest *(Selected)* | `93.758` | `126.194` | `0.6753` | `91.747` | `131.343` | `0.6359` | Yes |
| **Scenario (No Lags):** HistGradientBoosting | `94.894` | `126.635` | `0.6731` | `89.266` | `127.631` | `0.6562` | Yes |
| **1h-Ahead + Lags:** Ridge Regression | `54.373` | `79.345` | `0.8717` | `55.744` | `83.617` | `0.8524` | Yes |
| **1h-Ahead + Lags:** Decision Tree | `51.607` | `83.523` | `0.8578` | `45.995` | `80.331` | `0.8638` | Yes |
| **1h-Ahead + Lags:** Random Forest | `36.191` | `56.714` | `0.9344` | `37.227` | `63.424` | `0.9151` | Yes |
| **1h-Ahead + Lags:** HistGradientBoosting *(Selected)* | `32.967` | `50.237` | `0.9485` | `34.596` | `56.200` | `0.9333` | Yes |

*(Observed-weather note: holdout test features reflect historically observed weather in Washington, D.C., not forecast weather; prospective operational errors with forecast uncertainty may be higher.)*

---

## 5. PHP–ML Offline Integration & Own-Data Plan
- **Architecture:** `ml/train_model.py` writes `ml/models/model_metadata.json` and `ml/models/offline_predictions.json`. PHP reads these JSON files via `vr_analytics_load_offline_ml()` — zero shell commands (`exec`/`shell_exec`) are called from web requests.
- **Advisory Isolation:** Every prediction card displays: **"Advisory only. Based on 2011–2012 Washington, D.C. bike-share data. Not VeloRent demand. Not applicable to cars or scooters."** Predictions never alter availability, booking approval, maintenance blocking, or rental prices.
- **Own-Data Readiness (`admin/export-rental-history.php`):** Exports `26` non-personal operational rows (`record_ref`, `category_name`, `category_slug`, `pickup_city`, `pickup_hub`, `return_city`, `pickup_date`, `return_date`, `total_days`, `daily_rate_inr`, `total_amount_inr`, `booking_status`, `booking_created_date`) with CSV formula neutralization and zero PII. Includes explicit documentation that `cancelled`/`rejected` rows are flagged for separate modeling, seed/test records must never be treated as real demand, at least `12–24 months` (`1,000+` real bookings per category/hub) are required before retraining, and bookings capped by fleet inventory understate unconstrained peak demand.

---

## 6. Executed Verification & Test Results

### A. Stage 7 Security, Analytics & ML Integration Checks (`27/27 PASS`)
- **Apache File Protection (`13/13 PASS`):** HTTP `403` confirmed on `/backups/`, `/backups/VeloRent_Phase6_Database_Backup.sql`, `/ml/`, `/ml/train_model.py`, `/ml/predict.py`, `/ml/requirements.txt`, `/ml/dataset/hour.csv`, `/ml/models/model_metadata.json`, `/ml/models/offline_predictions.json`, `/ml/models/bike_demand_scenario_model.joblib`, `/ml/artifacts/eda_hourly_profile.png`, `/config/database.local.php`, and `/config/database.test.php`.
- **RBAC & CSRF Protection (`6/6 PASS`):** Guests (`302`/`403`) and customers (`302`/`403`) blocked from `admin/analytics.php`, `api/analytics.php`, and `admin/export-rental-history.php`; invalid CSRF on CSV export rejected cleanly.
- **SQL Reconciliation & Input Handling (`5/5 PASS`):** `api/analytics.php` matches direct SQL queries (`total=26`, `cancelled=1`, `paid=226050`, `pending=25160`, `customers=21`, October window `count=4`); empty range `2029-01-01`–`2029-01-10` renders graceful empty state; SQLi/malformed dates rejected with warning banner; CSV export outputs `27` lines (`header + 26 bookings`) with zero PII.
- **Graceful Degradation, ML CLI & Palette (`3/3 PASS`):** Temporarily removing `offline_predictions.json` keeps `admin/analytics.php` and `index.php` returning HTTP `200` with clear unavailable banner; `ml/predict.py --season 4 --workingday 1 --weather 1 --hour 9` returns valid JSON (`209` bikes/hr); custom CSS/JS/Python palette audit passes with zero blue/violet/purple values.

### B. Phase 1–6 Write, Concurrency & Regression Suite on `velorent_test` (`11/11 PASS`)
Re-executed after all Phase 7 edits (`run_velorent_test_suite.php` against `http://localhost/VeloRentTest/`):
- **T1:** Customer registration (`role=admin` ignored -> `customer`, duplicate rejected) — **PASS**.
- **T2:** Failed-login throttling (`5` failures -> `locked_until` set, 6th blocked) — **PASS**.
- **T3:** Booking creation (`cash_at_pickup` -> `confirmed`/`pending`, `demo_upi` success -> `confirmed`/`paid`, `demo_card` failure -> `cancelled`/`failed`) — **PASS**.
- **T4:** Parallel concurrent double-booking prevention via `curl_multi` across 2 separate sessions -> `1` confirmed, `1` rejected (`just reserved`), `1` row in DB — **PASS**.
- **T5:** Cancellation payment status transitions (`paid` -> `refund_pending`, cash `pending` -> `not_due`) — **PASS**.
- **T6:** Admin Category, Location & Vehicle CRUD + delete/deactivate safety guards — **PASS**.
- **T7:** Cash payment recording (`recorded_by_admin_id=1`, `recorded_at`, `paid_at`) — **PASS**.
- **T8:** Maintenance booking-overlap blocking, `in_progress` blocking, and `completed` fleet release — **PASS**.
- **Reg-1, Reg-2, Reg-3:** Pending booking `#25` confirmation, date-filtered vehicle search, role blocking, CSRF rejection, invoice ownership (`?ref=VR-...`), and same-day turnover pricing (`₹6,400`) — **PASS**.
- Post-cleanup counts on `velorent_test` restored cleanly to baseline; `velorent_db` checksums verified `PRODUCTION_UNTOUCHED=YES`.

### C. Known Limitations & Remaining Unverified Items
- **Visual Browser Pixel/Viewport Inspection:** CSS responsive breakpoints (`assets/css/responsive.css`) and Chart.js DOM wiring were verified via code/CSS inspection and HTTP/JS output checks; interactive visual rendering across physical viewports (`1440px`, `768px`, `375px`) in a live browser GUI remains **not verified** in this headless terminal run (recommended quick visual check in Chrome/Edge DevTools).
- **Stage 2 Minor Note Preserved:** `api/vehicle-search.php` (listed in early roadmap) was not implemented because `customer/vehicles.php` already handles server-side PDO search/filtering directly.
- **ML Scope:** Trained strictly on 2011–2012 Washington, D.C. bike-sharing counts; experimental only until sufficient real VeloRent booking history accumulates.
