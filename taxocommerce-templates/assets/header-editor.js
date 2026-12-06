/* Header draft editor, deliberately isolated from public routing. */
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var root = document.getElementById('tct-header-form');
        if (!root || !window.TCTHeaderEditor) { return; }
        var config = window.TCTHeaderEditor;
        var market = document.getElementById('tct-header-market');
        var columnsInput = document.getElementById('tct-header-columns');
        var paletteInput = document.getElementById('tct-header-palette');
        var library = document.getElementById('tct-header-library');
        var widths = document.getElementById('tct-header-widths');
        var blocks = document.getElementById('tct-header-blocks');
        var inspector = document.getElementById('tct-header-inspector');
        var preview = document.getElementById('tct-header-preview');
        var labels = {
            logo: 'Logotipo', title: 'Título', tagline: 'Descripción',
            menu: 'Menú', search: 'Buscador', image: 'Imagen', button: 'Botón',
            links: 'Enlace', cart: 'Carrito', account: 'Mi cuenta', spacer: 'Espaciador'
        };
        var palettes = {
            blue: ['#173b72', '#3077cb', '#ffffff'],
            red: ['#8f2638', '#d94b57', '#ffffff'],
            green: ['#245a47', '#5b9878', '#ffffff'],
            brown: ['#65432b', '#bc8953', '#ffffff'],
            neutral: ['#242b34', '#64748b', '#ffffff'],
            violet: ['#52358a', '#9168ca', '#ffffff']
        };
        var device = 'desktop', selected = '', dirty = false;
        var all = JSON.parse(JSON.stringify(config.configs));
        function current() { return all[market.value][device]; }
        function el(tag, text, className) {
            var n = document.createElement(tag);
            if (text !== null && text !== undefined) { n.textContent = text; }
            if (className) { n.className = className; }
            return n;
        }
        function btn(label, callback, title) {
            var b = el('button', label, 'button button-small');
            b.type = 'button';
            b.title = title || label;
            b.addEventListener('click', callback);
            return b;
        }
        function field(label, value, update, type) {
            var wrap = el('label', null, 'tct-header-field');
            wrap.appendChild(el('span', label));
            var input = el('input');
            input.type = type || 'text';
            input.value = value || '';
            input.maxLength = 160;
            input.addEventListener('input', function () { update(input.value); changed(); });
            wrap.appendChild(input);
            return wrap;
        }
        function changed() { dirty = true; drawPreview(); }
        function add(type) {
            if (current().blocks.length >= 40) { return; }
            var id = type + '-' + Date.now().toString(36) + '-' + Math.floor(Math.random() * 10000);
            current().blocks.push({ id: id, type: type, column: 0, text: '', url: '', image_id: 0, enabled: true });
            selected = id;
            changed();
            draw();
        }
        // Keep the block order stable when crossing columns or inserting in a different position.
        function relocate(id, targetColumn, beforeId) {
            var rows = current().blocks;
            var index = rows.findIndex(function (b) { return b.id === id; });
            if (index < 0 || targetColumn < 0 || targetColumn >= current().columns.length || id === beforeId) { return; }
            var item = rows.splice(index, 1)[0];
            item.column = targetColumn;
            var before = beforeId ? rows.findIndex(function (b) { return b.id === beforeId && b.column === targetColumn; }) : -1;
            if (before < 0) {
                var last = -1;
                rows.forEach(function (b, i) { if (b.column === targetColumn) { last = i; } });
                before = last + 1;
            }
            rows.splice(before, 0, item);
            selected = id;
            changed();
            draw();
        }
        function move(id, step) {
            var rows = current().blocks;
            var index = rows.findIndex(function (b) { return b.id === id; });
            var target = index + step;
            if (index < 0 || target < 0 || target >= rows.length) { return; }
            rows.splice(target, 0, rows.splice(index, 1)[0]);
            changed(); draw();
        }
        function switchDevice(next) {
            device = next;
            selected = '';
            draw();
        }
        function setColumns(count) {
            var n = Math.min(4, Math.max(1, count));
            var base = Math.floor(100 / n);
            current().columns = Array(n).fill(base);
            current().columns[n - 1] += 100 - base * n;
            current().blocks.forEach(function (b) { b.column = Math.min(b.column, n - 1); });
            changed(); draw();
        }
        function renderWidths() {
            widths.replaceChildren();
            current().columns.forEach(function (w, i) {
                var wrap = el('label', null, 'tct-header-width');
                wrap.appendChild(el('span', 'Columna ' + (i + 1) + ' (%)'));
                var input = el('input');
                input.type = 'number';
                input.min = 10;
                input.max = 100;
                input.value = w;
                input.addEventListener('change', function () {
                    var n = current().columns.length;
                    if (n === 1) { input.value = 100; return; }
                    var next = Math.max(10, Math.min(100 - (n - 1) * 10, Number(input.value) || w));
                    var peer = i === n - 1 ? i - 1 : n - 1;
                    var diff = next - current().columns[i];
                    if (current().columns[peer] - diff < 10) { input.value = w; return; }
                    current().columns[peer] -= diff;
                    current().columns[i] = next;
                    changed(); draw();
                });
                wrap.appendChild(input); widths.appendChild(wrap);
            });
        }
        function renderInspector() {
            inspector.replaceChildren();
            var b = current().blocks.find(function (item) { return item.id === selected; });
            if (!b) { inspector.appendChild(el('p', 'Selecciona un bloque para configurarlo.')); return; }
            inspector.appendChild(el('strong', labels[b.type]));
            var toggle = el('label', null, 'tct-header-field tct-header-check');
            var checked = el('input'); checked.type = 'checkbox'; checked.checked = b.enabled;
            checked.addEventListener('change', function () { b.enabled = checked.checked; changed(); draw(); });
            toggle.appendChild(checked); toggle.appendChild(el('span', 'Visible'));
            inspector.appendChild(toggle);
            var col = el('label', null, 'tct-header-field');
            col.appendChild(el('span', 'Columna'));
            var pick = el('select');
            current().columns.forEach(function (_w, i) {
                var option = el('option', String(i + 1)); option.value = i; option.selected = i === b.column; pick.appendChild(option);
            });
            pick.addEventListener('change', function () { relocate(b.id, Number(pick.value), null); });
            col.appendChild(pick); inspector.appendChild(col);
            if (['title', 'tagline', 'button', 'links'].indexOf(b.type) >= 0) {
                inspector.appendChild(field('Texto', b.text, function (v) { b.text = v; }));
            }
            if (['button', 'links', 'image', 'logo'].indexOf(b.type) >= 0) {
                inspector.appendChild(field('Enlace (URL)', b.url, function (v) { b.url = v; }, 'url'));
            }
            if (b.type === 'image' || b.type === 'logo') {
                var mediaHint = el('p', 'Elige una imagen existente o súbela a la biblioteca de medios.');
                inspector.appendChild(mediaHint);
                var imageSelect = btn('Seleccionar o subir imagen', function () {
                    if (!window.wp || !window.wp.media) {
                        inspector.appendChild(el('p', 'No se ha podido abrir la biblioteca de medios. Recarga la página.', 'notice notice-error'));
                        return;
                    }
                    var frame = window.wp.media({
                        title: 'Logotipo e imágenes de cabecera',
                        button: { text: 'Usar esta imagen' },
                        multiple: false,
                        library: { type: 'image' }
                    });
                    frame.on('select', function () {
                        var selection = frame.state().get('selection').first();
                        if (!selection) { return; }
                        var attachment = selection.toJSON();
                        var id = Number(attachment.id) || 0;
                        if (!id) { return; }
                        b.image_id = id;
                        config.images = config.images || {};
                        config.images[id] = attachment.sizes && attachment.sizes.medium
                            ? attachment.sizes.medium.url : attachment.url;
                        changed(); draw();
                    });
                    frame.open();
                });
                inspector.appendChild(imageSelect);
                if (b.image_id) {
                    inspector.appendChild(el('p', 'Imagen seleccionada (ID ' + b.image_id + ').'));
                    inspector.appendChild(btn('Quitar imagen', function () {
                        b.image_id = 0;
                        changed(); draw();
                    }));
                } else {
                    inspector.appendChild(el('p', 'Sin imagen seleccionada. El logotipo mostrará el nombre de la tienda.'));
                }
            }
            if (b.type === 'search') { inspector.appendChild(el('p', 'Buscador básico (vista previa). La selección entre básico y Dependiente se configurará en otra fase.')); }
            if (b.type === 'menu') {
                var menuLabel = el('label', null, 'tct-header-field');
                menuLabel.appendChild(el('span', 'Menú de WordPress'));
                var menus = el('select');
                var none = el('option', 'Menú predeterminado'); none.value = ''; menus.appendChild(none);
                (config.menus || []).forEach(function (m) {
                    var opt = el('option', m.name); opt.value = m.id; opt.selected = String(m.id) === b.text; menus.appendChild(opt);
                });
                menus.addEventListener('change', function () { b.text = menus.value; changed(); });
                menuLabel.appendChild(menus); inspector.appendChild(menuLabel);
            }
            inspector.appendChild(btn('Eliminar bloque', function () {
                current().blocks = current().blocks.filter(function (row) { return row.id !== b.id; });
                selected = ''; changed(); draw();
            }));
        }
        function renderBlocks() {
            blocks.replaceChildren();
            var row = el('div', null, 'tct-header-columns');
            current().columns.forEach(function (width, index) {
                var column = el('section', null, 'tct-header-column');
                column.style.flex = width + ' 1 0';
                column.appendChild(el('h4', 'Columna ' + (index + 1) + ' · Arrastra bloques aquí'));
                column.dataset.column = String(index);
                column.addEventListener('dragover', function (event) {
                    if (!event.dataTransfer || event.dataTransfer.types.indexOf('text/plain') < 0) { return; }
                    event.preventDefault();
                    event.dataTransfer.dropEffect = 'move';
                    column.classList.add('is-drop-target');
                });
                column.addEventListener('dragleave', function (event) {
                    if (!column.contains(event.relatedTarget)) { column.classList.remove('is-drop-target'); }
                });
                column.addEventListener('drop', function (event) {
                    event.preventDefault();
                    column.classList.remove('is-drop-target');
                    var id = event.dataTransfer.getData('text/plain');
                    if (!current().blocks.some(function (item) { return item.id === id; })) { return; }
                    var target = event.target.closest('.tct-header-block');
                    relocate(id, index, target && target.dataset.block !== id ? target.dataset.block : null);
                });
                current().blocks.filter(function (b) { return b.column === index; }).forEach(function (b) {
                    var block = el('div', null, 'tct-header-block' + (b.id === selected ? ' is-selected' : '') + (!b.enabled ? ' is-disabled' : ''));
                    block.dataset.block = b.id;
                    block.draggable = true;
                    block.setAttribute('aria-label', labels[b.type] + '. Arrastra para mover entre columnas o usa el selector de columna.');
                    block.addEventListener('dragstart', function (event) {
                        event.dataTransfer.setData('text/plain', b.id);
                        event.dataTransfer.effectAllowed = 'move';
                    });
                    block.appendChild(el('span', '⠿', 'tct-header-grip'));
                    block.appendChild(btn(labels[b.type], function () { selected = b.id; draw(); }, 'Editar ' + labels[b.type]));
                    block.appendChild(btn('↑', function () { move(b.id, -1); }, 'Subir'));
                    block.appendChild(btn('↓', function () { move(b.id, 1); }, 'Bajar'));
                    column.appendChild(block);
                });
                row.appendChild(column);
            });
            blocks.appendChild(row);
        }
        function previewBlock(b) {
            var content;
            if (b.type === 'logo') { content = el('strong', config.siteName || 'Mi tienda'); }
            else if (b.type === 'title') { content = el('strong', b.text || config.siteName || 'Mi tienda'); }
            else if (b.type === 'tagline') { content = el('small', b.text || config.siteDescription || 'Descripción de la tienda'); }
            else if (b.type === 'search') { content = el('div', 'Buscar productos…  ⌕', 'tct-header-search-demo'); }
            else if (b.type === 'menu') { content = el('span', 'Inicio · Productos · Contacto'); }
            else if (b.type === 'cart') { content = el('span', 'Carrito'); }
            else if (b.type === 'account') { content = el('span', 'Mi cuenta'); }
            else if (b.type === 'spacer') { content = el('div', ' ', 'tct-header-spacer'); }
            else if (b.type === 'image') { content = el('span', b.image_id ? 'Imagen #' + b.image_id : 'Selecciona imagen'); }
            else { content = el('span', b.text || labels[b.type]); }
            // The attachment ID is persisted; resolve URLs from WordPress when reopening drafts.
            if (b.type === 'image' || b.type === 'logo') {
                var url = b.image_id && config.images ? config.images[b.image_id] : '';
                if (!url && b.type === 'logo' && !b.image_id) { url = config.logoUrl || ''; }
                if (url) {
                    content = el('img');
                    content.src = url;
                    content.alt = b.text || labels[b.type];
                }
            }
            content.classList.add('tct-header-preview-block');
            return content;
        }
        function drawPreview() {
            preview.replaceChildren();
            var p = palettes[current().palette] || palettes.blue;
            preview.style.backgroundColor = p[0];
            preview.style.color = p[2];
            var row = el('div', null, 'tct-header-preview-columns');
            current().columns.forEach(function (width, i) {
                var c = el('div', null, 'tct-header-preview-column');
                c.style.flex = width + ' 1 0';
                current().blocks.filter(function (b) { return b.enabled && b.column === i; }).forEach(function (b) { c.appendChild(previewBlock(b)); });
                row.appendChild(c);
            });
            preview.appendChild(row);
        }
        function draw() {
            columnsInput.value = String(current().columns.length);
            paletteInput.value = current().palette;
            document.querySelectorAll('[data-device]').forEach(function (button) {
                button.classList.toggle('button-primary', device === button.dataset.device);
                button.setAttribute('aria-pressed', String(device === button.dataset.device));
            });
            renderWidths(); renderBlocks(); renderInspector(); drawPreview();
        }
        Object.keys(labels).forEach(function (type) { library.appendChild(btn('+ ' + labels[type], function () { add(type); })); });
        columnsInput.addEventListener('change', function () { setColumns(Number(columnsInput.value)); });
        paletteInput.addEventListener('change', function () { current().palette = paletteInput.value; changed(); draw(); });
        document.querySelectorAll('[data-device]').forEach(function (button) {
            button.addEventListener('click', function () { switchDevice(button.dataset.device); });
        });
        market.addEventListener('change', function (event) {
            if (dirty && !window.confirm('Hay cambios sin guardar. ¿Descartarlos?')) {
                market.value = market.dataset.previous || 'ES'; return;
            }
            market.dataset.previous = market.value;
            selected = ''; dirty = false; draw();
        });
        market.dataset.previous = market.value;
        root.addEventListener('submit', function () {
            document.getElementById('tct-header-json').value = JSON.stringify(all[market.value]);
        });
        draw();
    });
}());
