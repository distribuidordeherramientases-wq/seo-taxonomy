/* global tcsCoherence */
(function () {
    'use strict';
    const root = document.getElementById('tcs-coherence');
    if (!root || typeof tcsCoherence === 'undefined') return;
    const cfg = tcsCoherence;
    const form = root.querySelector('#tcs-coherence-form');
    const profiles = root.querySelector('#tcs-coherence-profiles');
    const status = root.querySelector('#tcs-coherence-status');
    const results = root.querySelector('#tcs-coherence-results');
    const add = root.querySelector('#tcs-coherence-add');
    const pause = root.querySelector('#tcs-coherence-pause');
    const stop = root.querySelector('#tcs-coherence-stop');
    const submit = form.querySelector('[type=submit]');
    const automatic = root.querySelector('#tcs-coherence-auto');
    const labels = cfg.labels;
    let token = cfg.token || '';
    let report = cfg.report || null;
    let active = false;
    let intent = '';
    const recoverable = () => Boolean(token && report && ['running', 'paused'].includes(report.status));
    const wait = ms => new Promise(resolve => setTimeout(resolve, ms));
    const label = key => labels[key] || key;
    function element(tag, text) {
        const node = document.createElement(tag);
        if (typeof text !== 'undefined') node.textContent = text;
        return node;
    }
    function addProfile(data) {
        if (profiles.children.length >= 5) {
            status.textContent = labels.limit;
            return;
        }
        const fieldset = element('fieldset');
        fieldset.className = 'card';
        const legend = element('legend', labels.market);
        fieldset.appendChild(legend);
        Object.keys(cfg.fields).forEach(key => {
            const wrapper = element('p');
            const title = element('label', cfg.fields[key]);
            const multiline = ['pages', 'required', 'forbidden', 'targets'].includes(key);
            const input = element(multiline ? 'textarea' : 'input');
            input.name = key;
            input.className = 'large-text';
            input.value = data[key] || '';
            input.maxLength = multiline ? 6000 : 200;
            input.required = key === 'market' || key === 'pages';
            if (multiline) input.rows = 3;
            else input.type = 'text';
            title.appendChild(element('br'));
            title.appendChild(input);
            wrapper.appendChild(title);
            fieldset.appendChild(wrapper);
        });
        const remove = element('button', labels.remove);
        remove.type = 'button';
        remove.className = 'button';
        remove.addEventListener('click', () => {
            if (active) return;
            fieldset.remove();
            if (!profiles.children.length) addProfile({});
        });
        fieldset.appendChild(remove);
        profiles.appendChild(fieldset);
    }
    function collect() {
        return Array.from(profiles.children).map(fieldset => {
            const out = {};
            Object.keys(cfg.fields).forEach(key => {
                out[key] = fieldset.querySelector('[name="' + key + '"]').value;
            });
            return out;
        });
    }
    function showStatus(message) {
        if (!report) {
            status.textContent = message || '';
            return;
        }
        const state = report.status === 'running' && !active ? labels.browser_idle : label(report.status);
        const updated = report.updated_at || report.started_at;
        status.textContent = (message || state) + ' · ' + report.processed + '/' + report.total +
            (updated ? ' · ' + labels.last_updated + ': ' + new Date(updated).toLocaleString() : '');
    }
    function showReport() {
        if (!report) return;
        const counts = {ok: 0, warning: 0, error: 0, unavailable: 0};
        showStatus();
        results.replaceChildren();
        const table = element('table');
        table.className = 'widefat striped';
        const header = element('thead');
        const headings = element('tr');
        ['market', 'type', 'page', 'check', 'state', 'evidence'].forEach(key => headings.appendChild(element('th', label(key))));
        header.appendChild(headings);
        table.appendChild(header);
        const body = element('tbody');
        (report.results || []).forEach(row => {
            Object.keys(row.checks || {}).forEach(key => {
                const check = row.checks[key];
                if (Object.prototype.hasOwnProperty.call(counts, check.state)) counts[check.state]++;
                const tr = element('tr');
                [row.market, label(row.type || 'manual'), row.path, label(key), label(check.state)].forEach(value => tr.appendChild(element('td', value)));
                const evidence = element('td');
                const details = element('details');
                details.appendChild(element('summary', label(check.reason)));
                const pre = element('pre', JSON.stringify(check.evidence || {}, null, 2));
                pre.style.whiteSpace = 'pre-wrap';
                pre.style.overflowWrap = 'anywhere';
                details.appendChild(pre);
                evidence.appendChild(details);
                tr.appendChild(evidence);
                body.appendChild(tr);
            });
        });
        table.appendChild(body);
        const summary = Object.keys(counts).map(key => label(key) + ': ' + counts[key]).join(' · ');
        results.appendChild(element('p', summary));
        if (report.mode === 'automatic' && Array.isArray(report.coverage)) {
            results.appendChild(element('h3', labels.coverage));
            results.appendChild(element('p', labels.markets_found + ': ' + report.discovered_markets));
            const overview = element('table');
            overview.className = 'widefat striped';
            const thead = element('thead');
            const titleRow = element('tr');
            ['market', 'menu', 'sampled', 'type', 'ok', 'warning', 'error', 'unavailable'].forEach(key => titleRow.appendChild(element('th', label(key))));
            thead.appendChild(titleRow);
            overview.appendChild(thead);
            const tbody = element('tbody');
            report.coverage.forEach(market => {
                const totals = {ok: 0, warning: 0, error: 0, unavailable: 0};
                const unique = (report.results || []).filter(row => row.market === market.market && !row.repeat);
                unique.forEach(row => {
                    const states = Object.values(row.checks || {}).map(check => check.state);
                    const worst = states.includes('error') ? 'error' : states.includes('warning') ? 'warning' :
                        states.includes('unavailable') || states.length < 3 ? 'unavailable' : 'ok';
                    totals[worst]++;
                });
                const types = Object.entries(market.types || {}).map(([type, count]) => label(type) + ': ' + count).join(' · ');
                const tr = element('tr');
                [market.market, market.menu || labels.menu_missing, unique.length + '/' + market.sampled,
                    types || labels.not_sampled, totals.ok, totals.warning, totals.error, totals.unavailable].forEach(value => tr.appendChild(element('td', String(value))));
                tbody.appendChild(tr);
            });
            overview.appendChild(tbody);
            results.appendChild(overview);
        }
        results.appendChild(table);
    }
    async function request(command, extra) {
        const params = new URLSearchParams(Object.assign({
            action: 'taxocommerce_system_check_coherence',
            nonce: cfg.nonce,
            command: command,
            token: token
        }, extra || {}));
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 45000);
        try {
            const response = await fetch(cfg.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
                body: params.toString(),
                signal: controller.signal
            });
            let payload;
            try {
                payload = await response.json();
            } catch (error) {
                error.status = response.ok ? 0 : response.status;
                throw error;
            }
            if (!payload.success) {
                const error = new Error(payload.data && payload.data.message || labels.failed);
                error.status = response.status;
                throw error;
            }
            return payload.data;
        } finally {
            clearTimeout(timer);
        }
    }
    function syncControls() {
        const saved = recoverable();
        submit.disabled = active || saved;
        if (automatic) automatic.disabled = active || saved;
        add.disabled = active || saved;
        pause.disabled = !saved || Boolean(intent);
        stop.disabled = !saved || intent === 'stop';
        Array.from(profiles.children).forEach(fieldset => { fieldset.disabled = active || saved; });
    }
    function accept(data) {
        if (typeof data.token === 'string') token = data.token;
        report = data.report;
        if (!report) results.replaceChildren();
        showReport();
        syncControls();
    }
    async function retry(command, extra) {
        // Only idempotent commands are retried. A lost step response returns
        // the saved checkpoint for that index, not a second HTTP probe.
        for (let attempt = 0; ; attempt++) {
            if (command === 'step' && intent) return null;
            try {
                return await request(command, extra);
            } catch (error) {
                const temporary = !error.status || error.status === 429 || error.status >= 500;
                if (!temporary || attempt >= 5) throw error;
                showStatus(labels.failed + ' (' + (attempt + 1) + '/5)');
                await wait(Math.min(20000, 2000 * Math.pow(2, attempt)));
            }
        }
    }
    async function operate(command, extra) {
        if (active) return;
        active = true;
        intent = '';
        syncControls();
        let failure = '';
        try {
            const starting = command === 'start_auto' || command === 'start';
            if (starting) token = '';
            const initial = starting ? await request(command, extra) : await retry(command, extra);
            accept(initial);
            while (recoverable() && (report.status === 'running' || intent)) {
                const operation = intent || 'step';
                const data = await retry(operation, operation === 'step' ? {index: String(report.processed)} : undefined);
                if (!data) continue;
                if (intent === operation) intent = '';
                accept(data);
                if (['pause', 'stop'].includes(operation) && !intent) break;
                if (report.status === 'running' && !intent) await wait(1250);
            }
        } catch (error) {
            // Resolve an ambiguous response, including a start that reached
            // WordPress before the connection failed. Never start another run.
            failure = error.status && error.status < 500 && error.status !== 429 ? error.message : labels.failed;
            try {
                accept(await request('status'));
            } catch (ignored) {
                // Keep the last known checkpoint and allow a manual retry.
            }
        } finally {
            active = false;
            intent = '';
            syncControls();
            showStatus(failure);
        }
    }
    function control(command) {
        if (!recoverable()) return;
        if (active) {
            intent = command;
            syncControls();
            return;
        }
        operate(command);
    }
    root.querySelector('#tcs-coherence-suggestions').textContent = (cfg.suggestions || []).join('\n');
    const initialProfiles = Array.isArray(cfg.profiles) && cfg.profiles.length ? cfg.profiles : [{pages: (cfg.suggestions || [])[0] || '/'}];
    initialProfiles.forEach(addProfile);
    showReport();
    syncControls();
    add.addEventListener('click', () => { if (!active && !recoverable()) addProfile({}); });
    pause.addEventListener('click', () => control(active && report.status === 'running' ? 'pause' : 'resume'));
    stop.addEventListener('click', () => control('stop'));
    if (automatic) automatic.addEventListener('click', () => { if (!active && !recoverable()) operate('start_auto'); });
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!active && !recoverable() && form.reportValidity()) operate('start', {profiles: JSON.stringify(collect())});
    });
}());
