/* global taxocommerceImagesMaintenance */
(function () {
    'use strict';
    var config = window.taxocommerceImagesMaintenance;
    if (!config || !window.fetch) { return; }
    document.querySelectorAll('[data-tci-priority]').forEach(function (slider) {
        var form = slider.closest('form');
        var output = form ? form.querySelector('[data-tci-priority-output]') : null;
        var labels = { 1: 'Suave', 2: 'Baja', 3: 'Normal', 4: 'Alta', 5: 'Máxima' };
        if (!output) { return; }
        slider.addEventListener('input', function () {
            output.innerHTML = '<strong>' + slider.value + ' · ' + labels[slider.value] + '</strong>';
        });
    });

    document.querySelectorAll('[data-tci-assignment]').forEach(function (section) {
        var busy = false;
        var paused = false;
        var output = section.querySelector('[data-tci-assignment-progress]');
        var buttons = section.querySelectorAll('[data-tci-assignment-operation]');
        var pause = section.querySelector('[data-tci-assignment-pause]');
        var scope = section.dataset.tciAssignment;
        if (!scope || !output) { return; }

        if (pause) {
            pause.addEventListener('click', function () {
                paused = true;
                if (typeof window.taxocommerceImagesBackgroundRequest === 'function') {
                    window.taxocommerceImagesBackgroundRequest('assignment_' + scope, 'pause').catch(function () {});
                }
            });
        }

        buttons.forEach(function (button) {
            button.addEventListener('click', async function () {
                if (busy) { return; }
                var operation = button.dataset.tciAssignmentOperation;
                if (operation !== 'start' && operation !== 'scan') { return; }

                busy = true;
                paused = false;
                buttons.forEach(function (item) { item.disabled = true; });

                try {
                    while (!paused) {
                        var form = new URLSearchParams();
                        form.set('action', 'taxocommerce_images_assign_auto_batch');
                        form.set('nonce', config.assignmentNonce || '');
                        form.set('scope', scope);
                        form.set('operation', operation);

                        var response = await fetch(config.url, {
                            method: 'POST',
                            credentials: 'same-origin',
                            body: form
                        });
                        var result = await response.json();
                        if (!response.ok || !result.success) {
                            throw new Error(result.data && result.data.message ? result.data.message : 'No se pudo ejecutar el lote de asignación.');
                        }

                        var state = result.data.state || {};
                        var load = result.data.load || {};
                        var total = Number(state.total || 0);
                        var seen = Number(state.seen || 0);
                        var assigned = Number(state.assigned || 0);
                        var remaining = Number(state.remaining || 0);
                        var percent = total > 0 ? Math.min(100, Math.round((seen * 1000) / total) / 10) : 100;
                        var next = Number(load.next_batch || load.batch || 0);
                        var elapsed = Number(load.elapsed || 0);

                        output.textContent = 'Pasada automática: ' + seen + ' / ' + total + ' revisados (' + percent + ' %) · '
                            + assigned + ' asignados · ' + remaining + ' pendientes · último lote '
                            + Number(load.items || 0) + ' · ' + elapsed + ' s · siguiente lote ' + next + '.';

                        if (result.data.done) {
                            output.textContent += ' Proceso terminado. Puedes actualizar la pantalla cuando hayan finalizado los demás procesos.';
                            return;
                        }

                        // The server worker has taken over after this first batch.
                        // Never make the browser responsible for the next batch.
                        output.textContent += ' Continúa en segundo plano; puedes cerrar la pestaña.';
                        return;
                    }

                    output.textContent += ' Pausado al finalizar el lote. Puedes continuar sin repetir lo ya revisado.';
                } catch (error) {
                    output.textContent = 'Proceso detenido: ' + error.message + ' El último lote completado está guardado.';
                } finally {
                    busy = false;
                    buttons.forEach(function (item) { item.disabled = false; });
                }
            });
        });
    });

    document.querySelectorAll('[data-tci-maintenance]').forEach(function (section) {
        var busy = false;
        var paused = false;
        var output = section.querySelector('[data-tci-progress]');
        var buttons = section.querySelectorAll('[data-tci-operation]');
        var pause = section.querySelector('[data-tci-pause]');
        if (pause) { pause.addEventListener('click', function () {
            paused = true;
            if (typeof window.taxocommerceImagesBackgroundRequest === 'function') {
                window.taxocommerceImagesBackgroundRequest(section.dataset.tciMaintenance, 'pause').catch(function () {});
            }
        }); }
        buttons.forEach(function (button) {
            button.addEventListener('click', async function () {
                if (busy) { return; }
                var operation = button.dataset.tciOperation;
                if (operation !== 'start' && operation !== 'scan') { return; }
                busy = true;
                paused = false;
                buttons.forEach(function (item) { item.disabled = true; });
                try {
                    while (!paused) {
                        var form = new URLSearchParams();
                        form.set('action', 'taxocommerce_images_maintenance');
                        form.set('nonce', config.nonce);
                        form.set('mode', section.dataset.tciMaintenance);
                        form.set('operation', operation);
                        var response = await fetch(config.url, { method: 'POST', credentials: 'same-origin', body: form });
                        var result = await response.json();
                        if (response.status === 409) {
                            output.textContent = 'Ya hay un lote en curso. Consulta el estado del servidor; no se ha reiniciado el análisis.';
                            return;
                        }
                        if (!response.ok || !result.success) {
                            throw new Error(result.data && result.data.message ? result.data.message : 'No se pudo ejecutar el lote.');
                        }
                        var state = result.data.state || {};
                        var load = result.data.load || {};
                        var counts = state.counts || {};
                        var cpu = load.cpu_percent === null || typeof load.cpu_percent === 'undefined' ? 'CPU no disponible' : load.cpu_percent + ' % CPU petición';
                        var next = load.next_batch || load.batch || 0;
                        var total = Number(state.total || 0);
                        var scanned = Number(state.scanned || 0);
                        var percent = total > 0 ? Math.min(100, Math.round((scanned * 1000) / total) / 10) : 0;
                        var summary = '';
                        if (section.dataset.tciMaintenance === 'cleanup') {
                            summary = ' · sin uso ' + Number(counts.unused || 0) + ' · duplicadas exactas ' + Number(counts.duplicate || 0);
                        } else if (section.dataset.tciMaintenance === 'labels') {
                            summary = ' · sin ALT ' + Number(counts.missing_alt || 0)
                                + ' · títulos a revisar ' + (Number(counts.missing_title || 0) + Number(counts.review_title || 0))
                                + ' · sin dimensiones ' + Number(counts.missing_dimensions || 0)
                                + ' · archivos ausentes ' + Number(counts.missing_file || 0);
                        }
                        output.textContent = 'Escaneo completo: ' + scanned + ' / ' + total + ' (' + percent + ' %)' + summary + '. Último lote interno: ' + (load.items || 0) + ' elementos · ' + cpu + ' · ' + (load.elapsed || 0) + ' s · siguiente lote ' + next + '.';
                        if (result.data.done) { window.location.reload(); return; }
                        // Cleanup continues via signed internal requests (no WP-Cron);
                        // the open tab also recovers progress if loopback is blocked.
                        output.textContent += section.dataset.tciMaintenance === 'cleanup'
                            ? ' Continúa sin WP-Cron. Mantén la pestaña abierta si el alojamiento bloquea peticiones internas.'
                            : ' Continúa en segundo plano; puedes cerrar la pestaña.';
                        return;
                    }
                    output.textContent += ' Pausado al finalizar el lote. Puedes continuar sin repetir lo analizado.';
                } catch (error) {
                    output.textContent = 'Proceso detenido: ' + error.message + ' El último lote completado está guardado.';
                } finally {
                    busy = false;
                    buttons.forEach(function (item) { item.disabled = false; });
                }
            });
        });
    });

    // Destructive jobs only advance while an explicitly authorized admin tab
    // remains open. Reloading the report never starts or resumes deletion.
    document.querySelectorAll('[data-tci-delete-run]').forEach(function (panel) {
        var run = panel.getAttribute('data-tci-delete-run');
        var token = panel.getAttribute('data-tci-delete-token') || '';
        var confirmation = panel.querySelector('[data-tci-delete-confirm]');
        var progress = panel.querySelector('[data-tci-delete-progress]');
        var start = panel.querySelector('[data-tci-delete-operation="start"]');
        var resume = panel.querySelector('[data-tci-delete-operation="resume"]');
        var pause = panel.querySelector('[data-tci-delete-pause]');
        if (!run || !config.deleteNonce || !confirmation || !progress || !start || !resume || !pause) { return; }
        var active = false;
        var stopping = false;
        function request(operation, confirmed) {
            var body = new URLSearchParams();
            body.set('action', 'taxocommerce_images_delete_candidates');
            body.set('nonce', config.deleteNonce);
            body.set('operation', operation);
            body.set('run', run);
            body.set('token', token);
            body.set('confirmed', confirmed ? '1' : '0');
            return window.fetch(config.url, { method: 'POST', credentials: 'same-origin', body: body })
                .then(function (response) {
                    return response.json().then(function (result) {
                        if (!response.ok || !result.success) {
                            var error = new Error(result.data && result.data.message ? result.data.message : 'Error de borrado.');
                            error.retry = response.status === 409;
                            throw error;
                        }
                        return result.data;
                    });
                });
        }
        function delay(ms) { return new Promise(function (resolve) { window.setTimeout(resolve, ms); }); }
        function render(job) {
            token = job.token || token;
            var bytes = Number(job.saved_bytes || 0);
            progress.textContent = 'Revisadas: ' + Number(job.reviewed || 0) + ' / ' + Number(job.total || 0)
                + ' · eliminadas ' + Number(job.removed || 0)
                + ' · protegidas ' + Number(job.protected || 0)
                + ' · errores ' + Number(job.errors || 0)
                + ' · archivos retirados ' + (bytes / (1024 * 1024)).toFixed(2) + ' MiB'
                + (job.status === 'complete' ? ' · Borrado finalizado.' : job.status === 'paused' ? ' · Pausado.' : ' · En curso.');
            if (job.load) { progress.textContent += ' Lote ' + Number(job.load.items || 0) + ' · siguiente ' + Number(job.load.next_batch || 0) + '.'; }
            start.disabled = active || job.status === 'running' || job.status === 'paused';
            resume.disabled = active || (job.status !== 'running' && job.status !== 'paused');
            pause.disabled = job.status !== 'running';
        }
        async function launch(operation) {
            if (active || !confirmation.checked) {
                if (!active) { progress.textContent = 'Confirma la copia de seguridad antes de borrar.'; }
                return;
            }
            if (!window.confirm('Se eliminarán definitivamente solo las imágenes revalidadas como seguras. ¿Continuar?')) { return; }
            active = true;
            stopping = false;
            start.disabled = true;
            resume.disabled = true;
            pause.disabled = false;
            var job = {};
            var failures = 0;
            try {
                var response = await request(operation, true);
                job = response.job || {};
                render(job);
                while (!stopping && job.status === 'running') {
                    await delay(Math.max(1000, Number(response.delay) || 4000));
                    if (stopping) { break; }
                    try {
                        response = await request('batch', false);
                        job = response.job || {};
                        render(job);
                        if (job.busy) {
                            if (++failures >= 5) { throw new Error('Otro proceso de imágenes sigue activo. Continúa más tarde.'); }
                            await delay(4000);
                        } else { failures = 0; }
                    } catch (error) {
                        if (!error.retry || ++failures >= 5) { throw error; }
                        await delay(5000);
                    }
                }
                if (stopping && job.status === 'running') {
                    response = await request('pause', false);
                    job = response.job || {};
                    render(job);
                }
            } catch (error) {
                progress.textContent += ' · ' + error.message + ' El cursor guardado permite continuar.';
            } finally {
                active = false;
                var resumable = !!token && job.status !== 'complete';
                start.disabled = resumable;
                resume.disabled = !resumable;
                pause.disabled = !resumable;
            }
        }
        start.addEventListener('click', function () { launch('start'); });
        resume.addEventListener('click', function () { launch('resume'); });
        pause.addEventListener('click', function () {
            if (active) { stopping = true; return; }
            if (!token) { return; }
            request('pause', false).then(function (response) { render(response.job || {}); }).catch(function (error) { progress.textContent += ' · ' + error.message; });
        });
    });
}());
