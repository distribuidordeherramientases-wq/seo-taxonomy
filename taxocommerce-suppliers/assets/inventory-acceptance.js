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
    const buttons = {};
    panel.querySelectorAll('[data-command]').forEach(button => { buttons[button.dataset.command] = button; });
    let job = {status: 'idle'};
    let busy = false;
    let pumping = false;
    let queued = '';
    let timer = null;

    async function request(operation) {
        const data = new URLSearchParams({
            action: 'tcsup_filtered_acceptance', _ajax_nonce: panel.dataset.nonce,
            operation, token: job.token || '', position: String(job.position || 0)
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
        buttons.start.disabled = busy || active || panel.dataset.canStart !== '1';
        buttons.refresh.hidden = status !== 'done' && status !== 'cancelled';
        buttons.pause.hidden = status !== 'running' || !pumping;
        buttons.resume.hidden = status !== 'paused' && !(status === 'running' && !pumping);
        buttons.stop.hidden = !(status === 'running' || status === 'paused' || (status === 'busy' && job.can_stop));
        buttons.pause.disabled = !!queued;
        buttons.resume.disabled = busy || !!queued;
        buttons.stop.disabled = !!queued;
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
        }
        message.textContent = (labels[status] || '') + (job.message ? ' — ' + job.message : '');
    }

    function schedule() {
        clearTimeout(timer);
        if (queued) {
            const command = queued;
            queued = '';
            run(command);
        } else if (pumping && job.status === 'running') {
            timer = setTimeout(() => run('step'), 750);
        } else {
            pumping = false;
            render();
        }
    }

    async function run(operation) {
        if (busy) {
            if (operation === 'pause' || operation === 'stop') queued = operation;
            return;
        }
        clearTimeout(timer);
        busy = true;
        render();
        try {
            job = await request(operation);
            if (operation === 'start' || operation === 'resume') pumping = job.status === 'running';
            if (job.status !== 'running') pumping = false;
        } catch (error) {
            pumping = false;
            queued = '';
            busy = false;
            render();
            message.textContent = error.message || labels.error;
            // Do not automatically replay a write after losing its response.
            return false;
        }
        busy = false;
        render();
        schedule();
        return true;
    }

    buttons.start.addEventListener('click', () => {
        if (window.confirm(panel.dataset.total + ' — ' + labels.confirm)) run('start');
    });
    buttons.pause.addEventListener('click', () => {
        pumping = false;
        if (busy) { queued = 'pause'; render(); } else run('pause');
    });
    buttons.resume.addEventListener('click', async () => {
        if (job.inflight && !window.confirm('#' + job.inflight + ' — ' + labels.resume_confirm)) return;
        if (job.status === 'running') {
            // Recover from navigation or a failed response without replaying a stale position.
            if (await run('status') && job.status === 'running') { pumping = true; render(); schedule(); }
        } else run('resume');
    });
    buttons.stop.addEventListener('click', () => {
        pumping = false;
        if (busy) { queued = 'stop'; render(); } else run('stop');
    });
    buttons.refresh.addEventListener('click', () => window.location.reload());
    run('status');
}());
