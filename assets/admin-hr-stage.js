/**
 * Auto-submit candidate stage when the select changes.
 * Do not disable the select before submit — disabled fields are omitted from POST.
 */
(function () {
	'use strict';

	function boot() {
		var root = document.querySelector('[data-thimbleform-hr-stage]');
		if (!root) {
			return;
		}
		var select = root.querySelector('[data-thimbleform-hr-stage-select]');
		if (!select) {
			return;
		}
		var formId = select.getAttribute('form');
		var form = formId ? document.getElementById(formId) : null;
		if (!form) {
			return;
		}

		select.addEventListener('change', function () {
			var stage = select.value;
			var hidden = form.querySelector('input[name="stage"]');
			if (!hidden) {
				hidden = document.createElement('input');
				hidden.type = 'hidden';
				hidden.name = 'stage';
				form.appendChild(hidden);
			}
			hidden.value = stage;

			root.classList.add('thimbleform-hr-stage--saving');
			select.setAttribute('aria-busy', 'true');
			form.submit();
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
