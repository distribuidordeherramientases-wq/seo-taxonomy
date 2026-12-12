/* global window, document, fetch, URLSearchParams */
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        const panel = document.getElementById('tcv-bulk-approval');
        if (!panel) return;
        const button = document.getElementById('tcv-bulk-start');
        const progress = document.getElementById('tcv-bulk-progress');
        const status = document.getElementById('tcv-bulk-status');
        button.addEventListener('click', async function () {
            if (!window.confirm(panel.dataset.confirm)) return;
            button.disabled = true;
            status.textContent = '';
            const counts = {applied: 0, skipped: 0, failed: 0};
            let cursor = 0;
            try {
                for (;;) {
                    const response = await fetch(panel.dataset.url, {
                        method: 'POST', credentials: 'same-origin',
                        body: new URLSearchParams({action: 'tcv_classifier_bulk_approve', nonce: panel.dataset.nonce, cursor: String(cursor)})
                    });
                    const result = await response.json();
                    if (!response.ok || !result.success) throw new Error(result.data && result.data.message || panel.dataset.error);
                    const data = result.data;
                    if (!Number.isInteger(data.cursor) || !Number.isInteger(data.total) || data.cursor <= cursor || data.cursor > data.total) throw new Error(panel.dataset.error);
                    cursor = data.cursor;
                    progress.value = cursor;
                    Object.keys(counts).forEach(function (name) {
                        counts[name] += Number(data[name]) || 0;
                        document.getElementById('tcv-bulk-' + name).textContent = String(counts[name]);
                    });
                    if (cursor >= data.total) break;
                    await new Promise(function (resolve) { window.setTimeout(resolve, 600); });
                }
                status.textContent = panel.dataset.done;
            } catch (error) {
                status.textContent = error.message + ' ' + panel.dataset.error;
            }
        });
    });
}());
