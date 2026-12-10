<?php
/**
 * VeloRent Shared Page Header
 *
 * Expected optional variables before inclusion:
 *   $pageTitle       (string)
 *   $pageDescription (string)
 *   $activeNav       (string) home|vehicles|categories|about|contact|login|register|admin-login
 *   $extraCss        (array<string>) CSS filenames inside assets/css/
 *   $extraJs         (array<string>) JS filenames inside assets/js/ (rendered in footer)
 *   $headerVariant   (string) 'public'|'admin'
 *   $bodyClass       (string)
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';
startSecureSession();

$pageTitle       = $pageTitle ?? 'VeloRent — Modern Vehicle Rental & Mobility Platform';
$pageDescription = $pageDescription ?? 'Rent curated cars, motorcycles, and electric scooters across major Indian mobility hubs with transparent daily pricing.';
$activeNav       = $activeNav ?? '';
$extraCss        = $extraCss ?? [];
$extraJs         = $extraJs ?? [];
$headerVariant   = $headerVariant ?? 'public';
$bodyClass       = $bodyClass ?? '';

$loggedIn = isLoggedIn();
$userRole = currentUserRole();

$navClass = static fn(string $key): string => $activeNav === $key ? 'nav-link is-active' : 'nav-link';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= vr_e($pageDescription) ?>">
    <title><?= vr_e($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= vr_e(vr_asset('css/style.css')) ?>">
    <?php foreach ($extraCss as $cssFile): ?>
        <link rel="stylesheet" href="<?= vr_e(vr_asset('css/' . ltrim($cssFile, '/'))) ?>">
    <?php endforeach; ?>
    <link rel="stylesheet" href="<?= vr_e(vr_asset('css/responsive.css')) ?>">
</head>
<body class="<?= vr_e(trim(($headerVariant === 'admin' ? 'theme-admin ' : '') . $bodyClass)) ?>" data-base-url="<?= vr_e(BASE_URL) ?>">
    <a class="skip-link" href="#main-content">Skip to main content</a>

    <?php if ($headerVariant === 'admin'): ?>
        <header class="site-header site-header--admin no-print">
            <div class="container header-inner">
                <a href="<?= vr_e(vr_url($loggedIn && $userRole === 'admin' ? 'admin/dashboard.php' : 'admin/login.php')) ?>" class="brand-mark" aria-label="VeloRent Operations Portal">
                    <span class="brand-badge"><?= vr_icon('shield', 18) ?></span>
                    <span class="brand-text">
                        <strong>VeloRent</strong>
                        <small>Operations Console</small>
                    </span>
                </a>

                <?php if ($loggedIn && $userRole === 'admin'): ?>
                    <nav class="primary-nav primary-nav--admin" aria-label="Admin navigation">
                        <a href="<?= vr_e(vr_url('admin/dashboard.php')) ?>" class="<?= $activeNav === 'admin-dashboard' ? 'nav-link is-active' : 'nav-link' ?>">Dashboard</a>
                        <a href="<?= vr_e(vr_url('admin/analytics.php')) ?>" class="<?= $activeNav === 'admin-analytics' ? 'nav-link is-active' : 'nav-link' ?>">Analytics</a>
                        <a href="<?= vr_e(vr_url('admin/vehicles.php')) ?>" class="<?= $activeNav === 'admin-vehicles' ? 'nav-link is-active' : 'nav-link' ?>">Vehicles</a>
                        <a href="<?= vr_e(vr_url('admin/categories.php')) ?>" class="<?= $activeNav === 'admin-categories' ? 'nav-link is-active' : 'nav-link' ?>">Categories</a>
                        <a href="<?= vr_e(vr_url('admin/locations.php')) ?>" class="<?= $activeNav === 'admin-locations' ? 'nav-link is-active' : 'nav-link' ?>">Locations</a>
                        <a href="<?= vr_e(vr_url('admin/customers.php')) ?>" class="<?= $activeNav === 'admin-customers' ? 'nav-link is-active' : 'nav-link' ?>">Customers</a>
                        <a href="<?= vr_e(vr_url('admin/bookings.php')) ?>" class="<?= $activeNav === 'admin-bookings' ? 'nav-link is-active' : 'nav-link' ?>">Bookings</a>
                        <a href="<?= vr_e(vr_url('admin/payments.php')) ?>" class="<?= $activeNav === 'admin-payments' ? 'nav-link is-active' : 'nav-link' ?>">Payments</a>
                        <a href="<?= vr_e(vr_url('admin/maintenance.php')) ?>" class="<?= $activeNav === 'admin-maintenance' ? 'nav-link is-active' : 'nav-link' ?>">Maintenance</a>
                    </nav>
                <?php endif; ?>

                <div class="admin-header-actions">
                    <?php if ($loggedIn && $userRole === 'admin'): ?>
                        <form action="<?= vr_e(vr_url('logout.php')) ?>" method="POST" class="inline-logout-form">
                            <?= csrfField() ?>
                            <button type="submit" class="btn btn-amber btn-sm">Logout</button>
                        </form>
                        <button
                            type="button"
                            class="mobile-menu-toggle mobile-menu-toggle--admin"
                            id="mobileMenuToggle"
                            aria-label="Toggle admin navigation"
                            aria-expanded="false"
                            aria-controls="mobileNavDrawer"
                        >
                            <span class="icon-open"><?= vr_icon('menu', 22) ?></span>
                            <span class="icon-close" hidden><?= vr_icon('x', 22) ?></span>
                        </button>
                    <?php else: ?>
                        <span class="admin-env-tag">Restricted Access</span>
                        <a href="<?= vr_e(vr_url('index.php')) ?>" class="btn btn-outline-light btn-sm">
                            <?= vr_icon('arrow-left', 16) ?>
                            <span>Customer Site</span>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($loggedIn && $userRole === 'admin'): ?>
                <div class="mobile-nav-drawer mobile-nav-drawer--admin" id="mobileNavDrawer" hidden>
                    <div class="container mobile-nav-inner">
                        <nav class="mobile-nav-links" aria-label="Mobile admin navigation">
                            <a href="<?= vr_e(vr_url('admin/dashboard.php')) ?>" class="<?= $activeNav === 'admin-dashboard' ? 'nav-link is-active' : 'nav-link' ?>">Dashboard</a>
                            <a href="<?= vr_e(vr_url('admin/analytics.php')) ?>" class="<?= $activeNav === 'admin-analytics' ? 'nav-link is-active' : 'nav-link' ?>">Analytics</a>
                            <a href="<?= vr_e(vr_url('admin/vehicles.php')) ?>" class="<?= $activeNav === 'admin-vehicles' ? 'nav-link is-active' : 'nav-link' ?>">Vehicles</a>
                            <a href="<?= vr_e(vr_url('admin/categories.php')) ?>" class="<?= $activeNav === 'admin-categories' ? 'nav-link is-active' : 'nav-link' ?>">Categories</a>
                            <a href="<?= vr_e(vr_url('admin/locations.php')) ?>" class="<?= $activeNav === 'admin-locations' ? 'nav-link is-active' : 'nav-link' ?>">Locations</a>
                            <a href="<?= vr_e(vr_url('admin/customers.php')) ?>" class="<?= $activeNav === 'admin-customers' ? 'nav-link is-active' : 'nav-link' ?>">Customers</a>
                            <a href="<?= vr_e(vr_url('admin/bookings.php')) ?>" class="<?= $activeNav === 'admin-bookings' ? 'nav-link is-active' : 'nav-link' ?>">Bookings</a>
                            <a href="<?= vr_e(vr_url('admin/payments.php')) ?>" class="<?= $activeNav === 'admin-payments' ? 'nav-link is-active' : 'nav-link' ?>">Payments</a>
                            <a href="<?= vr_e(vr_url('admin/maintenance.php')) ?>" class="<?= $activeNav === 'admin-maintenance' ? 'nav-link is-active' : 'nav-link' ?>">Maintenance</a>
                        </nav>
                        <div class="mobile-nav-actions">
                            <form action="<?= vr_e(vr_url('logout.php')) ?>" method="POST">
                                <?= csrfField() ?>
                                <button type="submit" class="btn btn-amber btn-block">Logout</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </header>
    <?php else: ?>
        <header class="site-header no-print" id="siteHeader">
            <div class="container header-inner">
                <a href="<?= vr_e(vr_url('index.php')) ?>" class="brand-mark" aria-label="VeloRent Home">
                    <span class="brand-badge"><?= vr_icon('car', 18) ?></span>
                    <span class="brand-text">
                        <strong>VeloRent</strong>
                        <small>Mobility Fleet</small>
                    </span>
                </a>

                <nav class="primary-nav" aria-label="Main navigation">
                    <a href="<?= vr_e(vr_url('index.php')) ?>" class="<?= $navClass('home') ?>">Home</a>
                    <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="<?= $navClass('vehicles') ?>"><?= ($loggedIn && $userRole === 'customer') ? 'Explore' : 'Explore Vehicles' ?></a>
                    <a href="<?= vr_e(vr_url('index.php#categories')) ?>" class="<?= $navClass('categories') ?>">Categories</a>
                    <a href="<?= vr_e(vr_url('about.php')) ?>" class="<?= $navClass('about') ?>">About</a>
                    <a href="<?= vr_e(vr_url('contact.php')) ?>" class="<?= $navClass('contact') ?>">Contact</a>
                </nav>

                <div class="header-actions">
                    <?php if ($loggedIn && $userRole === 'customer'): ?>
                        <a href="<?= vr_e(vr_url('customer/my-bookings.php')) ?>" class="btn btn-ghost btn-sm <?= $activeNav === 'my-bookings' ? 'is-active' : '' ?>">My Bookings</a>
                        <a href="<?= vr_e(vr_url('customer/dashboard.php')) ?>" class="btn btn-outline btn-sm <?= $activeNav === 'customer-dashboard' ? 'is-active' : '' ?>">My Account</a>
                        <form action="<?= vr_e(vr_url('logout.php')) ?>" method="POST" class="inline-logout-form">
                            <?= csrfField() ?>
                            <button type="submit" class="btn btn-amber btn-sm">Logout</button>
                        </form>
                    <?php elseif ($loggedIn && $userRole === 'admin'): ?>
                        <a href="<?= vr_e(vr_url('admin/dashboard.php')) ?>" class="btn btn-outline btn-sm">Admin Dashboard</a>
                        <form action="<?= vr_e(vr_url('logout.php')) ?>" method="POST" class="inline-logout-form">
                            <?= csrfField() ?>
                            <button type="submit" class="btn btn-amber btn-sm">Logout</button>
                        </form>
                    <?php else: ?>
                        <a href="<?= vr_e(vr_url('login.php')) ?>" class="btn btn-ghost btn-sm <?= $activeNav === 'login' ? 'is-active' : '' ?>">Login</a>
                        <a href="<?= vr_e(vr_url('register.php')) ?>" class="btn btn-amber btn-sm <?= $activeNav === 'register' ? 'is-active' : '' ?>">Register</a>
                    <?php endif; ?>
                </div>

                <button
                    type="button"
                    class="mobile-menu-toggle"
                    id="mobileMenuToggle"
                    aria-label="Toggle navigation menu"
                    aria-expanded="false"
                    aria-controls="mobileNavDrawer"
                >
                    <span class="icon-open"><?= vr_icon('menu', 22) ?></span>
                    <span class="icon-close" hidden><?= vr_icon('x', 22) ?></span>
                </button>
            </div>

            <div class="mobile-nav-drawer" id="mobileNavDrawer" hidden>
                <div class="container mobile-nav-inner">
                    <nav class="mobile-nav-links" aria-label="Mobile navigation">
                        <a href="<?= vr_e(vr_url('index.php')) ?>" class="<?= $navClass('home') ?>">Home</a>
                        <a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>" class="<?= $navClass('vehicles') ?>"><?= ($loggedIn && $userRole === 'customer') ? 'Explore' : 'Explore Vehicles' ?></a>
                        <a href="<?= vr_e(vr_url('index.php#categories')) ?>" class="<?= $navClass('categories') ?>">Categories</a>
                        <a href="<?= vr_e(vr_url('about.php')) ?>" class="<?= $navClass('about') ?>">About</a>
                        <a href="<?= vr_e(vr_url('contact.php')) ?>" class="<?= $navClass('contact') ?>">Contact</a>
                    </nav>
                    <div class="mobile-nav-actions">
                        <?php if ($loggedIn && $userRole === 'customer'): ?>
                            <a href="<?= vr_e(vr_url('customer/my-bookings.php')) ?>" class="btn btn-ghost btn-block">My Bookings</a>
                            <a href="<?= vr_e(vr_url('customer/dashboard.php')) ?>" class="btn btn-outline btn-block">My Account</a>
                            <form action="<?= vr_e(vr_url('logout.php')) ?>" method="POST">
                                <?= csrfField() ?>
                                <button type="submit" class="btn btn-amber btn-block">Logout</button>
                            </form>
                        <?php elseif ($loggedIn && $userRole === 'admin'): ?>
                            <a href="<?= vr_e(vr_url('admin/dashboard.php')) ?>" class="btn btn-outline btn-block">Admin Dashboard</a>
                            <form action="<?= vr_e(vr_url('logout.php')) ?>" method="POST">
                                <?= csrfField() ?>
                                <button type="submit" class="btn btn-amber btn-block">Logout</button>
                            </form>
                        <?php else: ?>
                            <a href="<?= vr_e(vr_url('login.php')) ?>" class="btn btn-outline btn-block">Customer Login</a>
                            <a href="<?= vr_e(vr_url('register.php')) ?>" class="btn btn-amber btn-block">Create Account</a>
                            <a href="<?= vr_e(vr_url('admin/login.php')) ?>" class="mobile-admin-link">Admin Portal Sign In</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </header>
    <?php endif; ?>

    <main id="main-content" class="site-main">
