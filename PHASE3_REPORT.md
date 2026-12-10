# VeloRent — Phase 3 Authentication & User Management Report

## 1. Phase 1 & 2 Verification Before Implementation

- Confirmed Phase 1 schema (`database/velorent.sql`) and PDO factory (`config/database.php`) were intact with `users` (`user_id`, `name`, `email`, `phone`, `password` as `VARCHAR(255)`, unique `email`, `role` as `ENUM('customer', 'admin')`, `status`, `created_at`).
- Confirmed Phase 2 UI/UX assets and public pages were complete and left intact without regenerating working templates or deleting seed data.

---

## 2. Files Created & Modified

### Created
- `database/migrations/001_create_login_attempts.sql` — Additive migration creating `login_attempts` for persistent database-backed login throttling (preserves all existing tables and data).
- `includes/auth.php` — Secure session bootstrap, cookie configuration (`HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS), 30-minute inactivity timeout, no-store cache headers, CSRF generation/verification, role middleware (`isLoggedIn()`, `requireLogin()`, `requireCustomer()`, `requireAdmin()`, `logoutUser()`), and MySQL login throttling helpers.
- `logout.php` — POST-only, CSRF-verified logout endpoint destroying session state, expiring the session cookie, and redirecting to the matching login page (`login.php` or `admin/login.php`).
- `customer/dashboard.php` — Customer-protected dashboard fetching live MySQL profile details, displaying an empty bookings state, linking to `customer/vehicles.php`, and providing a POST CSRF logout button.
- `admin/dashboard.php` — Admin-protected Operations Console displaying live MySQL admin identity and clearly marked `"Coming in a later phase"` placeholders for Vehicles, Bookings, Customers, and Analytics/ML.
- `scripts/create_admin.php` — CLI-only administrator provisioning script that rejects browser requests (`HTTP 403`), prompts interactively for admin details and password, and stores only `password_hash()` output.
- `storage/.htaccess` — Denies direct HTTP access to runtime error logs (`storage/logs/app.log`).

### Modified
- `includes/functions.php` — Added `vr_redirect()` and `vr_log_error()` (writes exception details to `storage/logs/app.log` without exposing SQL or credential errors to users).
- `includes/header.php` — Role-aware navigation (Guest: Login/Register; Customer: Explore, My Account, Logout; Admin: Dashboard, Management, Logout) using POST CSRF logout forms.
- `includes/footer.php` — Updated phase footer label.
- `register.php` — Server-side validation, duplicate email prevention, `password_hash()`, hardcoded `role = 'customer'` (ignoring any submitted `role`), input preservation (excluding passwords), CSRF protection, and redirect to `login.php`.
- `login.php` — Customer-only database login with `password_verify()`, role enforcement, uniform `"Invalid email or password."` error messaging, DB-backed 5-failure/15-minute throttling, `session_regenerate_id(true)`, and `"Forgot password?"` left marked for a later phase.
- `admin/login.php` — Admin-only database login using the same `users` table with distinct Operations Console layout, role enforcement, DB throttling, and no public registration.
- `assets/js/validation.js` — Updated auth forms (`data-server-submit="true"`) to submit to PHP once client validation succeeds, and matched client password rule (8+ chars with letter and number).
- `assets/css/style.css` & `assets/css/responsive.css` — Added browser autofill background overrides (`input:-webkit-autofill`) to prevent default blue/purple autofill tints, plus status banner and dashboard grid styles.
- `.gitignore` — Added `storage/logs/`.

---

## 3. Database Changes (Migration Required Before Testing)

Existing tables (`users`, etc.) were not altered. One additive migration was created:

- `database/migrations/001_create_login_attempts.sql` creates `login_attempts` keyed by `(email, ip_address, portal)` with `failed_count`, `first_failed_at`, and `locked_until`.
- **Action Required Before Testing**: Import `database/velorent.sql` (if not already imported) and then run `database/migrations/001_create_login_attempts.sql` in phpMyAdmin or MySQL CLI before testing Phase 3 login throttling.

---

## 4. Workflows & Security Controls Implemented

- **Registration (`register.php`)**: Validates CSRF token, required fields, email format, 10-digit phone, password (`>= 8` chars, at least 1 letter and 1 digit), matching confirmation, and duplicate email via PDO prepared statement. Forces `role = 'customer'` server-side.
- **Authentication (`login.php`, `admin/login.php`)**: Validates CSRF, checks `login_attempts` lockout, verifies active user + `password_verify()` + matching `role`, regenerates session ID on login (`session_regenerate_id(true)`), and redirects authenticated users to their respective dashboards.
- **Session & Page Protection (`includes/auth.php`)**:
  - Cookies configured with `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `use_only_cookies=1`, and `Secure` when HTTPS is active.
  - 30-minute inactivity timeout logs the user out cleanly and redirects to the portal login with `?expired=1`.
  - `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` headers sent on protected pages (`requireLogin`, `requireCustomer`, `requireAdmin`) so browser Back navigation does not display protected content after logout.
  - Output escaped with `htmlspecialchars()` (`vr_e()`), and all queries use PDO prepared statements with native prepares.

---

## 5. How to Run the Admin Setup Script

Run from a terminal (never a web browser; browser requests receive `403 Forbidden`):

```bash
cd "e:\Vehical rental system\VeloRent"
php scripts/create_admin.php
```

Follow the interactive prompts for name, email, 10-digit phone, and password (minimum 8 characters containing a letter and a number). The script hashes the password using `password_hash()` and stores only the hash in `users` with `role = 'admin'`.

---

## 6. Checks Run vs. Manual XAMPP Verification Checklist

### Automated Checks Executed Locally
- **JavaScript Syntax (`node --check`)**: Passed on `assets/js/main.js`, `assets/js/vehicles.js`, and `assets/js/validation.js`.
- **CSS/SVG Palette & Asset Audit**: Confirmed 40 CSS/SVG files contain zero blue, violet, or purple colors and all image assets exist.
- **Phase 3 Static Security Audit**: Verified presence of `session_regenerate_id(true)`, `HttpOnly`/`SameSite=Lax`, `no-store` headers, `verifyCsrfToken()` + `csrfField()` on POST forms, `requireCustomer()` / `requireAdmin()` guards, PDO `prepare()` calls, and `PHP_SAPI !== 'cli'` guard in `scripts/create_admin.php`.

### Environment Limitation (Not Run Locally)
- XAMPP / PHP / Apache are not installed in this environment, and MySQL `root@localhost` requires a password not configured locally. Live HTTP/XAMPP integration tests could not be executed here.

### Manual XAMPP Testing Checklist (Run Before Phase 4)
1. **Database Setup**: Ensure `database/velorent.sql` and `database/migrations/001_create_login_attempts.sql` are imported into `velorent_db` (and configure `config/database.local.php` if your MySQL user has a password).
2. **Create Admin via CLI**: Run `php scripts/create_admin.php` in terminal; also verify opening `http://localhost/VeloRent/scripts/create_admin.php` in a browser returns `403 Forbidden`.
3. **Registration Tests (`register.php`)**:
   - Valid registration -> redirects to `login.php` with success banner; row saved in `users` with `role='customer'` and bcrypt hash.
   - Duplicate email, invalid email, invalid 9-digit phone, weak password (no digit or < 8 chars), mismatched confirmation -> all blocked with preserved non-password inputs.
   - Submitting forged `role=admin` in POST payload -> ignored; created user still has `role='customer'`.
4. **Customer Auth & Access Control**:
   - Sign in on `login.php` -> redirects to `customer/dashboard.php`; session ID cookie changes at login.
   - Wrong password -> shows `"Invalid email or password."`.
   - Visiting `customer/dashboard.php` while logged out -> redirects to `login.php`.
   - Visiting `admin/dashboard.php` or `admin/login.php` while logged in as customer -> blocked / redirected to `customer/dashboard.php`.
   - Click **Logout** -> POSTs to `logout.php`, destroys session, redirects to `login.php?logged_out=1`; pressing browser **Back** does not show dashboard content.
5. **Admin Auth & Access Control**:
   - Sign in on `admin/login.php` with admin credentials -> redirects to `admin/dashboard.php`.
   - Wrong credentials or customer credentials on `admin/login.php` -> shows `"Invalid email or password."`.
   - Visiting `admin/dashboard.php` without login or after logout -> redirects to `admin/login.php`.
   - Visiting `customer/dashboard.php` as admin -> redirected to `admin/dashboard.php`.
6. **Security & Throttling**:
   - Submit 5 wrong passwords on `login.php` or `admin/login.php` -> 5th failure locks that email/IP/portal for 15 minutes in `login_attempts`.
   - Submit a login/logout form with missing or altered `csrf_token` -> rejected (`403` / error notice).
   - Enter SQL injection strings (`' OR 1=1 --`) or `<script>alert(1)</script>` in registration/login inputs -> safely parameterized in MySQL and escaped on output.

---

## 7. Known Limitations (By Design for Phase 3)

- Customer booking creation, vehicle management CRUD, analytics charts, and ML demand prediction are intentionally deferred to Phases 4 and 5; dashboard placeholders are clearly marked `"Coming in a later phase"`.
- `"Forgot password?"` on `login.php` remains marked as available in a later phase.
