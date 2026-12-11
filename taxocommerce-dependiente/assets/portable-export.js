/* global tcdPortableExport */
(function () {
    'use strict';
    const sections = ['modern_knowledge', 'portable_rules', 'lesson9_memory', 'legacy_completed_lessons'];
    const partLimit = 8 * 1024 * 1024;

    function documentBlob(header, groups) {
        const pieces = [JSON.stringify(header).slice(0, -1)];
        sections.forEach(key => {
            pieces.push(',' + JSON.stringify(key) + ':[');
            (groups[key] || []).forEach((blob, index) => {
                if (index) pieces.push(',');
                pieces.push(blob);
            });
            pieces.push(']');
        });
        pieces.push('}');
        return new Blob(pieces, {type: 'application/json;charset=utf-8'});
    }

    function newJob(data) {
        const groups = {}, counts = {};
        sections.forEach(key => { groups[key] = []; counts[key] = 0; });
        return {token: data.token, header: data.header, bounds: data.bounds, groups, counts,
            parts: [], currentPart: null, index: 0, cursor: 0, total: sections.reduce((sum, key) => sum + data.bounds[key].count, 0), processed: 0};
    }

    function addPage(job, page) {
        const key = sections[job.index], bound = job.bounds[key];
        if (!Number.isSafeInteger(page.cursor) || !Number.isSafeInteger(page.count) ||
            page.count < 0 || page.cursor < job.cursor || page.cursor > bound.upper ||
            (page.count > 0 && (page.cursor <= job.cursor || typeof page.json !== 'string' || !page.json)) ||
            (!page.count && (!page.done || page.cursor !== job.cursor || page.json !== '')) ||
            job.counts[key] + page.count > bound.count ||
            (page.done && job.counts[key] + page.count !== bound.count)) {
            throw new Error('export_count_changed');
        }
        if (page.count) {
            const blob = new Blob([page.json], {type: 'application/json'});
            job.groups[key].push(blob);
            let part = job.currentPart;
            if (!part || part.key !== key || part.bytes + blob.size + 1 > partLimit) {
                part = {key, blobs: [], bytes: 0, count: 0};
                job.parts.push(part);
                job.currentPart = part;
            }
            part.blobs.push(blob);
            part.bytes += blob.size + 1;
            part.count += page.count;
            job.counts[key] += page.count;
            job.processed += page.count;
        }
        job.cursor = page.cursor;
        if (page.done) {
            job.index++;
            job.cursor = 0;
            job.currentPart = null;
        }
    }

    function partBlob(job, part, index) {
        const header = Object.assign({}, job.header, {
            manifest: {modern_knowledge: 0, portable_rules: 0, l9_memory: 0, legacy_lessons: 0},
            export_part: {number: index + 1, total: job.parts.length, section: part.key, rows: part.count}
        });
        const manifestKey = {modern_knowledge: 'modern_knowledge', portable_rules: 'portable_rules',
            lesson9_memory: 'l9_memory', legacy_completed_lessons: 'legacy_lessons'}[part.key];
        header.manifest[manifestKey] = part.count;
        return documentBlob(header, {[part.key]: part.blobs});
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = {documentBlob, newJob, addPage, partBlob};
        return;
    }
    const root = document.getElementById('tcd-portable-export');
    if (!root || typeof tcdPortableExport === 'undefined') return;
    const cfg = tcdPortableExport;
    const get = id => document.getElementById('tcd-export-' + id);
    const start = get('start'), pause = get('pause'), resume = get('resume'), priority = get('priority');
    const status = get('status'), progress = get('progress'), download = get('download');
    const details = get('parts'), list = get('part-list');
    let job = null, running = false, paused = false, urls = [];
    let complete = false;

    function buttons() {
        start.disabled = running;
        pause.disabled = !running || paused;
        resume.disabled = running || !job || complete;
    }
    function clearLinks() {
        urls.forEach(url => URL.revokeObjectURL(url));
        urls = [];
        download.removeAttribute('href');
        download.hidden = true;
        details.hidden = true;
        list.textContent = '';
    }
    function linkBlob(link, blob, name) {
        const url = URL.createObjectURL(blob);
        urls.push(url);
        link.href = url;
        link.download = name;
    }
    async function request(fields) {
        const body = new URLSearchParams(Object.assign({action: 'tcd_knowledge_export_batch', nonce: cfg.nonce}, fields));
        const response = await fetch(cfg.url, {method: 'POST', credentials: 'same-origin', body, cache: 'no-store'});
        const data = await response.json();
        if (!response.ok || !data.success) {
            throw new Error((data.data && data.data.code) || 'export_request_failed');
        }
        return data.data;
    }
    function updateProgress() {
        progress.max = Math.max(1, job.total);
        progress.value = job.processed;
        status.textContent = job.processed.toLocaleString() + ' / ' + job.total.toLocaleString() +
            ' · ' + (job.total ? (100 * job.processed / job.total).toFixed(1) : '100') + '%' +
            (sections[job.index] ? ' · ' + sections[job.index] : '');
    }
    function publish() {
        const name = 'dependiente_conocimiento_' + job.token;
        linkBlob(download, documentBlob(job.header, job.groups), name + '.json');
        download.hidden = false;
        job.parts.forEach((part, index) => {
            const li = document.createElement('li'), a = document.createElement('a');
            a.textContent = cfg.parts + ' ' + (index + 1) + '/' + job.parts.length + ' · ' + part.key + ' · ' + part.count.toLocaleString();
            // Build the smaller wrapper lazily; shared Blob chunks are not
            // converted back into large strings or arrays of row objects.
            linkBlob(a, partBlob(job, part, index), name + '_part_' + String(index + 1).padStart(4, '0') + '.json');
            li.appendChild(a);
            list.appendChild(li);
        });
        details.hidden = !job.parts.length;
        progress.value = progress.max;
        status.textContent = cfg.complete + ' ' + job.processed.toLocaleString() + ' / ' + job.total.toLocaleString();
        complete = true;
    }
    async function run(fresh) {
        if (running) return;
        running = true;
        paused = false;
        buttons();
        try {
            if (fresh) {
                clearLinks();
                job = null;
                complete = false;
                progress.value = 0;
                status.textContent = cfg.preparing;
                job = newJob(await request({mode: 'start'}));
            }
            while (!paused && job.index < sections.length) {
                const key = sections[job.index];
                const page = await request({mode: 'page', token: job.token, section: key,
                    cursor: String(job.cursor), priority: priority.value});
                addPage(job, page);
                updateProgress();
                if (!paused && job.index < sections.length) {
                    await new Promise(resolve => setTimeout(resolve, Math.max(50, Math.min(3000, Number(page.delay) || 500))));
                }
            }
            if (paused) {
                status.textContent += ' · ' + cfg.paused;
                return;
            }
            if (job.processed !== job.total) throw new Error('export_count_changed');
            await request({mode: 'finish', token: job.token});
            publish();
        } catch (error) {
            const code = error && error.message;
            if (code === 'export_count_changed' || code === 'export_checkpoint_expired') {
                status.textContent = cfg.changed + ' (' + code + ')';
                job = null;
            } else {
                status.textContent = cfg.failed + ' (' + code + ')';
            }
        } finally {
            running = false;
            buttons();
        }
    }
    start.addEventListener('click', () => run(true));
    pause.addEventListener('click', () => { paused = true; buttons(); });
    resume.addEventListener('click', () => run(false));
    window.addEventListener('beforeunload', event => {
        if (job && !complete) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    buttons();
})();
