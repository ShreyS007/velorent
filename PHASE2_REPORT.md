# VeloRent — Phase 2 Frontend Development Report

## 1. Phase 1 Integrity Confirmation

Before writing Phase 2 code, the existing project structure (`VeloRent/`), `config/database.php`, and `database/velorent.sql` were inspected and left completely untouched.

- `config/database.php` — unchanged
- `config/database.local.example.php` — unchanged
- `config/verify_db.php` — unchanged
- `database/velorent.sql` — unchanged

---

## 2. Files Created & Modified in Phase 2

### Shared Includes & Modular Sample Data
- `includes/functions.php` — Single-source `BASE_URL` auto-detection (`vr_url()`, `vr_asset()`), HTML escaping (`vr_e()`), INR formatting (`vr_format_inr()`), status badge mapping, and inline monochrome SVG icons (`vr_icon()`).
- `includes/sample-data.php` — Modular sample dataset (3 categories, 6 locations, 15 vehicles: 5 Cars, 5 Bikes, 5 Scooters) matching Phase 1 MySQL column names (`vehicle_id`, `category_id`, `location_id`, `price_per_day`, etc.) plus `vr_filter_vehicles()` and `vr_get_vehicle_by_id()`.
- `includes/header.php` — Shared responsive header, navigation, mobile drawer, and `admin` header variant.
- `includes/footer.php` — Shared footer, navigation links, contact placeholders, SVG social icons, and toast container.
- `includes/vehicle-card.php` — Reusable vehicle card component used on the homepage, listing grid, and details similar-vehicles section.

### Public & Customer Pages
- `index.php` — Homepage with hero section, validated search bar (category, location, pickup date, return date), 3 category cards, 6 featured vehicle cards, 3-step How It Works, and Why Choose VeloRent benefits.
- `customer/vehicles.php` — Vehicle listing with search bar, category/price/location/availability filters, sorting (featured, price low-high, price high-low, name A–Z), URL parameter pre-application, live result count, Reset Filters button, and "No vehicles found" empty state.
- `customer/vehicle-details.php` — Vehicle detail view with large visual, full technical specifications, pickup hub card, Phase 2 availability/booking notice, similar vehicles, and 404 "Vehicle not found" handling for missing/invalid IDs.
- `about.php` — Platform introduction, project objectives, multi-category services, and key pillars.
- `contact.php` — Hub contact cards and validated inquiry form (strictly client-side validation; does not claim messages are sent or stored).

### Authentication UI Pages (No Backend Submission in Phase 2)
- `login.php` — Customer login page with email, password, show/hide password toggle, forgot-password Phase 2 notice, register link, and admin portal link.
- `register.php` — Customer registration page with full name, email, 10-digit phone, password (minimum 8 chars), confirm password, show/hide toggles, and login link.
- `admin/login.php` — Distinct dark-forest-green/charcoal Operations Console login layout with email, password, show/hide toggle, restricted-access notice, and no public admin registration.

### Stylesheets & JavaScript
- `assets/css/style.css` — Design system CSS variables (`#1E4D2B`, `#E8871E`, `#F7F7F5`, `#222222`), browser default overrides (`accent-color`, `:focus-visible`, `a:visited`, `[hidden]`), layout, cards, and footer.
- `assets/css/auth.css` — Split customer auth shell and distinct administrative login console styling.
- `assets/css/responsive.css` — Breakpoints covering desktop (`1440px`, `1366px`), tablet (`1024px`, `768px`), and mobile (`375px`).
- `assets/js/main.js` — Mobile navigation drawer, password visibility toggles, toast/banner Phase 2 notices, and homepage search date validation.
- `assets/js/vehicles.js` — Live client-side vehicle filtering, sorting, result count updates, empty-state toggling, and URL query synchronization.
- `assets/js/validation.js` — Field-level validation for customer login, registration, admin login, and contact forms.

### Local Image Assets (`assets/images/`)
- `assets/images/hero-mobility.svg`
- `assets/images/category-cars.svg`, `assets/images/category-bikes.svg`, `assets/images/category-scooters.svg`
- `assets/images/vehicles/default-vehicle.svg` and 32 labelled vehicle SVG assets matching all paths in `includes/sample-data.php` and `database/velorent.sql`.

---

## 3. Important Implementation Decisions

