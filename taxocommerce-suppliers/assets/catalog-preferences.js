(function () {
	'use strict';
	const list = document.getElementById('tcsup-scan-suppliers');
	if (!list) return;
	const options = Array.from(list.options);
	document.querySelectorAll('form.tcsup-catalog-plan').forEach(function (form) {
		const supplier = form.elements.supplier;
		const host = form.elements.host;
		const source = form.elements.search;
		const apply = form.querySelector('.tcsup-apply-scan-preferences');
		const find = () => options.find(option => option.value.toLowerCase() === supplier.value.trim().toLowerCase());
		let last = '';
		function fill(option) {
			if (option.dataset.scanHost) host.value = option.dataset.scanHost;
			if (option.dataset.scanSource) source.value = option.dataset.scanSource;
		}
		function refresh() {
			const option = find();
			apply.hidden = !option || !(option.dataset.scanHost || option.dataset.scanSource);
			if (!supplier.readOnly) {
				const name = option ? option.value : '';
				if (name !== last) {
					if (last) {
						host.value = '';
						source.value = '';
					}
					if (option) fill(option);
					last = name;
				}
			}
		}
		supplier.addEventListener('input', refresh);
		supplier.addEventListener('change', refresh);
		apply.addEventListener('click', function () {
			const option = find();
			if (option) fill(option);
		});
		refresh();
	});
}());
