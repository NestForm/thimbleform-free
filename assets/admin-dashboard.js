/**
 * Dashboard chart metric switching (Pro).
 */
(function () {
	'use strict';

	function parseSeries() {
		var node = document.querySelector('[data-thimbleform-pro-chart]');
		if (!node) {
			return null;
		}
		try {
			return JSON.parse(node.textContent || '{}');
		} catch (e) {
			return null;
		}
	}

	function applyMetric(key) {
		if (window.thimbleformDashChartApi && typeof window.thimbleformDashChartApi.applyMetric === 'function') {
			window.thimbleformDashChartApi.applyMetric(key);
		}
	}

	document.addEventListener('click', function (event) {
		var btn = event.target.closest('[data-thimbleform-pro-metric]');
		if (!btn) {
			return;
		}
		event.preventDefault();
		var series = parseSeries();
		if (!series) {
			return;
		}
		var key = btn.getAttribute('data-thimbleform-pro-metric') || 'submissions';
		document.querySelectorAll('[data-thimbleform-pro-metric]').forEach(function (el) {
			el.classList.toggle('is-active', el === btn);
		});
		applyMetric(key);
	});

	document.addEventListener('DOMContentLoaded', function () {
		var series = parseSeries();
		if (!series || !series.submissions) {
			return;
		}
		var hasSubs = (series.submissions.total || 0) > 0;
		if (!hasSubs && series.views && (series.views.total || 0) > 0) {
			var viewsBtn = document.querySelector('[data-thimbleform-pro-metric="views"]');
			if (viewsBtn) {
				document.querySelectorAll('[data-thimbleform-pro-metric]').forEach(function (el) {
					el.classList.toggle('is-active', el === viewsBtn);
				});
				applyMetric('views');
			}
		}
	});
})();
