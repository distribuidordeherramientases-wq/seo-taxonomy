/* Supplier observations: sequential, bounded requests, no background work. */
(() => {
    'use strict';
    const start = document.getElementById('tcsup-sync-start');
    if (!start) return;
    const stop = document.getElementById('tcsup-sync-stop');
    const progress = document.getElementById('tcsup-sync-progress');
    const results = document.getElementById('tcsup-sync-results');
    const strings = window.tcsupSyncStrings || {};
    let running = false;
    let stopped = false;
    stop.addEventListener('click', () => { stopped = true; });
    start.addEventListener('click', async () => {
        if (running) return;
        running = true;
        stopped = false;
        start.disabled = true;
        let cursor = 0;
        let count = 0;
        const provider = document.getElementById('tcsup-sync-provider').value;
        const row = document.getElementById('tcsup-sync-id').value;
        const value = id => document.getElementById('tcsup-sync-' + id)?.value || '';
        const filters = {object_id:value('object'),sku:value('sku'),cluster:value('cluster'),primary:value('primary'),secondary:value('secondary'),category:value('category')};
        try {
            while (!stopped) {
                const data = new URLSearchParams({action:'tcsup_url_check', _ajax_nonce:start.dataset.nonce, provider, row_id:row, cursor:String(cursor), ...filters});
                const response = await fetch(window.ajaxurl, {method:'POST', credentials:'same-origin', body:data});
                if (!response.ok) throw new Error('HTTP');
                const payload = await response.json();
                if (!payload.success) throw new Error('Request');
                const entry = payload.data;
                if (entry.done) break;
                if (!entry.id || entry.id <= cursor) throw new Error('Cursor');
                cursor = entry.id;
                const tr = document.createElement('tr');
                [entry.id,entry.provider,entry.name,entry.http,entry.status+' / '+entry.identity,entry.price+' '+entry.currency,entry.stock,entry.checked].forEach(value => {
                    const td = document.createElement('td');
                    td.textContent = String(value ?? '');
                    tr.appendChild(td);
                });
                results.prepend(tr);
                while (results.rows.length > 100) results.deleteRow(-1);
                count++;
                progress.textContent = String(count);
                if (row) break;
                await new Promise(resolve => setTimeout(resolve, 1500));
            }
            progress.textContent = count + ' — ' + (stopped ? strings.stopped : strings.done);
        } catch (error) {
            progress.textContent = count + ' — ' + strings.error;
        } finally {
            running = false;
            start.disabled = false;
        }
    });
})();

/* Explicit, bounded multi-source checks. No inventory writes. */
(() => {
    'use strict';
    const actions = document.getElementById('tcsup-indexed-actions');
    if (!actions) return;
    const id = document.getElementById('tcsup-indexed-id');
    const market = document.getElementById('tcsup-indexed-market');
    const result = document.getElementById('tcsup-indexed-result');
    const enabled = Array.from(actions.querySelectorAll('button[data-engine]')).filter(button => !button.disabled);
    let busy = false;
    async function check(button, reference, region) {
        try {
            const response = await fetch(window.ajaxurl, {
                method: 'POST', credentials: 'same-origin',
                body: new URLSearchParams({action: 'tcsup_indexed_stock', _ajax_nonce: actions.dataset.nonce, inventory_id: reference, engine: button.dataset.engine, market: region})
            });
            const payload = await response.json();
            const data = payload.data || {};
            if (!payload.success) return {status: 'error', text: button.textContent + ': ' + (data.message || actions.dataset.error)};
            const attempts = (data.attempts || []).map(attempt => attempt.source + ' | HTTP ' + attempt.http + ' | ' + actions.dataset.results + ': ' + (attempt.results ?? '—') + ' | ' + actions.dataset.matches + ': ' + (attempt.matches ?? '—') + ' | ' + (attempt.search_date || '—'));
            return {status: data.status, message: data.message, text: [button.textContent + ' | #' + reference + ' | ' + region, data.message, 'HTTP ' + data.http, actions.dataset.results + ': ' + data.results + ' | ' + actions.dataset.matches + ': ' + data.matches, ...attempts, ...(data.evidence || []), data.checked].filter(Boolean).join('\n')};
        } catch (error) {
            return {status: 'error', text: button.textContent + ': ' + actions.dataset.error};
        }
    }
    enabled.forEach(button => button.addEventListener('click', async () => {
        if (busy) return;
        const direct = document.getElementById('tcsup-sync-id');
        if (!id.value && direct?.value) id.value = direct.value;
        if (!id.checkValidity() || !market.checkValidity() || Number(id.value) < 1) {
            result.textContent = actions.dataset.invalid;
            return;
        }
        const reference = id.value;
        const region = market.value;
        const selected = button.dataset.engine === 'all' ? enabled.filter(item => item.dataset.engine !== 'all') : [button];
        busy = true;
        enabled.forEach(item => { item.disabled = true; });
        const observations = [];
        try {
            for (const source of selected) {
                result.textContent = observations.map(item => item.text).concat([source.textContent + ': ' + actions.dataset.busy]).join('\n\n');
                observations.push(await check(source, reference, region));
            }
            const available = observations.find(item => item.status === 'available');
            const unavailable = observations.find(item => item.status === 'unavailable');
            const conflict = observations.some(item => item.status === 'ambiguous') || (available && unavailable);
            const summary = conflict ? actions.dataset.conflict : (available?.message || unavailable?.message || actions.dataset.unknown);
            result.textContent = [summary, ...observations.map(item => item.text)].join('\n\n');
        } finally {
            busy = false;
            enabled.forEach(item => { item.disabled = false; });
        }
    }));
})();
