# VeloRent — Phase 4 Vehicle Discovery, Search & Availability Report

## 1. Phase 3 Preservation Confirmation

All Phase 3 authentication, authorization, session security, CSRF protection, login throttling, and customer/admin dashboard files (`includes/auth.php`, `register.php`, `admin/login.php`, `logout.php`, `customer/dashboard.php`, `admin/dashboard.php`, `scripts/create_admin.php`) were preserved without rewriting or deleting any Phase 1–3 data.

---

## 2. Files Created & Changed

### Created
- `includes/vehicle-repository.php` — Database query layer, server-side date validation (`Asia/Kolkata`), booking & maintenance conflict engine, and PHP rental price calculator.
- `database/migrations/002_phase4_discovery_indexes.sql` — Additive composite indexes on `vehicles (fuel_type, transmission)` and `maintenance (vehicle_id, status, maintenance_date, completion_date)`.
- `database/seeds/phase4_availability_test_cases.sql` — Optional isolated edge-case test records (`booking_id` 9001–9003, `maintenance_id` 9001–9002).
- `database/seeds/phase4_availability_cleanup.sql` — Cleanup script removing those optional test records.

### Modified
- `includes/functions.php` — Set default timezone to `Asia/Kolkata` and added `vr_sanitize_internal_redirect()` to prevent open redirects.
- `index.php` — Replaced `sample-data.php` with live PDO queries (`vr_db_get_categories()`, `vr_db_get_locations()`, `vr_db_get_featured_vehicles()`) and `Asia/Kolkata` min date constraints.
- `includes/vehicle-card.php` — Displays live MySQL model/year/city/specs/status/INR price and forwards selected `pickup_date` / `return_date` into `View Details` links.
- `customer/vehicles.php` — Database-backed search (name/model/brand), multi-filter (`category`, `location`, `min_price`, `max_price`, `fuel_type`, `transmission`, `status`, `pickup_date`, `return_date`), allowlisted sorting (`featured`, `price_asc`, `price_desc`, `name_asc`, `newest`), 12-per-page pagination preserving all filters, empty state, and error handling.
- `customer/vehicle-details.php` — Database-backed details view (excluding internal `registration_number`), 404 handling for missing/invalid/inactive IDs, customer-login-gated **Check Availability** form, conflict-type messaging (`booking` vs `maintenance`), and server-side PHP price breakdown.
- `login.php` — Preserves and honors sanitized internal `redirect` parameters so guests who trigger **Check Availability** return to the exact vehicle and selected dates after customer login.
- `assets/js/vehicles.js` — Updated catalog form script for server-backed GET filtering/sorting (resetting `page=1`) and client date hints.
- `assets/js/main.js` — Added pickup/return date synchronization for `#availabilityCheckForm`.
- `assets/css/style.css` & `assets/css/responsive.css` — Added expanded 4-column filter grid, pagination bar, availability date grid, and price estimate card styling.

---

## 3. Database Queries, Schema Alignment & Migration

Queries strictly align with `database/velorent.sql`:
- `vehicles.status`: `ENUM('available', 'rented', 'maintenance', 'inactive')` (`inactive` excluded from public discovery and availability).
- `locations.is_active`: `TINYINT(1)` (only active hubs `is_active = 1` are queried).
- `bookings.booking_status`: `ENUM('pending', 'confirmed', 'active', 'completed', 'cancelled', 'rejected')`.
- `maintenance.status`: `ENUM('scheduled', 'in_progress', 'completed', 'cancelled')`, evaluated with `maintenance_date` and nullable `completion_date`.
- All queries use PDO native prepared statements (`ATTR_EMULATE_PREPARES => false`) with unique parameter placeholders per occurrence.

**Migration Required Before Testing**:
Run `database/migrations/002_phase4_discovery_indexes.sql` in MySQL/phpMyAdmin (after `velorent.sql` and `001_create_login_attempts.sql`).

---

## 4. Availability & Price Calculation Logic

### Date Validation (`vr_validate_rental_dates`)
- Uses `Asia/Kolkata` timezone for `"today"`.
- Both `pickup_date` and `return_date` must be valid `YYYY-MM-DD` dates.
- `pickup_date >= today` and `return_date > pickup_date`.

### Booking Conflict Rule
- Blocking statuses: `('confirmed', 'active')`.
- Non-blocking statuses: `'pending'`, `'cancelled'`, `'rejected'`, `'completed'`.
- Overlap condition: `existing_pickup_date < requested_return_date AND existing_return_date > requested_pickup_date`.
- Same-day return and new pickup are allowed (strict `<` and `>` inequalities).
- When unavailable, the user is told a booking conflict exists without exposing any customer identity or booking reference.

### Maintenance Conflict Rule (`vr_maintenance_conflict_sql`)
- `'completed'` and `'cancelled'` maintenance records never block.
- `'scheduled'` or `'in_progress'` with non-null `completion_date`: blocks only when `maintenance_date < requested_return_date AND completion_date >= requested_pickup_date` (bounded by the completion date).
- `'scheduled'` with `completion_date IS NULL`: blocks only its scheduled `maintenance_date` (`maintenance_date >= requested_pickup_date AND maintenance_date < requested_return_date`).
- `'in_progress'` with `completion_date IS NULL`: blocks from `maintenance_date` onward (`maintenance_date < requested_return_date`) until completed.
- If `vehicles.status = 'maintenance'` has no active/scheduled `completion_date` before `requested_pickup_date`, the vehicle is treated as currently in maintenance.

