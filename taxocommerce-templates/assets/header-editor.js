/* Header editing with an authenticated, read-only rendering audit. Publication is explicit. */
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var root = document.getElementById('tct-header-form');
        if (!root || !window.TCTHeaderEditor) { return; }
        var config = window.TCTHeaderEditor;
        var part = config.body ? 'body' : (config.part === 'footer' ? 'footer' : (config.complement ? config.part : 'header'));
        var market = document.getElementById('tct-header-market');
        var preferencesApproved = document.getElementById('tct-preferences-approved');
        var columnsInput = document.getElementById('tct-header-columns');
        var secondRowInput = document.getElementById('tct-header-second-row');
        var secondColumnsInput = document.getElementById('tct-header-second-columns');
        var secondWidths = document.getElementById('tct-header-second-widths');
        var secondSettings = document.getElementById('tct-header-second-settings');
        var separatorInput = document.getElementById('tct-header-separator');
        var separatorColorInput = document.getElementById('tct-header-separator-color');
        var paletteInput = document.getElementById('tct-header-palette');
        var library = document.getElementById('tct-header-library');
        var widths = document.getElementById('tct-header-widths');
        var blocks = document.getElementById('tct-header-blocks');
        var inspector = document.getElementById('tct-header-inspector');
        var preview = document.getElementById('tct-header-preview');
        var livePreview = document.getElementById('tct-header-live-preview');
        var audit = document.getElementById('tct-header-audit');
        var auditJson = document.getElementById('tct-header-audit-json');
        var auditHtml = document.getElementById('tct-header-audit-html');
        var auditStatus = document.getElementById('tct-header-audit-status');
        var copyStatus = document.getElementById('tct-header-audit-copy-status');
        var auditTimer = null, auditController = null, auditSequence = 0, auditKey = '';
        var auditReady = false;
        function message(key) { return config.i18n && config.i18n[key] ? config.i18n[key] : ''; }
        function ui(source) { return config.editorLabels && config.editorLabels[source] ? config.editorLabels[source] : source; }
        var labels = {
            logo: ui('Logotipo'), title: ui('Título'), tagline: ui('Descripción'),
            menu: ui('Menú'), search: ui('Buscador'), image: ui('Imagen'), button: ui('Botón'),
            links: ui('Enlace'), cart: ui('Carrito'), account: ui('Mi cuenta'), spacer: ui('Espaciador'),
            text: ui('Texto libre'), phone: ui('Teléfono'), email: ui('Correo electrónico'), shortcode: message('shortcodeLabel') || ui('Shortcode'), copyright: ui('Derechos de autor')
        };
        if (config.complement) { labels.collection = config.collectionLabel || 'Listado dinámico'; }
        if (config.body) { labels = config.bodyLabels || {}; }
        var iconOptions = {
            phone: ui('Teléfono'), email: ui('Correo'), whatsapp: ui('WhatsApp'),
            globe: ui('Web'), flag_es: ui('España'), flag_fr: ui('Francia'),
            flag_de: ui('Alemania'), flag_nl: ui('Países Bajos'), flag_us: ui('Estados Unidos')
        };
        var device = 'desktop', selected = '', dirty = false;
        var all = JSON.parse(JSON.stringify(config.configs));
        function current() { return all[market.value][device]; }
        function rowDimensions() {
            var rows = [current().columns];
            if (current().second_row) { rows.push(current().second_columns); }
            if (config.body && current().second_row) { rows = rows.concat(current().extra_rows || []); }
            return rows;
        }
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
            current().blocks.push({ id: id, type: type, row: 0, column: 0, text: '', url: '', image_id: 0, button_style: 'text', icon: 'phone', enabled: true });
            if (type === 'collection' || (config.body && config.bodyTypes[type] === 'collection')) { Object.assign(current().blocks[current().blocks.length - 1], {collection_limit:8,collection_columns:device === 'mobile' ? 2 : 3,collection_scope:config.collectionKind === 'related_categories' ? 'related' : 'all',collection_parent:0,collection_summary:true}); }
            selected = id;
            changed();
            draw();
        }
        // Keep the block order stable when crossing columns or inserting in a different position.
        function relocate(id, targetRow, targetColumn, beforeId) {
            var rows = current().blocks;
            var index = rows.findIndex(function (b) { return b.id === id; });
            var available = rowDimensions()[targetRow];
            if (index < 0 || !available || targetColumn < 0 || targetColumn >= available.length || id === beforeId) { return; }
            var item = rows.splice(index, 1)[0];
            item.row = targetRow;
            item.column = targetColumn;
            var before = beforeId ? rows.findIndex(function (b) { return b.id === beforeId && (b.row || 0) === targetRow && b.column === targetColumn; }) : -1;
            if (before < 0) {
                var last = -1;
                rows.forEach(function (b, i) { if ((b.row || 0) === targetRow && b.column === targetColumn) { last = i; } });
                before = last + 1;
            }
            rows.splice(before, 0, item);
            selected = id;
            changed();
            draw();
        }
        function removeBlock(id) {
            var item = current().blocks.find(function (block) { return block.id === id; });
            if (!item) { return; }
            if (!window.confirm(ui('¿Eliminar el bloque «%s» del borrador?').replace('%s', function () { return labels[item.type]; }))) { return; }
            current().blocks = current().blocks.filter(function (block) { return block.id !== id; });
            if (selected === id) { selected = ''; }
            changed();
            draw();
        }
        function move(id, step) {
            var rows = current().blocks;
            var index = rows.findIndex(function (b) { return b.id === id; });
            var target = index + step;
            if (config.body && index >= 0) {
                var item = rows[index];
                var neighbors = rows.map(function (row, i) { return { row:row, index:i }; }).filter(function (entry) { return (entry.row.row || 0) === (item.row || 0) && entry.row.column === item.column; });
                var position = neighbors.findIndex(function (entry) { return entry.index === index; }) + step;
                if (position < 0 || position >= neighbors.length) { return; }
                target = neighbors[position].index;
            }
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
            current().blocks.forEach(function (b) { if (!b.row) { b.column = Math.min(b.column, n - 1); } });
            changed(); draw();
        }
        function setSecondColumns(count) {
            var n = Math.min(4, Math.max(1, count));
            var base = Math.floor(100 / n);
            current().second_columns = Array(n).fill(base);
            current().second_columns[n - 1] += 100 - base * n;
            current().blocks.forEach(function (b) { if (b.row === 1) { b.column = Math.min(b.column, n - 1); } });
            changed(); draw();
        }
        function renderWidths() {
            widths.replaceChildren();
            function renderWidthInputs(container, target, rowLabel) {
                container.replaceChildren();
                var dimensions = Array.isArray(target) ? target : current()[target];
                dimensions.forEach(function (w, i) {
                    var wrap = el('label', null, 'tct-header-width');
                    wrap.appendChild(el('span', ui('%1$s · Columna %2$d (%%)').replace('%1$s', rowLabel).replace('%2$d', i + 1).replace('%%', '%')));
                    var input = el('input');
                    input.type = 'number';
                    input.min = 10;
                    input.max = 100;
                    input.value = w;
                    input.addEventListener('change', function () {
                        var dimensions = Array.isArray(target) ? target : current()[target];
                        var n = dimensions.length;
                        if (n === 1) { input.value = 100; return; }
                        var next = Math.max(10, Math.min(100 - (n - 1) * 10, Math.round(Number(input.value)) || w));
                        var peer = i === n - 1 ? i - 1 : n - 1;
                        var diff = next - dimensions[i];
                        if (dimensions[peer] - diff < 10) { input.value = w; return; }
                        dimensions[peer] -= diff;
                        dimensions[i] = next;
                        changed(); draw();
                    });
                    wrap.appendChild(input);
                    container.appendChild(wrap);
                });
            }
            renderWidthInputs(widths, 'columns', ui('Fila 1'));
            renderWidthInputs(secondWidths, 'second_columns', ui('Fila 2'));
            if (config.body) {
                var extra = document.getElementById('tct-body-extra-rows');
                extra.replaceChildren();
                extra.appendChild(el('h3', config.bodyRowCount + ': ' + rowDimensions().length));
                (current().extra_rows || []).forEach(function (dimensions, index) {
                    var row = index + 2;
                    var group = el('div', null, 'tct-body-row-controls');
                    group.appendChild(el('strong', ui('Fila %d').replace('%d', row + 1)));
                    var label = el('label', ui('Columna'));
                    var count = el('select');
                    [1,2,3,4].forEach(function (n) {
                        var option = el('option', String(n)); option.value = n; option.selected = n === dimensions.length; count.appendChild(option);
                    });
                    count.addEventListener('change', function () {
                        var n = Number(count.value), base = Math.floor(100/n);
                        current().extra_rows[index] = Array(n).fill(base);
                        current().extra_rows[index][n-1] += 100-base*n;
                        current().blocks.forEach(function (block) { if (block.row === row) { block.column = Math.min(block.column,n-1); } });
                        changed(); draw();
                    });
                    label.appendChild(count); group.appendChild(label);
                    var inputs = el('div'); group.appendChild(inputs);
                    renderWidthInputs(inputs, dimensions, ui('Fila %d').replace('%d',row+1));
                    group.appendChild(btn(config.bodyRemoveRow, function () {
                        if (current().blocks.some(function (block) { return block.row === row; }) && !window.confirm(config.bodyRemoveConfirm)) { return; }
                        var previous = rowDimensions()[row-1];
                        current().blocks.forEach(function (block) {
                            if (block.row === row) { block.row = row-1; block.column = Math.min(block.column,previous.length-1); }
                            else if (block.row > row) { block.row--; }
                        });
                        current().extra_rows.splice(index,1);
                        changed(); draw();
                    }));
                    extra.appendChild(group);
                });
                var addRow = btn('+ ' + config.bodyAddRow, function () {
                    if (rowDimensions().length >= config.bodyMaxRows) { return; }
                    if (!current().second_row) { current().second_row = true; }
                    else { current().extra_rows = current().extra_rows || []; current().extra_rows.push([100]); }
                    changed(); draw();
                });
                addRow.disabled = rowDimensions().length >= config.bodyMaxRows;
                extra.appendChild(addRow);
            }
        }
        // Reused by all block types, both Header and Footer, desktop and mobile.
        var styleDialog = el('dialog', null, 'tct-style-dialog');
        styleDialog.setAttribute('aria-modal', 'true');
        document.body.appendChild(styleDialog);
        var styleStatus = null;
        function closeStyleModal() {
            if (typeof styleDialog.close === 'function' && styleDialog.open) { styleDialog.close(); }
            else { styleDialog.removeAttribute('open'); }
        }
        function openStyleModal(block) {
            var schema = config.styleSchema || {};
            var styleType = config.body ? config.bodyTypes[block.type] : block.type;
            var typeName = Object.keys(schema).find(function (name) {
                return (schema[name].blocks || []).indexOf(styleType) >= 0;
            });
            var definition = typeName ? schema[typeName] : null;
            var toggles = typeName && config.styleModel.types ? config.styleModel.types[typeName] : null;
            var properties = definition ? (definition.properties || {}) : {};
            var allowed = Object.keys(properties).filter(function (name) {
                var field = properties[name];
                return (config.body || (toggles && toggles.properties && toggles.properties[name] === true)) &&
                    (!field.blocks || field.blocks.indexOf(styleType) >= 0);
            });
            var working = JSON.parse(JSON.stringify(block.style || {}));
            styleDialog.replaceChildren();
            var heading = el('h2', (labels[block.type] || block.type) + ' · ' + block.id);
            heading.id = 'tct-style-dialog-title';
            styleDialog.setAttribute('aria-labelledby', heading.id);
            styleDialog.appendChild(heading);
            styleDialog.appendChild(el('p', (definition ? definition.label : block.type) + ' · ' +
                (message('styleBlock') || 'Elemento') + ': ' + block.id, 'description'));
            var alert = el('p', '', 'tct-style-feedback');
            alert.setAttribute('role', 'alert');

            if (!allowed.length) {
                styleDialog.appendChild(el('p', message('styleNoFields') || 'Habilita las propiedades en Estilos.', 'notice notice-warning inline'));
                var link = el('a', message('styleManageLink') || 'Abrir Gestor de estilos');
                link.href = config.styleSettingsUrl || '#';
                styleDialog.appendChild(link);
            }

            allowed.forEach(function (name) {
                var field = properties[name];
                var globals = (config.styleModel && config.styleModel.globals) || {};
                var general = globals[name];
                var individualized = working[name] !== undefined;
                var inherited = !field.instance_only && Array.isArray(working.inherit) &&
                    working.inherit.indexOf(name) >= 0 && !individualized;
                var group = el('div', null, 'tct-style-property');
                group.appendChild(el('strong', field.label));
                var state = el('small', '', 'tct-style-state');
                group.appendChild(state);
                var inheritToggle = null;
                if (!field.instance_only) {
                    var inheritLabel = el('label', null, 'tct-style-inherit');
                    inheritToggle = el('input');
                    inheritToggle.type = 'checkbox';
                    inheritToggle.checked = inherited;
                    inheritLabel.appendChild(inheritToggle);
                    inheritLabel.appendChild(el('span', message('styleInherit') || 'Usar valor general'));
                    group.appendChild(inheritLabel);
                }
                var wrap = el('label', null, 'tct-header-field');
                var input;
                if (field.type === 'select') {
                    input = el('select');
                    Object.keys(field.options || {}).forEach(function (value) {
                        var option = el('option', field.options[value]);
                        option.value = value;
                        input.appendChild(option);
                    });
                } else {
                    input = el('input');
                    input.type = field.type === 'color' ? 'color' : 'number';
                    ['min', 'max', 'step'].forEach(function (limit) {
                        if (field[limit] !== undefined) { input[limit] = String(field[limit]); }
                    });
                }
                var initial = individualized ? working[name] : (field.instance_only ? 'default' : general);
                input.value = String(initial);
                input.disabled = inherited;
                wrap.appendChild(input);
                if (field.unit) { wrap.appendChild(el('span', field.unit)); }
                group.appendChild(wrap);

                function refreshState() {
                    var custom = working[name] !== undefined;
                    var useGeneral = Array.isArray(working.inherit) && working.inherit.indexOf(name) >= 0 && !custom;
                    if (inheritToggle) { inheritToggle.checked = useGeneral; }
                    input.disabled = useGeneral;
                    state.textContent = ' · ' + (custom ? (message('styleCustom') || 'Valor personalizado') :
                        useGeneral ? (message('styleGeneral') || 'Valor general') : (message('styleNative') || 'Aspecto original'));
                }
                function withoutInheritance() {
                    working.inherit = (working.inherit || []).filter(function (key) { return key !== name; });
                }
                input.addEventListener(field.type === 'color' ? 'input' : 'change', function () {
                    var next = field.type === 'number' ? Number(input.value) : input.value;
                    if (field.type === 'number' && (input.value.trim() === '' || !Number.isFinite(next) ||
                        next < field.min || next > field.max ||
                        (Number(field.step) === 1 && !Number.isInteger(next)))) {
                        input.setCustomValidity(message('styleInvalid') || 'Valor fuera del intervalo permitido.');
                        input.reportValidity();
                        return;
                    }
                    input.setCustomValidity('');
                    working[name] = next;
                    withoutInheritance();
                    refreshState();
                });
                if (inheritToggle) {
                    inheritToggle.addEventListener('change', function () {
                        if (inheritToggle.checked) {
                            delete working[name];
                            withoutInheritance();
                            working.inherit.push(name);
                        } else {
                            withoutInheritance();
                            working[name] = field.type === 'number' ? Number(general) : general;
                            input.value = String(general);
                        }
                        refreshState();
                    });
                }
                var reset = btn(message('styleReset') || 'Quitar personalización', function () {
                    delete working[name];
                    withoutInheritance();
                    input.value = String(field.instance_only ? 'default' : general);
                    input.setCustomValidity('');
                    refreshState();
                });
                reset.classList.add('tct-style-reset');
                group.appendChild(reset);
                if (name === 'text_tag' && !config.body) {
                    group.appendChild(el('p', message('styleSemantic') || 'H1, H2 y H3 modifican la etiqueta HTML real.', 'description'));
                }
                refreshState();
                styleDialog.appendChild(group);
            });

            var actions = el('div', null, 'tct-style-actions');
            var cancel = btn(message('styleCancel') || 'Cancelar', closeStyleModal);
            actions.appendChild(cancel);
            if (allowed.length) {
                var accept = btn(config.body ? config.bodyAcceptStyle : (message('styleAccept') || 'Aceptar y guardar borrador'), function () {
                    if (styleDialog.querySelector(':invalid')) {
                        styleDialog.querySelector(':invalid').reportValidity();
                        return;
                    }
                    if (config.body) {
                        block.style = JSON.parse(JSON.stringify(working));
                        selected = block.id;
                        styleStatus = {id:block.id,text:config.bodyStylePending};
                        closeStyleModal(); changed(); draw();
                        return;
                    }
                    var selectedMarket = market.value;
                    var proposed = JSON.parse(JSON.stringify(all[selectedMarket]));
                    var target = proposed[device].blocks.find(function (item) { return item.id === block.id; });
                    if (!target || !config.styleSaveUrl || !config.styleSaveNonce) {
                        alert.textContent = message('styleSaveFailed') || 'No se pudieron guardar los estilos.';
                        return;
                    }
                    target.style = JSON.parse(JSON.stringify(working));
                    var body = new URLSearchParams({
                        action: 'tct_style_draft_save',
                        nonce: config.styleSaveNonce,
                        part: part,
                        market: selectedMarket,
                        draft_revision: (config.styleDraftRevisions || {})[selectedMarket] || '',
                        header_json: JSON.stringify(proposed)
                    });
                    accept.disabled = true;
                    cancel.disabled = true;
                    alert.textContent = message('styleSaving') || 'Guardando estilos…';
                    window.fetch(config.styleSaveUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                        body: body.toString()
                    }).then(function (response) {
                        return response.json().then(function (data) {
                            if (!response.ok || !data.success) {
                                throw new Error(data.data && data.data.message ? data.data.message : (message('styleSaveFailed') || 'Error al guardar.'));
                            }
                            return data.data;
                        });
                    }).then(function (result) {
                        all[selectedMarket] = proposed;
                        config.configs[selectedMarket] = JSON.parse(JSON.stringify(proposed));
                        config.styleDraftRevisions = config.styleDraftRevisions || {};
                        config.styleDraftRevisions[selectedMarket] = result.revision;
                        dirty = false;
                        selected = block.id;
                        styleStatus = { id: block.id, text: message('styleSaved') || result.message };
                        closeStyleModal();
                        draw();
                    }).catch(function (error) {
                        alert.textContent = error.message || (message('styleSaveFailed') || 'No se pudieron guardar los estilos.');
                        accept.disabled = false;
                        cancel.disabled = false;
                    });
                });
                accept.classList.add('button-primary');
                actions.appendChild(accept);
            }
            styleDialog.appendChild(alert);
            styleDialog.appendChild(actions);
            if (typeof styleDialog.showModal === 'function') { styleDialog.showModal(); }
            else { styleDialog.setAttribute('open', ''); }
        }

        function renderInspector() {
            inspector.replaceChildren();
            var b = current().blocks.find(function (item) { return item.id === selected; });
            if (!b) { inspector.appendChild(el('p', ui('Selecciona un bloque para configurarlo.'))); return; }
            inspector.appendChild(el('strong', labels[b.type]));
            var toggle = el('label', null, 'tct-header-field tct-header-check');
            var checked = el('input'); checked.type = 'checkbox'; checked.checked = b.enabled;
            checked.addEventListener('change', function () { b.enabled = checked.checked; changed(); draw(); });
            toggle.appendChild(checked); toggle.appendChild(el('span', ui('Visible')));
            inspector.appendChild(toggle);
            var rowLabel = el('label', null, 'tct-header-field');
            rowLabel.appendChild(el('span', ui('Fila')));
            var rowPick = el('select');
            rowDimensions().forEach(function (_dimensions, r) {
                var option = el('option', ui('Fila %d').replace('%d', r + 1));
                option.value = r;
                option.selected = r === (b.row || 0);
                rowPick.appendChild(option);
            });
            rowPick.addEventListener('change', function () { relocate(b.id, Number(rowPick.value), 0, null); });
            rowLabel.appendChild(rowPick);
            inspector.appendChild(rowLabel);
            var col = el('label', null, 'tct-header-field');
            col.appendChild(el('span', ui('Columna')));
            var pick = el('select');
            (rowDimensions()[b.row || 0] || current().columns).forEach(function (_w, i) {
                var option = el('option', String(i + 1)); option.value = i; option.selected = i === b.column; pick.appendChild(option);
            });
            pick.addEventListener('change', function () { relocate(b.id, b.row || 0, Number(pick.value), null); });
            col.appendChild(pick); inspector.appendChild(col);
            if (b.type === 'body_purchase') {
                inspector.appendChild(field(ui('Texto'), b.text, function (v) { b.text = v; }));
            }
            if (['title', 'tagline', 'button', 'links', 'phone', 'email'].indexOf(b.type) >= 0) {
                inspector.appendChild(field(ui('Texto'), b.text, function (v) { b.text = v; }));
            }
            if (b.type === 'collection' || (config.body && config.bodyTypes[b.type] === 'collection')) {
                inspector.appendChild(field(ui('Título del listado'), b.text, function (v) { b.text = v; }));
                function selectCollection(label, key, options, fallback) {
                    var wrap = el('label', null, 'tct-header-field');
                    wrap.appendChild(el('span', label));
                    var input = el('select');
                    options.forEach(function (item) { var option = el('option', item[1]); option.value = item[0]; option.selected = String(b[key] || fallback) === String(item[0]); input.appendChild(option); });
                    input.addEventListener('change', function () { b[key] = typeof fallback === 'number' ? Number(input.value) : input.value; changed(); draw(); });
                    wrap.appendChild(input);
                    inspector.appendChild(wrap);
                }
                selectCollection(ui('Máximo de elementos'), 'collection_limit', [1,2,3,4,6,8,12,16,24].map(function (n) { return [n,String(n)]; }), 8);
                selectCollection(ui('Columnas de tarjetas'), 'collection_columns', [1,2,3,4].map(function (n) { return [n,String(n)]; }), 3);
                if (!config.body && ['preferences','amazon','vevor'].indexOf(config.collectionKind) < 0) {
                    selectCollection(ui('Origen del listado'), 'collection_scope', [['all',ui('Todos los del mercado')],['related',ui('Relacionados con la página')],['parent',ui('Relacionados con un ID concreto')]], 'all');
                    if (b.collection_scope === 'parent') { inspector.appendChild(field(ui('ID del elemento padre'), b.collection_parent, function (v) { b.collection_parent = Math.max(0, Number(v) || 0); }, 'number')); }
                }
                if (['amazon','vevor','preferences'].indexOf(config.collectionKind) < 0) {
                    var summary = el('label', null, 'tct-header-check');
                    var summaryInput = el('input'); summaryInput.type = 'checkbox'; summaryInput.checked = b.collection_summary !== false;
                    summaryInput.addEventListener('change', function () { b.collection_summary = summaryInput.checked; changed(); });
                    summary.appendChild(summaryInput); summary.appendChild(el('span',ui('Mostrar descripción'))); inspector.appendChild(summary);
                }
                inspector.appendChild(el('p', ui('Si no hay datos válidos, el listado no se muestra en la web.'), 'description'));
            }
            if (b.type === 'shortcode') {
                var codeLabel = el('label', null, 'tct-header-field');
                codeLabel.appendChild(el('span', message('shortcodeField')));
                var codeInput = el('input');
                codeInput.type = 'text';
                codeInput.maxLength = 600;
                codeInput.placeholder = '[nombre_shortcode atributo="valor"]';
                codeInput.value = b.text || '';
                codeLabel.appendChild(codeInput);
                inspector.appendChild(codeLabel);
                var hint = el('p', null, 'description');
                inspector.appendChild(hint);
                function updateShortcodeStatus() {
                    var value = (codeInput.value || '').trim();
                    var match = /^\[([A-Za-z][A-Za-z0-9_-]{0,63})(?:[ \t]+[^\[\]<>]{1,512})?[ \t]*\/?\]$/.exec(value);
                    if (!value) {
                        hint.textContent = message('shortcodeEmpty');
                    } else if (!match) {
                        hint.textContent = message('shortcodeInvalid');
                    } else if ((config.registeredShortcodes || []).indexOf(match[1]) < 0) {
                        hint.textContent = message('shortcodeUnavailable').replace('%s', match[1]);
                    } else {
                        hint.textContent = message('shortcodeAvailable');
                    }
                }
                codeInput.addEventListener('input', function () {
                    b.text = codeInput.value;
                    updateShortcodeStatus();
                    changed();
                });
                updateShortcodeStatus();
                inspector.appendChild(el('p', message('shortcodeExample'), 'description'));
            }
            if (b.type === 'text') {
                var freeLabel = el('label', null, 'tct-header-field');
                freeLabel.appendChild(el('span', ui('Texto libre (varias líneas)')));
                var textarea = el('textarea');
                textarea.rows = 4;
                textarea.maxLength = 500;
                textarea.value = b.text || '';
                textarea.addEventListener('input', function () { b.text = textarea.value; changed(); });
                freeLabel.appendChild(textarea);
                inspector.appendChild(freeLabel);
            }
            if (['button', 'links', 'image', 'logo', 'text'].indexOf(b.type) >= 0) {
                inspector.appendChild(field(ui('Enlace (URL)'), b.url, function (v) { b.url = v; }, 'url'));
            }
            if (b.type === 'button' && !config.body) {
                var styleLabel = el('label', null, 'tct-header-field');
                styleLabel.appendChild(el('span', ui('Presentación del botón')));
                var styleSelect = el('select');
                [
                    ['text', ui('Texto')], ['icon', ui('Solo icono')], ['icon_text', ui('Icono y texto')],
                    ['image', ui('Solo imagen')], ['image_text', ui('Imagen y texto')]
                ].forEach(function (item) {
                    var option = el('option', item[1]); option.value = item[0];
                    option.selected = item[0] === (b.button_style || 'text');
                    styleSelect.appendChild(option);
                });
                styleSelect.addEventListener('change', function () { b.button_style = styleSelect.value; changed(); draw(); });
                styleLabel.appendChild(styleSelect);
                inspector.appendChild(styleLabel);
                if (['icon', 'icon_text'].indexOf(b.button_style) >= 0) {
                    var iconLabel = el('label', null, 'tct-header-field');
                    iconLabel.appendChild(el('span', ui('Icono del botón')));
                    var iconSelect = el('select');
                    Object.keys(iconOptions).forEach(function (key) {
                        var option = el('option', iconOptions[key]); option.value = key;
                        option.selected = key === (b.icon || 'phone');
                        iconSelect.appendChild(option);
                    });
                    iconSelect.addEventListener('change', function () { b.icon = iconSelect.value; changed(); drawPreview(); });
                    iconLabel.appendChild(iconSelect);
                    inspector.appendChild(iconLabel);
                }
            }
            if (b.type === 'phone') { inspector.appendChild(el('p', ui('Escribe el teléfono con prefijo, por ejemplo +34. El bloque no utiliza datos de ninguna tienda concreta.'))); }
            if (b.type === 'email') { inspector.appendChild(el('p', ui('Introduce la dirección de correo electrónico que debe mostrarse.'))); }
            if (b.type === 'image' || b.type === 'logo' || (b.type === 'button' && ['image', 'image_text'].indexOf(b.button_style) >= 0)) {
                var mediaHint = el('p', ui('Elige una imagen existente o súbela a la biblioteca de medios.'));
                inspector.appendChild(mediaHint);
                var imageSelect = btn(ui('Seleccionar o subir imagen'), function () {
                    if (!window.wp || !window.wp.media) {
                        inspector.appendChild(el('p', ui('No se ha podido abrir la biblioteca de medios. Recarga la página.'), 'notice notice-error'));
                        return;
                    }
                    var frame = window.wp.media({
                        title: ui('Logotipo e imágenes de cabecera'),
                        button: { text: ui('Usar esta imagen') },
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
                    inspector.appendChild(el('p', ui('Imagen seleccionada (ID %d).').replace('%d', b.image_id)));
                    inspector.appendChild(btn(ui('Quitar imagen'), function () {
                        b.image_id = 0;
                        changed(); draw();
                    }));
                } else {
                    inspector.appendChild(el('p', b.type === 'logo' ? ui('Sin imagen seleccionada. El logotipo mostrará el nombre de la tienda.') : ui('Sin imagen seleccionada.')));
                }
            }
            if (b.type === 'search') { inspector.appendChild(el('p', ui('Buscador básico (vista previa). La selección entre básico y Dependiente se configurará en otra fase.'))); }
            if (b.type === 'menu') {
                var menuLabel = el('label', null, 'tct-header-field');
                menuLabel.appendChild(el('span', ui('Menú de WordPress')));
                var menus = el('select');
                var none = el('option', ui('Menú predeterminado')); none.value = ''; menus.appendChild(none);
                (config.menus || []).forEach(function (m) {
                    var opt = el('option', m.name); opt.value = m.id; opt.selected = String(m.id) === b.text; menus.appendChild(opt);
                });
                menus.addEventListener('change', function () { b.text = menus.value; changed(); });
                menuLabel.appendChild(menus); inspector.appendChild(menuLabel);
            }


            // The inspector keeps content controls separate from the shared, ID-scoped style dialog.
            var styleButton = btn('⚙ ' + (message('styleLabel') || 'Estilo'), function () {
                openStyleModal(b);
            }, message('styleGear') || 'Editar estilo del elemento');
            styleButton.classList.add('tct-style-open');
            inspector.appendChild(styleButton);
            if (styleStatus && selected === styleStatus.id) {
                inspector.appendChild(el('p', styleStatus.text, 'notice notice-success inline'));
            }
            inspector.appendChild(btn(ui('Eliminar bloque'), function () { removeBlock(b.id); }));
        }
        function renderBlocks() {
            blocks.replaceChildren();
            function makeRow(rowNumber, dimensions) {
                var group = el('section', null, 'tct-header-editor-row');
                group.appendChild(el('h4', ui('Fila %d').replace('%d', rowNumber + 1)));
                var layout = el('div', null, 'tct-header-columns');
                dimensions.forEach(function (width, index) {
                    var column = el('section', null, 'tct-header-column');
                    column.style.flex = width + ' 1 0';
                    column.appendChild(el('h4', ui('Columna %d · Arrastra bloques aquí').replace('%d', index + 1)));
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
                        relocate(id, rowNumber, index, target && target.dataset.block !== id ? target.dataset.block : null);
                    });
                    current().blocks.filter(function (b) { return (b.row || 0) === rowNumber && b.column === index; }).forEach(function (b) {
                        var block = el('div', null, 'tct-header-block' + (b.id === selected ? ' is-selected' : '') + (!b.enabled ? ' is-disabled' : ''));
                        block.dataset.block = b.id;
                        block.draggable = true;
                        block.setAttribute('aria-label', ui('%s. Arrastra para mover entre filas y columnas o usa los selectores.').replace('%s', function () { return labels[b.type]; }));
                        block.addEventListener('dragstart', function (event) {
                            event.dataTransfer.setData('text/plain', b.id);
                            event.dataTransfer.effectAllowed = 'move';
                        });
                        block.appendChild(el('span', '⠿', 'tct-header-grip'));
                        block.appendChild(btn(labels[b.type], function () { selected = b.id; draw(); }, ui('Editar %s').replace('%s', function () { return labels[b.type]; })));
                        // Always offer the gear, even if the shop disabled all fields for this type.
                        var gear = btn('⚙', function () {
                            selected = b.id;
                            renderInspector();
                            openStyleModal(b);
                        }, message('styleGear') || 'Editar estilo del elemento');
                        gear.classList.add('tct-style-gear');
                        gear.setAttribute('aria-label', (message('styleGear') || 'Editar estilo del elemento') + ': ' + (labels[b.type] || b.type) + ' (' + b.id + ')');
                        block.appendChild(gear);
                        block.appendChild(btn('↑', function () { move(b.id, -1); }, ui('Subir')));
                        block.appendChild(btn('↓', function () { move(b.id, 1); }, ui('Bajar')));
                        block.appendChild(btn('×', function () { removeBlock(b.id); }, ui('Eliminar %s').replace('%s', function () { return labels[b.type]; })));
                        column.appendChild(block);
                    });
                    layout.appendChild(column);
                });
                group.appendChild(layout);
                return group;
            }
            blocks.appendChild(makeRow(0, current().columns));
            if (current().second_row) {
                if (current().separator_enabled) {
                    var divider = el('div', null, 'tct-header-divider');
                    divider.style.borderColor = current().separator_color || '#ffffff';
                    divider.setAttribute('aria-label', ui('Separador entre filas'));
                    blocks.appendChild(divider);
                }
                blocks.appendChild(makeRow(1, current().second_columns));
                if (config.body) { (current().extra_rows || []).forEach(function (dimensions,i) { blocks.appendChild(makeRow(i+2, dimensions)); }); }
            }
        }
        // Body preview is deliberately structural: no shortcode, product query or
        // live PHP execution. All labels and text are DOM text, not HTML.
        function drawBodyPreview() {
            var target = document.getElementById('tct-body-preview');
            if (!target) { return; }
            target.replaceChildren();
            target.className = 'tct-body-preview tct-body-palette-' + current().palette;
            target.style.maxWidth = device === 'mobile' ? '390px' : '100%';
            var css = {text_color:'color',background_color:'backgroundColor',font_size:'fontSize',font_family:'fontFamily',
                font_weight:'fontWeight',font_style:'fontStyle',text_decoration:'textDecoration',line_height:'lineHeight',
                text_align:'textAlign',border_color:'borderColor',border_width:'borderWidth',border_radius:'borderRadius',
                padding_x:'paddingInline',padding_y:'paddingBlock',image_width:'width',image_height:'height',
                object_fit:'objectFit',opacity:'opacity',spacer_width:'width',spacer_height:'height'};
            var pixels = ['font_size','border_width','border_radius','padding_x','padding_y','image_width','image_height','spacer_width','spacer_height'];
            rowDimensions().forEach(function (dimensions,rowIndex) {
                var row = el('div',null,'tct-body-preview-row');
                dimensions.forEach(function (width,index) {
                    var column = el('div',null,'tct-body-preview-column');
                    column.style.flex = width + ' 1 0';
                    current().blocks.filter(function (block) { return block.enabled && (block.row || 0) === rowIndex && block.column === index; }).forEach(function (block) {
                        var family = config.bodyTypes[block.type], style = Object.assign({},block.style || {});
                        (style.inherit || []).forEach(function (key) { if (style[key] === undefined) { style[key] = (config.styleModel.globals || {})[key]; } });
                        var node = el('div',block.text || labels[block.type],'tct-body-preview-block tct-body-preview-' + (family === 'collection' ? 'form' : family));
                        Object.keys(css).forEach(function (key) {
                            if (style[key] !== undefined) { node.style[css[key]] = String(style[key]) + (pixels.indexOf(key) >= 0 ? 'px' : ''); }
                        });
                        if (style.border_width > 0) { node.style.borderStyle = 'solid'; }
                        if (family === 'spacer') { node.style.visibility = 'hidden'; }
                        column.appendChild(node);
                    });
                    row.appendChild(column);
                });
                target.appendChild(row);
            });
        }
        function auditEnvelope() {
            return {
                schema_version: 1,
                plugin_version: config.version || '',
                component: part,
                market: market.value,
                scope: 'draft',
                route: config.body && config.exchange ? config.exchange.route : undefined,
                configuration: all[market.value]
            };
        }
        function setAuditState(state, text) {
            if (audit) { audit.dataset.state = state; }
            if (auditStatus) { auditStatus.textContent = text; }
            auditReady = state === 'ready';
            document.querySelectorAll('[data-tct-audit-copy="html"], [data-tct-audit-download="html"]').forEach(function (button) {
                button.disabled = !auditReady;
            });
        }
        function previewDevice() {
            if (!preview || !livePreview) { return; }
            preview.dataset.previewDevice = device;
            livePreview.style.width = device === 'mobile' ? '390px' : '1100px';
            livePreview.title = message(device === 'mobile' ? 'previewMobile' : 'previewDesktop');
        }
        // Clear obsolete output before a new request: neither audit nor preview may show an older draft as current.
        function drawPreview(force) {
            if (config.body) {
                drawBodyPreview();
                if (auditJson) { auditJson.value = JSON.stringify(auditEnvelope(), null, 2); }
                return;
            }
            previewDevice();
            var json = JSON.stringify(all[market.value]);
            var key = market.value + '\n' + json;
            if (key === auditKey && !force) { return; }
            auditKey = key;
            var sequence = ++auditSequence;
            window.clearTimeout(auditTimer);
            if (auditController) { auditController.abort(); }
            if (auditJson) { auditJson.value = JSON.stringify(auditEnvelope(), null, 2); }
            if (auditHtml) { auditHtml.value = ''; }
            if (livePreview) { livePreview.removeAttribute('srcdoc'); livePreview.hidden = true; }
            if (copyStatus) { copyStatus.textContent = ''; }
            setAuditState('pending', message('auditPending'));
            if (!config.auditUrl || !config.auditNonce || !window.fetch) {
                setAuditState('error', message('auditUnavailable'));
                return;
            }
            auditTimer = window.setTimeout(function () {
                var data = new URLSearchParams();
                data.set('action', 'tct_' + part + '_audit');
                data.set('nonce', config.auditNonce);
                data.set('market', market.value);
                data.set('header_json', json);
                auditController = typeof AbortController !== 'undefined' ? new AbortController() : null;
                var options = {
                    method: 'POST', credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: data.toString()
                };
                if (auditController) { options.signal = auditController.signal; }
                fetch(config.auditUrl, options).then(function (response) {
                    if (!response.ok) { throw new Error('audit_http'); }
                    return response.json();
                }).then(function (response) {
                    if (sequence !== auditSequence) { return; }
                    if (!response || !response.success || !response.data ||
                        typeof response.data.json !== 'string' || typeof response.data.html !== 'string' ||
                        typeof response.data.preview !== 'string') {
                        throw new Error('audit_invalid');
                    }
                    if (auditJson) { auditJson.value = response.data.json; }
                    if (auditHtml) { auditHtml.value = response.data.html; }
                    if (livePreview) {
                        livePreview.setAttribute('sandbox', '');
                        livePreview.setAttribute('referrerpolicy', 'no-referrer');
                        livePreview.srcdoc = response.data.preview;
                        livePreview.hidden = false;
                    }
                    setAuditState('ready', message('auditReady'));
                }).catch(function (error) {
                    if (sequence !== auditSequence || error.name === 'AbortError') { return; }
                    setAuditState('error', message('auditError'));
                });
            }, 500);
        }
        function auditContent(format) {
            if (format === 'html') { return auditReady && auditHtml ? auditHtml.value : ''; }
            return format === 'json' && auditJson ? auditJson.value : '';
        }
        function selectAuditText(format) {
            var field = format === 'html' ? auditHtml : auditJson;
            if (!field) { return; }
            // Make the source visible when the audit is placed in a collapsed details panel.
            var details = field.closest('details');
            if (details) { details.open = true; }
            field.focus();
            field.select();
            if (copyStatus) { copyStatus.textContent = message('auditSelectToCopy'); }
        }
        document.querySelectorAll('[data-tct-audit-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                var format = button.dataset.tctAuditCopy;
                var text = auditContent(format);
                if (!text) { return; }
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(function () {
                        if (copyStatus) { copyStatus.textContent = message('auditCopied'); }
                    }).catch(function () { selectAuditText(format); });
                } else { selectAuditText(format); }
            });
        });
        document.querySelectorAll('[data-tct-audit-download]').forEach(function (button) {
            button.addEventListener('click', function () {
                var format = button.dataset.tctAuditDownload;
                var text = auditContent(format);
                if (!text) { return; }
                var blob = new Blob([text], { type: format === 'html' ? 'text/html;charset=utf-8' : 'application/json;charset=utf-8' });
                var url = URL.createObjectURL(blob);
                var link = document.createElement('a');
                link.href = url;
                link.download = 'taxocommerce-' + part + '-' + market.value.toLowerCase() + '-draft.' + format;
                document.body.appendChild(link);
                link.click();
                link.remove();
                window.setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
                if (copyStatus) { copyStatus.textContent = message('auditDownloaded'); }
            });
        });
        var refresh = document.getElementById('tct-header-audit-refresh');
        if (refresh) { refresh.addEventListener('click', function () { drawPreview(true); }); }
        function publicationState() {
            var state = config.publications && config.publications[market.value] ? config.publications[market.value] : {};
            ['tct-header-revision', 'tct-header-published-revision'].forEach(function (id) {
                var field = document.getElementById(id);
                if (field) { field.value = state.revision || ''; }
            });
            ['tct-body-publication-revision','tct-body-action-revision'].forEach(function (id) { var field = document.getElementById(id); if (field) { field.value = state.bodyRevision || ''; } });
            var publishedMarket = document.getElementById('tct-header-published-market');
            if (publishedMarket) { publishedMarket.value = market.value; }
            var status = document.getElementById('tct-header-publication-status');
            if (status) {
                if (config.body) {
                    status.textContent = state.active ? (state.policiesEnabled ? config.bodyActive : config.bodySuspended) : config.bodyInactive;
                    if (state.active && config.bodyCanPublish) {
                        status.textContent += ' · ' + config.exchange.route + ' / ' + market.value + ' · ' + (state.bodyRoute || 'unknown') + ' · ' + (state.bodySource || 'unknown');
                    }
                }
                else status.textContent = message(config.complement ? (state.active ? (state.policiesEnabled ? 'complementActive' : 'complementSuspended') : 'complementNone') : (state.active ? (state.policiesEnabled ? 'publicationActive' : 'publicationSuspended') : 'publicationNone'));
            }
            var restore = document.getElementById('tct-header-restore');
            var disable = document.getElementById('tct-header-disable');
            if (restore) { restore.hidden = !state.hasPrevious; }
            if (disable) { disable.hidden = !state.active; }
            var actions = document.getElementById('tct-header-publication-actions');
            if (actions) { actions.hidden = !state.hasPrevious && !state.active; }
        }
        var exchange = config.exchange;
        var exchangeFile = document.getElementById('tct-exchange-file');
        var exchangeStatus = document.getElementById('tct-exchange-status');
        var exchangeKind = part, exchangeBusy = false;
        function exchangeDefinition(component, scope, configuration) {
            var value = {schema_version:1,plugin_version:config.version,component:component,market:market.value,scope:scope,configuration:configuration};
            if (config.body) { value.route = exchange.route; }
            return value;
        }
        function exchangeDownload(component, scope, data) {
            var blob = new Blob([JSON.stringify(exchangeDefinition(component,scope,data),null,2)],{type:'application/json;charset=utf-8'});
            var url = URL.createObjectURL(blob), link = document.createElement('a');
            link.href = url; link.download = 'taxocommerce-' + component + '-' + market.value.toLowerCase() + '-' + scope + '.json';
            document.body.appendChild(link); link.click(); link.remove();
            window.setTimeout(function () { URL.revokeObjectURL(url); },1000);
        }
        function exchangeButtons() {
            if (!exchange) { return; }
            var saved = exchange.published[market.value];
            var published = document.getElementById('tct-exchange-published');
            var whole = document.getElementById('tct-exchange-published-all');
            if (published) { published.disabled = exchangeBusy || !saved || (config.body && !saved.body); }
            if (whole) { whole.disabled = exchangeBusy || !saved || !saved.header || !saved.body || !saved.footer; }
        }
        function exchangeClick(id, handler) {
            var button = document.getElementById(id);
            if (button) { button.addEventListener('click',handler); }
        }
        if (exchange && exchangeFile) {
            exchangeClick('tct-exchange-import',function () { if (!exchangeBusy) { exchangeKind = part; exchangeFile.click(); } });
            exchangeClick('tct-exchange-import-all',function () { if (!exchangeBusy) { exchangeKind = 'template'; exchangeFile.click(); } });
            exchangeClick('tct-exchange-download-all',function () {
                var bundle = JSON.parse(JSON.stringify(exchange.bundles[market.value]));
                bundle.body = all[market.value];
                exchangeDownload('template','draft',bundle);
            });
            exchangeClick('tct-exchange-published',function () {
                var saved = exchange.published[market.value];
                exchangeDownload(part,'published',config.body ? saved.body : saved);
            });
            exchangeClick('tct-exchange-published-all',function () { exchangeDownload('template','published',exchange.published[market.value]); });
            exchangeFile.addEventListener('change',function () {
                var file = exchangeFile.files[0], targetMarket = market.value, kind = exchangeKind;
                exchangeFile.value = '';
                if (!file || exchangeBusy) { return; }
                if (file.size > 1572864) { exchangeStatus.textContent = exchange.invalid; return; }
                if (!window.confirm(exchange.confirm)) { return; }
                exchangeBusy = true; exchangeButtons();
                // The selected market and component are immutable during validation.
                market.disabled = true;
                var revision = exchange.revisions[targetMarket] || '';
                file.text().then(function (json) {
                    var data = new URLSearchParams({action:'tct_template_exchange',nonce:exchange.nonce,component:kind,market:targetMarket,design_id:exchange.design,revision:revision,json:json});
                    return fetch(exchange.url,{method:'POST',credentials:'same-origin',body:data});
                }).then(function (response) { return response.json(); }).then(function (response) {
                    if (!response || !response.success || !response.data || !response.data.configuration) { throw new Error(response && response.data && response.data.message || exchange.invalid); }
                    if (kind === 'template') { window.location.reload(); return; }
                    all[targetMarket] = response.data.configuration;
                    selected = ''; dirty = true; auditKey = ''; draw();
                    exchangeStatus.textContent = exchange.loaded;
                }).catch(function (error) { exchangeStatus.textContent = error.message || exchange.invalid; }).finally(function () {
                    exchangeBusy = false; market.disabled = false; exchangeButtons();
                });
            });
        }
        function draw() {
            publicationState();
            exchangeButtons();
            columnsInput.value = String(current().columns.length);
            paletteInput.value = current().palette;
            secondRowInput.checked = !!current().second_row;
            secondSettings.hidden = !current().second_row;
            secondColumnsInput.value = String(current().second_columns.length);
            separatorInput.checked = !!current().separator_enabled;
            separatorColorInput.value = current().separator_color || '#ffffff';
            document.querySelectorAll('[data-device]').forEach(function (button) {
                button.classList.toggle('button-primary', device === button.dataset.device);
                button.setAttribute('aria-pressed', String(device === button.dataset.device));
            });
            if (preferencesApproved) { preferencesApproved.checked = all[market.value].desktop.preferences_approved === true && all[market.value].mobile.preferences_approved === true; }
            renderWidths(); renderBlocks(); renderInspector(); drawPreview();
        }
        Object.keys(labels).forEach(function (type) { library.appendChild(btn('+ ' + labels[type], function () { add(type); })); });
        if (preferencesApproved) { preferencesApproved.addEventListener('change', function () { all[market.value].desktop.preferences_approved = preferencesApproved.checked; all[market.value].mobile.preferences_approved = preferencesApproved.checked; changed(); }); }
        columnsInput.addEventListener('change', function () { setColumns(Number(columnsInput.value)); });
        secondRowInput.addEventListener('change', function () {
            if (!secondRowInput.checked && current().blocks.some(function (b) { return b.row >= 1; })) {
                if (!window.confirm(ui('Los bloques de la segunda fila pasarán a la primera. ¿Continuar?'))) {
                    secondRowInput.checked = true; return;
                }
                current().blocks.forEach(function (b) {
                    if (b.row >= 1) { b.row = 0; b.column = Math.min(b.column, current().columns.length - 1); }
                });
            }
            current().second_row = secondRowInput.checked;
            if (!current().second_row) { current().separator_enabled = false; if (config.body) { current().extra_rows = []; } }
            changed(); draw();
        });
        secondColumnsInput.addEventListener('change', function () { setSecondColumns(Number(secondColumnsInput.value)); });
        separatorInput.addEventListener('change', function () { current().separator_enabled = separatorInput.checked; changed(); draw(); });
        separatorColorInput.addEventListener('input', function () { current().separator_color = separatorColorInput.value; changed(); drawPreview(); renderBlocks(); });
        paletteInput.addEventListener('change', function () { current().palette = paletteInput.value; changed(); draw(); });
        document.querySelectorAll('[data-device]').forEach(function (button) {
            button.addEventListener('click', function () { switchDevice(button.dataset.device); });
        });
        market.addEventListener('change', function () {
            var previousMarket = market.dataset.previous || 'ES';
            if (dirty) {
                if (!window.confirm(ui('Hay cambios sin guardar. ¿Descartarlos?'))) {
                    market.value = previousMarket; return;
                }
                all[previousMarket] = JSON.parse(JSON.stringify(config.configs[previousMarket]));
            }
            market.dataset.previous = market.value;
            selected = ''; dirty = false; draw();
        });
        market.dataset.previous = market.value;
        root.addEventListener('submit', function (event) {
            if (exchangeBusy) { event.preventDefault(); return; }
            var submitter = event.submitter;
            if (submitter && submitter.name === 'header_operation' && submitter.value === 'publish') {
                var marketName = market.options[market.selectedIndex].text;
                if (!window.confirm(config.body ? config.bodyPublishConfirm : (config.complement ? message('complementPublishConfirm').replace('%s', marketName) : message('publishConfirm').replace('%s', marketName)))) {
                    event.preventDefault();
                    return;
                }
            }
            document.getElementById('tct-header-json').value = JSON.stringify(all[market.value]);
        });
        var publicationActions = document.getElementById('tct-header-publication-actions');
        if (publicationActions) {
            publicationActions.addEventListener('submit', function (event) {
                var operation = event.submitter ? event.submitter.value : '';
                if (operation !== 'restore' && operation !== 'disable') {
                    event.preventDefault();
                    return;
                }
                var confirmation = config.body ? (operation === 'restore' ? config.bodyRestoreConfirm : config.bodyDisableConfirm) : message(config.complement ? (operation === 'restore' ? 'complementRestoreConfirm' : 'complementDisableConfirm') : (operation === 'restore' ? 'restoreConfirm' : 'disableConfirm'));
                if (dirty) { confirmation += '\n\n' + message('unsavedActionConfirm'); }
                if (!window.confirm(confirmation)) { event.preventDefault(); }
            });
        }
        draw();
    });
}());

