'use strict';
/* No real browser or server: confirm before starting; no automatic deletion on render. */
const fs = require('fs');
const vm = require('vm');
const assert = require('assert');
const { URLSearchParams } = require('url');
const buttons = {};
function button() { return { disabled: false, addEventListener: function (name, fn) { this.click = fn; } }; }
const confirmation = { checked: false };
const progress = { textContent: '' };
const panel = {
    getAttribute: name => name === 'data-tci-delete-run' ? 'report-1' : '',
    querySelector: name => name === '[data-tci-delete-confirm]' ? confirmation : name === '[data-tci-delete-progress]' ? progress : (buttons[name] ||= button())
};
const operations = [];
let confirmDialog = false;
const window = {
    taxocommerceImagesMaintenance: { url: '/wp-admin/admin-ajax.php', deleteNonce: 'nonce' },
    confirm: () => confirmDialog,
    setTimeout: fn => setImmediate(fn),
    fetch: (url, options) => {
        const body = new URLSearchParams(options.body);
        const op = body.get('operation');
        operations.push(op);
        assert.strictEqual(body.get('action'), 'taxocommerce_images_delete_candidates');
        assert.strictEqual(body.get('nonce'), 'nonce');
        assert.strictEqual(body.get('run'), 'report-1');
        assert.strictEqual(options.credentials, 'same-origin');
        if (op === 'start') {
            assert.strictEqual(body.get('confirmed'), '1');
            return Promise.resolve({ ok: true, json: () => Promise.resolve({ success: true, data: { job: { token: 'job-1', status: 'running', total: 1 }, delay: 1000 } }) });
        }
        assert.strictEqual(op, 'batch');
        assert.strictEqual(body.get('token'), 'job-1');
        return Promise.resolve({ ok: true, json: () => Promise.resolve({ success: true, data: { job: { token: 'job-1', status: 'complete', total: 1, reviewed: 1, removed: 1, saved_bytes: 1000 } } }) });
    }
};
const document = { querySelectorAll: name => name === '[data-tci-delete-run]' ? [panel] : [] };
vm.runInNewContext(fs.readFileSync('taxocommerce-images/assets/maintenance.js', 'utf8'), { window, document, URLSearchParams, Promise, Number, Math });
(async function () {
    const start = buttons['[data-tci-delete-operation="start"]'];
    assert.deepStrictEqual(operations, [], 'loading the report never starts deletion');
    start.click();
    assert.deepStrictEqual(operations, [], 'backup confirmation is required');
    confirmation.checked = true;
    start.click();
    assert.deepStrictEqual(operations, [], 'cancelled confirmation never deletes');
    confirmDialog = true;
    start.click();
    for (let i = 0; i < 10 && operations.length < 2; i++) { await new Promise(setImmediate); }
    await new Promise(setImmediate);
    assert.deepStrictEqual(operations, ['start', 'batch']);
    assert(progress.textContent.includes('Borrado finalizado.'));
    console.log('Images cleanup deletion browser: PASS');
})().catch(error => { console.error(error); process.exitCode = 1; });
