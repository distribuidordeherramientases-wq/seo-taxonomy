/* Offline browser regression: saved report controls and lost-response retry. */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

class Element {
    constructor(tag) {
        this.tagName = tag;
        this.children = [];
        this.style = {};
        this.listeners = {};
        this.elements = {};
        this.textContent = '';
        this.disabled = false;
    }
    appendChild(child) { this.children.push(child); return child; }
    replaceChildren(...children) { this.children = children; }
    querySelector(selector) { return this.elements[selector] || null; }
    addEventListener(name, callback) { this.listeners[name] = callback; }
    click() {
        assert.equal(this.disabled, false, 'button is available');
        this.listeners.click();
    }
}

const src = fs.readFileSync(path.join(__dirname, '../assets/coherence.js'), 'utf8');
const fixture = {mode: 'manual', status: 'running', total: 8, processed: 6, started_at: '2026-12-08T10:00:00Z', updated_at: '2026-12-08T10:01:00Z', results: []};
function browser(initial, onRequest) {
    const root = new Element('div');
    for (const id of ['form', 'profiles', 'status', 'results', 'add', 'pause', 'stop', 'auto', 'suggestions']) {
        root.elements['#tcs-coherence-' + id] = new Element(id);
    }
    root.elements['#tcs-coherence-form'].elements['[type=submit]'] = new Element('submit');
    const requests = [];
    const labels = new Proxy({}, {get: (_, key) => String(key)});
    vm.runInNewContext(src, {
        document: {getElementById: () => root, createElement: tag => new Element(tag)},
        tcsCoherence: {url: '/wp-admin/admin-ajax.php', nonce: 'nonce', token: 'saved-token', report: initial, fields: {}, labels, suggestions: []},
        URLSearchParams, AbortController,
        setTimeout: (callback, ms) => ms === 45000 ? 0 : setImmediate(callback),
        clearTimeout: () => {},
        fetch: async (url, opts) => {
            const params = new URLSearchParams(opts.body);
            const command = params.get('command');
            assert.equal(params.get('nonce'), 'nonce');
            assert.equal(params.get('token'), 'saved-token');
            requests.push({command, index: params.get('index')});
            const data = await onRequest(command, params);
            return {ok: true, status: 200, json: async () => ({success: true, data})};
        },
    }, {filename: 'coherence.js'});
    return {get: name => root.elements['#tcs-coherence-' + name], requests};
}
async function until(predicate) {
    for (let i = 0; i < 80; i++) {
        if (predicate()) return;
        await new Promise(resolve => setImmediate(resolve));
    }
    throw new Error('expected browser state was not reached');
}
(async () => {
    let report = {...fixture};
    let failed = false;
    let probes = 0;
    const b = browser(report, (command, params) => {
        if (command === 'resume') return {report};
        if (command === 'step') {
            const index = Number(params.get('index'));
            if (index === report.processed) {
                probes++;
                report = {...report, processed: index + 1, status: index + 1 === report.total ? 'complete' : 'running'};
            }
            if (!failed) {
                failed = true;
                throw new Error('Router disconnected after saved step');
            }
            return {report};
        }
        throw new Error('Unexpected request ' + command);
    });
    assert.equal(b.requests.length, 0, 'reload never launches probes');
    assert.match(b.get('status').textContent, /browser_idle.*6\/8.*last_updated/);
    assert.equal(b.get('pause').disabled, false);
    assert.equal(b.get('stop').disabled, false);
    assert.equal(b.get('auto').disabled, true, 'saved report is not silently replaced');
    b.get('pause').click();
    await until(() => b.get('auto').disabled === false);
    assert.equal(probes, 2, 'lost response did not duplicate the completed step');
    assert.deepEqual(b.requests.map(r => [r.command, r.index]), [['resume', null], ['step', '6'], ['step', '6'], ['step', '7']]);
    assert.match(b.get('status').textContent, /complete.*8\/8/);

    const paused = browser({...fixture, status: 'paused'}, command => {
        assert.equal(command, 'stop');
        return {report: {...fixture, status: 'stopped'}};
    });
    assert.equal(paused.requests.length, 0);
    paused.get('stop').click();
    await until(() => !paused.get('auto').disabled);
    assert.match(paused.get('status').textContent, /stopped.*6\/8/);
    assert.equal(paused.get('stop').disabled, true);
    assert.equal(paused.get('pause').disabled, true);
    console.log('PASS: coherence browser reload, manual resume, lost AJAX response, stop and retained progress.');
})().catch(error => { console.error(error); process.exitCode = 1; });
