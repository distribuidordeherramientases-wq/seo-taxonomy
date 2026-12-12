(function () {
	'use strict';
	const root = document.getElementById('tcsup-inventory-export');
	if (!root) return;
	const start = document.getElementById('tcsup-export-start');
	const stop = document.getElementById('tcsup-export-stop');
	const resume = document.getElementById('tcsup-export-resume');
	const download = document.getElementById('tcsup-export-download');
	const status = document.getElementById('tcsup-export-status');
	const linked = document.getElementById('tcsup-export-linked');
	const speed = document.getElementById('tcsup-export-speed');
	const strings = window.tcsupInventoryExport || {};
	const format = root.dataset.format === 'prices' ? 'prices' : 'inventory';
	let state = {status:'idle',rows:0,token:''};
	let timer = null;
	let busy = false;
	let autoDownload = false;

	async function request(operation, fields) {
		const data = new URLSearchParams(Object.assign({
			action:'tcsup_inventory_job', _ajax_nonce:root.dataset.nonce, operation:operation, token:state.token
		},fields || {}));
		const response = await fetch(root.dataset.ajax,{method:'POST',credentials:'same-origin',cache:'no-store',body:data});
		const payload = await response.json();
		if (!response.ok || !payload.success || !payload.data) {
			const error = new Error(strings.error);
			error.retryable = response.status === 409;
			throw error;
		}
		return payload.data;
	}

	function render() {
		const running = state.status === 'running';
		const sameFormat = (state.format || 'inventory') === format;
		const label = (strings[state.format || 'inventory'] || '') + ' — ';
		start.disabled = linked.disabled = speed.disabled = busy || running;
		stop.disabled = busy || !sameFormat || !(running || state.status === 'failed');
		resume.hidden = !sameFormat || !(state.status === 'failed' || (running && state.stale));
		resume.disabled = busy;
		download.hidden = state.status !== 'done' || !sameFormat;
		download.querySelector('[name="token"]').value = state.token || '';
		if (running) {
			status.textContent = label + strings.running + state.rows + (state.stale ? ' — ' + strings.waiting : '');
		} else if (state.status === 'done') {
			status.textContent = label + strings.done + state.rows;
			if (autoDownload && sameFormat) {
				autoDownload = false;
				download.submit();
			}
		} else if (state.status === 'cancelled') {
			status.textContent = label + strings.stop;
		} else if (state.status === 'failed') {
			status.textContent = label + strings.failed;
		} else {
			status.textContent = '';
		}
	}
	function poll() {
		clearTimeout(timer);
		if (state.status === 'running') timer = setTimeout(refresh, 2000);
	}
	async function refresh() {
		if (busy) return;
		busy = true;
		render();
		try {
			state = await request('status');
			busy = false;
			render();
			poll();
		} catch (error) {
			busy = false;
			render();
			status.textContent = strings.error;
			timer = setTimeout(refresh, 5000);
		}
	}
	async function command(operation, fields) {
		if (busy) return;
		clearTimeout(timer);
		busy = true;
		render();
		try {
			for (let attempt = 0; ; attempt++) {
				try {
					state = await request(operation, fields);
					if (operation === 'start') autoDownload = (state.format || 'inventory') === format;
					break;
				} catch (error) {
					if (!error.retryable || attempt >= 5) throw error;
					await new Promise(function(resolve){setTimeout(resolve,350);});
				}
			}
			busy = false;
			render();
			poll();
		} catch (error) {
			busy = false;
			render();
			status.textContent = strings.error;
			timer = setTimeout(refresh, 3000);
		}
	}
	start.addEventListener('click', function () {
		const filters = {linked:linked.checked?'1':'0',batch_size:speed.value,format:format};
		['supplier','selection','country','s'].forEach(function(key) {
			filters[key] = root.querySelector('[name="'+key+'"]').value;
		});
		command('start',filters);
	});
	stop.addEventListener('click',function(){autoDownload = false;command('stop');});
	resume.addEventListener('click',function(){command('resume');});
	// Navigation only stops this status viewer. All CSV work lives on the server.
	start.disabled = true;
	refresh();
})();
