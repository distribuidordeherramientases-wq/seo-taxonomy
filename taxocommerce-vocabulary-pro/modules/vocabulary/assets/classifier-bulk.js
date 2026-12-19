/* global window, document, fetch, URLSearchParams, AbortController */
(function () {
    'use strict';
    function init() {
        const wait = function (ms) {
            return new Promise(function (resolve) { window.setTimeout(resolve, ms); });
        };
        async function request(panel, fields, timeout) {
            const controller = timeout && typeof AbortController !== 'undefined' ? new AbortController() : null;
            const timer = controller ? window.setTimeout(function () { controller.abort(); }, timeout) : null;
            try {
                const response = await fetch(panel.dataset.url, {
                    method: 'POST', credentials: 'same-origin',
                    body: new URLSearchParams(Object.assign({nonce: panel.dataset.nonce, run: panel.dataset.run}, fields)),
                    ...(controller ? {signal: controller.signal} : {})
                });
                let result;
                try {
                    result = await response.json();
                } catch (error) {
                    const failure = new Error('HTTP ' + response.status);
                    failure.retryable = response.ok || response.status === 429 || response.status >= 500;
                    throw failure;
                }
                if (!response.ok || !result.success) {
                    const error = new Error(result.data && result.data.message || panel.dataset.error || 'HTTP ' + response.status);
                    error.retryable = response.status === 429 || response.status >= 500 || !!(result.data && result.data.retryable);
                    throw error;
                }
                return result.data;
            } finally {
                if (controller) window.clearTimeout(timer);
            }
        }

        // The open screen can advance a due scan even if WP-Cron is late.
        // The server's existing lock, memory budget and cooldown are authoritative.
        const live = document.getElementById('tcv-classifier-live');
        if (live && live.dataset.status === 'running') {
            let failures = 0;
            async function tick() {
                try {
                    const data = await request(live, {action: 'tcv_classifier_run_tick'}, 90000);
                    failures = 0;
                    live.querySelector('[data-scan-status]').textContent = data.status + ' · ' + data.processed + ' / ' + data.total;
                    live.querySelector('[data-scan-progress]').value = data.processed;
                    ['classified', 'labels', 'attributes', 'excluded', 'failed', 'message'].forEach(function (key) {
                        live.querySelector('[data-scan-' + key + ']').textContent = String(data[key]);
                    });
                    live.querySelector('[data-scan-block-errors]').textContent = String(data.block_errors || 0);
                    live.querySelector('[data-scan-next]').textContent = data.next;
                    live.querySelector('[data-scan-last]').textContent = data.last;
                    if (data.status !== 'running') {
                        window.location.reload();
                        return;
                    }
                    window.setTimeout(tick, 1000 * Math.max(5, Math.min(30, Number(data.delay) || 5)));
                } catch (error) {
                    live.querySelector('[data-scan-message]').textContent = error.message;
                    // Keep a due scan recoverable after prolonged transport failures.
                    // A terminal server state or non-transient error still stops polling.
                    if (error instanceof TypeError || error.retryable || error.name === 'AbortError') {
                        ++failures;
                        window.setTimeout(tick, failures <= 5 ? 30000 : 120000);
                    }
                }
            }
            window.setTimeout(tick, 5000);
        }

        // One authorization starts a durable server job. The browser only monitors and assists due blocks.
        let approving = false;
        document.querySelectorAll('[data-tcv-run-approval]').forEach(function (panel) {
            const button = panel.querySelector('[data-approve-start]');
            const level = panel.querySelector('[data-approve-level]');
            const status = panel.querySelector('[data-approve-status]');
            async function approve(start) {
                if (approving || (start && !window.confirm(panel.dataset.confirm))) return;
                approving = true;
                button.disabled = true;
                level.disabled = true;
                let attempts = 0;
                let authorize = start;
                const token = String(Date.now()) + '-' + Math.random().toString(36).slice(2);
                try {
                    for (;;) {
                        let data;
                        try {
                            data = await request(panel, {action: 'tcv_classifier_run_approve', total: panel.dataset.total, start: authorize ? '1' : '0', level: level.value, token: token}, 90000);
                            attempts = 0;
                            authorize = false;
                        } catch (error) {
                            if (error instanceof TypeError || error.retryable || error.name === 'AbortError') {
                                status.textContent = error.message;
                                await wait(++attempts <= 5 ? 30000 : 120000);
                                continue;
                            }
                            throw error;
                        }
                        if (!Number.isInteger(data.processed) || data.total !== Number(panel.dataset.total) || data.processed > data.total) throw new Error(panel.dataset.error);
                        panel.dataset.cursor = String(data.processed);
                        panel.querySelector('[data-approve-progress]').value = data.processed;
                        status.textContent = data.processed + ' / ' + data.total + (data.message ? ' · ' + data.message : '');
                        panel.querySelector('[data-approve-last]').textContent = data.last;
                        ['applied', 'skipped', 'failed', 'excluded'].forEach(function (key) {
                            panel.querySelector('[data-approve-' + key + ']').textContent = String(data[key] || 0);
                        });
                        const remainder = panel.querySelector('[data-approve-unreconciled]');
                        remainder.textContent = String(Math.max(0, Number(remainder.dataset.generated) - Number(data.applied || 0) - Number(data.skipped || 0) - Number(data.failed || 0) - Number(data.excluded || 0)));
                        if (data.status !== 'running') {
                            if (data.status === 'completed') status.textContent = panel.dataset.done;
                            // The server owns the terminal outcome; reload to offer a retry if needed.
                            window.location.reload();
                            return;
                        }
                        await wait(1000 * Math.max(5, Math.min(30, Number(data.delay) || 5)));
                    }
                } catch (error) {
                    status.textContent = error.message + ' ' + panel.dataset.error;
                    // Do not reauthorize from a stale or unauthorized response; reload to continue.
                } finally {
                    approving = false;
                }
            }
            button.addEventListener('click', function () { approve(true); });
            if (panel.dataset.active === '1') approve(false);
        });

        const panel = document.getElementById('tcv-bulk-approval');
        if (!panel) return;
        const button = document.getElementById('tcv-bulk-start');
        const progress = document.getElementById('tcv-bulk-progress');
        const status = document.getElementById('tcv-bulk-status');
        button.addEventListener('click', async function () {
            if (approving || !window.confirm(panel.dataset.confirm)) return;
            approving = true;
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
            } finally {
                approving = false;
            }
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, {once: true});
    } else {
        init();
    }
}());
