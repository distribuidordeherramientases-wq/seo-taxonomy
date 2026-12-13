/* Native menu additions; no front-end scripts or monolith dependency. */
(function () {
    'use strict';
    if (typeof tcMenuEditor === 'undefined') { return; }
    document.querySelectorAll('.tc-menu-picker').forEach(function (form) {
        var list = form.querySelector('.tc-menu-checklist');
        var pool = form.querySelector('.tc-menu-selection');
        var search = form.querySelector('.tc-menu-search');
        var pager = form.querySelector('.tc-menu-pages');
        var selectAll = form.querySelector('[data-select-all]');
        var selected = new Map();
        var mode = 'recent', page = 1, more = false, timer, controller, sequence = 0;
        list.querySelectorAll('input[type=checkbox]').forEach(function (box) { box.removeAttribute('name'); });
        function saveSelection() {
            pool.replaceChildren();
            selected.forEach(function (_, id) {
                var hidden = document.createElement('input');
                hidden.type = 'hidden'; hidden.name = 'object_ids[]'; hidden.value = id; pool.appendChild(hidden);
            });
            var boxes = Array.from(list.querySelectorAll('input[type=checkbox]'));
            var count = boxes.filter(function (box) { return box.checked; }).length;
            selectAll.checked = boxes.length > 0 && boxes.length === count;
            selectAll.indeterminate = count > 0 && count < boxes.length;
        }
        list.addEventListener('change', function (event) {
            var box = event.target;
            if (box.matches('input[type=checkbox]')) {
                if (box.checked) { selected.set(box.value, true); } else { selected.delete(box.value); }
                saveSelection();
            }
        });
        selectAll.addEventListener('change', function () {
            list.querySelectorAll('input[type=checkbox]').forEach(function (box) {
                box.checked = selectAll.checked;
                if (box.checked) { selected.set(box.value, true); } else { selected.delete(box.value); }
            });
            saveSelection();
        });
        function load() {
            if (controller) { controller.abort(); }
            controller = new AbortController();
            var current = ++sequence;
            list.textContent = tcMenuEditor.loading;
            list.setAttribute('aria-busy', 'true'); pager.hidden = true;
            var params = new URLSearchParams({action: tcMenuEditor.action, nonce: tcMenuEditor.nonce,
                type: form.dataset.type, tc_country: tcMenuEditor.country, tc_tab: tcMenuEditor.tab, mode: mode, list_page: String(page), needle: search.querySelector('input').value});
            fetch(tcMenuEditor.url, {method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'}, body: params.toString(), signal: controller.signal})
                .then(function (response) { if (!response.ok) { throw new Error('HTTP'); } return response.json(); })
                .then(function (response) {
                    if (current !== sequence) { return; }
                    if (!response.success || !response.data || !Array.isArray(response.data.items)) { throw new Error('Response'); }
                    list.replaceChildren();
                    response.data.items.forEach(function (item) {
                        var label = document.createElement('label'); var box = document.createElement('input');
                        box.type = 'checkbox'; box.value = String(item.id); box.checked = selected.has(box.value);
                        label.appendChild(box); label.appendChild(document.createTextNode(' ' + item.title)); list.appendChild(label);
                    });
                    if (!response.data.items.length) { list.textContent = tcMenuEditor.empty; }
                    more = !!response.data.more;
                    pager.hidden = mode === 'recent';
                    pager.querySelector('span').textContent = tcMenuEditor.page + ' ' + page;
                    pager.querySelector('[data-direction="-1"]').disabled = page <= 1;
                    pager.querySelector('[data-direction="1"]').disabled = !more;
                    saveSelection();
                })
                .catch(function (error) { if (error.name !== 'AbortError' && current === sequence) { list.textContent = tcMenuEditor.error; } })
                .finally(function () { if (current === sequence) { list.removeAttribute('aria-busy'); } });
        }
        form.querySelectorAll('[data-mode]').forEach(function (button) {
            button.addEventListener('click', function () {
                mode = button.dataset.mode; page = 1;
                form.querySelectorAll('[data-mode]').forEach(function (tab) { tab.setAttribute('aria-pressed', tab === button ? 'true' : 'false'); });
                search.hidden = mode !== 'search';
                if (mode === 'search') { search.querySelector('input').focus(); }
                load();
            });
        });
        search.querySelector('input').addEventListener('input', function () { clearTimeout(timer); page = 1; timer = setTimeout(load, 250); });
        search.querySelector('input').addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); clearTimeout(timer); page = 1; load(); } });
        pager.querySelectorAll('button').forEach(function (button) { button.addEventListener('click', function () { page = Math.max(1, page + Number(button.dataset.direction)); load(); }); });
    });
    document.querySelectorAll('[data-tc-menu-location]').forEach(function (select) {
        select.addEventListener('change', function () {
            document.querySelectorAll('[data-tc-menu-location]').forEach(function (other) { other.value = select.value; });
        });
    });
    var saveForm = document.getElementById('tc-menu-save-form');
    if (saveForm) {
        var unsaved = document.querySelector('[data-tc-menu-unsaved]');
        function markDirty() { if (unsaved) { unsaved.hidden = false; } }
        document.querySelectorAll('[form="tc-menu-save-form"]').forEach(function (field) {
            field.addEventListener('input', markDirty);
            field.addEventListener('change', markDirty);
        });
        saveForm.addEventListener('input', markDirty);
        saveForm.addEventListener('change', markDirty);
        // Change only siblings; keep a parent and its full subtree together.
        document.querySelectorAll('[data-tc-menu-reorder]').forEach(function (list) {
            var classic = list.dataset.tcMenuReorder === 'classic';
            function rows() { return Array.from(list.children).filter(function (row) { return row.hasAttribute('data-tc-menu-id'); }); }
            function groups(items) {
                var byParent = new Map(), ids = new Set(items.map(function (row) { return row.dataset.tcMenuId; }));
                for (var i = 0; i < items.length; i++) {
                    var row = items[i];
                    var field = row.querySelector('[data-tc-menu-order]');
                    var parentField = row.querySelector('[data-tc-menu-parent]');
                    if (!field || (classic && !parentField)) { return null; }
                    var parent = classic ? parentField.value : row.dataset.tcMenuGroup;
                    if (classic && ((parent !== '0' && !ids.has(parent)) || parent === row.dataset.tcMenuId)) { return null; }
                    if (!byParent.has(parent)) { byParent.set(parent, []); }
                    byParent.get(parent).push(row);
                }
                if (classic) {
                    byParent.forEach(function (siblings) {
                        siblings.sort(function (a, b) { return Number(a.querySelector('[data-tc-menu-order]').value) - Number(b.querySelector('[data-tc-menu-order]').value); });
                    });
                    // A missing root or disconnected cycle must never be reordered.
                    var visited = new Set(), stack = (byParent.get('0') || []).slice();
                    while (stack.length) {
                        var next = stack.pop();
                        if (visited.has(next)) { return null; }
                        visited.add(next);
                        (byParent.get(next.dataset.tcMenuId) || []).forEach(function (child) { stack.push(child); });
                    }
                    if (visited.size !== items.length) { return null; }
                }
                return byParent;
            }
            function groupKey(row) { return classic ? row.querySelector('[data-tc-menu-parent]').value : row.dataset.tcMenuGroup; }
            function updateButtons() {
                var items = rows(), byParent = groups(items);
                items.forEach(function (row) {
                    var siblings = byParent ? byParent.get(groupKey(row)) : [];
                    var index = siblings.indexOf(row);
                    row.querySelectorAll('[data-tc-menu-move]').forEach(function (button) {
                        var target = index + Number(button.dataset.tcMenuMove);
                        button.disabled = index < 0 || target < 0 || target >= siblings.length;
                    });
                });
            }
            function move(row, delta) {
                var items = rows(), byParent = groups(items);
                if (!byParent) { return; }
                var siblings = byParent.get(groupKey(row)), index = siblings.indexOf(row), target = index + delta;
                if (index < 0 || target < 0 || target >= siblings.length) { return; }
                var ordered;
                if (classic) {
                    var other = siblings[target];
                    siblings[target] = row; siblings[index] = other;
                    ordered = [];
                    var stack = (byParent.get('0') || []).slice().reverse().map(function (item) { return [item, 0]; });
                    while (stack.length) {
                        var entry = stack.pop(), item = entry[0], depth = entry[1];
                        item.className = 'tc-menu-depth-' + Math.min(depth, 4);
                        ordered.push(item);
                        (byParent.get(item.dataset.tcMenuId) || []).slice().reverse().forEach(function (child) { stack.push([child, depth + 1]); });
                    }
                    ordered.forEach(function (item, i) { item.querySelector('[data-tc-menu-order]').value = String(i + 1); });
                } else {
                    // Block paths are immutable IDs for the original tree, not
                    // DOM positions. Swap whole sibling branches in the list.
                    var a = items.indexOf(siblings[Math.min(index, target)]);
                    var b = items.indexOf(siblings[Math.max(index, target)]);
                    function branchEnd(start) {
                        var prefix = items[start].dataset.tcMenuPath + '/', end = start + 1;
                        while (end < items.length && items[end].dataset.tcMenuPath.indexOf(prefix) === 0) { end++; }
                        return end;
                    }
                    var aEnd = branchEnd(a), bEnd = branchEnd(b);
                    if (aEnd > b) { return; }
                    ordered = items.slice(0, a).concat(items.slice(b, bEnd), items.slice(aEnd, b), items.slice(a, aEnd), items.slice(bEnd));
                    var ranks = new Map();
                    ordered.forEach(function (item) {
                        var key = groupKey(item), rank = ranks.get(key) || 0;
                        item.querySelector('[data-tc-menu-order]').value = String(rank);
                        ranks.set(key, rank + 1);
                    });
                }
                ordered.forEach(function (item) { list.appendChild(item); });
                markDirty();
                updateButtons();
                // Preserve keyboard focus after moving existing DOM nodes.
                var nextButton = row.querySelector('[data-tc-menu-move="' + delta + '"]:not(:disabled)') || row.querySelector('[data-tc-menu-move]:not(:disabled)');
                if (nextButton) { nextButton.focus(); }
            }
            list.addEventListener('click', function (event) {
                var button = event.target.closest('[data-tc-menu-move]');
                if (button && !button.disabled) { move(button.closest('[data-tc-menu-id]'), Number(button.dataset.tcMenuMove)); }
            });
            list.addEventListener('input', updateButtons);
            list.addEventListener('change', updateButtons);
            updateButtons();
        });
    }
    document.querySelectorAll('[data-tc-menu-delete]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(tcMenuEditor.deleteMenu)) { event.preventDefault(); }
        });
    });
    document.querySelectorAll('[data-tc-menu-remove]').forEach(function (form) {
        form.addEventListener('submit', function (event) { if (!window.confirm(tcMenuEditor.remove)) { event.preventDefault(); } });
    });
}());
