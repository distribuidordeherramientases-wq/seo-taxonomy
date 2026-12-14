/* Portable catalog export: bounded read-only requests, no partial download. */
(function () {
    'use strict';
    const form = document.getElementById('tcv-portable-export');
    if (!form) return;
    const submit = form.querySelector('button[type="submit"],button:not([type])');
    const cancel = form.querySelector('[data-export-cancel]');
    const progress = form.querySelector('progress');
    const status = form.querySelector('[role="status"]');
    let controller = null;

    function fail(code) { throw new Error(code); }
    function validNumber(value) { return Number.isSafeInteger(value) && value >= 0; }

    async function request(original, phase, fields, signal) {
        const data = new FormData();
        for (const [key, value] of original.entries()) data.append(key, value);
        data.set('action', 'tcv_portable_export_batch');
        data.set('phase', phase);
        Object.keys(fields).forEach(key => data.set(key, String(fields[key])));
        // Only retry transport failures; the request is read-only and the cursor is unchanged.
        for (let attempt = 0; attempt < 3; attempt++) {
            let response;
            try {
                response = await fetch(form.dataset.endpoint, {method: 'POST', credentials: 'same-origin', body: data, signal});
            } catch (error) {
                if (signal.aborted || attempt === 2) throw error;
                continue;
            }
            if ([502, 503, 504].includes(response.status) && attempt < 2) continue;
            let result;
            try { result = await response.json(); } catch (_) { fail('HTTP ' + response.status); }
            if (!response.ok || !result || result.success !== true || !result.data) {
                fail(result && result.data && result.data.code || 'HTTP ' + response.status);
            }
            return result.data;
        }
        fail('network');
    }

    async function download(original, signal) {
        if (!window.crypto || !window.crypto.subtle) fail('HTTPS / SHA-256');
        const start = await request(original, 'start', {}, signal);
        if (!validNumber(start.total) || !validNumber(start.ceiling) || !validNumber(start.batch_size) || start.batch_size < 1 || start.batch_size > 100 || !start.document || !start.document.manifest || !start.sections) fail('manifest');
        const chunks = [];
        let cursor = 0, count = 0;
        progress.max = Math.max(start.total, 1);
        progress.value = 0;
        status.textContent = form.dataset.exportLabel + ': 0 / ' + start.total;
        if (start.products) {
            let done = false;
            while (!done) {
                const page = await request(original, 'page', {ceiling:start.ceiling, after:cursor}, signal);
                if (!validNumber(page.count) || page.count > start.batch_size || !validNumber(page.cursor) || page.cursor > start.ceiling || typeof page.rows !== 'string' || typeof page.done !== 'boolean') fail('page');
                const rows = JSON.parse(page.rows);
                if (!Array.isArray(rows) || rows.length !== page.count || (page.count === 0 && !page.done)) fail('count');
                let last = cursor;
                for (const row of rows) {
                    const id = row && row.identity && row.identity.source_id;
                    if (!validNumber(id) || id <= last || id > start.ceiling) fail('identity');
                    last = id;
                }
                if (last !== page.cursor) fail('cursor');
                if (page.count) chunks.push(page.rows.slice(1, -1));
                cursor = page.cursor;
                count += page.count;
                if (count > start.total) fail('catalog_changed');
                progress.value = count;
                status.textContent = form.dataset.exportLabel + ': ' + count + ' / ' + start.total;
                done = page.done;
            }
        }
        const end = await request(original, 'finish', {}, signal);
        if (end.total !== start.total || end.ceiling !== start.ceiling || count !== start.total) fail('catalog_changed');
        const parts = ['{'];
        let separator = '';
        // Keep v1 section order and PHP-encoded bytes for the original fingerprint.
        for (const name of ['masters', 'products', 'categories', 'content']) {
            if (name === 'products' && start.products) {
                parts.push(separator, '"products":[', chunks.join(','), ']');
            } else if (Object.prototype.hasOwnProperty.call(start.sections, name)) {
                if (typeof start.sections[name] !== 'string') fail('section');
                JSON.parse(start.sections[name]);
                parts.push(separator, JSON.stringify(name), ':', start.sections[name]);
            } else {
                continue;
            }
            separator = ',';
        }
        parts.push('}');
        if (!separator) fail('scope');
        const sections = new Blob(parts, {type:'application/json'});
        const hash = await window.crypto.subtle.digest('SHA-256', await sections.arrayBuffer());
        if (signal.aborted) fail('cancelled');
        start.document.manifest.fingerprint = Array.from(new Uint8Array(hash), byte => byte.toString(16).padStart(2, '0')).join('');
        const prefix = JSON.stringify(start.document);
        const blob = new Blob([prefix.slice(0, -1), ',"sections":', sections, '}'], {type:'application/json;charset=utf-8'});
        const href = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = href;
        a.download = 'taxocommerce-vocabulary-' + new Date().toISOString().replace(/[^0-9]/g, '').slice(0,14) + '.json';
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.setTimeout(() => URL.revokeObjectURL(href), 60000);
        progress.value = progress.max;
        status.textContent = form.dataset.exportLabel + ': ' + count + ' / ' + start.total + ' ✓';
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (controller) return;
        const original = new FormData(form);
        if (!original.getAll('scope[]').length) {
            status.textContent = form.dataset.errorLabel + ': 0';
            return;
        }
        controller = new AbortController();
        submit.disabled = true;
        cancel.hidden = false;
        progress.hidden = false;
        progress.removeAttribute('value');
        status.textContent = form.dataset.exportLabel + '…';
        try {
            await download(original, controller.signal);
        } catch (error) {
            status.textContent = controller.signal.aborted ? cancel.textContent : form.dataset.errorLabel + ': ' + error.message;
        } finally {
            controller = null;
            cancel.hidden = true;
            submit.disabled = false;
        }
    });
    cancel.addEventListener('click', () => { if (controller) controller.abort(); });
}());
