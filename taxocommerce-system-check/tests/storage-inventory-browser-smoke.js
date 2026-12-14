/* Exercise the actual browser loop without a live WordPress installation. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const src = fs.readFileSync(path.resolve(__dirname, '../assets/storage-inventory.js'), 'utf8');
function node() {
    return {children: [], listeners: {}, disabled: false, value: '3', textContent: '', hidden: false,
        appendChild(x) { this.children.push(x); },
        replaceChildren() { this.children = []; },
        addEventListener(name, fn) { this.listeners[name] = fn; },
        querySelector(name) { this.named = this.named || {}; return this.named[name] || (this.named[name] = node()); }};
}
const names = {};
const doc = {getElementById(id) { return names[id] || (names[id] = node()); }, createElement: node};
const state = (status, sequence) => ({id: 'scan-1', sequence, status, speed: 3, delay: 300, message: status,
    rows: [], media: [], media_size: sequence ? '4 GB' : null, total: null, groups_limited: false});
const initial = state('idle', 0);
const config = {initial, action: 'scan', nonce: 'valid', url: '/admin-ajax.php', headings: [], paused: 'Paused', limited: 'Limit', error: 'Error'};
let requests = [], timers = new Map(), nextTimer = 0, queue = [state('running', 0), state('running', 1), state('completed', 2)];
class FormData { constructor() { this.data = {}; } append(k, v) { this.data[k] = v; } }
const window = {tcsStorageInventory: config, setTimeout(fn) { const i = ++nextTimer; timers.set(i, fn); return i; }, clearTimeout(i) { timers.delete(i); }};
vm.runInNewContext(src, {document: doc, window, FormData, fetch: async (url, opts) => {
    requests.push(opts.body.data);
    const data = queue.shift();
    return {ok: true, json: async () => ({success: true, data})};
}});
const el = name => doc.getElementById('tcs-storage-inventory-' + name);
const flush = () => new Promise(resolve => setImmediate(resolve));
(async () => {
    assert.equal(requests.length, 0, 'Opening tab does not scan or resume');
    assert.equal(el('media-size').textContent, '—', 'Visible Media value before measurement');
    el('start').listeners.click();
    await flush();
    assert.equal(requests.length, 1);
    assert.equal(requests[0].operation, 'start');
    assert.equal(timers.size, 1);
    el('pause').listeners.click();
    assert.equal(timers.size, 0, 'Pause cancels the next request');
    assert.equal(el('resume').disabled, false);
    el('resume').listeners.click();
    await flush();
    assert.equal(requests[1].operation, 'step');
    assert.equal(requests[1].sequence, '0');
    assert.equal(timers.size, 1);
    const [id, fn] = timers.entries().next().value;
    timers.delete(id); fn();
    await flush();
    assert.equal(requests[2].sequence, '1');
    assert.equal(timers.size, 0);
    assert.equal(el('start').disabled, false);
    assert.equal(el('resume').disabled, true);
    assert.equal(el('media-size').textContent, '4 GB', 'Media size updated from the existing batch report');
    console.log('PASS: manual start, sequential cursor, pause/resume and completed scan.');
})().catch(error => { console.error(error); process.exitCode = 1; });
