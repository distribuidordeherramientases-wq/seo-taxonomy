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
    let token = '';
    let report = cfg.report || null;
    let active = false;
    let paused = false;
    let stopping = false;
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
    function showReport() {
        if (!report) return;
        const counts = {ok: 0, warning: 0, error: 0, unavailable: 0};
        status.textContent = label(report.status) + ' · ' + report.processed + '/' + report.total;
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
        const response = await fetch(cfg.url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
            body: params.toString()
        });
        const payload = await response.json();
        if (!payload.success) {
            const error = new Error(payload.data && payload.data.message || labels.failed);
            error.status = response.status;
            throw error;
        }
        return payload.data;
    }
    function setActive(value) {
        active = value;
        submit.disabled = value;
        if (automatic) automatic.disabled = value;
        add.disabled = value;
        pause.disabled = !value;
        stop.disabled = !value;
        Array.from(profiles.children).forEach(fieldset => { fieldset.disabled = value; });
    }
    async function run(auto) {
        setActive(true);
        paused = false;
        stopping = false;
        let retries = 0;
        try {
            const initial = auto ? await request('start_auto') : await request('start', {profiles: JSON.stringify(collect())});
            token = initial.token;
            report = initial.report;
            showReport();
            while (report.status === 'running') {
                if (stopping) {
                    const data = await request('stop');
                    report = data.report;
                    showReport();
                    break;
                }
                if (paused) {
                    status.textContent = labels.paused + ' · ' + report.processed + '/' + report.total;
                    await wait(300);
                    continue;
                }
                try {
                    const data = await request('step', {index: String(report.processed)});
                    report = data.report;
                    retries = 0;
                    showReport();
                } catch (error) {
                    if (error.status !== 429 || ++retries > 5) throw error;
                    status.textContent = error.message;
                    await wait(2000);
                    continue;
                }
                // Stop issuing new probes after rate limits / hosting distress.
                const last = report.results[report.results.length - 1];
                const code = last && last.checks.http && last.checks.http.evidence.status;
                if (report.status === 'running' && ([423, 429, 500, 502, 503, 504].includes(code) || (last && last.checks.http && last.checks.http.reason === 'http_failed'))) {
                    paused = true;
                    status.textContent = labels.paused + (code ? ' · HTTP ' + code : '');
                }
                await wait(1250);
            }
        } catch (error) {
            status.textContent = error.message || labels.failed;
        } finally {
            setActive(false);
            token = '';
        }
    }
    root.querySelector('#tcs-coherence-suggestions').textContent = (cfg.suggestions || []).join('\n');
    const initialProfiles = Array.isArray(cfg.profiles) && cfg.profiles.length ? cfg.profiles : [{pages: (cfg.suggestions || [])[0] || '/'}];
    initialProfiles.forEach(addProfile);
    showReport();
    add.addEventListener('click', () => addProfile({}));
    pause.addEventListener('click', () => { paused = !paused; });
    stop.addEventListener('click', () => { stopping = true; paused = false; stop.disabled = true; });
    if (automatic) automatic.addEventListener('click', () => { if (!active) run(true); });
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!active && form.reportValidity()) run(false);
    });
}());
