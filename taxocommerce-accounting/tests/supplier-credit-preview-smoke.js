/* Offline preview regression for signed supplier amounts. */
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const input = value => ({value, validity: {valid: true}, events: {}, addEventListener(type, cb) { this.events[type] = cb; }});
const base = input('-3.47'), tax = input('-0.73'), pct = input('100');
const total = {getAttribute: () => 'EUR', textContent: ''}, deduction = {textContent: ''};
const label = {textContent: '', getAttribute: name => name === 'data-payment-in-label' ? 'Received' : 'Paid'};
const checkbox = input('1');
checkbox.checked = false;
const payment = input('-4.20'), date = input('2026-12-08'), account = input('7');
const group = {querySelector: () => checkbox, querySelectorAll: () => [payment, date, account]};
base.closest = () => ({querySelector: () => label});
const nodes = {'tca-amount_base': base, 'tca-amount_tax': tax, 'tca-deductible_pct': pct, 'tca-purchase-total': total, 'tca-purchase-deductible': deduction};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../assets/purchase-preview.js'), 'utf8'), {
    document: {
        readyState: 'complete', documentElement: {lang: 'es-ES'}, getElementById: id => nodes[id],
        querySelectorAll: selector => selector === '.tca-payment-confirm' ? [group] : [],
    }, Intl,
});
assert.match(total.textContent, /-4,20/);
assert.match(deduction.textContent, /-0,73/);
assert.equal(label.textContent, 'Received');
assert.equal(payment.disabled, true, 'unconfirmed invalid cash value must not block draft');
checkbox.checked = true;
checkbox.events.change();
assert.equal(payment.disabled, false);
checkbox.checked = false;
checkbox.events.change();
assert.equal(payment.disabled, true);
tax.value = '0.73';
tax.events.input();
assert.equal(total.textContent, '—', 'mixed-sign amounts not previewed');
base.value = '20';
tax.value = '4.20';
tax.events.input();
assert.match(total.textContent, /24,20/);
assert.equal(label.textContent, 'Paid');
pct.value = '101';
pct.events.input();
assert.equal(deduction.textContent, '—');
console.log('Accounting signed preview and optional cash confirmation: PASS');