### Price Estimate Calculation
- Calculated exclusively in PHP from `vehicles.price_per_day` in MySQL:
  - `rental_days = (return_date - pickup_date)` in days (e.g., Dec 10 to Dec 13 = `3` days).
  - `estimated_total = round(rental_days * price_per_day, 2)`.

---

## 5. Checks Run vs. Environment Limitations

### Automated Static Checks Executed Locally
- **JavaScript Syntax (`node --check`)**: Passed on `assets/js/main.js`, `assets/js/vehicles.js`, and `assets/js/validation.js`.
- **Palette & Asset Audit (`verify_phase2.py`)**: Confirmed all 40 CSS/SVG files have zero blue, violet, or purple colors and all image assets exist.
- **Phase 4 Static Code Inspection (`verify_phase4.py`)**: Verified `index.php`, `customer/vehicles.php`, and `customer/vehicle-details.php` use `vehicle-repository.php` instead of `sample-data.php`, `Asia/Kolkata` timezone is set, distinct PDO placeholders are used, `VR_ALLOWED_SORTS` allowlist is enforced, `registration_number` is omitted from public views, `vr_sanitize_internal_redirect` exists, and all Phase 3 auth files remain intact.

### Unverified Functionality & Environment Limitations
- **PHP / Apache / MySQL Runtime**: PHP and XAMPP are not installed on this machine, and `MySQL57` `root@localhost` requires a password not configured locally. Therefore, **no PHP/MySQL runtime or live browser tests were executed**.

---

## 6. Manual XAMPP Testing Checklist

Before proceeding to Phase 5, verify all items below in XAMPP (`http://localhost/VeloRent/`):

1. **Database Setup & Connectivity**:
   - Import `database/velorent.sql`, `database/migrations/001_create_login_attempts.sql`, and `database/migrations/002_phase4_discovery_indexes.sql`.
   - Configure `config/database.local.php` if MySQL `root` has a password, then verify `php config/verify_db.php` outputs `[SUCCESS]`.
2. **Phase 3 Customer & Admin Authentication**:
   - Test customer registration (`register.php`), customer login (`login.php` -> `customer/dashboard.php`), admin setup (`php scripts/create_admin.php`), admin login (`admin/login.php` -> `admin/dashboard.php`), role isolation, CSRF check, 5-failure throttling, and POST logout.
3. **Vehicle Discovery, Filters, Sorting & Pagination**:
   - Confirm `index.php` shows live MySQL categories and 6 featured vehicles.
   - Open `customer/vehicles.php`: confirm 12 vehicles render on Page 1 across 3 pages (32 total seeded vehicles, excluding any `inactive`).
   - Test each category (`Cars`, `Bikes`, `Scooters`), search by name/model (`Creta`, `Duke`, `Activa`), location filter, min/max price (`1000` to `2500`), fuel type, transmission, status, combined filters, `price_asc` / `price_desc` / `name_asc` / `newest` sorts, and pagination page 2 preserving active query params.
   - Click **Reset Filters** and confirm all filters clear cleanly; test impossible filter values to confirm the **No vehicles found** empty state.
4. **Vehicle Details & Access Rules**:
   - Visit `customer/vehicle-details.php?id=1` as a guest -> confirm details display without internal `registration_number`.
   - Visit `?id=99999`, `?id=abc`, or missing `?id` -> confirm HTTP 404 **Vehicle not found** page.
   - As a guest, submit dates in **Check Availability** -> confirm redirect to `login.php?redirect=...`, and after signing in as a customer (`aarav.sharma@example.com`), confirm automatic return to the same vehicle with the chosen dates evaluated.
   - Test external redirect injection (`login.php?redirect=https://example.com`) -> confirm it ignores the external domain and redirects to `customer/dashboard.php`.
5. **Availability Rules, Maintenance & Price Calculation**:
   - Optional: import `database/seeds/phase4_availability_test_cases.sql` for isolated test cases, then test:
     - Past pickup date, equal dates (`pickup == return`), reversed dates (`return < pickup`) -> rejected with clear messages.
     - Vehicle 4 (`2026-12-15` to `2026-12-18` confirmed): Dec 16–17 -> **Unavailable (booking conflict)**; Dec 12–15 and Dec 18–20 (same-day turnover) -> **Available**; Dec 20–23 (pending) and Dec 24–26 (cancelled) -> **Available**.
     - Vehicle 6 (`2026-12-27` to `2026-12-28` scheduled maintenance): Dec 27–29 -> **Unavailable (maintenance conflict)**; Dec 20–23 and Dec 29–31 -> **Available**.
     - Vehicle 1 (`3600/day`) for 3 days (e.g., Dec 10 to Dec 13 or Dec 20 to Dec 23) -> shows `₹3,600 / day`, `3 days`, `₹10,800` estimated total.
   - Test SQL injection payloads (`' OR 1=1 --`) in `q` and filter params -> safely parameterized.
   - Clean up optional test records afterward using `database/seeds/phase4_availability_cleanup.sql`.

---

## 7. Known Limitations (By Design for Phase 4)

- Booking creation, reservation confirmation, cancellation, payments, invoices, admin vehicle CRUD, analytics charts, and ML demand prediction are intentionally excluded from Phase 4.
- `about.php` remains static Phase 2 prose using `includes/sample-data.php` category descriptions.
