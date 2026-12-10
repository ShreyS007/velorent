# VeloRent — Phase 6 Admin Management System Report

## 1. Phase 1–5 Preservation Confirmation

All Phase 1 schema/config files, Phase 2 layouts/assets, Phase 3 authentication/role separation (`includes/auth.php`, `register.php`, `login.php`, `admin/login.php`, `logout.php`, `scripts/create_admin.php`), Phase 4 vehicle discovery/availability (`includes/vehicle-repository.php`, `customer/vehicles.php`, `customer/vehicle-details.php`), and Phase 5 customer booking/cancellation/invoice flows (`customer/booking-confirmation.php`, `customer/my-bookings.php`, `customer/cancel-booking.php`, `customer/invoice.php`) were preserved and cleanly integrated with Phase 6 rules.

---

## 2. Files Created & Modified

### Created
- `database/migrations/004_phase6_admin_management.sql` — Safe, additive, idempotent migration adding `categories.is_active` (`TINYINT(1) DEFAULT 1`) and `payments.recorded_by_admin_id` / `payments.recorded_at` with foreign key to `users(user_id)`.
- `assets/images/vehicles/uploads/.htaccess` — Disables PHP/CGI/script execution and directory listing in the uploaded vehicle images folder.
- `includes/admin-repository.php` — Central PDO repository for dashboard queries, vehicle CRUD + secure image upload validation, safe delete/deactivate, category/location rules, customer directory/status management, strict booking state transitions, cash payment recording, and maintenance scheduling/release logic.
- `admin/vehicles.php`, `admin/add-vehicle.php`, `admin/edit-vehicle.php`, `admin/delete-vehicle.php`
- `admin/categories.php`, `admin/locations.php`
- `admin/customers.php`, `admin/customer-details.php`
- `admin/bookings.php`, `admin/booking-details.php`
- `admin/payments.php`, `admin/payment-details.php`
- `admin/maintenance.php`, `admin/add-maintenance.php`, `admin/edit-maintenance.php`

### Modified
- `admin/dashboard.php` — Replaced Phase 3 placeholder cards with live MySQL KPI counts, **Demo revenue**, pending receivables, and 4 operational lists.
- `includes/auth.php` & `login.php` — Added `vr_session_user_is_active()` inside `requireCustomer()` and `requireAdmin()` so deactivated accounts are logged out immediately even on existing sessions (`login.php?deactivated=1`).
- `includes/header.php` — Added full Phase 6 admin navigation (`Dashboard`, `Vehicles`, `Categories`, `Locations`, `Customers`, `Bookings`, `Payments`, `Maintenance`, `Logout` POST CSRF form) plus responsive mobile admin drawer.
- `includes/vehicle-repository.php` & `includes/booking-repository.php` — Enforced `categories.is_active = 1` alongside `locations.is_active = 1` on customer discovery, details, and booking transactions; updated `vr_effective_booking_status()` and `vr_db_get_customer_bookings()` so stored `booking_status` values drive customer booking filters while preserving historical records.
- `assets/css/style.css` & `assets/css/responsive.css` — Added KPI cards, admin data tables, thumbnails, split management layouts, and responsive admin navigation rules (zero blue, violet, or purple colors).

---

## 3. Database Migration (`004_phase6_admin_management.sql`)

**Action Required Before Testing**: Run `database/migrations/004_phase6_admin_management.sql` in MySQL/phpMyAdmin after `velorent.sql` and migrations `001`–`003`.

- `categories.is_active`: supports activating/deactivating categories without deleting data; inactive categories hide their vehicles from customer discovery and block bookings.
- `payments.recorded_by_admin_id` & `payments.recorded_at`: logs the administrator and timestamp whenever **Record cash received** is executed.
- `users.status` (`ENUM('active', 'inactive')`) and `locations.is_active` already existed in `velorent.sql`, so no duplicate columns were added.

---

## 4. Dashboard Calculations & Business Rules

