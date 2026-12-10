<?php
/**
 * VeloRent Contact Page (Phase 2 Frontend UI with Validation Only)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pageTitle       = 'Contact Us — VeloRent';
$pageDescription = 'Reach VeloRent hub support for fleet inquiries, pickup locations, and reservation assistance.';
$activeNav       = 'contact';
$extraJs         = ['validation.js'];

require __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
    <div class="container">
        <nav class="breadcrumb" aria-label="Breadcrumb">
            <a href="<?= vr_e(vr_url('index.php')) ?>">Home</a>
            <span aria-hidden="true">/</span>
            <span>Contact</span>
        </nav>
        <h1>Contact VeloRent Support</h1>
        <p>
            Have a question about hub timings, vehicle specifications, or group rentals? Preview our inquiry form below.
        </p>
    </div>
</section>

<section class="section" id="channels">
    <div class="container">
        <div class="contact-layout">
            <div class="contact-cards-stack">
                <div class="contact-info-card">
                    <span class="contact-info-icon"><?= vr_icon('map-pin', 20) ?></span>
                    <div>
                        <h2 style="font-size:1.05rem;margin-bottom:4px;">Flagship Operations Hub</h2>
                        <p style="margin-bottom:0;color:var(--color-text-secondary);font-size:0.92rem;">
                            100 Feet Road, HAL 2nd Stage, Indiranagar, Bengaluru 560038
                        </p>
                    </div>
                </div>

                <div class="contact-info-card">
                    <span class="contact-info-icon"><?= vr_icon('phone', 20) ?></span>
                    <div>
                        <h2 style="font-size:1.05rem;margin-bottom:4px;">Support Desk (Placeholder)</h2>
                        <p style="margin-bottom:0;color:var(--color-text-secondary);font-size:0.92rem;">
                            +91 80 4100 1001 &middot; Daily 08:00 – 21:00 IST
                        </p>
                    </div>
                </div>

                <div class="contact-info-card">
                    <span class="contact-info-icon"><?= vr_icon('mail', 20) ?></span>
                    <div>
                        <h2 style="font-size:1.05rem;margin-bottom:4px;">Email Inquiries (Placeholder)</h2>
                        <p style="margin-bottom:0;color:var(--color-text-secondary);font-size:0.92rem;">
                            support@velorent.example.com
                        </p>
                    </div>
                </div>

                <div class="phase-notice" style="margin-bottom:0;">
                    <?= vr_icon('info', 18) ?>
                    <div>
                        <strong>Phase 2 Notice:</strong> This contact form validates your input in the browser only. Messages are not sent or stored in Phase 2.
                    </div>
                </div>
            </div>

            <div class="info-panel">
                <h2 style="font-size:1.35rem;margin-bottom:var(--space-2);">Send an Inquiry</h2>
                <p style="color:var(--color-text-secondary);margin-bottom:var(--space-5);">
                    All fields are validated before submission.
                </p>

                <div id="contactFormStatus" class="form-status-banner" role="status" hidden></div>

                <form id="contactForm" class="auth-form" action="#" method="POST" novalidate>
                    <div class="form-field">
                        <label for="contactName" class="form-label">Your Name</label>
                        <input
                            type="text"
                            id="contactName"
                            name="name"
                            class="form-control"
                            placeholder="Enter your full name"
                            required
                        >
                        <span id="contactNameError" class="field-error" role="alert"></span>
                    </div>

                    <div class="form-field">
                        <label for="contactEmail" class="form-label">Email Address</label>
                        <input
                            type="email"
                            id="contactEmail"
                            name="email"
                            class="form-control"
                            placeholder="name@example.com"
                            required
                        >
                        <span id="contactEmailError" class="field-error" role="alert"></span>
                    </div>

                    <div class="form-field">
                        <label for="contactSubject" class="form-label">Subject</label>
                        <input
                            type="text"
                            id="contactSubject"
                            name="subject"
                            class="form-control"
                            placeholder="e.g., Bengaluru Airport Pickup Inquiry"
                            required
                        >
                        <span id="contactSubjectError" class="field-error" role="alert"></span>
                    </div>

                    <div class="form-field">
                        <label for="contactMessage" class="form-label">Message</label>
                        <textarea
                            id="contactMessage"
                            name="message"
                            class="form-control"
                            placeholder="Share your questions or pickup details..."
                            required
                        ></textarea>
                        <span id="contactMessageError" class="field-error" role="alert"></span>
                    </div>

                    <button type="submit" class="btn btn-amber btn-lg">
                        <span>Validate Inquiry</span>
                        <?= vr_icon('arrow-right', 17) ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
