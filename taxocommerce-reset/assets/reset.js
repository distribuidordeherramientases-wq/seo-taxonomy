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
    function refresh() {
        if (busy) { return; }
        busy = true;
        var body = new URLSearchParams();
        body.set('action', 'taxocommerce_reset_status');
        body.set('nonce', config.nonce);
        window.fetch(config.url, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (result.success) { output.textContent = JSON.stringify(result.data, null, 2); }
            }).catch(function () {}).then(function () { busy = false; });
    }
    refresh();
    window.setInterval(refresh, 5000);
}());
