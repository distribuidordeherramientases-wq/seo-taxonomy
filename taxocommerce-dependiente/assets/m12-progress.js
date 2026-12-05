(function () {
    'use strict';
    var root = document.getElementById('tcd-m12-progress');
    if (!root || root.dataset.active !== '1') return;
    var body = root.querySelector('[data-m12-progress-body]');
    var error = root.querySelector('[data-m12-poll-error]');
    var active = true;
    var snapshot = root.dataset.snapshot;
    var busy = false;
    var timer;
    function schedule(delay) {
        window.clearTimeout(timer);
        if (active) timer = window.setTimeout(poll, delay);
    }
    async function poll() {
        if (!active || busy) return;
        busy = true;
        var delay = 5000;
        var controller = new AbortController();
        var timeout = window.setTimeout(function () { controller.abort(); }, 90000);
        try {
            var params = new URLSearchParams({action: 'tcd_m12_step', nonce: root.dataset.stepNonce, snapshot: snapshot});
            var response = await fetch(root.dataset.url, {method: 'POST', credentials: 'same-origin', body: params, signal: controller.signal, cache: 'no-store'});
            if (response.status === 401 || response.status === 403) active = false;
            if (!response.ok) throw new Error('HTTP ' + response.status);
            var result = await response.json();
            if (!result.success || !result.data || typeof result.data.html !== 'string' || typeof result.data.active !== 'boolean') throw new Error('Invalid response');
            // Trusted same-origin nonce-authenticated fragment. All dynamic
            // values are escaped by the PHP renderer used for the initial view.
            body.innerHTML = result.data.html;
            error.textContent = '';
            error.hidden = true;
            active = result.data.active;
            root.dataset.active = active ? '1' : '0';
            if (typeof result.data.step_nonce === 'string' && result.data.step_nonce) root.dataset.stepNonce = result.data.step_nonce;
            delay = Math.max(1000, Math.min(15000, (Number(result.data.retry_after) || 5) * 1000));
        } catch (failure) {
            error.textContent = root.dataset.error;
            error.hidden = false;
            delay = 30000;
        } finally {
            window.clearTimeout(timeout);
            busy = false;
            schedule(delay);
        }
    }
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && active && !busy) schedule(1000);
    });
    schedule(1000);
}());
