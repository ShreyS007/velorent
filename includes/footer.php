<?php
/**
 * VeloRent Shared Page Footer
 */

declare(strict_types=1);

$headerVariant = $headerVariant ?? 'public';
$extraJs       = $extraJs ?? [];
?>
    </main>

    <?php if ($headerVariant === 'admin'): ?>
        <footer class="site-footer site-footer--admin no-print">
            <div class="container footer-admin-inner">
                <p>&copy; <?= date('Y') ?> VeloRent Mobility Operations. Internal administrative interface.</p>
                <div class="footer-admin-links">
                    <a href="<?= vr_e(vr_url('index.php')) ?>">Public Website</a>
                    <a href="<?= vr_e(vr_url('login.php')) ?>">Customer Sign In</a>
                </div>
            </div>
        </footer>
    <?php else: ?>
        <footer class="site-footer no-print">
            <div class="container">
                <div class="footer-grid">
                    <div class="footer-brand-col">
                        <a href="<?= vr_e(vr_url('index.php')) ?>" class="brand-mark brand-mark--footer">
                            <span class="brand-badge"><?= vr_icon('car', 18) ?></span>
                            <span class="brand-text">
                                <strong>VeloRent</strong>
                                <small>Mobility Fleet</small>
                            </span>
                        </a>
                        <p class="footer-summary">
                            Multi-category vehicle rentals across Indian metro hubs—combining transparent daily rates,
                            maintained cars, bikes, and scooters with demand-aware fleet planning.
                        </p>
                        <div class="footer-social" aria-label="Social media channels">
                            <a href="<?= vr_e(vr_url('contact.php#channels')) ?>" class="social-link" aria-label="VeloRent Website">
                                <?= vr_icon('globe', 17) ?>
                            </a>
                            <a href="<?= vr_e(vr_url('contact.php#channels')) ?>" class="social-link" aria-label="VeloRent LinkedIn">
                                <?= vr_icon('linkedin', 17) ?>
                            </a>
                            <a href="<?= vr_e(vr_url('contact.php#channels')) ?>" class="social-link" aria-label="VeloRent Instagram">
                                <?= vr_icon('instagram', 17) ?>
                            </a>
                        </div>
                    </div>

                    <div class="footer-col">
                        <h3 class="footer-heading">Explore Fleet</h3>
                        <ul class="footer-links">
                            <li><a href="<?= vr_e(vr_url('customer/vehicles.php')) ?>">All Vehicles</a></li>
                            <li><a href="<?= vr_e(vr_url('customer/vehicles.php?category=cars')) ?>">Cars &amp; SUVs</a></li>
                            <li><a href="<?= vr_e(vr_url('customer/vehicles.php?category=bikes')) ?>">Motorcycles &amp; Bikes</a></li>
                            <li><a href="<?= vr_e(vr_url('customer/vehicles.php?category=scooters')) ?>">Urban Scooters</a></li>
                        </ul>
                    </div>

                    <div class="footer-col">
                        <h3 class="footer-heading">Platform</h3>
                        <ul class="footer-links">
                            <li><a href="<?= vr_e(vr_url('about.php')) ?>">About VeloRent</a></li>
                            <li><a href="<?= vr_e(vr_url('contact.php')) ?>">Contact Support</a></li>
                            <li><a href="<?= vr_e(vr_url('login.php')) ?>">Customer Login</a></li>
                            <li><a href="<?= vr_e(vr_url('register.php')) ?>">Customer Registration</a></li>
                            <li><a href="<?= vr_e(vr_url('admin/login.php')) ?>">Admin Portal</a></li>
                        </ul>
                    </div>

                    <div class="footer-col">
                        <h3 class="footer-heading">Support &amp; Hubs</h3>
                        <ul class="footer-contact">
                            <li>
                                <?= vr_icon('map-pin', 16) ?>
                                <span>100 Feet Road, Indiranagar, Bengaluru 560038</span>
                            </li>
                            <li>
                                <?= vr_icon('phone', 16) ?>
                                <span>+91 80 4100 1001 (08:00 – 21:00 IST)</span>
                            </li>
                            <li>
                                <?= vr_icon('mail', 16) ?>
                                <span>support@velorent.example.com</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <div class="footer-bottom">
                    <p>&copy; <?= date('Y') ?> VeloRent Vehicle Rental &amp; Intelligence Platform. University Semester Project.</p>
                    <p class="footer-phase-note">VeloRent Fleet Operations &amp; Demand Intelligence Platform.</p>
                </div>
            </div>
        </footer>
    <?php endif; ?>

    <div class="vr-toast" id="vrToast" role="status" aria-live="polite" hidden></div>

    <script src="<?= vr_e(vr_asset('js/main.js')) ?>"></script>
    <?php foreach ($extraJs as $jsFile): ?>
        <script src="<?= vr_e(vr_asset('js/' . ltrim($jsFile, '/'))) ?>"></script>
    <?php endforeach; ?>
</body>
</html>
