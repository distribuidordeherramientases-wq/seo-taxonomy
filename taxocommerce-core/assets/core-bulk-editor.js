/* global tcCoreBulk */
(function () {
    'use strict';
    if (typeof tcCoreBulk === 'undefined') return;
    document.querySelectorAll('form[data-tc-bulk]').forEach(function (form) {
        const field = form.querySelector('[data-tc-bulk-field]');
        const all = form.querySelector('[data-tc-bulk-all]');
        const items = Array.from(form.querySelectorAll('[data-tc-bulk-item]')).filter(function (item) { return !item.disabled; });
        const values = Array.from(form.querySelectorAll('[data-tc-bulk-value]'));
        const apply = form.querySelector('[data-tc-bulk-apply]');
        const stop = form.querySelector('[data-tc-bulk-stop]');
        const reload = form.querySelector('[data-tc-bulk-reload]');
        const count = form.querySelector('[data-tc-bulk-count]');
        const progress = form.querySelector('[data-tc-bulk-progress]');
        const errors = form.querySelector('[data-tc-bulk-errors]');
        let running = false, started = false, stopped = false;

        function selected() {
            return items.filter(function (item) { return item.checked; });
        }
        function refresh() {
            const n = selected().length;
            count.textContent = String(n);
            apply.disabled = started || !n;
            if (all) {
                all.checked = n > 0 && n === items.length;
                all.indeterminate = n > 0 && n < items.length;
                all.disabled = started || !items.length;
            }
        }
        function showField() {
            values.forEach(function (panel) {
                panel.hidden = !panel.dataset.tcBulkValue.split(' ').includes(field.value);
            });
        }
        function currentValue() {
            const panel = values.find(function (p) { return !p.hidden; });
            if (!panel) return null;
            const root = panel.querySelector('[data-tc-bulk-root]');
            if (root && root.checked) return { value: '0', label: root.parentElement.textContent.trim() };
            const global = panel.querySelector('[data-tc-bulk-global]');
            if (global && global.checked) return { value: '', label: global.parentElement.textContent.trim(), allowEmpty: true };
            const input = panel.querySelector('[data-tc-value]');
            if (!input) return null;
            let label = input.value;
            if (input.tagName === 'SELECT') label = input.options[input.selectedIndex].textContent;
            if (input.type === 'hidden') {
                const chip = input.closest('[data-tc-term-id]');
                if (chip) label = chip.textContent.trim().replace(/×$/, '');
            }
            return { value: input.value, label: label };
        }
        function report(id, message) {
            const entry = document.createElement('li');
            entry.textContent = '#' + id + ' — ' + message;
            errors.appendChild(entry);
        }
        function summary(done, saved, failed, total) {
            progress.textContent = done + '/' + total + ' · ' + tcCoreBulk.saved + ': ' + saved + ' · ' + tcCoreBulk.error + ': ' + failed;
        }
        function freeze() {
            form.querySelectorAll('[data-tc-bulk-controls] input, [data-tc-bulk-controls] select, [data-tc-bulk-controls] textarea, [data-tc-bulk-controls] button').forEach(function (control) {
                if (control !== stop && control !== reload) control.disabled = true;
            });
            items.forEach(function (item) { item.disabled = true; });
            if (all) all.disabled = true;
        }

        field.addEventListener('change', showField);
        items.forEach(function (item) { item.addEventListener('change', refresh); });
        if (all) all.addEventListener('change', function () {
            items.forEach(function (item) { item.checked = all.checked; });
            refresh();
        });
        stop.addEventListener('click', function () {
            stopped = true;
            stop.disabled = true;
        });
        reload.addEventListener('click', function () { window.location.reload(); });
        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (running || started) return;
            const rows = selected();
            const choice = currentValue();
            if (!rows.length || !choice || (!choice.value && !choice.allowEmpty)) {
                progress.textContent = tcCoreBulk.invalid;
                return;
            }
            const operation = field.value;
            const description = field.options[field.selectedIndex].textContent;
            if (!window.confirm(tcCoreBulk.confirm + ' (' + rows.length + ')\n' + description + ': ' + (choice.label || '—').slice(0, 180))) return;

            running = true;
            started = true;
            stopped = false;
            freeze();
            stop.hidden = false;
            errors.replaceChildren();
            let done = 0, saved = 0, failed = 0;
            summary(done, saved, failed, rows.length);
            for (const row of rows) {
                if (stopped) break;
                const id = row.value;
                const result = row.parentElement.querySelector('[data-tc-bulk-result]');
                const data = new FormData();
                data.append('action', tcCoreBulk.action);
                data.append('nonce', tcCoreBulk.nonce);
                data.append('type', form.dataset.tcBulk);
                data.append('id', id);
                data.append('field', operation);
                data.append('value', choice.value);
                try {
                    const response = await fetch(tcCoreBulk.url, { method: 'POST', credentials: 'same-origin', body: data });
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    const json = await response.json();
                    if (!json || typeof json.success !== 'boolean') throw new Error(tcCoreBulk.invalid);
                    if (json.success) {
                        if (!json.data || String(json.data.id) !== id) throw new Error(tcCoreBulk.invalid);
                        saved++;
                        row.checked = false;
                        result.textContent = ' ✓';
                        result.title = tcCoreBulk.success;
                    } else {
                        failed++;
                        result.textContent = ' !';
                        report(id, json.data && json.data.message || tcCoreBulk.invalid);
                    }
                    done++;
                    summary(done, saved, failed, rows.length);
                } catch (error) {
                    // A lost response can mean a write already committed. Never replay it.
                    failed++;
                    result.textContent = ' ?';
                    report(id, error.message || tcCoreBulk.invalid);
                    summary(done, saved, failed, rows.length);
                    stopped = true;
                    break;
                }
                if (!stopped) await new Promise(function (resolve) { window.setTimeout(resolve, 300); });
            }
            running = false;
            stop.hidden = true;
            reload.hidden = false;
            reload.disabled = false;
            if (done !== rows.length) progress.textContent += ' · ' + tcCoreBulk.pending + ' ' + tcCoreBulk.reload;
        });
        showField();
        refresh();
    });
}());
