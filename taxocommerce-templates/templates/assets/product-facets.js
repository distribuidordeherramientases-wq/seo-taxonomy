/* global document, window */
(function () {
    'use strict';

    function clean(value) {
        return String(value === null || value === undefined ? '' : value).trim();
    }
    function textSelect(label, values, callback) {
        var group = document.createElement('label');
        group.className = 'dht-facet-field';
        var title = document.createElement('span');
        title.textContent = label;
        var select = document.createElement('select');
        select.setAttribute('aria-label', label);
        var all = document.createElement('option');
        all.value = '';
        all.textContent = 'Todos';
        select.appendChild(all);
        values.forEach(function (value) {
            var option = document.createElement('option');
            option.value = value;
            option.textContent = value;
            select.appendChild(option);
        });
        select.addEventListener('change', callback);
        group.appendChild(title);
        group.appendChild(select);
        return group;
    }
    function unique(values) {
        return Array.from(new Set(values.map(clean).filter(Boolean))).sort(function (a, b) {
            return a.localeCompare(b, 'es', { sensitivity: 'base' });
        });
    }
    function init(root) {
        if (!root || root.getAttribute('data-dht-facets-ready') === '1') {
            return;
        }
        var id = root.getAttribute('data-dht-facet-data-id');
        var node = id ? document.getElementById(id) : null;
        var sidebar = root.querySelector('[data-dht-facet-sidebar]');
        if (!node || !sidebar) {
            return;
        }
        var items;
        try {
            items = JSON.parse(node.textContent || '[]');
        } catch (error) {
            return;
        }
        if (!Array.isArray(items) || !items.length) {
            return;
        }
        var cards = Array.prototype.slice.call(root.querySelectorAll('[data-dht-facet-product]'));
        var byId = {};
        items.forEach(function (item) { byId[clean(item.id)] = item; });
        var prices = items.filter(function (item) {
            return item.price !== null && item.price !== '' && item.price !== undefined;
        }).map(function (item) { return Number(item.price); }).filter(function (n) {
            return Number.isFinite(n) && n >= 0;
        });
        var brands = unique(items.map(function (item) { return item.brand; }));
        var tags = unique(items.reduce(function (acc, item) {
            return acc.concat(Array.isArray(item.tags) ? item.tags : []);
        }, []));
        var attrs = {};
        items.forEach(function (item) {
            Object.keys(item.attributes || {}).forEach(function (label) {
                if (!attrs[label]) {
                    attrs[label] = [];
                }
                attrs[label] = attrs[label].concat(item.attributes[label] || []);
            });
        });
        var attrNames = Object.keys(attrs).filter(function (label) {
            attrs[label] = unique(attrs[label]);
            return attrs[label].length > 1 && attrs[label].length <= 30;
        }).slice(0, 6);
        if (!brands.length && !tags.length && !attrNames.length && prices.length < 2) {
            return;
        }

        root.setAttribute('data-dht-facets-ready', '1');
        sidebar.innerHTML = '';
        var heading = document.createElement('h2');
        heading.textContent = 'Filtrar resultados';
        sidebar.appendChild(heading);
        var detail = document.createElement('p');
        detail.className = 'dht-facet-scope-note';
        detail.textContent = 'Filtra los productos mostrados en esta página.';
        sidebar.appendChild(detail);
        var filters = document.createElement('div');
        filters.className = 'dht-facet-fields';
        sidebar.appendChild(filters);
        var state = { brand: '', tag: '', attrs: {}, min: '', max: '' };
        var controls = [];

        function apply() {
            var shown = 0;
            cards.forEach(function (card) {
                var item = byId[clean(card.getAttribute('data-dht-facet-product'))];
                if (!item) {
                    return;
                }
                var price = item.price === null || item.price === '' ? null : Number(item.price);
                var pass = (!state.brand || clean(item.brand) === state.brand)
                    && (!state.tag || (item.tags || []).indexOf(state.tag) !== -1)
                    && (state.min === '' || (price !== null && price >= Number(state.min)))
                    && (state.max === '' || (price !== null && price <= Number(state.max)));
                Object.keys(state.attrs).forEach(function (label) {
                    if (state.attrs[label] && (item.attributes[label] || []).indexOf(state.attrs[label]) === -1) {
                        pass = false;
                    }
                });
                card.hidden = !pass;
                if (pass) {
                    shown++;
                }
            });
            count.textContent = shown + ' de ' + cards.length + ' productos mostrados';
            empty.hidden = shown !== 0;
        }

        if (prices.length >= 2 && Math.max.apply(null, prices) > Math.min.apply(null, prices)) {
            var range = document.createElement('fieldset');
            var legend = document.createElement('legend');
            legend.textContent = 'Precio';
            range.appendChild(legend);
            var pair = document.createElement('div');
            pair.className = 'dht-facet-price-range';
            ['min', 'max'].forEach(function (kind) {
                var label = document.createElement('label');
                label.textContent = kind === 'min' ? 'Desde' : 'Hasta';
                var input = document.createElement('input');
                input.type = 'number';
                input.min = '0';
                input.step = '0.01';
                input.placeholder = kind === 'min' ? String(Math.floor(Math.min.apply(null, prices))) : String(Math.ceil(Math.max.apply(null, prices)));
                input.addEventListener('input', function () { state[kind] = input.value; apply(); });
                label.appendChild(input);
                pair.appendChild(label);
                controls.push(input);
            });
            range.appendChild(pair);
            filters.appendChild(range);
        }
        if (brands.length) {
            var brandSelect = textSelect('Marca', brands, function () { state.brand = brandSelect.querySelector('select').value; apply(); });
            filters.appendChild(brandSelect);
            controls.push(brandSelect.querySelector('select'));
        }
        if (tags.length) {
            var tagSelect = textSelect('Etiquetas', tags, function () { state.tag = tagSelect.querySelector('select').value; apply(); });
            filters.appendChild(tagSelect);
            controls.push(tagSelect.querySelector('select'));
        }
        attrNames.forEach(function (label) {
            var field = textSelect(label, attrs[label], function () {
                state.attrs[label] = field.querySelector('select').value;
                apply();
            });
            filters.appendChild(field);
            controls.push(field.querySelector('select'));
        });
        var count = document.createElement('p');
        count.className = 'dht-facet-count';
        count.setAttribute('aria-live', 'polite');
        sidebar.appendChild(count);
        var reset = document.createElement('button');
        reset.type = 'button';
        reset.className = 'dht-facet-reset';
        reset.textContent = 'Quitar filtros';
        reset.addEventListener('click', function () {
            state = { brand: '', tag: '', attrs: {}, min: '', max: '' };
            controls.forEach(function (control) { control.value = ''; });
            apply();
        });
        sidebar.appendChild(reset);
        var empty = document.createElement('p');
        empty.className = 'dht-facet-empty';
        empty.textContent = 'Ningún producto coincide con estos filtros.';
        empty.hidden = true;
        sidebar.appendChild(empty);
        apply();
    }

    function initAll() {
        document.querySelectorAll('[data-dht-facets]').forEach(init);
    }
    window.dhtInitProductFacets = initAll;
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
}());