### Dashboard (`admin/dashboard.php`)
- **Customers**: `COUNT(*)` where `role = 'customer'`.
- **Vehicles**: total, available (`status = 'available'`), rented today (distinct vehicles with `status = 'rented'` or `confirmed`/`active` bookings spanning today `Asia/Kolkata`), and in maintenance (`status = 'maintenance'`).
- **Bookings**: total, confirmed, active, completed, and cancelled counts from `bookings`.
- **Demo Revenue**: `SUM(amount)` where `payment_status = 'paid'`, explicitly labelled **Demo revenue**.
- **Pending Amounts**: `SUM(amount)` where `payment_status = 'pending'` and `booking_status NOT IN ('cancelled', 'rejected')`.
- **Lists**: 6 recent bookings, 6 new customers (no passwords), 6 recent payments, and up to 8 scheduled/in-progress maintenance records.

### Vehicles, Categories & Locations
- **Safe Vehicle Delete/Deactivate**: Vehicles with booking or maintenance history are never hard-deleted (marked `inactive` instead). Both deletion and manual deactivation are blocked if `confirmed` or `active` bookings exist, displaying the blocking booking references.
- **Image Upload Security**: Accepts only JPG, PNG, or WebP up to 2 MB, verifies MIME via `finfo(FILEINFO_MIME_TYPE)` and `getimagesize()`, generates randomized `bin2hex(random_bytes(16))` filenames, and stores inside `assets/images/vehicles/uploads/` protected by `.htaccess`.
- **Tariff Snapshot Protection**: Updating `vehicles.price_per_day` does not alter `bookings.daily_rate` or `bookings.total_amount` on existing bookings.
- **Categories & Locations**: Categories assigned to vehicles cannot be deleted. Locations referenced by `confirmed` or `active` bookings cannot be deactivated. Vehicles in inactive categories or locations cannot be listed, viewed by customers, or booked.

### Bookings, Payments, Customers & Maintenance
- **Booking Transitions (`vr_admin_transition_booking`)**:
  - `confirmed -> active` (only when `pickup_date <= today Asia/Kolkata`)
  - `active -> completed`
  - `confirmed -> cancelled` (Paid -> `refund_pending`; Cash Pending -> `not_due`)
  - `pending -> confirmed` (locks vehicle row and rechecks active vehicle/category/location + booking & maintenance conflicts) or `rejected`
  - All other transitions are rejected on the server.
- **Customer Filters Sync**: Customer `My Bookings` filters (`upcoming`, `active`, `completed`, `cancelled`) now query stored `bookings.booking_status` values directly, and `active` bookings continue blocking availability in Phase 4/5 queries.
- **Payments (`vr_admin_record_cash_received`)**: Only `cash_at_pickup` payments in `pending` status on non-cancelled/non-rejected bookings allow **Record cash received**, logging `recorded_by_admin_id` and `recorded_at`. No refunds or external gateway transactions are fabricated.
- **Customers**: Admin directory searches by name/email/phone without selecting or displaying password hashes. Activating/deactivating applies strictly to `role = 'customer'`, and `requireCustomer()` immediately logs out deactivated sessions.
- **Maintenance (`vr_admin_save_maintenance`)**: Blocks scheduling/starting maintenance that overlaps any `confirmed` or `active` booking. In-progress records with `NULL` `completion_date` keep blocking availability; `vehicles.status` returns to `'available'` only when no `in_progress` maintenance record remains (and never overwrites `'inactive'`).

---

## 5. Checks Run vs. Runtime Verification

