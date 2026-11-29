/* Progressive enhancement for the read-only checkout rehearsal. */
(function () {
    'use strict';
    function init() {
        var country = document.getElementById('tcs_country');
        var state = document.getElementById('tcs_state');
        if (!country || !state || country.tagName !== 'SELECT') return;
        var emptyLabel = state.getAttribute('data-empty-label') || '';
        function refresh(keep) {
            var selected = country.options[country.selectedIndex];
            var states = {};
            try { states = JSON.parse(selected ? selected.getAttribute('data-states') || '{}' : '{}') || {}; }
            catch (error) { states = {}; }
            var previous = keep ? state.value : '';
            var codes = Object.keys(states);
            var next = document.createElement(codes.length ? 'select' : 'input');
            next.id = 'tcs_state';
            next.name = 'state';
            next.setAttribute('data-empty-label', emptyLabel);
            if (codes.length) {
                next.appendChild(new Option(emptyLabel, ''));
                codes.forEach(function (code) { next.appendChild(new Option(String(states[code]), code)); });
                next.value = codes.indexOf(previous) >= 0 ? previous : '';
            } else {
                next.type = 'text';
                next.maxLength = 80;
                next.value = previous;
            }
            state.parentNode.replaceChild(next, state);
            state = next;
        }
        refresh(true);
        country.addEventListener('change', function () { refresh(false); });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
}());
