/**
 * VeloRent Form Validation (Phase 2 Client-Side Preview)
 * Validates Customer Login, Customer Registration, Admin Login, and Contact forms.
 * Prevents submission/storage in Phase 2 and renders field-level errors.
 */

(function () {
    'use strict';

    const EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    const PHONE_10_REGEX = /^\d{10}$/;

    function setFieldError(input, message) {
        if (!input) return;
        const errorEl = document.getElementById(input.id + 'Error');
        if (message) {
            input.classList.add('is-invalid');
            input.setAttribute('aria-invalid', 'true');
            if (errorEl) errorEl.textContent = message;
        } else {
            input.classList.remove('is-invalid');
            input.removeAttribute('aria-invalid');
            if (errorEl) errorEl.textContent = '';
        }
    }

    function showFormBanner(bannerId, message) {
        const banner = document.getElementById(bannerId);
        if (banner) {
            banner.textContent = message;
            banner.hidden = false;
        }
        if (window.VeloRent && typeof window.VeloRent.showToast === 'function') {
            window.VeloRent.showToast(message);
        }
    }

    function attachLiveClear(form) {
        form.querySelectorAll('.form-control').forEach(function (input) {
            input.addEventListener('input', function () {
                if (input.classList.contains('is-invalid')) {
                    setFieldError(input, '');
                }
            });
        });
    }

    /**
     * Customer Login & Admin Login Validation
     */
    function initLoginForm(formId, emailId, passwordId, bannerId, successPreviewMsg) {
        const form = document.getElementById(formId);
        if (!form) return;

        attachLiveClear(form);

        form.addEventListener('submit', function (event) {
            const serverSubmit = form.getAttribute('data-server-submit') === 'true';
            const emailInput = document.getElementById(emailId);
            const passInput = document.getElementById(passwordId);
            const emailVal = emailInput ? emailInput.value.trim() : '';
            const passVal = passInput ? passInput.value : '';

            let isValid = true;

            if (!emailVal) {
                setFieldError(emailInput, 'Email address is required.');
                isValid = false;
            } else if (!EMAIL_REGEX.test(emailVal)) {
                setFieldError(emailInput, 'Enter a valid email address (e.g., name@domain.com).');
                isValid = false;
            } else {
                setFieldError(emailInput, '');
            }

            if (!passVal) {
                setFieldError(passInput, 'Password is required.');
                isValid = false;
            } else {
                setFieldError(passInput, '');
            }

            if (!isValid) {
                event.preventDefault();
                const firstInvalid = form.querySelector('.is-invalid');
                if (firstInvalid) firstInvalid.focus();
                return;
            }

            if (!serverSubmit) {
                event.preventDefault();
                showFormBanner(bannerId, successPreviewMsg);
            }
        });
    }

    /**
     * Customer Registration Validation
     */
    function initRegisterForm() {
        const form = document.getElementById('registerForm');
        if (!form) return;

        attachLiveClear(form);

        form.addEventListener('submit', function (event) {
            const serverSubmit = form.getAttribute('data-server-submit') === 'true';

            const nameInput = document.getElementById('regName');
            const emailInput = document.getElementById('regEmail');
            const phoneInput = document.getElementById('regPhone');
            const passInput = document.getElementById('regPassword');
            const confirmInput = document.getElementById('regConfirmPassword');

            const nameVal = nameInput ? nameInput.value.trim() : '';
            const emailVal = emailInput ? emailInput.value.trim() : '';
            const phoneRaw = phoneInput ? phoneInput.value.trim().replace(/[\s-]/g, '') : '';
            const passVal = passInput ? passInput.value : '';
            const confirmVal = confirmInput ? confirmInput.value : '';

            let isValid = true;

            if (nameVal.length < 2) {
                setFieldError(nameInput, 'Enter your full name (at least 2 characters).');
                isValid = false;
            } else {
                setFieldError(nameInput, '');
            }

            if (!emailVal || !EMAIL_REGEX.test(emailVal)) {
                setFieldError(emailInput, 'Enter a valid email address.');
                isValid = false;
            } else {
                setFieldError(emailInput, '');
            }

            if (!PHONE_10_REGEX.test(phoneRaw)) {
                setFieldError(phoneInput, 'Enter a valid 10-digit mobile number.');
                isValid = false;
            } else {
                setFieldError(phoneInput, '');
            }

            if (passVal.length < 8 || !/[A-Za-z]/.test(passVal) || !/\d/.test(passVal)) {
                setFieldError(passInput, 'Password must be at least 8 characters and include a letter and a number.');
                isValid = false;
            } else {
                setFieldError(passInput, '');
            }

            if (!confirmVal) {
                setFieldError(confirmInput, 'Please confirm your password.');
                isValid = false;
            } else if (confirmVal !== passVal) {
                setFieldError(confirmInput, 'Passwords do not match.');
                isValid = false;
            } else {
                setFieldError(confirmInput, '');
            }

            if (!isValid) {
                event.preventDefault();
                const firstInvalid = form.querySelector('.is-invalid');
                if (firstInvalid) firstInvalid.focus();
                return;
            }

            if (!serverSubmit) {
                event.preventDefault();
                showFormBanner(
                    'registerFormStatus',
                    'Available in a later phase — Inputs validated.'
                );
            }
        });
    }

    /**
     * Contact Form Validation
     */
    function initContactForm() {
        const form = document.getElementById('contactForm');
        if (!form) return;

        attachLiveClear(form);

        form.addEventListener('submit', function (event) {
            event.preventDefault();

            const nameInput = document.getElementById('contactName');
            const emailInput = document.getElementById('contactEmail');
            const subjectInput = document.getElementById('contactSubject');
            const messageInput = document.getElementById('contactMessage');

            const nameVal = nameInput ? nameInput.value.trim() : '';
            const emailVal = emailInput ? emailInput.value.trim() : '';
            const subjectVal = subjectInput ? subjectInput.value.trim() : '';
            const messageVal = messageInput ? messageInput.value.trim() : '';

            let isValid = true;

            if (nameVal.length < 2) {
                setFieldError(nameInput, 'Please enter your name (at least 2 characters).');
                isValid = false;
            } else {
                setFieldError(nameInput, '');
            }

            if (!emailVal || !EMAIL_REGEX.test(emailVal)) {
                setFieldError(emailInput, 'Please enter a valid email address.');
                isValid = false;
            } else {
                setFieldError(emailInput, '');
            }

            if (subjectVal.length < 3) {
                setFieldError(subjectInput, 'Subject must be at least 3 characters.');
                isValid = false;
            } else {
                setFieldError(subjectInput, '');
            }

            if (messageVal.length < 10) {
                setFieldError(messageInput, 'Message must be at least 10 characters.');
                isValid = false;
            } else {
                setFieldError(messageInput, '');
            }

            if (!isValid) {
                const firstInvalid = form.querySelector('.is-invalid');
                if (firstInvalid) firstInvalid.focus();
                return;
            }

            showFormBanner(
                'contactFormStatus',
                'Available in a later phase — Form validation passed. Messages are not transmitted or stored in Phase 2.'
            );
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initLoginForm(
            'customerLoginForm',
            'loginEmail',
            'loginPassword',
            'loginFormStatus',
            'Available in a later phase — Customer login and session authentication will connect to MySQL in Phase 3.'
        );
        initLoginForm(
            'adminLoginForm',
            'adminEmail',
            'adminPassword',
            'adminLoginFormStatus',
            'Available in a later phase — Administrator authentication and role enforcement will connect in Phase 3.'
        );
        initRegisterForm();
        initContactForm();
    });
})();
