/* global taxocommerceImagesBackground */
/**
 * Polls persisted server jobs and recovers read-only cleanup batches when
 * hosting blocks signed internal requests. Other modes remain status-only.
 */
(function () {
    'use strict';
    var cfg = window.taxocommerceImagesBackground || {};
    if (!cfg.ajax || !cfg.nonce || !window.fetch) { return; }
    var panels = document.querySelectorAll('[data-tci-bg-mode]');
    var names = {
        running: 'En ejecución en el servidor',
        paused: 'Pausado',
        complete: 'Completado',
        error: 'Error',
        stopped: 'Detenido',
        'not-started': 'Sin iniciar'
    };

    function request(mode, operation, run) {
        var body = new URLSearchParams();
        body.set('action', 'taxocommerce_images_background_control');
        body.set('nonce', cfg.nonce);
        body.set('mode', mode);
        body.set('operation', operation);
        if (run) { body.set('run', run); }
        return window.fetch(cfg.ajax, {
            method: 'POST',
            credentials: 'same-origin',
            body: body
        }).then(function (response) {
            return response.json().then(function (result) {
                if (!response.ok || !result || !result.success) {
                    throw new Error(result && result.data && result.data.message
                        ? result.data.message : 'No se pudo consultar el proceso.');
                }
                return result.data.job || {};
            });
        });
    }

    function internalMode(mode) { return mode === 'cleanup' || mode.indexOf('assignment_') === 0; }
    function modeMessage(mode) { return internalMode(mode) ? ' · sin actividad reciente: reintentando lote' : ' · sin actividad reciente: revisar WP-Cron'; }

    function render(panel, job) {
        var status = job.status || 'not-started';
        panel.setAttribute('data-tci-bg-run', job.run || '');
        var label = panel.querySelector('[data-tci-bg-status]');
        var progress = panel.querySelector('[data-tci-bg-progress]');
        if (label) { label.textContent = names[status] || status; }
        var processed = Number(job.processed || 0);
        var total = Number(job.total || 0);
        var percent = total > 0 ? (100 * processed / total).toFixed(1) + '%' : '—';
        var text = total > 0
            ? processed + ' / ' + total + ' (' + percent + ')'
            : 'Sin recuento disponible todavía';
        if (job.changed) { text += ' · modificadas/asignadas ' + job.changed; }
        if (typeof job.remaining !== 'undefined') { text += ' · pendientes ' + job.remaining; }
        if (panel.getAttribute('data-tci-bg-mode') === 'assignment_product' && typeof job.assigned_media !== 'undefined' && typeof job.assigned_supplier !== 'undefined') {
            text += ' · ' + (cfg.sourceMedia || 'Media') + ' ' + job.assigned_media + ' · ' + (cfg.sourceSupplier || 'Proveedor') + ' ' + job.assigned_supplier;
        }
        if (job.last_batch) { text += ' · lote ' + (job.last_batch.items || 0) + ' · ' + (job.last_batch.elapsed || 0) + ' s · siguiente ' + (job.last_batch.next_batch || 0); }
        if (job.dispatch_error) { text += ' · ' + job.dispatch_error; }
        if (panel.getAttribute('data-tci-bg-mode').indexOf('assignment_') === 0 && panel.parentElement) {
            var detail = panel.parentElement.querySelector('[data-tci-assignment-progress]');
            if (detail && job.status !== 'not-started') { detail.textContent = text; }
        }
        if (job.last_tick) {
            text += ' · última actividad ' + new Date(1000 * job.last_tick).toLocaleString('es-ES');
        }
        if (job.stalled && !job.orphaned) { text += modeMessage(panel.getAttribute('data-tci-bg-mode')); }
        if (job.cron_disabled) { text += ' · WP-Cron interno desactivado: necesita cron del hosting'; }
        if (job.message) { text += ' · ' + job.message; }
        if (progress) { progress.textContent = text; }

        panel.querySelectorAll('[data-tci-bg-control]').forEach(function (button) {
            var op = button.getAttribute('data-tci-bg-control');
            button.disabled = op === 'pause' ? status !== 'running' || !!job.orphaned
                : op === 'resume' ? !job.orphaned && status !== 'paused' && status !== 'error' && !(status === 'not-started' && !['optimize', 'webp'].includes(panel.getAttribute('data-tci-bg-mode')))
                : !['running', 'paused', 'error'].includes(status);
        });
        if (panel.getAttribute('data-tci-bg-mode').indexOf('assignment_') === 0 && panel.parentElement) {
            var assignment = panel.parentElement.querySelector('[data-tci-assignment]');
            var startButton = assignment && assignment.querySelector('[data-tci-assignment-operation="start"]');
            if (startButton) { startButton.disabled = assignment.dataset.tciStarting === '1' || ['running', 'paused', 'error'].includes(status); }
        }
        if (panel.getAttribute('data-tci-bg-mode') === 'cleanup' && panel.parentElement) {
            var section = panel.parentElement;
            var count = job.counts || {};
            var values = { total: total, scanned: processed, used: count.used, unused: count.unused, duplicate: count.duplicate, review: count.review };
            var fmt = function (n) { return Number(n || 0).toLocaleString(); };
            if (job.counts) {
                section.querySelectorAll('[data-tci-count]').forEach(function (item) {
                    item.textContent = fmt(values[item.getAttribute('data-tci-count')]);
                });
                var summary = section.querySelector('[data-tci-cleanup-summary]');
                if (summary) { summary.textContent = fmt(count.unused) + ' imágenes sin uso conocido · ' + fmt(count.duplicate) + ' copias duplicadas exactas · ' + fmt(count.keeper) + ' originales conservados de grupos duplicados · ' + fmt(count.review) + ' casos para revisar.'; }
                var scanned = section.querySelector('[data-tci-scan-summary]');
                if (scanned) { scanned.textContent = 'Analizadas: ' + fmt(processed) + ' / ' + fmt(total) + '. El tamaño del lote regula el trabajo, no limita el informe.'; }
            }
            var sample = job.last_batch;
            var sampleText = section.querySelector('[data-tci-load-sample]');
            if (sampleText && sample && typeof sample.items !== 'undefined') {
                var cpu = sample.cpu_percent == null ? 'CPU no disponible' : Number(sample.cpu_percent).toLocaleString() + ' % CPU petición';
                sampleText.textContent = 'Último lote: ' + fmt(sample.items) + ' elementos · ' + cpu + ' · ' + Number(sample.elapsed || 0).toLocaleString() + ' s · pico ' + (Number(sample.memory_peak || 0) / 1048576).toFixed(1) + ' MiB · siguiente lote ' + fmt(sample.next_batch) + '.';
            }
            var detail = section.querySelector('[data-tci-progress]');
            if (detail && job.counts && status !== 'complete') { detail.textContent = 'Escaneo completo: ' + text; }
            var start = section.querySelector('[data-tci-operation="start"]');
            if (start) { start.disabled = ['running', 'paused', 'error'].includes(status); }
            if (status === 'complete' && section.getAttribute('data-tci-report-status') === 'running') {
                section.setAttribute('data-tci-report-status', 'complete');
                window.location.reload();
            }
        }
        if (panel.getAttribute('data-tci-bg-mode') === 'audit') {
            var bar = document.getElementById('tci-audit-progress-bar');
            var message = document.getElementById('tc-images-audit-progress');
            if (bar && total > 0) { bar.max = total; bar.value = Math.min(processed, total); }
            if (message) { message.textContent = text; }
        }
    }

    panels.forEach(function (panel) {
        var mode = panel.getAttribute('data-tci-bg-mode');
        var polling = false;
        var controlling = false;
        var revision = 0;
        function refresh() {
            if (polling || controlling) { return; }
            polling = true;
            var observed = revision;
            request(mode, 'status').then(function (job) {
                if (observed !== revision) { return; }
                render(panel, job);
                // Only recover registered runs, never start an orphan implicitly.
                if (internalMode(mode) && job.status === 'running' && !job.orphaned
                    && (!job.last_tick || Date.now() / 1000 - Number(job.last_tick) > 25)) {
                    return request(mode, 'drive').then(function (updated) {
                        if (observed === revision) { render(panel, updated); }
                    });
                }
            }).catch(function (error) {
                if (observed !== revision) { return; }
                var text = panel.querySelector('[data-tci-bg-progress]');
                if (text) { text.textContent = error.message; }
            }).then(function () { if (observed === revision) { polling = false; } });
        }
        panel.querySelectorAll('[data-tci-bg-control]').forEach(function (button) {
            button.addEventListener('click', function () {
                // In-flight status/drive requests must never block a Stop command.
                if (controlling) { return; }
                controlling = true;
                ++revision;
                polling = false;
                var operation = button.getAttribute('data-tci-bg-control');
                var run = panel.getAttribute('data-tci-bg-run');
                panel.querySelectorAll('[data-tci-bg-control]').forEach(function (item) { item.disabled = true; });
                request(mode, operation, run).then(function (job) {
                    render(panel, job);
                }).catch(function (error) {
                    var text = panel.querySelector('[data-tci-bg-progress]');
                    if (text) { text.textContent = error.message; }
                }).then(function () { controlling = false; refresh(); });
            });
        });
        panel.addEventListener('tci-assignment-started', function () {
            ++revision;
            polling = false;
            refresh();
        });
        refresh();
        window.setInterval(refresh, 6000);
    });

    window.taxocommerceImagesBackgroundRequest = request;
}());
