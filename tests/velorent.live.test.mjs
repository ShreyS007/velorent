/**
 * VeloRent Live End-to-End & Integration Test Suite (Node.js 24+ built-in test runner)
 *
 * Usage:
 *   node --test tests/velorent.live.test.mjs
 *
 * Optional environment variables:
 *   VELORENT_BASE_URL           Target base URL (default: https://velorent-nk0e.onrender.com)
 *   VELORENT_RUN_MUTATION_TESTS Set to "1" to run live register -> login -> dashboard -> availability -> logout flow
 *   VELORENT_TEST_EMAIL         Override test customer email when VELORENT_RUN_MUTATION_TESTS=1
 */

import test from 'node:test';
import assert from 'node:assert/strict';

const BASE_URL = (process.env.VELORENT_BASE_URL || 'https://velorent-nk0e.onrender.com').replace(/\/+$/, '');
const RUN_MUTATIONS = process.env.VELORENT_RUN_MUTATION_TESTS === '1';
const TEST_EMAIL = process.env.VELORENT_TEST_EMAIL || `qa.velorent.${Date.now()}@example.com`;
const TEST_PASS = 'VeloTest2026!';
const TEST_NAME = 'VeloRent QA Automated';
const TEST_PHONE = '9876501234';

class CookieSession {
    constructor() {
        this.cookies = new Map();
    }

    updateFromResponse(res) {
        const setCookies = typeof res.headers.getSetCookie === 'function'
            ? res.headers.getSetCookie()
            : [];
        for (const raw of setCookies) {
            const firstPart = raw.split(';', 1)[0];
            const eqIdx = firstPart.indexOf('=');
            if (eqIdx > 0) {
                const name = firstPart.slice(0, eqIdx).trim();
                const value = firstPart.slice(eqIdx + 1).trim();
                if (value === '' || value === 'deleted') {
                    this.cookies.delete(name);
                } else {
                    this.cookies.set(name, value);
                }
            }
        }
    }

    headerValue() {
        return Array.from(this.cookies.entries())
            .map(([k, v]) => `${k}=${v}`)
            .join('; ');
    }

    async request(path, options = {}) {
        const url = path.startsWith('http') ? path : `${BASE_URL}${path.startsWith('/') ? '' : '/'}${path}`;
        const headers = new Headers(options.headers || {});
        const cookieStr = this.headerValue();
        if (cookieStr) {
            headers.set('Cookie', cookieStr);
        }

        const res = await fetch(url, {
            redirect: options.redirect || 'manual',
            method: options.method || 'GET',
            headers,
            body: options.body,
        });
        this.updateFromResponse(res);
        return res;
    }

    async getText(path, options = {}) {
        const res = await this.request(path, options);
        const text = await res.text();
        return { res, text };
    }

    async postForm(path, formObj) {
        const body = new URLSearchParams(formObj).toString();
        const res = await this.request(path, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body,
        });
        const text = await res.text();
        return { res, text };
    }
}

function assertNoPhpErrors(html, contextLabel) {
    const fatalPatterns = [
        /Fatal error:/i,
        /Parse error:/i,
        /Uncaught PDOException/i,
        /Uncaught Throwable/i,
        /<b>Warning<\/b>:/i,
        /<b>Notice<\/b>:/i,
        /Unable to retrieve vehicles from the database/i,
        /Unable to load vehicle details right now/i,
    ];
    for (const pattern of fatalPatterns) {
        assert.doesNotMatch(html, pattern, `${contextLabel} leaked error/warning matching ${pattern}`);
    }
}

