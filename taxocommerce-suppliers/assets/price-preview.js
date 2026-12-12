/* global tcsupPricePreview */
(function () {
	'use strict';
	const panel = document.getElementById('tcsup-price-preview');
	if (!panel) return;
	const settings = panel.querySelector('[data-settings]');
	const filters = panel.querySelector('[data-filters]');
	const start = document.getElementById('tcsup-recalculate-prices');
	const confirm = panel.querySelector('[data-confirm]');
	const pause = panel.querySelector('[data-pause]');
	const resume = panel.querySelector('[data-resume]');
	const cancel = panel.querySelector('[data-cancel]');
	const speed = panel.querySelector('[data-speed]');
	const selectAll = panel.querySelector('[data-select-all]');
	const selectNone = panel.querySelector('[data-select-none]');
	const choices = Array.from(filters.querySelectorAll('input[name="suppliers[]"]'));
	const progressPanel = panel.querySelector('[data-progress-panel]');
	const status = panel.querySelector('[role="status"]');
	const progress = panel.querySelector('[data-progress]');
	const report = panel.querySelector('[data-report]');
	const sample = panel.querySelector('[data-sample]');
	const history = panel.querySelector('[data-history]');
	const historyRows = panel.querySelector('[data-history-rows]');
	const labels = tcsupPricePreview;
	let state = {phase:'idle', history:[]};
	let timer = null;
	let busy = false;
	let loaded = false;
	let errorMessage = '';
	const label = (name) => labels[name] || name;
	const chosen = () => choices.filter((input) => input.checked).map((input) => input.value);
	const active = () => ['preview','confirm','apply'].includes(state.phase);
	const number = (value) => Number(value || 0);
	const date = (value) => value ? new Date(value * 1000).toLocaleString(document.documentElement.lang || undefined) : '—';

	async function request(operation, fields = {}) {
		const body = new URLSearchParams(Object.assign({
			action:'tcsup_price_preview',
			_ajax_nonce:panel.dataset.nonce,
			operation:operation,
			token:state.token || ''
		}, fields));
		const response = await fetch(panel.dataset.ajax, {method:'POST', credentials:'same-origin', cache:'no-store', body:body});
		const result = await response.json();
		if (!response.ok || !result.success || !result.data) {
			throw new Error(result.data && result.data.message ? result.data.message : labels.error);
		}
		return result.data;
	}
	function phaseLabel(job) {
		if (job.paused) return labels.paused;
		const phases = {
			preview:labels.calculating, confirm:labels.previewDone, apply:labels.applying,
			done:labels.completed, stopped:labels.stopped, idle:labels.idle, busy:labels.busy
		};
		return phases[job.phase] || labels.error;
	}
	function appendRow(body, values) {
		const row = document.createElement('tr');
		values.forEach((value) => {
			const cell = document.createElement('td');
			cell.textContent = value === '' || value === null || typeof value === 'undefined' ? '—' : String(value);
			row.appendChild(cell);
		});
		body.appendChild(row);
	}
	function scope(job) {
		return (job.suppliers || []).join(' · ');
	}
	function margins(job) {
		return labels.saleMargin + ' ' + job.sale + '% · ' + labels.regularMargin + ' ' + job.regular + '%';
	}
	function buttons() {
		const locked = !loaded || busy || active() || state.phase === 'busy';
		start.disabled = locked || !chosen().length;
		choices.forEach((input) => { input.disabled = locked; });
		selectAll.disabled = selectNone.disabled = locked;
		Array.from(settings.elements).forEach((input) => { input.disabled = locked; });
		confirm.disabled = busy || !loaded || state.phase !== 'confirm' || !state.ready;
		pause.disabled = busy || !['preview','apply'].includes(state.phase) || state.paused;
		resume.disabled = busy || !['preview','apply'].includes(state.phase) || !(state.paused || state.delayed);
		cancel.disabled = busy || !active();
		speed.disabled = busy || !loaded || state.phase === 'busy';
	}
	function render() {
		buttons();
		progressPanel.hidden = false;
		const hasJob = !!state.token;
		const total = number(state.total);
		const position = number(state.position);
		const percent = total ? Math.min(100, 100 * position / total) : 0;
		const pending = state.phase === 'preview' || number(state.previewed) < total ?
			Math.max(0, total - number(state.previewed)) :
			Math.max(0, number(state.ready) - number(state.applied) - number(state.skipped) - number(state.errors));
		panel.querySelector('[data-basis]').textContent = hasJob ?
			scope(state) + ' · ' + margins(state) + ' · ' + (state.including_tax ? labels.includingTax : labels.excludingTax) : '';
		const filterValues = Object.values(state.filters || {}).filter((value) => value !== '');
		panel.querySelector('[data-job-filters]').textContent = filterValues.join(' · ');
		panel.querySelector('[data-job-date]').textContent = hasJob ? date(state.created) + ' — ' + date(state.updated) : '';
		status.textContent = [phaseLabel(state), state.message, state.delayed ? labels.delayed : '', errorMessage].filter(Boolean).join(' · ');
		progress.value = percent;
		panel.querySelector('[data-position]').textContent = hasJob ? position + ' / ' + total + ' · ' + percent.toFixed(1) + '%' : '';
		['ready','unchanged','excluded','applied','skipped','errors'].forEach((key) => {
			panel.querySelector('[data-count="' + key + '"]').textContent = number(state[key]);
		});
		panel.querySelector('[data-count="pending"]').textContent = pending;
		if (active() && state.level) speed.value = String(state.level);
		report.hidden = !state.report || busy;
		report.elements.token.value = state.token || '';
		sample.replaceChildren();
		(state.rows || []).forEach((entry) => {
			appendRow(sample, [
				entry.supplier + ' · ' + entry.name + ' · ' + entry.sku, entry.cost, entry.old_regular,
				entry.old_sale, entry.regular, entry.sale, entry.reason || label(entry.result || entry.status)
			]);
		});
		historyRows.replaceChildren();
		(state.history || []).forEach((job) => {
			appendRow(historyRows, [
				date(job.updated), scope(job), margins(job), phaseLabel(job), job.position + ' / ' + job.total,
				number(job.applied), number(job.unchanged), number(job.excluded) + number(job.skipped), number(job.errors)
			]);
		});
		history.hidden = !(state.history || []).length;
	}
	function poll(delay = 3000) {
		clearTimeout(timer);
		timer = setTimeout(refresh, delay);
	}
	async function refresh() {
		if (busy) return poll();
		busy = true;
		try {
			state = await request('status');
			loaded = true;
			errorMessage = '';
		} catch (error) {
			errorMessage = error.message || labels.error;
		} finally {
			busy = false;
			render();
			// A paused or terminal job remains visible after a page reload.
			poll(active() && !state.paused ? 2500 : 8000);
		}
	}
	async function command(operation, fields = {}) {
		if (busy || !loaded) return;
		clearTimeout(timer);
		busy = true;
		buttons();
		try {
			state = await request(operation, fields);
			errorMessage = '';
		} catch (error) {
			errorMessage = error.message || labels.error;
		} finally {
			busy = false;
			render();
			poll(1500);
		}
	}
	selectAll.addEventListener('click', () => {
		choices.forEach((input) => { input.checked = true; });
		buttons();
	});
	selectNone.addEventListener('click', () => {
		choices.forEach((input) => { input.checked = false; });
		buttons();
	});
	choices.forEach((input) => input.addEventListener('change', buttons));
	filters.addEventListener('submit', (event) => event.preventDefault());
	start.addEventListener('click', () => {
		if (!chosen().length) return;
		const values = Object.fromEntries(new FormData(filters));
		delete values['suppliers[]'];
		values.suppliers = JSON.stringify(chosen());
		values.sale_margin = settings.elements.sale_margin.value;
		values.regular_margin = settings.elements.regular_margin.value;
		values.speed = speed.value;
		command('start', values);
	});
	confirm.addEventListener('click', () => {
		if (state.phase === 'confirm' && window.confirm(labels.confirm + '\n' + scope(state) + '\n' + margins(state) + '\n' + labels.previewDone + ' ' + state.ready)) {
			command('confirm');
		}
	});
	pause.addEventListener('click', () => command('pause'));
	resume.addEventListener('click', () => command('resume'));
	cancel.addEventListener('click', () => {
		if (window.confirm(labels.stopConfirm)) command('cancel');
	});
	speed.addEventListener('change', () => {
		if (active()) command('speed', {speed:speed.value});
	});
	buttons();
	refresh();
}());
