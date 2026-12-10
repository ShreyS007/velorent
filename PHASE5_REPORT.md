# VeloRent — Phase 5 Booking, Payment & Invoices Report

## 1. Phase 1–4 Preservation Confirmation

All Phase 1 schema/config files, Phase 2 layouts/assets, Phase 3 authentication/role guards (`includes/auth.php`, `register.php`, `login.php`, `admin/login.php`, `logout.php`, `admin/dashboard.php`, `scripts/create_admin.php`), and Phase 4 discovery/availability logic (`includes/vehicle-repository.php`, `customer/vehicles.php`) were preserved without rewriting completed functionality or deleting existing seed data.

---

## 2. Files Created & Changed

### Created
- `database/migrations/003_phase5_booking_payments.sql` — Safe, additive, idempotent migration extending `payments.payment_status` and adding `bookings.submission_token` + `bookings.invoice_number` with unique indexes.
- `includes/booking-repository.php` — Transactional booking creation (`SELECT ... FOR UPDATE`), unique booking reference generator, `pending` policy, effective status helper, customer booking queries, transactional cancellation, and invoice lookup.
- `customer/booking-confirmation.php` — Review & confirm workflow with return hub selection, demo payment method & outcome selector, price-change detection, duplicate submission guard, and PRG confirmation summary.
- `customer/my-bookings.php` — Customer-only booking history with `All`, `Upcoming`, `Active`, `Completed`, and `Cancelled` tabs, empty state, invoice links, and POST CSRF cancellation forms.
- `customer/cancel-booking.php` — POST-only, CSRF-verified cancellation handler enforcing ownership and cutoff rules.
- `customer/invoice.php` — Database-driven printable invoice (`@media print` CSS + `window.print()`) accessible strictly to the booking owner or a logged-in admin, using saved `daily_rate` and `total_amount` snapshots.
- `assets/js/booking.js` — Toggles demo payment simulation outcome controls, disables double-click resubmits on confirmation, and asks confirmation before booking cancellation.

### Modified
- `customer/vehicle-details.php` — Added **"Proceed to Booking Confirmation"** CTA inside the available price estimate box.
- `customer/dashboard.php` — Replaced the static Phase 3 empty placeholder with live customer recent bookings summary (and genuine empty state when a customer has 0 bookings).
- `includes/header.php` & `includes/footer.php` — Added `My Bookings` link for logged-in customers and `no-print` class on header/footer for clean invoice printing.
- `assets/css/style.css` & `assets/css/responsive.css` — Added booking list cards, status filter tabs, payment option cards, printable invoice layout, and `@media print` rules (zero blue, violet, or purple colors).

---

## 3. Database Schema Changes (`003_phase5_booking_payments.sql`)

Inspecting `database/velorent.sql` showed `payments.payment_status` had `ENUM('pending', 'paid', 'failed', 'refunded')`. To support Phase 5 cancellation states without destroying existing payment records:
- `payments.payment_status` is safely modified to `ENUM('pending', 'paid', 'failed', 'refund_pending', 'not_due', 'refunded') NOT NULL DEFAULT 'pending'`.
- `bookings.submission_token` (`VARCHAR(64) NULL UNIQUE`) and `bookings.invoice_number` (`VARCHAR(32) NULL UNIQUE`) are added via an `INFORMATION_SCHEMA`-guarded stored procedure so running the migration multiple times on MySQL 5.7+ or MariaDB 10.4+ is idempotent.

**Action Required Before Testing**: Run `database/migrations/003_phase5_booking_payments.sql` in MySQL/phpMyAdmin after `velorent.sql`, `001_create_login_attempts.sql`, and `002_phase4_discovery_indexes.sql`.

---

## 4. Booking Workflow, Locking Strategy & `pending` Policy

### `pending` Booking Policy
- Phase 5 never creates unpaid `'pending'` bookings.
- Existing legacy `'pending'` seed rows do **not** block availability; only `'confirmed'` and `'active'` bookings block overlapping dates.
- Confirmed bookings whose `return_date` is strictly before today (`Asia/Kolkata`) are treated as `'completed'` via `vr_effective_booking_status()`.

### Double-Booking Prevention (InnoDB Transaction + `SELECT ... FOR UPDATE`)
Inside `vr_create_booking_transaction()`:
1. Check `submission_token` idempotency (plus session single-use consumption + unique DB key) to prevent duplicate bookings on browser refresh or double-click.
2. Begin InnoDB transaction (`$pdo->beginTransaction()`).
3. Lock the target vehicle row first: `SELECT ... FROM vehicles ... WHERE vehicle_id = :vid LIMIT 1 FOR UPDATE`.
4. Verify vehicle is active (`status <> 'inactive'`) and its hub is active (`is_active = 1`).
5. Compare `vehicles.price_per_day` against `expected_daily_rate` from the review screen; if the tariff changed, roll back, issue a fresh token, and require re-confirmation.
6. Recheck overlapping `confirmed` and `active` bookings under lock: `pickup_date < :req_return AND return_date > :req_pickup FOR UPDATE`.
7. Recheck `maintenance` conflicts (`scheduled` / `in_progress` using `maintenance_date` and `completion_date`) under lock (`FOR UPDATE`).
8. Compute `days = return - pickup`, `daily_rate`, and `total_amount = round(days * daily_rate, 2)` strictly in PHP from the locked DB row, then insert `bookings` and `payments` (`is_demo = 1`) and `commit()`. Any conflict or error triggers `rollBack()`.