function extractCsrfToken(html) {
    const match = html.match(/name=["']csrf_token["'][^>]*value=["']([^"']+)["']/i)
        || html.match(/value=["']([^"']+)["'][^>]*name=["']csrf_token["']/i);
    return match ? match[1] : null;
}

function futureIsoDate(daysAhead) {
    const dt = new Date(Date.now() + daysAhead * 86400 * 1000);
    return dt.toISOString().slice(0, 10);
}

// ============================================================================
// Suite 1: Public Pages, Navigation & DB Connectivity
// ============================================================================

test('TC-01: Home page (/) loads with categories, hubs, featured vehicles, and zero PHP errors', async () => {
    const client = new CookieSession();
    const { res, text } = await client.getText('/');
    assert.equal(res.status, 200);
    assert.match(text, /VeloRent/i);
    assert.match(text, /Cars/i);
    assert.match(text, /Bikes/i);
    assert.match(text, /Scooters/i);
    assert.match(text, /Bengaluru|Mumbai|New Delhi|Hyderabad|Pune/i);
    assert.match(text, /View Details/i);
    assert.match(text, /₹/);
    assertNoPhpErrors(text, 'GET /');
});

test('TC-02: About page (/about.php) loads DB category & hub metrics cleanly', async () => {
    const client = new CookieSession();
    const { res, text } = await client.getText('/about.php');
    assert.equal(res.status, 200);
    assert.match(text, /About VeloRent|VeloRent/i);
    assertNoPhpErrors(text, 'GET /about.php');
});

test('TC-03: Contact page (/contact.php) renders branch support details cleanly', async () => {
    const client = new CookieSession();
    const { res, text } = await client.getText('/contact.php');
    assert.equal(res.status, 200);
    assert.match(text, /Contact|Hub|VeloRent/i);
    assertNoPhpErrors(text, 'GET /contact.php');
});

test('TC-04: Customer login page (/login.php) issues CSRF token and secure session cookie flags', async () => {
    const client = new CookieSession();
    const { res, text } = await client.getText('/login.php');
    assert.equal(res.status, 200);
    assert.match(text, /id=["']customerLoginForm["']/);
    const csrf = extractCsrfToken(text);
    assert.ok(csrf && csrf.length >= 32, 'Expected valid CSRF token on login page');

    const setCookies = res.headers.getSetCookie();
    const sessCookie = setCookies.find((c) => c.startsWith('VELORENT_SESSID='));
    assert.ok(sessCookie, 'Expected VELORENT_SESSID cookie');
    assert.match(sessCookie, /HttpOnly/i, 'Session cookie must set HttpOnly');
    if (BASE_URL.startsWith('https://')) {
        assert.match(sessCookie, /Secure/i, 'Session cookie must set Secure behind Render HTTPS proxy');
    }
    assertNoPhpErrors(text, 'GET /login.php');
});

test('TC-05: Customer registration page (/register.php) renders required fields and CSRF token', async () => {
    const client = new CookieSession();
    const { res, text } = await client.getText('/register.php');
    assert.equal(res.status, 200);
    for (const field of ['name', 'email', 'phone', 'password', 'confirm_password', 'csrf_token']) {
        assert.match(text, new RegExp(`name=["']${field}["']`), `Missing field ${field}`);
    }
    assertNoPhpErrors(text, 'GET /register.php');
});

test('TC-06: Admin login page (/admin/login.php) loads with CSRF protection', async () => {
    const client = new CookieSession();
    const { res, text } = await client.getText('/admin/login.php');
    assert.equal(res.status, 200);
    assert.match(text, /Admin Operations Login/i);
    assert.ok(extractCsrfToken(text), 'Expected CSRF token on admin login page');
    assertNoPhpErrors(text, 'GET /admin/login.php');
});

// ============================================================================
// Suite 2: Fleet Discovery, Branch Availability, Filters & Details
// ============================================================================

test('TC-07: Vehicle catalog (/customer/vehicles.php) displays 32 active vehicles and pagination', async () => {
    const client = new CookieSession();
    const { res, text } = await client.getText('/customer/vehicles.php');
    assert.equal(res.status, 200);
    assert.match(text, /\b32\b/);
    assert.match(text, /page=2/);
    assert.match(text, /page=3/);
    assertNoPhpErrors(text, 'GET /customer/vehicles.php');
});

test('TC-08: Category filter (?category=cars) filters fleet to 14 cars', async () => {
    const client = new CookieSession();
    const { res, text } = await client.getText('/customer/vehicles.php?category=cars');
    assert.equal(res.status, 200);
    assert.match(text, /\b14\b/);
    assert.match(text, /Hyundai Creta|Toyota Innova|Mahindra XUV700/i);
    assertNoPhpErrors(text, 'GET /customer/vehicles.php?category=cars');
});

test('TC-09: Branch filter (?location=1) shows Indiranagar Flagship Hub (Bengaluru) vehicles', async () => {
    const client = new CookieSession();
    const { res, text } = await client.getText('/customer/vehicles.php?location=1');
    assert.equal(res.status, 200);
    const gridIdx = text.indexOf('id="vehiclesGrid"');
    assert.ok(gridIdx !== -1, 'Expected #vehiclesGrid results section');
    const footerIdx = text.indexOf('<footer', gridIdx);
    const cardsHtml = footerIdx !== -1 ? text.slice(gridIdx, footerIdx) : text.slice(gridIdx);
    assert.match(cardsHtml, /Bengaluru/i);
    assert.match(cardsHtml, /Creta|Nexon/i);
    assert.doesNotMatch(cardsHtml, /Mumbai|New Delhi|Hyderabad|Pune/i);
    assertNoPhpErrors(text, 'GET /customer/vehicles.php?location=1');
});

test('TC-10: Keyword search and sort (?q=Creta&sort=price_asc) returns matching model', async () => {
    const client = new CookieSession();
    const { res, text } = await client.getText('/customer/vehicles.php?q=Creta&sort=price_asc');
    assert.equal(res.status, 200);
    assert.match(text, /Hyundai Creta/i);
    assertNoPhpErrors(text, 'GET /customer/vehicles.php?q=Creta');
});

test('TC-11: Invalid date range triggers warning banner instead of SQL/PHP error', async () => {
    const client = new CookieSession();
    const pickup = futureIsoDate(10);
    const ret = futureIsoDate(5);
    const { res, text } = await client.getText(`/customer/vehicles.php?pickup_date=${pickup}&return_date=${ret}`);
    assert.equal(res.status, 200);
    assert.match(text, /Date Filter Notice:/i);
    assertNoPhpErrors(text, 'GET /customer/vehicles.php invalid dates');
});

test('TC-12: Vehicle details page renders valid vehicle (200) and returns 404 for unknown ID', async () => {
    const client = new CookieSession();
    const valid = await client.getText('/customer/vehicle-details.php?id=1');
    assert.equal(valid.res.status, 200);
    assert.match(valid.text, /Creta/i);
    assert.match(valid.text, /Indiranagar Flagship Hub/i);
    assert.match(valid.text, /Daily Tariff/i);
    assertNoPhpErrors(valid.text, 'GET /customer/vehicle-details.php?id=1');

    const missing = await client.getText('/customer/vehicle-details.php?id=999999');
    assert.equal(missing.res.status, 404);
    assert.match(missing.text, /Vehicle not found/i);
    assertNoPhpErrors(missing.text, 'GET /customer/vehicle-details.php?id=999999');
});

// ============================================================================
// Suite 3: Vehicle Photos & Static Assets Integrity
// ============================================================================

test('TC-13: All vehicle images referenced on home and catalog page 1 return HTTP 200 image/*', async () => {
    const client = new CookieSession();
    const [{ text: homeHtml }, { text: catalogHtml }] = await Promise.all([
        client.getText('/'),
        client.getText('/customer/vehicles.php'),
    ]);

    const imgPaths = new Set();
    const regex = /src=["']([^"']*assets\/images\/vehicles\/[^"']+\.(?:jpg|jpeg|png|webp|svg))["']/gi;
    for (const html of [homeHtml, catalogHtml]) {
        let match;
        while ((match = regex.exec(html)) !== null) {
            const rawSrc = match[1].replace(/^\.\.\//, '');
            imgPaths.add(rawSrc.startsWith('http') ? rawSrc : `/${rawSrc.replace(/^\/+/, '')}`);
        }
    }

    assert.ok(imgPaths.size >= 8, `Expected >= 8 vehicle image URLs, found ${imgPaths.size}`);
    const checks = await Promise.all(
        Array.from(imgPaths).map(async (imgUrl) => {
            const res = await fetch(imgUrl.startsWith('http') ? imgUrl : `${BASE_URL}${imgUrl}`);
            const len = Number(res.headers.get('content-length') || '0');
            return { imgUrl, status: res.status, ct: res.headers.get('content-type') || '', len };
        })
    );

    for (const item of checks) {
        assert.equal(item.status, 200, `Image failed: ${item.imgUrl}`);
        assert.match(item.ct, /^image\//i, `Unexpected Content-Type for ${item.imgUrl}: ${item.ct}`);
        assert.ok(item.len > 1000, `Image unexpectedly small (${item.len} bytes): ${item.imgUrl}`);
    }
});

test('TC-14: Hero and category SVG assets return HTTP 200 image/svg+xml', async () => {
    const svgPaths = [
        '/assets/images/hero-mobility.svg',
        '/assets/images/category-cars.svg',
        '/assets/images/category-bikes.svg',
        '/assets/images/category-scooters.svg',
    ];
    for (const path of svgPaths) {
        const res = await fetch(`${BASE_URL}${path}`);
        assert.equal(res.status, 200, `SVG failed: ${path}`);
        assert.match(res.headers.get('content-type') || '', /image\/svg\+xml/i);
    }
});

test('TC-15: Core CSS and JS assets return HTTP 200', async () => {
    const assetPaths = [
        '/assets/css/style.css',
        '/assets/css/auth.css',
        '/assets/css/responsive.css',
        '/assets/js/main.js',
        '/assets/js/vehicles.js',
        '/assets/js/validation.js',
    ];
    for (const path of assetPaths) {
        const res = await fetch(`${BASE_URL}${path}`);
        assert.equal(res.status, 200, `Asset failed: ${path}`);
    }
});

// ============================================================================
// Suite 4: Security Controls, RBAC & CSRF Enforcement
// ============================================================================

test('TC-16: Protected customer routes redirect unauthenticated users to login.php', async () => {
    const protectedRoutes = [
        '/customer/dashboard.php',
        '/customer/my-bookings.php',
        '/customer/booking-confirmation.php',
        '/customer/invoice.php',
    ];
    for (const route of protectedRoutes) {
        const res = await fetch(`${BASE_URL}${route}`, { redirect: 'manual' });
        assert.ok(res.status === 302 || res.status === 303, `Expected redirect on ${route}, got ${res.status}`);
        const loc = res.headers.get('location') || '';
        assert.match(loc, /login\.php/i, `Expected login.php redirect for ${route}, got ${loc}`);
    }
});

test('TC-17: Protected admin routes redirect unauthenticated users to admin/login.php', async () => {
    const adminRoutes = [
        '/admin/dashboard.php',
        '/admin/vehicles.php',
        '/admin/analytics.php',
    ];
    for (const route of adminRoutes) {
        const res = await fetch(`${BASE_URL}${route}`, { redirect: 'manual' });
        assert.ok(res.status === 302 || res.status === 303, `Expected redirect on ${route}, got ${res.status}`);
        const loc = res.headers.get('location') || '';
        assert.match(loc, /admin\/login\.php/i, `Expected admin/login.php redirect for ${route}, got ${loc}`);
    }
});

test('TC-18: Protected analytics API (/api/analytics.php) rejects guests with HTTP 403 JSON', async () => {
    const res = await fetch(`${BASE_URL}/api/analytics.php`);
    assert.equal(res.status, 403);
    assert.match(res.headers.get('content-type') || '', /application\/json/i);
    assert.match(res.headers.get('cache-control') || '', /no-store/i);
    const body = await res.json();
    assert.equal(body.error, 'Administrator authentication required.');
});

test('TC-19: Missing or invalid CSRF token on login/register POST returns HTTP 403', async () => {
    const client = new CookieSession();
    const loginPost = await client.postForm('/login.php', {
        csrf_token: 'invalid_token_value',
        email: 'nobody@example.com',
        password: 'Password123',
    });
    assert.equal(loginPost.res.status, 403);

    const regPost = await client.postForm('/register.php', {
        csrf_token: 'invalid_token_value',
        name: 'Test',
        email: 'nobody@example.com',
        phone: '9876543210',
        password: 'Password123',
        confirm_password: 'Password123',
    });
    assert.equal(regPost.res.status, 403);
});

// ============================================================================
// Suite 5: Authentication & Availability E2E Flows
// ============================================================================

test('TC-20: Registration rejects weak password, mismatched confirm, and invalid phone', async () => {
    const client = new CookieSession();
    const { text: formHtml } = await client.getText('/register.php');
    const csrf = extractCsrfToken(formHtml);
    assert.ok(csrf, 'Expected CSRF token on register page');

    const { res, text } = await client.postForm('/register.php', {
        csrf_token: csrf,
        name: 'A',
        email: 'not-an-email',
        phone: '12345',
        password: 'short',
        confirm_password: 'different',
    });
    assert.equal(res.status, 200);
    assert.match(text, /Enter a valid 10-digit mobile number/i);
    assert.match(text, /at least 8 characters/i);
    assert.match(text, /Passwords do not match/i);
});

test('TC-21: Customer login rejects invalid credentials with generic error message', async () => {
    const client = new CookieSession();
    const { text: formHtml } = await client.getText('/login.php');
    const csrf = extractCsrfToken(formHtml);
    assert.ok(csrf, 'Expected CSRF token on login page');

    const { res, text } = await client.postForm('/login.php', {
        csrf_token: csrf,
        email: `nonexistent.${Date.now()}@example.com`,
        password: 'WrongPassword123',
    });
    assert.equal(res.status, 200);
    assert.match(text, /Invalid email or password\./i);
});

test('TC-22: Guest availability check redirects cleanly to login with return path', async () => {
    const p1 = futureIsoDate(30);
    const p2 = futureIsoDate(32);
    const res = await fetch(
        `${BASE_URL}/customer/vehicle-details.php?id=1&check_availability=1&pickup_date=${p1}&return_date=${p2}`,
        { redirect: 'manual' }
    );
    assert.equal(res.status, 302);
    const loc = res.headers.get('location') || '';
    assert.match(loc, /login\.php\?redirect=/i);
});

test('TC-23: End-to-end Sign Up -> Sign In -> Dashboard -> Availability Estimate -> Sign Out', {
    skip: !RUN_MUTATIONS ? 'Set VELORENT_RUN_MUTATION_TESTS=1 to run live registration/login E2E' : false,
}, async () => {
    const client = new CookieSession();

    // 1. Load /register.php and submit new customer
    const regForm = await client.getText('/register.php');
    const regCsrf = extractCsrfToken(regForm.text);
    assert.ok(regCsrf, 'Missing register CSRF token');

    const regSubmit = await client.postForm('/register.php', {
        csrf_token: regCsrf,
        name: TEST_NAME,
        email: TEST_EMAIL,
        phone: TEST_PHONE,
        password: TEST_PASS,
        confirm_password: TEST_PASS,
    });
    assert.equal(regSubmit.res.status, 302, 'Successful registration should redirect to login.php');
    assert.match(regSubmit.res.headers.get('location') || '', /login\.php/i);

    // 2. Load /login.php and authenticate
    const loginForm = await client.getText('/login.php');
    const loginCsrf = extractCsrfToken(loginForm.text);
    assert.ok(loginCsrf, 'Missing login CSRF token');
    assert.match(loginForm.text, /Registration successful/i);

    const loginSubmit = await client.postForm('/login.php', {
        csrf_token: loginCsrf,
        email: TEST_EMAIL,
        password: TEST_PASS,
    });
    assert.equal(loginSubmit.res.status, 302, 'Successful login should redirect to customer/dashboard.php');
    assert.match(loginSubmit.res.headers.get('location') || '', /customer\/dashboard\.php/i);

    // 3. Access authenticated dashboard and bookings pages
    const dash = await client.getText('/customer/dashboard.php');
    assert.equal(dash.res.status, 200);
    assert.match(dash.text, new RegExp(TEST_NAME));
    assertNoPhpErrors(dash.text, 'GET /customer/dashboard.php authenticated');

    const bookings = await client.getText('/customer/my-bookings.php');
    assert.equal(bookings.res.status, 200);
    assertNoPhpErrors(bookings.text, 'GET /customer/my-bookings.php authenticated');

    // 4. Perform authenticated live vehicle availability & ₹ pricing estimate
    const p1 = futureIsoDate(45);
    const p2 = futureIsoDate(47);
    const avail = await client.getText(`/customer/vehicle-details.php?id=1&check_availability=1&pickup_date=${p1}&return_date=${p2}`);
    assert.equal(avail.res.status, 200);
    assert.match(avail.text, /Available|Unavailable/i);
    assert.match(avail.text, /Estimated total|Current Fleet Status/i);
    assertNoPhpErrors(avail.text, 'GET /customer/vehicle-details.php authenticated availability');

    // 5. Log out via POST + CSRF token and verify session invalidation
    const logoutCsrf = extractCsrfToken(dash.text);
    assert.ok(logoutCsrf, 'Missing CSRF token on authenticated logout form');
    const getLogout = await client.request('/logout.php');
    assert.equal(getLogout.status, 302, 'GET /logout.php must not log out without POST+CSRF');
    const out = await client.postForm('/logout.php', { csrf_token: logoutCsrf });
    assert.equal(out.res.status, 302);
    assert.match(out.res.headers.get('location') || '', /logged_out=1/i);
    const afterLogout = await client.request('/customer/dashboard.php');
    assert.equal(afterLogout.status, 302);
    assert.match(afterLogout.headers.get('location') || '', /login\.php/i);

    console.log(`QA_CREATED_TEST_USER=${TEST_EMAIL}`);
});