### Automated Static Checks Executed Locally
- **JavaScript Syntax (`node --check`)**: Passed on `main.js`, `vehicles.js`, `validation.js`, and `booking.js`.
- **Palette & Asset Audit (`verify_phase2.py`)**: Confirmed 40 CSS/SVG files contain zero blue, violet, or purple colors.
- **Phase 4, 5 & 6 Static Security Audits (`verify_phase4.py`, `verify_phase5.py`, `verify_phase6.py`)**:
  - Verified `requireAdmin()` on all 16 admin PHP files.
  - Verified `csrfField()` and `verifyCsrfToken()` on all state-changing admin forms/POST handlers.
  - Verified `.htaccess` script-execution blocks, `finfo` + `getimagesize` + 2 MB upload checks, customer-only status updates (`role = 'customer'`), absence of `password` in customer admin pages, `vr_session_user_is_active()` in `includes/auth.php`, and active category/location enforcement in customer discovery & booking.

### Environment Limitation (Not Run Locally)
- **PHP / Apache / MySQL Runtime**: PHP and XAMPP are not installed in this environment, and `MySQL57` `root@localhost` requires a password not configured locally. Therefore, **live PHP/MySQL execution tests were not run**.

---

## 6. Manual XAMPP Testing Checklist

1. **Database Migration**: Run `database/migrations/004_phase6_admin_management.sql` after `velorent.sql` and migrations `001`–`003`.
2. **Access & CSRF Protection**:
   - Visit `admin/dashboard.php`, `admin/vehicles.php`, `admin/bookings.php`, `admin/payments.php`, `admin/customers.php`, `admin/maintenance.php`, `admin/categories.php`, `admin/locations.php` as guest and as customer -> all blocked/redirected.
   - Submit POST requests to `admin/delete-vehicle.php`, `admin/booking-details.php`, `admin/payment-details.php`, `admin/customer-details.php`, `admin/categories.php`, `admin/locations.php` with invalid `csrf_token` -> rejected (`403`).
3. **Dashboard Accuracy**: Compare KPI counts, Demo revenue, pending amounts, and lists on `admin/dashboard.php` against `SELECT` queries in phpMyAdmin.
4. **Vehicles & Upload Security**:
   - Add a vehicle with JPG/PNG/WebP under 2 MB -> saved with randomized filename in `assets/images/vehicles/uploads/`.
   - Attempt to upload a `.php` file renamed to `.jpg` or > 2 MB file -> rejected by `finfo`/`getimagesize`/size checks.
   - Edit price on a vehicle with past bookings -> confirm past booking `daily_rate` and `total_amount` remain unchanged.
   - Attempt to delete/deactivate a vehicle with a `confirmed`/`active` booking -> blocked with booking reference shown; delete a vehicle with historical `completed` bookings -> marked `inactive`; delete a brand-new vehicle with zero history -> deleted.
5. **Categories, Locations & Customers**:
   - Attempt to delete a category with vehicles -> blocked.
   - Deactivate a category or location -> confirm its vehicles disappear from `customer/vehicles.php` and cannot be booked.
   - Attempt to deactivate a location with confirmed/active bookings -> blocked.
   - Deactivate an active customer while they are signed in -> confirm their next request to `customer/dashboard.php` or `customer/booking-confirmation.php` logs them out immediately.
6. **Bookings, Payments & Maintenance**:
   - Test valid transitions (`Confirmed -> Active` on/after pickup date, `Active -> Completed`, `Confirmed -> Cancelled`, `Pending -> Confirmed/Rejected`) and confirm invalid ones (e.g. `Completed -> Active`, `Confirmed -> Active` before pickup date) are rejected.
   - Test **Record cash received** on a Pending cash payment -> marks `paid` and logs admin + timestamp; confirm button does not appear for demo UPI/card or cancelled bookings.
   - Schedule maintenance overlapping a confirmed booking -> blocked; complete an `in_progress` maintenance record -> vehicle returns to `available` only when no other `in_progress` maintenance exists.
7. **Phase 3–5 Regression**: Re-verify customer/admin login, discovery, availability, booking, cancellation, and printable invoices.

---

## 7. Known Limitations (By Design for Phase 6)

- Advanced analytics charts (Chart.js) and the Python/Scikit-learn demand prediction module belong to Phase 7 and are intentionally excluded here.
- Payments remain demo/manual cash workflows without external gateway APIs.
