/**
 * VeloRent Core UI Interactions
 * Handles mobile menu navigation, toast notifications, password visibility toggles,
 * placeholder phase notices, and homepage search date validation.
 */

(function () {
    'use strict';

    const VeloRent = (window.VeloRent = window.VeloRent || {});
    let toastTimer = null;

    /**
     * Display a temporary accessible status toast.
     */
    VeloRent.showToast = function showToast(message) {
        const toast = document.getElementById('vrToast');
        if (!toast || !message) {
            return;
        }
        toast.textContent = message;
        toast.hidden = false;

        if (toastTimer) {
            clearTimeout(toastTimer);
        }
        toastTimer = setTimeout(function () {
            toast.hidden = true;
        }, 4200);
    };

    /**
     * Format a Date object as local YYYY-MM-DD.
     */
    function toLocalIsoDate(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    /**
     * Mobile navigation drawer toggle.
     */
    function initMobileMenu() {
        const toggleBtn = document.getElementById('mobileMenuToggle');
        const drawer = document.getElementById('mobileNavDrawer');
        if (!toggleBtn || !drawer) {
            return;
        }

        const iconOpen = toggleBtn.querySelector('.icon-open');
        const iconClose = toggleBtn.querySelector('.icon-close');

        function setOpen(isOpen) {
            toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            drawer.hidden = !isOpen;
            if (iconOpen) iconOpen.hidden = isOpen;
            if (iconClose) iconClose.hidden = !isOpen;
        }

        toggleBtn.addEventListener('click', function () {
            const currentlyOpen = toggleBtn.getAttribute('aria-expanded') === 'true';
            setOpen(!currentlyOpen);
        });

        drawer.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                setOpen(false);
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && toggleBtn.getAttribute('aria-expanded') === 'true') {
                setOpen(false);
                toggleBtn.focus();
            }
        });
    }

    /**
     * Show/hide password toggle buttons.
     */
    function initPasswordToggles() {
        document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const targetId = btn.getAttribute('data-toggle-password');
                const input = targetId ? document.getElementById(targetId) : null;
                if (!input) {
                    return;
                }

                const showIcon = btn.querySelector('.icon-eye');
                const hideIcon = btn.querySelector('.icon-eye-off');
                const revealing = input.type === 'password';

                input.type = revealing ? 'text' : 'password';
                btn.setAttribute('aria-pressed', revealing ? 'true' : 'false');
                btn.setAttribute('aria-label', revealing ? 'Hide password' : 'Show password');
                if (showIcon) showIcon.hidden = revealing;
                if (hideIcon) hideIcon.hidden = !revealing;
            });
        });
    }

    /**
     * Clear phase-notice buttons (forgot password, reserve vehicle in Phase 2).
     */
    function initPhaseNotices() {
        document.querySelectorAll('[data-phase-notice]').forEach(function (el) {
            el.addEventListener('click', function (event) {
                event.preventDefault();
                const msg = el.getAttribute('data-phase-notice') || 'Available in a later phase.';
                const targetId = el.getAttribute('data-notice-target');
                if (targetId) {
                    const banner = document.getElementById(targetId);
                    if (banner) {
                        banner.textContent = msg;
                        banner.hidden = false;
                        banner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                }
                VeloRent.showToast(msg);
            });
        });
    }

    /**
     * Homepage quick search bar date constraints and validation.
     */
    function initHomeSearch() {
        const form = document.getElementById('homeSearchForm');
        if (!form) {
            return;
        }

        const pickupInput = document.getElementById('homePickupDate');
        const returnInput = document.getElementById('homeReturnDate');
        const errorBanner = document.getElementById('homeSearchError');
        const todayStr = toLocalIsoDate(new Date());

        if (pickupInput) {
            pickupInput.min = todayStr;
        }
        if (returnInput) {
            returnInput.min = todayStr;
        }

        if (pickupInput && returnInput) {
            pickupInput.addEventListener('change', function () {
                if (pickupInput.value) {
                    const nextDay = new Date(pickupInput.value + 'T00:00:00');
                    nextDay.setDate(nextDay.getDate() + 1);
                    returnInput.min = toLocalIsoDate(nextDay);
                } else {
                    returnInput.min = todayStr;
                }
            });
        }

        form.addEventListener('submit', function (event) {
            const errors = [];
            const pickupVal = pickupInput ? pickupInput.value.trim() : '';
            const returnVal = returnInput ? returnInput.value.trim() : '';

            if (pickupInput) pickupInput.classList.remove('is-invalid');
            if (returnInput) returnInput.classList.remove('is-invalid');

            if (pickupVal && pickupVal < todayStr) {
                errors.push('Pickup date cannot be in the past.');
                if (pickupInput) pickupInput.classList.add('is-invalid');
            }

            if (returnVal && !pickupVal) {
                errors.push('Please select a pickup date before choosing a return date.');
                if (pickupInput) pickupInput.classList.add('is-invalid');
            }

            if (pickupVal && !returnVal) {
                errors.push('Please select a return date after your pickup date.');
                if (returnInput) returnInput.classList.add('is-invalid');
            }

            if (pickupVal && returnVal && returnVal <= pickupVal) {
                errors.push('Return date must be strictly after the pickup date.');
                if (returnInput) returnInput.classList.add('is-invalid');
            }

            if (errors.length > 0) {
                event.preventDefault();
                if (errorBanner) {
                    errorBanner.textContent = errors[0];
                    errorBanner.hidden = false;
                }
                return;
            }

            if (errorBanner) {
                errorBanner.hidden = true;
                errorBanner.textContent = '';
            }
        });
    }

    function initAvailabilityDatePicker() {
        const pickupInput = document.getElementById('availPickupDate');
        const returnInput = document.getElementById('availReturnDate');
        if (!pickupInput || !returnInput) {
            return;
        }
        const todayStr = toLocalIsoDate(new Date());
        pickupInput.min = todayStr;
        if (pickupInput.value) {
            const nextDay = new Date(pickupInput.value + 'T00:00:00');
            nextDay.setDate(nextDay.getDate() + 1);
            returnInput.min = toLocalIsoDate(nextDay);
        } else {
            returnInput.min = todayStr;
        }

        pickupInput.addEventListener('change', function () {
            if (pickupInput.value) {
                const nextDay = new Date(pickupInput.value + 'T00:00:00');
                nextDay.setDate(nextDay.getDate() + 1);
                returnInput.min = toLocalIsoDate(nextDay);
            } else {
                returnInput.min = todayStr;
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initMobileMenu();
        initPasswordToggles();
        initPhaseNotices();
        initHomeSearch();
        initAvailabilityDatePicker();
    });
})();
