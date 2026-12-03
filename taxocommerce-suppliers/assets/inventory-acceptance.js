/* global tcsupAcceptance */
(function () {
    'use strict';
    const panel = document.getElementById('tcsup-filtered-acceptance');
    if (!panel) return;
    const labels = tcsupAcceptance;
    const message = panel.querySelector('[data-job-message]');
    const progress = panel.querySelector('[data-job-progress]');
    const issueBox = panel.querySelector('[data-job-issues]');
    const bar = progress.querySelector('progress');
    const speed = document.getElementById('tcsup-acceptance-speed');
    const buttons = {};
    panel.querySelectorAll('[data-command]').forEach(button => { buttons[button.dataset.command] = button; });
    let job = {status: 'idle'};
    let busy = false;
    let loaded = false;
    let timer = null;

    async function request(operation) {
        const data = new URLSearchParams({
            action: 'tcsup_filtered_acceptance', _ajax_nonce: panel.dataset.nonce,
            operation, token: job.token || '', level: speed.value
        });
        if (operation === 'start') {
            panel.querySelectorAll('input[type="hidden"]').forEach(input => data.set(input.name, input.value));
            data.set('confirmed', '1');
            data.set('expected', panel.dataset.total);
        }
        const response = await fetch(panel.dataset.endpoint, {method: 'POST', credentials: 'same-origin', body: data});
        const json = await response.json();
        if (!response.ok || !json.success) throw new Error(json.data && json.data.message || labels.error);
        return json.data;
    }

    function render() {
        const status = job.status;
        const active = status === 'running' || status === 'paused' || status === 'busy';
        const owned = status === 'running' || status === 'paused';
        buttons.start.disabled = !loaded || busy || active || panel.dataset.canStart !== '1';
        buttons.refresh.hidden = status !== 'done' && status !== 'cancelled';
        buttons.pause.hidden = status !== 'running';
        buttons.resume.hidden = status !== 'paused' && !(status === 'running' && job.delayed);
        buttons.stop.hidden = !(owned || (status === 'busy' && job.can_stop));
        buttons.speed.hidden = !owned;
        ['pause', 'resume', 'stop', 'speed'].forEach(key => { buttons[key].disabled = busy || !loaded; });
        speed.disabled = busy || status === 'busy';
        progress.hidden = !job.total;
        if (job.total) {
            bar.max = job.total;
            bar.value = job.position;
            panel.querySelector('[data-job-filters]').textContent = Object.entries(job.filters || {})
                .filter(([, value]) => value !== '')
                .map(([key, value]) => (labels.filter_labels[key] || key) + ': ' + value)
                .join(' · ');
            progress.querySelectorAll('[data-count]').forEach(el => { el.textContent = String(job[el.dataset.count] || 0); });
            const issues = job.issues || [];
            issueBox.hidden = !issues.length;
            const list = issueBox.querySelector('ul');
            list.replaceChildren();
            issues.forEach(issue => {
                const li = document.createElement('li');
                li.textContent = '#' + issue.id + ' — ' + issue.message;
                list.appendChild(li);
            });
            const load = job.load || {};
            const metrics = panel.querySelector('[data-job-load]');
            metrics.hidden = !job.level;
            const values = {
                level: job.level || 3,
                last: load.rows === undefined ? '—' : load.rows + '/' + load.size + ' · ' + load.seconds + ' s',
                next: load.next,
                cpu: load.cpu == null ? '—' : load.cpu + '%',
                memory: load.memory == null ? '—' : load.memory + '%'
            };
            metrics.querySelectorAll('[data-load]').forEach(el => { el.textContent = String(values[el.dataset.load] ?? '—'); });
            panel.querySelector('[data-job-time]').hidden = !job.updated;
            panel.querySelector('[data-job-updated]').textContent = job.updated ? new Date(job.updated * 1000).toLocaleString() : '';
        }
        message.textContent = (labels[status] || '') + (job.message ? ' — ' + job.message : '') + (job.delayed ? ' — ' + labels.delayed : '');
    }

    async function run(operation) {
        if (busy) return;
        clearTimeout(timer);
        busy = true;
        render();
        let errorMessage = '';
        try {
            const previousToken = job.token;
            job = await request(operation);
            if (!loaded || previousToken !== job.token || operation === 'speed') {
                if (job.level) speed.value = String(job.level);
            }
            loaded = true;
        } catch (error) {
            errorMessage = error.message || labels.error;
        }
        busy = false;
        render();
        if (errorMessage) message.textContent = errorMessage;
        // Polling is read-only. Closing or throttling the tab never stops the server worker.
        if (errorMessage || job.status === 'running' || job.status === 'busy') {
            timer = setTimeout(() => run('status'), 4000);
        }
    }

    buttons.start.addEventListener('click', () => {
        if (window.confirm(panel.dataset.total + ' — ' + labels.confirm)) run('start');
    });
    buttons.pause.addEventListener('click', () => run('pause'));
    buttons.resume.addEventListener('click', () => {
        if (job.inflight && job.status === 'paused' && !window.confirm('#' + job.inflight + ' — ' + labels.resume_confirm)) return;
        run('resume');
    });
    buttons.stop.addEventListener('click', () => run('stop'));
    buttons.speed.addEventListener('click', () => run('speed'));
    buttons.refresh.addEventListener('click', () => window.location.reload());
    run('status');
}());