1. **Single `BASE_URL` Auto-Detection**: `includes/functions.php` computes `BASE_URL` by comparing the project root against `$_SERVER['DOCUMENT_ROOT']` (with script-depth fallback), so links and CSS/JS/image assets resolve cleanly from `/`, `/customer/`, and `/admin/` without hardcoding subfolder names.
2. **Dual Server-Side + Client-Side Catalog Filtering**: `customer/vehicles.php` filters and sorts via PHP `vr_filter_vehicles($_GET)` on initial load and renders the remaining catalog cards with `hidden`, allowing `assets/js/vehicles.js` to filter/sort instantaneously without page reloads while preserving direct URL sharing.
3. **Browser Default & `[hidden]` Overrides**: `assets/css/style.css` sets `[hidden] { display: none !important; }` (preventing `.vehicle-card { display: flex }` from overriding `hidden`), sets `accent-color: #1E4D2B`, and overrides `a:visited` and `:focus-visible` so no browser-default blue or purple highlights appear.
4. **Placeholder SVG Assets**: Because network downloads were unavailable in this environment, bespoke editorial SVGs matching the VeloRent colour palette were created locally. Replacing any `.svg` with a real `.jpg`/`.webp` photograph only requires updating the path in `includes/sample-data.php` (and `database/velorent.sql` in Phase 3) or keeping the fallback `default-vehicle.svg`.

---

## 4. Checks Run vs. Manual Testing Checklist

### Automated Checks Executed Locally
- **JavaScript Syntax Validation (`node --check`)**: Passed with exit code `0` on `assets/js/main.js`, `assets/js/vehicles.js`, and `assets/js/validation.js`.
- **Asset Path & Palette Audit (Python verification script)**:
  - Verified all 18 referenced image paths in `includes/sample-data.php`, `hero-mobility.svg`, and `default-vehicle.svg` exist on disk.
  - Scanned all 40 `.css` and `.svg` files across `assets/css/` and `assets/images/`: **0** blue, violet, or purple keywords or hex values found.

### Environment Limitation (Not Run Locally)
- **XAMPP / PHP / Apache Runtime**: PHP and XAMPP are not installed in this environment (`C:\xampp\php\php.exe` not found; `php` command unavailable). Therefore, rendering pages over `http://localhost/` and browser DevTools inspection could not be executed automatically here.

### Manual XAMPP Verification Checklist (To Run Before Phase 3)
1. Copy or alias `VeloRent/` inside XAMPP `htdocs/` (e.g. `C:\xampp\htdocs\VeloRent`), start **Apache** in the XAMPP Control Panel, and open `http://localhost/VeloRent/index.php`.
2. **Navigation & Links**: Verify all top nav links, footer links, category Explore buttons, and customer/admin login cross-links load with no 404s from root, `customer/`, and `admin/`.
3. **Homepage Search Validation**:
   - Try selecting a past pickup date or a return date on/before the pickup date — verify the inline error banner blocks submission.
   - Select valid future dates + category + location and click **Search** — verify `customer/vehicles.php` opens with those filters pre-applied and the requested date window badge displayed.
4. **Catalog Filtering & Sorting (`customer/vehicles.php`)**:
   - Test search text, category, price bracket (`< ₹1,000`, `₹1,000–₹2,500`, `> ₹2,500`), location, availability, and sorting (`Price: Low to High`, `High to Low`, `Name: A to Z`).
   - Trigger an impossible filter combination to confirm the **No vehicles found** state and **Reset filters** button work.
5. **Vehicle Details (`customer/vehicle-details.php`)**:
   - Open a valid vehicle (e.g. `?id=1`), verify specifications, `₹` daily rate, and clicking **Proceed to Booking** shows the Phase 2 notice.
   - Open `?id=99999` and `?id=abc` to verify the **Vehicle not found** page.
6. **Forms & Password Toggles**:
   - On `login.php`, `register.php`, `admin/login.php`, and `contact.php`, test empty/invalid submissions (invalid email, 9-digit phone, 7-char password, mismatched confirm password, short contact message) and confirm field-level errors appear without submitting/storing data.
   - Test every show/hide password toggle button.
7. **Responsive & Visual Checks**:
   - Inspect in browser DevTools at **1440px**, **1366px**, **768px**, and **375px**: confirm zero horizontal overflow, working mobile menu drawer at `<= 960px`, equal card heights, crisp image scaling, and zero browser console errors.

---

## 5. Known Limitations (By Design for Phase 2)

- Sample vehicles are served from `includes/sample-data.php` (15 vehicles) rather than MySQL PDO queries (`velorent_db` has 32 seeded vehicles ready for Phase 3).
- Login, registration, admin sign-in, vehicle booking, and contact submission display Phase 2 preview notices and do not create sessions or write to MySQL.
- Vehicle visuals are local editorial SVG placeholders rather than studio photographs.

### Optional Studio Photo Replacement Paths
To replace placeholders with real photographs, add files matching the paths in `includes/sample-data.php` (or update the extension there):
- `assets/images/hero-mobility.svg`
- `assets/images/category-cars.svg`, `category-bikes.svg`, `category-scooters.svg`
- `assets/images/vehicles/*.svg` (e.g., `car-creta.svg`, `car-nexon-ev.svg`, `bike-himalayan.svg`, `scooter-ather450x.svg`, etc.)
