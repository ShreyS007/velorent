/**
 * VeloRent Phase 5 Booking & Cancellation Client Helpers
 * - Toggles demo payment simulation outcome controls based on selected payment method.
 * - Prevents accidental double-click submits on booking confirmation.
 * - Prompts confirmation before cancelling a reservation.
 */

(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        const confirmForm = document.getElementById('bookingConfirmForm');
        if (confirmForm) {
            const methodRadios = confirmForm.querySelectorAll('input[name="payment_method"]');
            const outcomeBox = document.getElementById('demoOutcomeGroup');
            const submitBtn = document.getElementById('confirmBookingBtn');

            function syncDemoOutcomeVisibility() {
                if (!outcomeBox) return;
                const checked = confirmForm.querySelector('input[name="payment_method"]:checked');
                const isCash = checked && checked.value === 'cash_at_pickup';
                outcomeBox.hidden = Boolean(isCash);
            }

            methodRadios.forEach(function (radio) {
                radio.addEventListener('change', syncDemoOutcomeVisibility);
            });
            syncDemoOutcomeVisibility();

            let submitted = false;
            confirmForm.addEventListener('submit', function (event) {
                if (submitted) {
                    event.preventDefault();
                    return;
                }
                submitted = true;
                if (submitBtn) {
                    submitBtn.disabled = true;
                    const label = submitBtn.querySelector('span');
                    if (label) {
                        label.textContent = 'Processing Reservation...';
                    }
                }
            });
        }

        document.querySelectorAll('.cancel-booking-form').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                const ref = form.getAttribute('data-booking-ref') || 'this booking';
                if (!window.confirm('Cancel booking ' + ref + '? This action cannot be undone.')) {
                    event.preventDefault();
                }
            });
        });
    });
})();
