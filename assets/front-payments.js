/**
 * Thimbleform Pro — Stripe Payment Element on payment fields.
 */
(function () {
	'use strict';

	var cfg = window.thimbleformPayments || {};
	var i18n = cfg.i18n || {};
	var stripe = null;
	var mounts = new WeakMap();

	function getStripe() {
		if (stripe) {
			return stripe;
		}
		if (!window.Stripe || !cfg.publishableKey) {
			return null;
		}
		stripe = window.Stripe(cfg.publishableKey);
		return stripe;
	}

	function ensureMount(root) {
		var state = mounts.get(root);
		if (state && state.elements) {
			return Promise.resolve(state);
		}

		var s = getStripe();
		if (!s) {
			return Promise.reject(new Error(i18n.payConfig || 'Payments are not configured on this site.'));
		}

		var formId = root.getAttribute('data-form-id') || '';
		var fieldId = root.getAttribute('data-field-id') || '';
		var nonceEl = root.querySelector('[data-thimbleform-payment-nonce]');
		var nonce = nonceEl ? nonceEl.value : '';
		var mountEl = root.querySelector('[data-thimbleform-payment-mount]');
		if (!mountEl) {
			return Promise.reject(new Error(i18n.payConfig || 'Payments are not configured on this site.'));
		}

		var body = new FormData();
		body.append('action', cfg.action || 'thimbleform_stripe_intent');
		body.append('form_id', formId);
		body.append('field_id', fieldId);
		body.append('nonce', nonce);

		return fetch(cfg.ajaxUrl || '/wp-admin/admin-ajax.php', {
			method: 'POST',
			credentials: 'same-origin',
			body: body,
		})
			.then(function (res) {
				return res.json().then(function (json) {
					return { ok: res.ok, json: json };
				});
			})
			.then(function (result) {
				var json = result.json || {};
				var data = json.data || {};
				if (!json.success || !data.clientSecret) {
					var msg =
						(data && data.message) ||
						i18n.payFailed ||
						'Payment could not be completed. Please try again.';
					throw new Error(msg);
				}

				var elements = s.elements({
					clientSecret: data.clientSecret,
					appearance: {
						theme: 'stripe',
					},
				});
				var paymentElement = elements.create('payment');
				paymentElement.mount(mountEl);

				state = {
					stripe: s,
					elements: elements,
					clientSecret: data.clientSecret,
					intentId: data.intentId || '',
				};
				mounts.set(root, state);
				return state;
			});
	}

	function confirmPayment(root) {
		var intentInput = root.querySelector('[data-thimbleform-payment-intent]');
		if (intentInput && intentInput.value) {
			return Promise.resolve(intentInput.value);
		}

		return ensureMount(root).then(function (state) {
			return state.stripe
				.confirmPayment({
					elements: state.elements,
					redirect: 'if_required',
				})
				.then(function (result) {
					if (result.error) {
						throw new Error(result.error.message || i18n.payFailed || 'Payment failed');
					}
					var intent = result.paymentIntent || {};
					var id = intent.id || state.intentId || '';
					var status = intent.status || '';
					if (!id || status !== 'succeeded') {
						throw new Error(
							status && status !== 'succeeded'
								? i18n.payFailed || 'Payment could not be completed. Please try again.'
								: i18n.payRequired || 'Please complete the payment.'
						);
					}
					if (intentInput) {
						intentInput.value = id;
					}
					return id;
				});
		});
	}

	function initRoot(root) {
		if (!root || root.dataset.paymentBound === '1') {
			return;
		}
		if (!root.querySelector('[data-thimbleform-payment-mount]')) {
			return;
		}
		root.dataset.paymentBound = '1';
		ensureMount(root).catch(function () {
			/* Mount deferred until submit if early create fails. */
		});
	}

	function initAll(scope) {
		(scope || document).querySelectorAll('[data-thimbleform-payment]').forEach(initRoot);
	}

	window.thimbleformEnsurePayments = function (form) {
		var roots = form ? form.querySelectorAll('[data-thimbleform-payment]') : [];
		if (!roots.length) {
			return Promise.resolve();
		}

		var chain = Promise.resolve();
		roots.forEach(function (root) {
			chain = chain.then(function () {
				if (!root.querySelector('[data-thimbleform-payment-mount]')) {
					throw new Error(i18n.payConfig || 'Payments are not configured on this site.');
				}
				return confirmPayment(root);
			});
		});
		return chain.catch(function (err) {
			var message = (err && err.message) || i18n.payFailed || 'Payment failed';
			form.classList.remove('is-submitting');
			var first = form.querySelector('[data-thimbleform-payment]');
			if (first) {
				var errEl = first.querySelector('[data-thimbleform-error]');
				if (errEl) {
					errEl.hidden = false;
					errEl.textContent = message;
				}
				first.classList.add('is-invalid');
			}
			var e = err instanceof Error ? err : new Error(message);
			e.thimbleformPayment = true;
			return Promise.reject(e);
		});
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			initAll(document);
		});
	} else {
		initAll(document);
	}

	document.addEventListener('thimbleform:rendered', function (event) {
		initAll(event.target || document);
	});
})();
