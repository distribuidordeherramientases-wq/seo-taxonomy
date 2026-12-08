(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var root = document.getElementById('tcs-unused-code');
        if (!root) { return; }
        var status = root.dataset.status;
        var delay = Number(root.dataset.delay) || 2000;
        var progress = document.getElementById('tcs-unused-progress');
        var error = document.getElementById('tcs-unused-error');
        var speed = document.getElementById('tcs-unused-speed');
        var buttons = Array.prototype.slice.call(root.querySelectorAll('button[data-operation]'));
        var timer = null, busy = false, queued = null, stopped = false;
        function controls() {
            buttons.forEach(function (button) {
                var op = button.dataset.operation;
                button.disabled = op === 'start' ? status === 'running' || busy :
                    op === 'pause' ? status !== 'running' : status !== 'paused' || busy;
            });
            speed.disabled = status === 'running' || busy;
        }
        function schedule() {
            window.clearTimeout(timer);
            if (!stopped && status === 'running' && !document.hidden) {
                timer = window.setTimeout(function () { send('step'); }, Math.max(800, delay));
            }
        }
        function send(operation) {
            window.clearTimeout(timer);
            if (busy) {
                if (operation === 'pause') { queued = operation; }
                return;
            }
            busy = true;
            stopped = false;
            controls();
            var body = new URLSearchParams();
            body.set('action', 'tcs_unused_code');
            body.set('nonce', root.dataset.nonce);
            body.set('operation', operation);
            body.set('speed', speed.value);
            fetch(root.dataset.url, {method: 'POST', credentials: 'same-origin', body: body})
                .then(function (response) { return response.json(); })
                .then(function (result) {
                    if (!result.success || !result.data) {
                        throw new Error(result.data && result.data.message ? result.data.message : root.dataset.error);
                    }
                    error.textContent = '';
                    status = result.data.status;
                    delay = Number(result.data.delay) || 2000;
                    progress.textContent = result.data.message;
                    if (operation === 'start') {
                        var oldReport = document.getElementById('tcs-unused-report');
                        if (oldReport) { oldReport.hidden = true; }
                    }
                    if (status === 'completed') { stopped = true; window.location.reload(); }
                })
                .catch(function (failure) { stopped = true; error.textContent = failure.message || root.dataset.error; })
                .finally(function () {
                    busy = false;
                    controls();
                    if (queued) {
                        var next = queued; queued = null; send(next);
                    } else { schedule(); }
                });
        }
        buttons.forEach(function (button) {
            button.addEventListener('click', function () { send(button.dataset.operation); });
        });
        document.addEventListener('visibilitychange', schedule);
        window.addEventListener('pagehide', function () { stopped = true; window.clearTimeout(timer); });
        controls();
        schedule();
    });
}());
