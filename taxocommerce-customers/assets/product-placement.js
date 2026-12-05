/* Optional theme placement. No contact data or external requests. */
(() => {
    'use strict';
    function place() {
        const form = document.getElementById('tccust-product-form');
        if (!form || !form.dataset.placement) return;
        try {
            const target = document.querySelector(form.dataset.placement);
            if (!target || target === form || form.contains(target) || !target.parentNode) return;
            if (form.dataset.stockMarker && !document.querySelector(form.dataset.stockMarker)) return;
            // Do not nest the contact form inside a purchase form.
            if (target.parentElement?.closest('form')) return;
            target.before(form);
            form.hidden = false;
        } catch (error) {
            // Invalid or absent selector: stay hidden, never interrupt purchases.
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', place, {once:true});
    } else {
        place();
    }
})();
