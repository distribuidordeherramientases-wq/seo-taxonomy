/* Resolve the same filters locally, then perform explicitly chosen, bounded paid searches. */
(() => {
    'use strict';
    const actions = document.getElementById('tcsup-indexed-actions');
    const control = document.getElementById('tcsup-sync-form');
    if (!actions || !control) return;
    const submitButtons = Array.from(control.querySelectorAll('button[data-sync-start]'));
    const stop = document.getElementById('tcsup-sync-stop');
    const market = document.getElementById('tcsup-indexed-market');
    const result = document.getElementById('tcsup-indexed-result');
    const enabled = Array.from(actions.querySelectorAll('button[data-engine]')).filter(button => !button.disabled);
    const lastSource = new Map();
    const value = id => document.getElementById('tcsup-sync-' + id)?.value || '';
    let busy = false;
    let stopped = false;
    stop.addEventListener('click', () => { stopped = true; });
    async function resolve(filters, region) {
        const rows = [];
        let cursor = 0;
        while (!stopped && rows.length <= 5) {
            const response = await fetch(window.ajaxurl, {
                method: 'POST', credentials: 'same-origin',
                body: new URLSearchParams({action:'tcsup_url_check', _ajax_nonce:control.dataset.nonce, mode:'resolve', market:region, cursor:String(cursor), ...filters})
            });
            const payload = await response.json();
            if (!response.ok || !payload.success) throw new Error(payload.data?.message || actions.dataset.error);
            const row = payload.data;
            if (row.done) break;
            if (!row.id || Number(row.id) <= cursor) throw new Error(actions.dataset.error);
            rows.push(row);
            cursor = Number(row.id);
            if (filters.row_id) break;
        }
        if (rows.length > 5) throw new Error(actions.dataset.limit);
        return rows;
    }
    async function check(button, reference, region) {
        try {
            // Preserve the server's 10-second per-user, per-source throttle across references.
            const wait = Math.max(0, (lastSource.get(button.dataset.engine) || 0) + 10100 - Date.now());
            if (wait) await new Promise(resolve => setTimeout(resolve, wait));
            if (stopped) return {status:'stopped', text:''};
            lastSource.set(button.dataset.engine, Date.now());
            const response = await fetch(window.ajaxurl, {
                method: 'POST', credentials: 'same-origin',
                body: new URLSearchParams({action:'tcsup_indexed_stock', _ajax_nonce:actions.dataset.nonce, inventory_id:reference, engine:button.dataset.engine, market:region})
            });
            const payload = await response.json();
            const data = payload.data || {};
            if (!payload.success) return {status:'error', text:button.textContent + ': ' + (data.message || actions.dataset.error)};
            const attempts = (data.attempts || []).map(attempt => attempt.source + ' | HTTP ' + attempt.http + ' | ' + actions.dataset.results + ': ' + (attempt.results ?? '—') + ' | ' + actions.dataset.matches + ': ' + (attempt.matches ?? '—') + ' | ' + (attempt.search_date || '—'));
            return {status:data.status, message:data.message, text:[button.textContent + ' | #' + reference + ' | ' + region, data.message, 'HTTP ' + data.http, actions.dataset.results + ': ' + data.results + ' | ' + actions.dataset.matches + ': ' + data.matches, ...attempts, ...(data.evidence || []), data.checked].filter(Boolean).join('\n')};
        } catch (error) {
            return {status:'error', text:button.textContent + ': ' + actions.dataset.error};
        }
    }
    enabled.forEach(button => button.addEventListener('click', async () => {
        if (busy) return;
        if (!market.checkValidity()) {
            result.textContent = actions.dataset.invalid;
            return;
        }
        const filters = {provider:value('provider'), country:value('country'), row_id:value('id'), object_id:value('object'), sku:value('sku'), cluster:value('cluster'), primary:value('primary'), secondary:value('secondary'), category:value('category')};
        const region = market.value;
        const selected = button.dataset.engine === 'all' ? enabled.filter(item => item.dataset.engine !== 'all') : [button];
        busy = true;
        stopped = false;
        actions.dataset.running = '1';
        submitButtons.forEach(item => { item.disabled = true; });
        enabled.forEach(item => { item.disabled = true; });
        const completed = [];
        result.textContent = actions.dataset.busy;
        try {
            const rows = await resolve(filters, region);
            if (stopped) return;
            if (!rows.length) {
                result.textContent = actions.dataset.empty;
                return;
            }
            for (const row of rows) {
                if (stopped) break;
                const heading = '#' + row.id + ' | ' + row.provider + ' | ' + row.name + ' | ' + (row.market || '—');
                if (!row.market) {
                    completed.push(heading + '\n' + actions.dataset.invalid);
                    continue;
                }
                const observations = [];
                for (const source of selected) {
                    if (stopped) break;
                    result.textContent = [...completed, heading, ...observations.map(item => item.text), source.textContent + ': ' + actions.dataset.busy].join('\n\n');
                    observations.push(await check(source, row.id, row.market));
                }
                const available = observations.find(item => item.status === 'available');
                const unavailable = observations.find(item => item.status === 'unavailable');
                const conflict = observations.some(item => item.status === 'ambiguous') || (available && unavailable);
                const summary = conflict ? actions.dataset.conflict : (available?.message || unavailable?.message || actions.dataset.unknown);
                completed.push([heading, summary, ...observations.map(item => item.text)].filter(Boolean).join('\n\n'));
                result.textContent = completed.join('\n\n');
            }
        } catch (error) {
            result.textContent = [...completed, error.message || actions.dataset.error].join('\n\n');
        } finally {
            if (stopped) result.textContent += '\n' + (window.tcsupSyncStrings?.stopped || '—');
            busy = false;
            delete actions.dataset.running;
            submitButtons.forEach(item => { item.disabled = false; });
            enabled.forEach(item => { item.disabled = false; });
        }
    }));
})();
