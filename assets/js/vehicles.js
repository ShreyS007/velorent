/**
 * VeloRent Vehicle Catalog Filter Form Behavior (Database-Backed GET Submission)
 */

(function () {
    'use strict';

    function toLocalIsoDate(date) {
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    }

    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('catalogFilterForm');
        if (!form) {
            return;
        }

        const pageInput = document.getElementById('filterPage');
        const pickupInput = document.getElementById('filterPickupDate');
        const returnInput = document.getElementById('filterReturnDate');
        const dateErrorEl = document.getElementById('catalogDateError');
        const todayStr = toLocalIsoDate(new Date());

        if (pickupInput) pickupInput.min = todayStr;
        if (returnInput) returnInput.min = todayStr;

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

        function validateDates() {
            if (!pickupInput || !returnInput) return true;
            const pickupVal = pickupInput.value.trim();
            const returnVal = returnInput.value.trim();

            pickupInput.classList.remove('is-invalid');
            returnInput.classList.remove('is-invalid');

            if (!pickupVal && !returnVal) {
                if (dateErrorEl) dateErrorEl.hidden = true;
                return true;
            }

            let error = '';
            if (!pickupVal || !returnVal) {
                error = 'Select both a pickup date and a return date to filter by availability.';
                if (!pickupVal) pickupInput.classList.add('is-invalid');
                if (!returnVal) returnInput.classList.add('is-invalid');
            } else if (pickupVal < todayStr) {
                error = 'Pickup date cannot be in the past.';
                pickupInput.classList.add('is-invalid');
            } else if (returnVal <= pickupVal) {
                error = 'Return date must be strictly after the pickup date.';
                returnInput.classList.add('is-invalid');
            }

            if (error) {
                if (dateErrorEl) {
                    dateErrorEl.textContent = error;
                    dateErrorEl.hidden = false;
                }
                return false;
            }

            if (dateErrorEl) dateErrorEl.hidden = true;
            return true;
        }

        form.addEventListener('submit', function (event) {
            if (pageInput) pageInput.value = '1';
            if (!validateDates()) {
                event.preventDefault();
            }
        });

        const autoSubmitIds = [
            'filterCategory',
            'filterLocation',
            'filterFuel',
            'filterTransmission',
            'filterStatus',
            'filterSort'
        ];

        autoSubmitIds.forEach(function (id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.addEventListener('change', function () {
                if (pageInput) pageInput.value = '1';
                if (validateDates()) {
                    form.submit();
                }
            });
        });
    });
})();
