/**
 * Thimbleform Pro view beacon.
 */
(function () {
	'use strict';

	var cfg = window.thimbleformProAnalytics || {};
	if (!cfg.ajaxUrl || !cfg.action) {
		return;
	}

	var tracked = {};

	function track(form) {
		if (
			!form ||
			form.getAttribute('data-thimbleform-preview') === '1' ||
			(document.body && document.body.classList.contains('thimbleform-preview-body'))
		) {
			return;
		}
		var id = parseInt(form.getAttribute('data-form-id') || '0', 10) || 0;
		if (!id || tracked[id]) {
			return;
		}
		tracked[id] = true;
		var body = new FormData();
		body.append('action', cfg.action);
		body.append('nonce', cfg.nonce || '');
		body.append('form_id', String(id));
		if (navigator.sendBeacon) {
			var ok = navigator.sendBeacon(cfg.ajaxUrl, body);
			if (ok) {
				return;
			}
		}
		fetch(cfg.ajaxUrl, {
			method: 'POST',
			body: body,
			credentials: 'same-origin',
			keepalive: true,
		}).catch(function () {});
	}

	function observe(form) {
		if (
			!form ||
			form.getAttribute('data-thimbleform-preview') === '1' ||
			(document.body && document.body.classList.contains('thimbleform-preview-body'))
		) {
			return;
		}
		if (form.getAttribute('data-nf-view-observed') === '1') {
			return;
		}
		form.setAttribute('data-nf-view-observed', '1');
		if (!('IntersectionObserver' in window)) {
			track(form);
			return;
		}
		var io = new IntersectionObserver(
			function (entries) {
				entries.forEach(function (entry) {
					if (entry.isIntersecting) {
						track(entry.target);
						io.unobserve(entry.target);
					}
				});
			},
			{ threshold: 0.15, rootMargin: '40px' }
		);
		io.observe(form);
	}

	function scan(root) {
		var scope = root && root.querySelectorAll ? root : document;
		scope.querySelectorAll('form[data-thimbleform][data-form-id]').forEach(observe);
	}

	function boot() {
		scan(document);
		if ('MutationObserver' in window) {
			var mo = new MutationObserver(function (mutations) {
				mutations.forEach(function (m) {
					if (!m.addedNodes || !m.addedNodes.length) {
						return;
					}
					m.addedNodes.forEach(function (node) {
						if (node.nodeType !== 1) {
							return;
						}
						if (node.matches && node.matches('form[data-thimbleform][data-form-id]')) {
							observe(node);
						}
						scan(node);
					});
				});
			});
			mo.observe(document.documentElement, { childList: true, subtree: true });
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
