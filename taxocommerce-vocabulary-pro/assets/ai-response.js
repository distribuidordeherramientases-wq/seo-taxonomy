/* Read optional JSON files locally; WordPress receives only the explicitly submitted text. */
(function () {
    'use strict';
    function init() {
        const fileInput = document.getElementById('tcvp-ai-response-file');
        const text = document.getElementById('tcvp-ai-response-text');
        if (!fileInput || !text) {
            return;
        }
        let generation = 0;
        fileInput.addEventListener('change', function () {
            const current = ++generation;
            fileInput.setCustomValidity('');
            const file = fileInput.files && fileInput.files[0];
            if (!file) {
                return;
            }
            if (file.size > 16384) {
                fileInput.setCustomValidity(fileInput.dataset.error);
                fileInput.reportValidity();
                return;
            }
            const reader = new FileReader();
            reader.onload = function () {
                if (current === generation) {
                    text.value = String(reader.result);
                }
            };
            reader.onerror = function () {
                if (current === generation) {
                    fileInput.setCustomValidity(fileInput.dataset.error);
                    fileInput.reportValidity();
                }
            };
            reader.readAsText(file, 'UTF-8');
        });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
