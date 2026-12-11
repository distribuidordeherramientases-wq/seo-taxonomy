/* global tcsupPricePreview */
(function () {
	'use strict';
	const panel = document.getElementById('tcsup-price-preview');
	const start = document.getElementById('tcsup-recalculate-prices');
	if (!panel || !start) {
		return;
	}
	const settings = start.closest('form');
	const table = panel.querySelector('tbody');
	const status = panel.querySelector('[role="status"]');
	const confirm = panel.querySelector('[data-confirm]');
	const cancel = panel.querySelector('[data-cancel]');
	const rows = new Map();
	const labels = tcsupPricePreview;
	let token = '';
	let running = false;
	let stop = false;
	let applying = false;
	let ready = false;
	const label = (name) => labels[name] || name;
	async function request(operation, fields = {}) {
		const body = new URLSearchParams(Object.assign({
			action: 'tcsup_price_preview',
			_ajax_nonce: panel.dataset.nonce,
			operation: operation,
			token: token
		}, fields));
		const response = await fetch(panel.dataset.ajax, {method: 'POST', credentials: 'same-origin', body: body});
		const result = await response.json();
		if (!response.ok || !result.success) {
			throw new Error(result.data && result.data.message ? result.data.message : labels.error);
		}
		return result.data;
	}
	function draw(entry) {
		const row = document.createElement('tr');
		const values = [entry.name + ' · ' + entry.sku, entry.cost, entry.old_regular, entry.old_sale, entry.regular, entry.sale, entry.reason || label(entry.status)];
		values.forEach((value) => {
			const cell = document.createElement('td');
			cell.textContent = value === '' ? '—' : value;
			row.appendChild(cell);
		});
		rows.set(entry.id, row.lastElementChild);
		table.appendChild(row);
	}
	function buttons() {
		start.disabled = running;
		confirm.disabled = running || !ready || applying;
		cancel.disabled = !token && !running;
	}
	async function clearPlan() {
		if (token) {
			await request('cancel');
		}
		token = '';
		ready = false;
	}
	start.addEventListener('click', async () => {
		if (running) {
			return;
		}
		panel.hidden = false;
		table.replaceChildren();
		rows.clear();
		running = true;
		stop = false;
		applying = false;
		ready = false;
		buttons();
		status.textContent = labels.calculating;
		try {
			const filters = Object.fromEntries(new FormData(panel.querySelector('form')));
			filters.sale_margin = settings.elements.sale_margin.value;
			filters.regular_margin = settings.elements.regular_margin.value;
			let result = await request('start', filters);
			token = result.token;
			panel.querySelector('[data-basis]').textContent = result.supplier + ' · ' + (result.including_tax ? labels.includingTax : labels.excludingTax) + ' · ' + labels.saleMargin + ' ' + result.sale_margin + '% · ' + labels.regularMargin + ' ' + result.regular_margin + '%';
			while (result.phase === 'preview' && !stop) {
				result = await request('preview');
				result.rows.forEach(draw);
				status.textContent = labels.calculating + ' ' + result.position + ' / ' + result.total;
			}
			if (stop) {
				await clearPlan();
				status.textContent = labels.cancelled;
			} else {
				ready = result.phase === 'confirm' && result.ready > 0;
				status.textContent = labels.previewDone + ' ' + result.ready + ' / ' + result.total;
			}
		} catch (error) {
			status.textContent = error.message || labels.error;
		} finally {
			running = false;
			buttons();
		}
	});
	confirm.addEventListener('click', async () => {
		if (running || !ready || !window.confirm(labels.confirm)) {
			return;
		}
		running = true;
		ready = false;
		applying = true;
		stop = false;
		buttons();
		try {
			let result = await request('confirm');
			while (result.phase === 'apply' && !stop) {
				result = await request('apply');
				result.rows.forEach((entry) => {
					if (rows.has(entry.id)) {
						rows.get(entry.id).textContent = label(entry.status);
					}
				});
				status.textContent = labels.appliedCount + ' ' + result.applied + ' / ' + result.total + ' · ' + labels.skippedCount + ' ' + result.skipped + ' · ' + labels.errorCount + ' ' + result.errors;
			}
			if (stop) {
				await clearPlan();
				status.textContent += ' · ' + labels.stopped;
			} else {
				status.textContent += ' · ' + labels.completed;
				await clearPlan();
			}
		} catch (error) {
			status.textContent += ' · ' + (error.message || labels.error) + ' · ' + labels.retry;
		} finally {
			running = false;
			buttons();
		}
	});
	cancel.addEventListener('click', async () => {
		stop = true;
		if (running) {
			cancel.disabled = true;
			return;
		}
		try {
			await clearPlan();
			status.textContent = applying ? labels.stopped : labels.cancelled;
		} catch (error) {
			status.textContent = error.message || labels.error;
		}
		buttons();
	});
	buttons();
}());