---

## 5. Demo Payment Matrix, Cancellation Rules & Invoice

### Demo Payment Matrix
Every payment screen and invoice clearly states **"Demo payment — no real money is charged"**. No card numbers, CVVs, or UPI PINs are collected or stored.

| Payment Choice | Demo Outcome | Booking Status | Payment Status |
| :--- | :--- | :--- | :--- |
| Cash at Pickup Hub | N/A | `confirmed` | `pending` |
| Demo UPI / Demo Card | `success` | `confirmed` | `paid` |
| Demo UPI / Demo Card | `failure` | `cancelled` | `failed` |

### Self-Cancellation Rules (`customer/cancel-booking.php`)
- POST-only with CSRF validation inside an InnoDB `FOR UPDATE` transaction.
- Enforces `bookings.user_id = $_SESSION['user_id']`, effective status `'confirmed'`, and `pickup_date > today (Asia/Kolkata)` (allowed up to the day before pickup).
- Preserves the row (`booking_status = 'cancelled'`, `cancelled_at = NOW()`).
- Updates linked payment: `'paid'` -> `'refund_pending'` (demo status only, never claims real funds were refunded); cash `'pending'` -> `'not_due'`.

### Printable Invoice (`customer/invoice.php`)
- Accessible only to the booking owner (`user_id` match) or a logged-in admin (`role = 'admin'`), with `no-store` cache headers.
- Displays VeloRent branding, `invoice_number`, `booking_reference`, customer details, vehicle & category, hubs, dates, days, saved `daily_rate` snapshot, `total_amount`, payment status, generation timestamp (`Asia/Kolkata`), and print/PDF support via `@media print`.
- Cancelled bookings display a clear **Booking Cancelled** banner.

---

## 6. Checks Run vs. Unverified Functionality

### Automated Static Checks Executed Locally
- **JavaScript Syntax (`node --check`)**: Passed on `main.js`, `vehicles.js`, `validation.js`, and `booking.js`.
- **Palette & Asset Audit (`verify_phase2.py`)**: Confirmed all 40 CSS/SVG files contain zero blue, violet, or purple colors and all image assets exist.
- **Phase 4 & Phase 5 Static Security Audits (`verify_phase4.py`, `verify_phase5.py`)**: Verified InnoDB `beginTransaction()` / `FOR UPDATE` / `commit()` / `rollBack()`, CSRF + POST checks, ownership filters (`user_id`), demo payment disclaimers, absence of card/CVV/PIN inputs, `window.print()`, and preserved Phase 1–4 files.

### Unverified Functionality & Environment Limitations
- **PHP / Apache / MySQL Runtime**: PHP and XAMPP are not installed on this machine, and `MySQL57` `root@localhost` requires a password not configured locally. Therefore, **no live PHP/MySQL transactions, concurrency tests, or browser tests were executed**.

---

## 7. Manual XAMPP Testing Checklist (Including Simultaneous Booking Test)

1. **Migrations**: Import/run `database/migrations/003_phase5_booking_payments.sql` in phpMyAdmin/MySQL after Phases 1–4 SQL files.
2. **Access Control**:
   - Visit `customer/booking-confirmation.php`, `customer/my-bookings.php`, and `customer/invoice.php` while logged out -> redirected to `login.php`.
   - Visit those pages as an admin -> `booking-confirmation.php` / `my-bookings.php` redirect to `admin/dashboard.php`; `invoice.php` allows admin inspection.
3. **Booking, Demo Payment & Price Integrity**:
   - Select Vehicle 1 and open dates -> verify `customer/booking-confirmation.php` computes `days * price_per_day` in PHP.
   - Test **Cash at Pickup** (`Confirmed` + `Pending`), **Demo UPI/Card Success** (`Confirmed` + `Paid`), and **Demo UPI/Card Failure** (`Cancelled` + `Failed`; dates remain free for booking again).
   - Tamper with `expected_daily_rate` or update `vehicles.price_per_day` in MySQL between review and confirm -> confirm price-change warning appears and asks to re-confirm.
   - Refresh the confirmation page (`?ref=VR-...`) or double-click Confirm -> only 1 booking row is created.
