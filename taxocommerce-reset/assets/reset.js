/* global taxocommerceReset */
(function () {
    'use strict';
    document.querySelectorAll('[data-tcr-select]').forEach(function (button) {
        button.addEventListener('click', function () {
            var tables = button.getAttribute('data-tcr-select') === 'tables';
            var inputs = Array.prototype.filter.call(document.querySelectorAll('input[name="items[]"]:not(:disabled)'), function (input) {
                return tables ? input.value.indexOf('table:') === 0 : input.value.indexOf('table:') !== 0;
            });
            var checked = !inputs.every(function (input) { return input.checked; });
            inputs.forEach(function (input) { input.checked = checked; });
        });
    });
    var output = document.querySelector('[data-tcr-status]');
    var config = window.taxocommerceReset;
    if (!output || !config || !window.fetch) { return; }
    var busy = false;
    function render(data) {
        var sample = data.sample || {};
        var labels = config.labels || {};
        var values = {status: labels[data.status || 'idle'] || data.status, mode: labels[data.mode] || data.mode,
            current: data.current, groups: Math.max(0, (data.total || 0) - (data.pending || 0)) + ' / ' + (data.total || 0),
            batch: sample.batch, rate: sample.per_minute, seconds: sample.seconds, cpu: sample.cpu,
            memory: sample.memory ? (sample.memory / 1048576).toFixed(1) : null, bytes: data.bytes,
            last: data.last ? new Date(data.last * 1000).toLocaleString() : null};
        Object.keys(values).forEach(function (key) {
            var node = document.querySelector('[data-tcr-metric="' + key + '"]');
            if (node) { node.textContent = values[key] === null || values[key] === undefined || values[key] === '' ? '—' : values[key]; }
        });
        var progress = document.querySelector('[data-tcr-progress]');
        if (progress) { progress.value = data.total ? 100 * (data.total - data.pending) / data.total : 0; }
        var message = document.querySelector('[data-tcr-message]');
        if (message) { message.textContent = data.message || ''; }
        var results = document.querySelector('[data-tcr-results]');
        if (results) {
            results.textContent = '';
            Object.keys(data.results || {}).forEach(function (key) {
                var row = document.createElement('tr');
                [key, String(data.results[key])].forEach(function (value) {
                    var cell = document.createElement('td'); cell.textContent = value; row.appendChild(cell);
                });
                results.appendChild(row);
            });
        }
        output.textContent = JSON.stringify(data, null, 2);
    }
    try { render(JSON.parse(output.textContent)); } catch (error) {}
    function refresh() {
        if (busy) { return; }
        busy = true;
        var body = new URLSearchParams();
        body.set('action', 'taxocommerce_reset_status');
        body.set('nonce', config.nonce);
        window.fetch(config.url, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (result.success) { render(result.data); }
            }).catch(function () {}).then(function () { busy = false; });
    }
    refresh();
    window.setInterval(refresh, 5000);
}());
