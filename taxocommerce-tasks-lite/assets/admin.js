/* Local-only enhancement: confirm deliberate deletion of a single task. */
(function () {
    'use strict';
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.matches || !form.matches('form[data-tctl-confirm]')) {
            return;
        }
        var message = form.getAttribute('data-tctl-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });
}());
