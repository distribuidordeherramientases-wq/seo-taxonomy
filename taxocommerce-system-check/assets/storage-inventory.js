/* Manual, sequential storage metadata batches; no automatic start or resume. */
(function () {
    'use strict';
    var config = window.tcsStorageInventory;
    var section = document.getElementById('tcs-storage-inventory');
    if (!config || !section) { return; }
    var control = function (name) { return document.getElementById('tcs-storage-inventory-' + name); };
    var start = control('start'), pause = control('pause'), resume = control('resume'), speed = control('speed'), stopButton = control('stop');
    var status = control('status'), limited = control('limited'), table = control('table'), media = control('media');
    var state = config.initial, running = false, busy = false, timer = null;
    speed.value = String(state.speed);
    function cells(values, header) {
        var row = document.createElement('tr');
        values.forEach(function (value) {
            var cell = document.createElement(header ? 'th' : 'td');
            if (header) { cell.scope = 'col'; }
            cell.textContent = String(value);
            row.appendChild(cell);
        });
        return row;
    }
    function controls() {
        start.disabled = busy || running || state.status === 'running';
        pause.disabled = !running;
        if (stopButton) { stopButton.disabled = busy || state.status !== 'running'; }
        resume.disabled = busy || running || state.status !== 'running';
        speed.disabled = busy;
    }
    function render() {
        status.textContent = (!running && state.status === 'running' ? config.paused + ' — ' : '') + state.message;
        var mediaSize = control('media-size');
        if (mediaSize) { mediaSize.textContent = state.media_size == null ? '—' : state.media_size; }
        limited.hidden = !state.groups_limited;
        limited.textContent = config.limited;
        media.hidden = !state.media.length;
        var mediaBody = media.querySelector('tbody');
        mediaBody.replaceChildren();
        state.media.forEach(function (row) { mediaBody.appendChild(cells(row, false)); });
        table.hidden = !state.rows.length;
        var body = table.querySelector('tbody'), foot = table.querySelector('tfoot');
        body.replaceChildren(); foot.replaceChildren();
        state.rows.forEach(function (row) {
            body.appendChild(cells(row.values, false));
            if (row.children.length) {
                var detailRow = document.createElement('tr'), cell = document.createElement('td');
                cell.colSpan = config.headings.length;
                var details = document.createElement('details'), summary = document.createElement('summary');
                summary.textContent = config.subdirectories;
                details.appendChild(summary);
                var nested = document.createElement('table');
                nested.className = 'widefat striped';
                var header = document.createElement('thead'), nestedBody = document.createElement('tbody');
                header.appendChild(cells(config.headings, true));
                row.children.forEach(function (child) { nestedBody.appendChild(cells(child.values, false)); });
                nested.appendChild(header); nested.appendChild(nestedBody);
                details.appendChild(nested); cell.appendChild(details); detailRow.appendChild(cell); body.appendChild(detailRow);
            }
        });
        if (state.total) { foot.appendChild(cells(state.total.values, false)); }
        controls();
    }
    function stop() {
        running = false;
        if (timer !== null) { window.clearTimeout(timer); timer = null; }
        render();
    }
    async function request(operation) {
        if (busy) { return; }
        busy = true;
        controls();
        var data = new FormData();
        data.append('action', config.action);
        data.append('nonce', config.nonce);
        data.append('operation', operation);
        data.append('speed', speed.value);
        data.append('id', state.id);
        data.append('sequence', String(state.sequence));
        try {
            var response = await fetch(config.url, {method: 'POST', credentials: 'same-origin', body: data});
            var payload = await response.json();
            if (!response.ok || !payload.success || !payload.data) {
                throw new Error(payload.data && payload.data.message || config.error);
            }
            state = payload.data;
            if (state.status !== 'running') { running = false; }
            render();
        } catch (error) {
            stop();
            status.textContent = error.message || config.error;
        } finally {
            busy = false;
            controls();
            if (running) {
                timer = window.setTimeout(function () { timer = null; request('step'); }, state.delay);
            }
        }
    }
    start.addEventListener('click', function () { if (!busy && !running && state.status !== 'running') { running = true; request('start'); } });
    resume.addEventListener('click', function () { if (!busy && !running && state.status === 'running') { running = true; request('step'); } });
    pause.addEventListener('click', stop);
    if (stopButton) { stopButton.addEventListener('click', function () { if (!busy && state.status === 'running') { stop(); request('stop'); } }); }
    render();
}());