4. **Simultaneous Double-Booking Test (Concurrency)**:
   - Open two different customer sessions (e.g. Customer A in Chrome, Customer B in Edge/Incognito) on `customer/booking-confirmation.php` for the **same vehicle and overlapping dates** (e.g., `2026-12-28` to `2026-12-30`).
   - Click **Confirm Reservation** in both browsers at the same time (or fire two concurrent `curl -X POST` requests with each customer's cookie + CSRF/submission tokens).
   - Verify **only ONE** request creates a `confirmed` booking in `bookings`, and the second request fails cleanly with `"Sorry, those dates were just reserved by another customer."`
5. **My Bookings, Cancellation & Ownership**:
   - Test `All`, `Upcoming`, `Active`, `Completed`, and `Cancelled` tabs in `customer/my-bookings.php`.
   - Cancel a future `Paid` booking -> `Cancelled` + payment `Refund Pending`, and the dates become available again.
   - Cancel a future `Cash` booking -> `Cancelled` + payment `Not Due`.
   - Attempt to cancel a booking whose `pickup_date <= today` or belonging to another customer (`booking_id` tampered in POST) -> rejected on server.
   - Open `customer/invoice.php?ref=<other-customers-ref>` -> blocked (`404` / access denied).
6. **Invoice Printing & Security**:
   - Open `customer/invoice.php?ref=<confirmed-ref>` and trigger **Print / Save as PDF** -> verify header, footer, and buttons are hidden cleanly.
   - Submit altered/missing `csrf_token` on booking or cancellation -> rejected (`403`).

---

## 8. Known Limitations (By Design for Phase 5)

- Admin vehicle CRUD, customer/booking management, payment verification tools, analytics dashboards, and ML demand prediction remain out of scope for Phase 5 and belong to Phase 6+.
- Payment workflows are explicitly simulated demo flows and do not integrate a live payment gateway.

---

## 9. Final Pre-Close Source-Code Audit Results

A manual source-code audit was performed across `includes/vehicle-repository.php`, `includes/booking-repository.php`, `customer/booking-confirmation.php`, `customer/my-bookings.php`, `customer/cancel-booking.php`, and `customer/invoice.php` (runtime execution remains unverified without XAMPP/PHP):

| Audit Criterion | Static Inspection Status | Notes & Fixes Applied |
| :--- | :--- | :--- |
| 1. Ongoing maintenance (`status = 'in_progress'`, `completion_date IS NULL`) blocks availability | **PASS** (Static) / **NOT VERIFIED** (Runtime) | `vr_maintenance_conflict_sql()` blocks when `m.completion_date IS NULL AND m.status = 'in_progress' AND m.maintenance_date < :req_return`, reinforced by the `vehicles.status = 'maintenance'` check inside `vr_create_booking_transaction()`. |
| 2. Booking and payment inserts are atomic (`rollBack()` on payment failure) | **PASS** (Static) / **NOT VERIFIED** (Runtime) | Both `INSERT INTO bookings` and `INSERT INTO payments` execute inside a single InnoDB transaction (`$pdo->beginTransaction()` / `$pdo->commit()`), with `$pdo->rollBack()` in `catch (Throwable $e)`. |
| 3. Submission tokens bound to customer & individual booking attempt; reuse safe | **PASS** (After Fix) / **NOT VERIFIED** (Runtime) | **Fixed during audit**: updated `vr_issue_booking_submission_token()` and `vr_consume_booking_submission_token()` to bind `user_id`, `vehicle_id`, `pickup_date`, and `return_date` inside `$_SESSION` (previously only stored timestamp), added strict 48-hex format check before DB duplicate lookup (`WHERE submission_token = :tok AND user_id = :uid`), and kept `UNIQUE KEY uq_bookings_submission_token` in MySQL. |
| 4. Vehicle-row locking serializes simultaneous attempts for same vehicle | **PASS** (After Fix) / **NOT VERIFIED** (Runtime) | **Fixed during audit**: narrowed `SELECT ... FOR UPDATE` to lock **only** the `vehicles` row (`WHERE vehicle_id = :vid FOR UPDATE`) and moved `locations.is_active` check to a non-locking query so different vehicles at the same hub do not contend on the `locations` row, while concurrent requests for the same vehicle serialize cleanly. |
| 5. Cancellation and invoice ownership checks cannot be bypassed | **PASS** (Static) / **NOT VERIFIED** (Runtime) | `cancel-booking.php` enforces `requireCustomer()`, POST-only, CSRF, `user_id` from session, and `WHERE booking_id = :bid AND user_id = :uid`. `invoice.php` enforces `requireLogin()`, `sendNoStoreHeaders()`, and restricts `vr_db_get_booking_by_reference()` to `user_id = :uid` for non-admin sessions. **Also refined** `invoice.php` to show an explicit unavailable notice on legacy `'pending'` bookings. |

