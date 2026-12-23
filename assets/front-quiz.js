/**
 * Thimbleform Pro — quiz / survey front helpers.
 */
(function () {
	'use strict';

	var cfg = window.thimbleformQuiz || {};
	var i18n = cfg.i18n || {};

	function cookieGet(name) {
		var m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') + '=([^;]*)'));
		return m ? decodeURIComponent(m[1]) : '';
	}

	function cookieSet(name, value, days) {
		var max = days ? '; max-age=' + days * 86400 : '';
		document.cookie = name + '=' + encodeURIComponent(value) + '; path=/' + max + '; SameSite=Lax';
	}

	function renderResult(form, result) {
		var panel = form.querySelector('[data-thimbleform-result]');
		var status = form.querySelector('[data-thimbleform-status]');
		if (!panel || !result) {
			return false;
		}
		var pct = Math.max(0, Math.min(100, parseInt(result.percent, 10) || 0));
		var html = '<div class="thimbleform-result">';
		if (result.show_score) {
			html +=
				'<div class="thimbleform-result__score" aria-label="' +
				(i18n.yourScore || 'Your score') +
				'"><div class="thimbleform-result__meter" style="--thimbleform-result-pct:' +
				pct +
				'%"><span class="thimbleform-result__pct">' +
				String(pct) +
				'%</span></div><span class="thimbleform-result__pts">' +
				String(result.score || 0) +
				' / ' +
				String(result.max || 0) +
				'</span></div>';
		}
		if (result.title) {
			html += '<h3 class="thimbleform-result__title">' + escapeHtml(result.title) + '</h3>';
		}
		if (result.message) {
			html += '<p class="thimbleform-result__message">' + escapeHtml(result.message) + '</p>';
		}
		if (result.show_answers && result.answers && result.answers.length) {
			html += '<div class="thimbleform-result__answers"><h4>' + escapeHtml(i18n.answers || 'Your answers') + '</h4><ul>';
			result.answers.forEach(function (row) {
				html +=
					'<li><strong>' +
					escapeHtml(row.label || row.name) +
					'</strong>: ' +
					escapeHtml(row.value || '') +
					'</li>';
			});
			html += '</ul></div>';
		}
		html += '<div class="thimbleform-result__actions">';
		if (result.cta_url && result.cta_label) {
			html +=
				'<a class="button button--primary thimbleform-result__cta" href="' +
				escapeAttr(result.cta_url) +
				'">' +
				escapeHtml(result.cta_label) +
				'</a>';
		}
		if (result.share_url) {
			html +=
				'<button type="button" class="button button--outline thimbleform-result__share" data-thimbleform-share-url="' +
				escapeAttr(result.share_url) +
				'">' +
				escapeHtml(i18n.share || 'Share result') +
				'</button>';
		}
		html += '</div></div>';
		panel.hidden = false;
		panel.innerHTML = html;
		if (status) {
			status.hidden = true;
		}
		form.classList.add('is-result');
		return true;
	}

	function escapeHtml(str) {
		return String(str || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function escapeAttr(str) {
		return escapeHtml(str).replace(/'/g, '&#39;');
	}

	function initTimer(form) {
		var secs = parseInt(form.getAttribute('data-thimbleform-timer') || '0', 10);
		if (!secs) {
			return;
		}
		var started = form.querySelector('[data-thimbleform-quiz-started]');
		if (started && !started.value) {
			started.value = String(Math.floor(Date.now() / 1000));
		}
		var bar = document.createElement('div');
		bar.className = 'thimbleform-timer';
		bar.setAttribute('data-thimbleform-timer-ui', '');
		bar.innerHTML = '<span class="thimbleform-timer__label"></span>';
		form.insertBefore(bar, form.firstChild);
		var label = bar.querySelector('.thimbleform-timer__label');
		var left = secs;
		function tick() {
			var m = Math.floor(left / 60);
			var s = left % 60;
			label.textContent = m + ':' + (s < 10 ? '0' : '') + s;
			if (left <= 0) {
				window.clearInterval(timer);
				label.textContent = i18n.timeUp || 'Time is up';
				var submit = form.querySelector('[data-thimbleform-submit]') || form.querySelector('button[type="submit"]');
				if (submit) {
					submit.click();
				}
				return;
			}
			left -= 1;
		}
		tick();
		var timer = window.setInterval(tick, 1000);
	}

	function collectPartial(form) {
		var payload = {};
		var fd = new FormData(form);
		fd.forEach(function (value, key) {
			if (key === 'action' || key.indexOf('thimbleform_') === 0 || key === 'g-recaptcha-response') {
				return;
			}
			if (Object.prototype.hasOwnProperty.call(payload, key)) {
				if (!Array.isArray(payload[key])) {
					payload[key] = [payload[key]];
				}
				payload[key].push(String(value));
			} else {
				payload[key] = String(value);
			}
		});
		return payload;
	}

	function initPartial(form) {
		if (form.getAttribute('data-thimbleform-partial') !== '1') {
			return;
		}
		var formId = form.getAttribute('data-thimbleform-form-id') || form.getAttribute('data-form-id') || '';
		var cookie = 'thimbleform_resume_' + formId;
		var token = cookieGet(cookie);
		var ajaxUrl = cfg.ajaxUrl || (window.thimbleform && window.thimbleform.ajaxUrl) || '';

		function formNonce() {
			var el = form.querySelector('[name="thimbleform_nonce"]');
			return el && el.value ? String(el.value) : '';
		}

		function save() {
			if (!ajaxUrl || !formId || !formNonce()) {
				return;
			}
			var body = new FormData();
			body.append('action', 'thimbleform_partial_save');
			body.append('form_id', formId);
			body.append('thimbleform_nonce', formNonce());
			body.append('token', token || '');
			body.append('payload', JSON.stringify(collectPartial(form)));
			body.append('step', form.getAttribute('data-step-index') || '0');
			fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
				.then(function (r) {
					return r.json();
				})
				.then(function (json) {
					if (json && json.success && json.data && json.data.token) {
						token = json.data.token;
						cookieSet(cookie, token, 7);
					}
				})
				.catch(function () {});
		}

		form.addEventListener('change', function () {
			window.clearTimeout(form._nestPartialT);
			form._nestPartialT = window.setTimeout(save, 800);
		});

		if (token && ajaxUrl && formNonce()) {
			var loadBody = new FormData();
			loadBody.append('action', 'thimbleform_partial_load');
			loadBody.append('form_id', formId);
			loadBody.append('thimbleform_nonce', formNonce());
			loadBody.append('token', token);
			fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: loadBody })
				.then(function (r) {
					return r.json();
				})
				.then(function (json) {
					if (!json || !json.success || !json.data || !json.data.data) {
						return;
					}
					var data = json.data.data;
					Object.keys(data).forEach(function (name) {
						var val = data[name];
						var els = form.querySelectorAll('[name="' + name + '"], [name="' + name + '[]"]');
						els.forEach(function (el) {
							if (el.type === 'radio' || el.type === 'checkbox') {
								var list = Array.isArray(val) ? val : [val];
								el.checked = list.indexOf(el.value) >= 0;
							} else if (el.tagName === 'SELECT') {
								el.value = Array.isArray(val) ? val[0] : val;
							} else {
								el.value = Array.isArray(val) ? val.join(', ') : val;
							}
						});
					});
					form.dispatchEvent(new CustomEvent('thimbleform:partial-restored', { bubbles: true }));
				})
				.catch(function () {});
		}
	}

	document.addEventListener('thimbleform:success', function (event) {
		var form = event.target;
		if (!form || !form.matches || !form.matches('[data-thimbleform]')) {
			return;
		}
		var detail = event.detail || {};
		var data = detail.data || {};
		if (data.result) {
			renderResult(form, data.result);
			if (data.result.share_url) {
				data.result.share_url = data.result.share_url;
			}
		}
	});

	document.addEventListener('click', function (event) {
		var btn = event.target.closest('[data-thimbleform-share-url]');
		if (!btn) {
			return;
		}
		var url = btn.getAttribute('data-thimbleform-share-url');
		if (!url) {
			return;
		}
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(url).then(function () {
				btn.textContent = i18n.shareCopied || 'Link copied';
			});
		} else {
			window.prompt('', url);
		}
	});

	function boot() {
		document.querySelectorAll('[data-thimbleform]').forEach(function (form) {
			initTimer(form);
			initPartial(form);
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
