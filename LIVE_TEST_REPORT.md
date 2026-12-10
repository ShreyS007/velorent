# VeloRent — Formal Live Test Report

## 1. Executive Summary

| Field | Value |
| :--- | :--- |
| **Application Under Test** | VeloRent (PHP 8.2 Apache Docker Web Service + Supabase PostgreSQL) |
| **Target Environment** | Live Production Deployment on Render: `https://velorent-nk0e.onrender.com` |
| **Database Backend** | Supabase PostgreSQL (`qwesbgfnpahqhoutpmbr`, schema `velorent`, `ap-south-1` pooler) |
| **Test Runner & Suite** | Node.js `v24.14.1` built-in `node --test` (`tests/velorent.live.test.mjs`) |
| **Execution Timestamp** | 2026-12-10 14:09:57 IST (`2026-12-10T08:39:57Z`) |
| **Overall Result** | **23 / 23 Passed** (`0` Failed, `0` Skipped, `0` Cancelled) |
| **Total Suite Duration** | `106,221.09 ms` (`106.22 s`) |

All 23 test cases executed directly against the live HTTPS Render deployment using real HTTP requests, cookie sessions, CSRF tokens, and live Supabase database queries. Temporary QA records created during `TC-23` (`qa.velorent.suite@example.com`) and failed-login rows from `TC-21` were cleaned up immediately after verification, leaving all core tables at their verified seeded counts (`users=22`, `categories=3`, `locations=6`, `vehicles=32`, `bookings=26`, `payments=26`, `reviews=11`, `maintenance=8`).

---

## 2. Suite Breakdown & Summary

| Suite | Cases | Passed | Failed | Skipped |
| :--- | :---: | :---: | :---: | :---: |
| **Suite 1:** Public Pages, Navigation & DB Connectivity (`TC-01`–`TC-06`) | 6 | 6 | 0 | 0 |
| **Suite 2:** Fleet Discovery, Branch Filtering & Details (`TC-07`–`TC-12`) | 6 | 6 | 0 | 0 |
| **Suite 3:** Vehicle Photos & Static Asset Integrity (`TC-13`–`TC-15`) | 3 | 3 | 0 | 0 |
| **Suite 4:** Security Controls, RBAC & CSRF (`TC-16`–`TC-19`) | 4 | 4 | 0 | 0 |
| **Suite 5:** Authentication & Availability E2E (`TC-20`–`TC-23`) | 4 | 4 | 0 | 0 |
| **Total** | **23** | **23** | **0** | **0** |

---

## 3. Detailed Test Case Execution Log

| ID | Test Case | Status | Duration |
| :--- | :--- | :---: | ---: |
| `TC-01` | Home page (`GET /`) loads categories, hubs, featured vehicles, zero PHP errors | **PASS** | `6,463.09 ms` |
| `TC-02` | About page (`GET /about.php`) loads DB category & hub metrics cleanly | **PASS** | `3,726.08 ms` |
| `TC-03` | Contact page (`GET /contact.php`) renders branch support details cleanly | **PASS** | `429.81 ms` |
| `TC-04` | Customer login (`GET /login.php`) issues CSRF token & `HttpOnly`+`Secure` `VELORENT_SESSID` cookie | **PASS** | `859.59 ms` |
| `TC-05` | Customer registration (`GET /register.php`) renders required fields and CSRF token | **PASS** | `368.60 ms` |
| `TC-06` | Admin login (`GET /admin/login.php`) loads with CSRF protection | **PASS** | `293.81 ms` |
| `TC-07` | Vehicle catalog (`GET /customer/vehicles.php`) displays `32` active vehicles & pagination | **PASS** | `5,048.99 ms` |
| `TC-08` | Category filter (`?category=cars`) filters fleet to `14` cars | **PASS** | `5,267.68 ms` |
| `TC-09` | Branch filter (`?location=1`) `#vehiclesGrid` displays Bengaluru Indiranagar vehicles only | **PASS** | `5,520.28 ms` |
| `TC-10` | Keyword search & sort (`?q=Creta&sort=price_asc`) returns `Hyundai Creta` | **PASS** | `5,097.08 ms` |
| `TC-11` | Invalid date range triggers `Date Filter Notice:` warning without SQL/PHP error | **PASS** | `5,116.07 ms` |
| `TC-12` | Vehicle details renders `id=1` (`200`) and returns `404` for `id=999999` | **PASS** | `7,194.06 ms` |
| `TC-13` | All vehicle photos on `/` and catalog page 1 return `200` `image/*` | **PASS** | `8,598.61 ms` |
| `TC-14` | Hero and category SVG assets return `200` `image/svg+xml` | **PASS** | `6,511.41 ms` |
| `TC-15` | Core CSS & JS assets return HTTP `200` | **PASS** | `1,973.60 ms` |
| `TC-16` | Protected customer routes redirect guests (`302`) to `login.php` | **PASS** | `1,385.73 ms` |
| `TC-17` | Protected admin routes redirect guests (`302`) to `admin/login.php` | **PASS** | `1,098.22 ms` |
| `TC-18` | Protected `/api/analytics.php` rejects guests with `403` JSON (`no-store`) | **PASS** | `1,242.88 ms` |
| `TC-19` | Missing/invalid CSRF token on `POST /login.php` & `POST /register.php` returns `403` | **PASS** | `884.49 ms` |
| `TC-20` | Registration rejects weak password, mismatch, and invalid phone | **PASS** | `868.73 ms` |
| `TC-21` | Customer login rejects invalid credentials with generic error | **PASS** | `5,359.35 ms` |
| `TC-22` | Guest availability check (`check_availability=1`) redirects (`302`) to `login.php?redirect=...` | **PASS** | `3,684.61 ms` |
| `TC-23` | Full E2E Sign Up -> Sign In -> Dashboard -> Bookings -> Availability Estimate -> `POST /logout.php` | **PASS** | `29,080.53 ms` |

## 4. Scope & Execution Commands
- **Excluded (Non-Destructive Policy):** Submitting live paid bookings/cancellations and authenticated admin write actions were excluded to avoid altering existing production booking/payment data.
- **Run Read-Only Checks:** `node --test tests/velorent.live.test.mjs`
- **Run Full E2E Suite (with temporary customer registration):** `$env:VELORENT_RUN_MUTATION_TESTS='1'; node --test tests/velorent.live.test.mjs`
