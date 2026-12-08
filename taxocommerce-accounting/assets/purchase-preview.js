/* global document, Intl */
(function () {
    'use strict';

    function init() {
        const base = document.getElementById('tca-amount_base');
        const tax = document.getElementById('tca-amount_tax');
        const deductible = document.getElementById('tca-deductible_pct');
        const totalOutput = document.getElementById('tca-purchase-total');
        const deductibleOutput = document.getElementById('tca-purchase-deductible');
        if (!base || !tax || !deductible || !totalOutput || !deductibleOutput) {
            return;
        }

        const currency = totalOutput.getAttribute('data-currency') || 'EUR';
        let formatter;
        try {
            formatter = new Intl.NumberFormat(document.documentElement.lang || 'es-ES', {
                style: 'currency',
                currency: currency
            });
        } catch (error) {
            formatter = new Intl.NumberFormat('es-ES', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function parseAmount(input, allowNegative) {
            if (input.value.trim() === '' || !input.validity.valid) {
                return null;
            }
            const number = Number(input.value);
            return Number.isFinite(number) && (allowNegative || number >= 0) ? number : null;
        }

        function format(amount) {
            return formatter.format(Math.sign(amount) * Math.round((Math.abs(amount) + Number.EPSILON) * 100) / 100);
        }

        function update() {
            const taxableBase = parseAmount(base, true);
            const vat = parseAmount(tax, true);
            const percent = parseAmount(deductible, false);
            const valid = taxableBase !== null && vat !== null &&
                ((taxableBase >= 0 && vat >= 0) || (taxableBase <= 0 && vat <= 0));
            const total = valid ? taxableBase + vat : null;
            totalOutput.textContent = valid ? format(total) : '—';
            deductibleOutput.textContent = valid && percent !== null && percent <= 100
                ? format(vat * percent / 100) : '—';
            const form = base.closest('form');
            const paymentLabel = form && form.querySelector('.tca-payment-confirm [data-payment-in-label]');
            if (paymentLabel) {
                paymentLabel.textContent = paymentLabel.getAttribute(total !== null && total < 0
                    ? 'data-payment-in-label' : 'data-payment-out-label');
            }
        }

        [base, tax, deductible].forEach(function (input) {
            input.addEventListener('input', update);
            input.addEventListener('change', update);
        });
        update();
    }

    function initExpenseType() {
        document.querySelectorAll('select[name="expense_type"]').forEach(function (selector) {
            const form = selector.closest('form');
            if (!form) {
                return;
            }
            const rows = form.querySelectorAll('.tca-asset-fields');
            function sync() {
                const asset = selector.value === 'fixed_asset';
                rows.forEach(function (row) {
                    row.hidden = !asset;
                    row.style.display = asset ? '' : 'none';
                    row.querySelectorAll('input').forEach(function (input) {
                        input.required = asset;
                    });
                });
            }
            selector.addEventListener('change', sync);
            sync();
        });
    }

    // An unconfirmed movement is ignored by PHP. Disable its editable
    // fields so an abandoned amount or date cannot prevent saving a draft.
    function initPaymentFields() {
        document.querySelectorAll('.tca-payment-confirm').forEach(function (group) {
            const checkbox = group.querySelector('input[name="tca_payment_confirmed"]');
            if (!checkbox) return;
            function sync() {
                group.querySelectorAll('select, input[type="date"], input[type="number"]').forEach(function (input) {
                    input.disabled = !checkbox.checked;
                });
            }
            checkbox.addEventListener('change', sync);
            sync();
        });
    }

    function ready() {
        init();
        initExpenseType();
        initPaymentFields();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ready);
    } else {
        ready();
    }
}());
