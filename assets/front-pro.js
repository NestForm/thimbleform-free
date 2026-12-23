/**
 * Thimbleform Pro front: multi-step, branch rules, calculated fields, repeaters.
 * Loaded only when Thimbleform Pro is licensed.
 */
(function () {
	'use strict';

	function emit(form, name, detail, cancelable) {
		if (!form) {
			return true;
		}
		if (typeof window.thimbleformEmit === 'function') {
			return window.thimbleformEmit(form, name, detail, cancelable);
		}
		return true;
	}

	function formMsg(form, key, fallback) {
		if (typeof window.thimbleformFormMsg === 'function') {
			return window.thimbleformFormMsg(form, key, fallback);
		}
		return fallback;
	}

	function clientHints(form, opts) {
		if (typeof window.thimbleformClientHints === 'function') {
			return window.thimbleformClientHints(form, opts);
		}
		return {};
	}

	function clearErrors(form) {
		if (typeof window.thimbleformClearErrors === 'function') {
			window.thimbleformClearErrors(form);
		}
	}

	function setStatus(form, msg, type) {
		if (typeof window.thimbleformSetStatus === 'function') {
			window.thimbleformSetStatus(form, msg, type);
		}
	}

	function conditionPasses(el, form) {
		if (typeof window.thimbleformConditionPasses === 'function') {
			return window.thimbleformConditionPasses(el, form);
		}
		return true;
	}

	function getSteps(form) {
		try {
			var raw = form.getAttribute('data-steps');
			var steps = raw ? JSON.parse(raw) : [];
			return Array.isArray(steps) ? steps.map(Number) : [];
		} catch (e) {
			return [];
		}
	}

	function getStepIndex(form) {
		return parseInt(form.getAttribute('data-step-index') || '0', 10) || 0;
	}

	function setStepIndex(form, index, meta) {
		var steps = getSteps(form);
		if (!steps.length) {
			return false;
		}
		meta = meta || {};
		var previousIndex = getStepIndex(form);
		index = Math.max(0, Math.min(index, steps.length - 1));
		var willChange = previousIndex !== index;

		if (willChange && !meta.force) {
			if (
				!emit(
					form,
					'thimbleform:before-step-change',
					{
						index: index,
						previousIndex: previousIndex,
						step: steps[index],
						previousStep: steps[previousIndex],
						total: steps.length,
						reason: meta.reason || 'set',
					},
					true
				)
			) {
				return false;
			}
		}

		form.setAttribute('data-step-index', String(index));
		var current = String(steps[index]);

		// Prefer step panels; fall back to per-field hiding.
		var panels = form.querySelectorAll('[data-thimbleform-step-panel]');
		if (panels.length) {
			panels.forEach(function (panel) {
				var match = String(panel.getAttribute('data-step') || '') === current;
				panel.hidden = !match;
				panel.classList.toggle('is-active', match);
				panel.classList.toggle('is-step-hidden', !match);
			});
		} else {
			form.querySelectorAll('[data-field-name][data-field-step]').forEach(function (el) {
				var step = String(el.getAttribute('data-field-step') || '1');
				var match = step === current;
				el.hidden = !match;
				el.classList.toggle('is-step-hidden', !match);
			});
		}

		var prev = form.querySelector('[data-thimbleform-prev]');
		var next = form.querySelector('[data-thimbleform-next]');
		var submit = form.querySelector('[data-thimbleform-submit]');
		var captcha = form.querySelector('[data-thimbleform-captcha-wrap]');
		var isFirst = index === 0;
		var isLast = index === steps.length - 1;

		if (prev) {
			prev.hidden = isFirst;
		}
		if (next) {
			next.hidden = isLast;
		}
		if (submit) {
			submit.hidden = !isLast;
		}
		if (captcha) {
			captcha.hidden = !isLast;
		}

		var fill = form.querySelector('[data-thimbleform-progress-fill]');
		if (fill) {
			fill.style.width = ((index + 1) / steps.length) * 100 + '%';
		}
		form.querySelectorAll('[data-thimbleform-progress-step]').forEach(function (li, i) {
			li.classList.toggle('is-active', i === index);
			li.classList.toggle('is-done', i < index);
		});

		if (willChange || meta.force) {
			emit(form, 'thimbleform:step-change', {
				index: index,
				previousIndex: previousIndex,
				step: steps[index],
				previousStep: steps[previousIndex],
				total: steps.length,
				reason: meta.reason || 'set',
			});
			updateVisitedSteps(form, steps[index]);
			window.setTimeout(function () {
				focusStepStart(form);
			}, 0);
		}
		return true;
	}

	function updateVisitedSteps(form, step) {
		var input = form.querySelector('[data-thimbleform-visited-steps]');
		if (!input) {
			return;
		}
		var map = {};
		String(input.value || '')
			.split(',')
			.forEach(function (part) {
				var n = parseInt(part, 10);
				if (n > 0) {
					map[n] = true;
				}
			});
		map[parseInt(step, 10) || 1] = true;
		input.value = Object.keys(map)
			.map(Number)
			.sort(function (a, b) {
				return a - b;
			})
			.join(',');
	}

	function focusStepStart(form) {
		var panel = form.querySelector('[data-thimbleform-step-panel].is-active') || form;
		var title = panel.querySelector('.thimbleform__step-title');
		if (title) {
			if (!title.hasAttribute('tabindex')) {
				title.setAttribute('tabindex', '-1');
			}
			title.focus({ preventScroll: false });
			return;
		}
		var first = panel.querySelector(
			'.thimbleform__input, .thimbleform__textarea, .thimbleform-select__trigger, .thimbleform__checkbox'
		);
		if (first && typeof first.focus === 'function') {
			first.focus({ preventScroll: false });
		}
	}

	function getBranchRules(form) {
		try {
			var raw = form.getAttribute('data-branch-rules');
			var rules = raw ? JSON.parse(raw) : [];
			return Array.isArray(rules) ? rules : [];
		} catch (e) {
			return [];
		}
	}

	function resolveBranchTarget(form, fromStep) {
		var rules = getBranchRules(form);
		var probe = document.createElement('div');
		for (var i = 0; i < rules.length; i++) {
			var rule = rules[i];
			if (Number(rule.from) !== Number(fromStep)) {
				continue;
			}
			probe.setAttribute('data-condition-field', rule.field || '');
			probe.setAttribute('data-condition-op', rule.op || 'equals');
			probe.setAttribute('data-condition-value', rule.value || '');
			if (conditionPasses(probe, form)) {
				return Number(rule.to);
			}
		}
		return null;
	}

	function stepIndexOf(form, stepNum) {
		var steps = getSteps(form);
		for (var i = 0; i < steps.length; i++) {
			if (Number(steps[i]) === Number(stepNum)) {
				return i;
			}
		}
		return -1;
	}

	function initSteps(form) {
		if (!form.hasAttribute('data-thimbleform-steps')) {
			return;
		}
		form._liteStepHistory = [];
		setStepIndex(form, getStepIndex(form), { reason: 'init', force: true });

		var next = form.querySelector('[data-thimbleform-next]');
		var prev = form.querySelector('[data-thimbleform-prev]');

		if (next) {
			next.addEventListener('click', function () {
				clearErrors(form);
				setStatus(form, '', '');
				var steps = getSteps(form);
				var index = getStepIndex(form);
				var current = steps[index];
				var hints = clientHints(form, { step: current });
				if (Object.keys(hints).length) {
					showFieldErrors(form, hints);
					var msg =
						form.getAttribute('data-error-generic') || 'Please check the highlighted fields.';
					setStatus(form, msg, 'error');
					emit(form, 'thimbleform:validation-error', {
						errors: hints,
						message: msg,
						source: 'step-next',
						step: current,
						stepIndex: index,
					});
					return;
				}
				var targetStep = resolveBranchTarget(form, current);
				var targetIndex = targetStep ? stepIndexOf(form, targetStep) : -1;
				form._liteStepHistory = form._liteStepHistory || [];
				var fromIndex = index;
				var moved = false;
				if (targetIndex >= 0 && targetIndex !== index) {
					moved = setStepIndex(form, targetIndex, { reason: 'branch' });
				} else {
					moved = setStepIndex(form, index + 1, { reason: 'next' });
				}
				if (moved) {
					form._liteStepHistory.push(fromIndex);
				}
			});
		}

		if (prev) {
			prev.addEventListener('click', function () {
				clearErrors(form);
				setStatus(form, '', '');
				var history = form._liteStepHistory || [];
				if (history.length) {
					setStepIndex(form, history.pop(), { reason: 'prev' });
					return;
				}
				setStepIndex(form, getStepIndex(form) - 1, { reason: 'prev' });
			});
		}
	}
	function numericValue(raw) {
		var s = String(raw == null ? '' : raw).trim();
		if (s === '' || isNaN(s)) {
			return 0;
		}
		return parseFloat(s);
	}

	function evalFormula(formula, values) {
		var expr = String(formula || '').replace(/\{([a-zA-Z0-9_]+)\}/g, function (_, key) {
			return String(numericValue(values[key]));
		});
		expr = expr.toLowerCase().replace(/\s+/g, '');
		if (!/^[0-9+\-*/().,minaxroud]+$/.test(expr)) {
			return '';
		}
		try {
			/* eslint-disable no-new-func */
			var fn = new Function(
				'min',
				'max',
				'round',
				'"use strict"; return (' +
					expr
						.replace(/min\(/g, 'min(')
						.replace(/max\(/g, 'max(')
						.replace(/round\(/g, 'round(') +
					');'
			);
			/* eslint-enable no-new-func */
			var result = fn(Math.min, Math.max, Math.round);
			if (typeof result !== 'number' || !isFinite(result)) {
				return '';
			}
			return String(Math.round(result * 1e8) / 1e8);
		} catch (err) {
			return '';
		}
	}

	function collectScopeValues(scope) {
		var values = {};
		if (!scope) {
			return values;
		}
		scope.querySelectorAll('input, select, textarea').forEach(function (el) {
			if (!el.name || el.disabled) {
				return;
			}
			var name = el.name;
			var m = name.match(/(?:^|\[)([a-zA-Z0-9_]+)\]?$/);
			var key = m ? m[1] : name;
			if (el.type === 'checkbox') {
				if (el.name.slice(-2) === '[]') {
					return;
				}
				values[key] = el.checked ? 1 : 0;
				return;
			}
			if (el.type === 'radio') {
				if (el.checked) {
					values[key] = el.value;
				}
				return;
			}
			values[key] = el.value;
		});
		return values;
	}

	function recalculateIn(scope) {
		if (!scope) {
			return;
		}
		scope.querySelectorAll('[data-thimbleform-calculated]').forEach(function (input) {
			var formula = input.getAttribute('data-thimbleform-formula') || '';
			var row = input.closest('[data-thimbleform-repeater-row]');
			var values = collectScopeValues(row || scope.closest('[data-thimbleform]') || scope);
			// Merge form-level values for top-level calculated fields.
			if (!row) {
				var form = scope.closest('[data-thimbleform]') || scope;
				values = Object.assign({}, collectScopeValues(form), values);
			} else {
				var form2 = scope.closest('[data-thimbleform]');
				if (form2) {
					values = Object.assign({}, collectScopeValues(form2), values);
				}
			}
			input.value = evalFormula(formula, values);
		});
	}

	function initCalculated(form) {
		if (!form.querySelector('[data-thimbleform-calculated]')) {
			return;
		}
		var run = function () {
			recalculateIn(form);
		};
		form.addEventListener('input', run);
		form.addEventListener('change', run);
		run();
	}

	function syncRepeaterRemoveButtons(repeater) {
		var rowsWrap = repeater.querySelector('[data-thimbleform-repeater-rows]');
		if (!rowsWrap) {
			return;
		}
		var list = rowsWrap.querySelectorAll(':scope > [data-thimbleform-repeater-row]');
		var onlyOne = list.length <= 1;
		list.forEach(function (row) {
			var btn = row.querySelector('[data-thimbleform-repeater-remove]');
			if (btn) {
				btn.hidden = onlyOne;
			}
		});
	}

	function reindexRepeater(repeater) {
		var rows = repeater.querySelector('[data-thimbleform-repeater-rows]');
		if (!rows) {
			return;
		}
		var base = repeater.getAttribute('data-thimbleform-repeater-name') || '';
		rows.querySelectorAll(':scope > [data-thimbleform-repeater-row]').forEach(function (row, index) {
			row.querySelectorAll('[name]').forEach(function (input) {
				var name = input.nameAttribute('name') || '';
				if (!base || name.indexOf(base + '[') !== 0) {
					return;
				}
				input.name = name.replace(
					new RegExp('^' + base.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '\\[\\d+\\]'),
					base + '[' + index + ']'
				);
			});
			row.querySelectorAll('[id]').forEach(function (el) {
				var id = el.id || '';
				el.id = id.replace(/-\d+-/, '-' + index + '-');
			});
			row.querySelectorAll('label[for]').forEach(function (lab) {
				var f = lab.getAttribute('for') || '';
				lab.setAttribute('for', f.replace(/-\d+-/, '-' + index + '-'));
			});
		});
		syncRepeaterRemoveButtons(repeater);
	}

	function initRepeaters(form) {
		form.querySelectorAll('[data-thimbleform-repeater]').forEach(function (repeater) {
			syncRepeaterRemoveButtons(repeater);
			if (repeater.getAttribute('data-thimbleform-repeater-bound')) {
				return;
			}
			repeater.setAttribute('data-thimbleform-repeater-bound', '1');
		});
	}

	document.addEventListener('click', function (event) {
		var addBtn = event.target.closest('[data-thimbleform-repeater-add]');
		if (addBtn) {
			event.preventDefault();
			var repeater = addBtn.closest('[data-thimbleform-repeater]');
			if (!repeater) {
				return;
			}
			var rows = repeater.querySelector('[data-thimbleform-repeater-rows]');
			var tpl = repeater.querySelector('[data-thimbleform-repeater-template]');
			if (!rows || !tpl) {
				return;
			}
			var index = rows.querySelectorAll(':scope > [data-thimbleform-repeater-row]').length;
			var html = tpl.innerHTML.replace(/__INDEX__/g, String(index));
			var wrap = document.createElement('div');
			wrap.innerHTML = html.trim();
			var node = wrap.firstElementChild;
			if (node) {
				rows.appendChild(node);
				initRepeaters(node);
				reindexRepeater(repeater);
				var form = repeater.closest('[data-thimbleform]');
				if (form) {
					recalculateIn(form);
				}
			}
			return;
		}
		var removeBtn = event.target.closest('[data-thimbleform-repeater-remove]');
		if (removeBtn) {
			event.preventDefault();
			var row = removeBtn.closest('[data-thimbleform-repeater-row]');
			var rep = removeBtn.closest('[data-thimbleform-repeater]');
			if (!row || !rep || removeBtn.hidden) {
				return;
			}
			var list = rep.querySelector('[data-thimbleform-repeater-rows]');
			if (!list || list.querySelectorAll(':scope > [data-thimbleform-repeater-row]').length <= 1) {
				return;
			}
			row.remove();
			reindexRepeater(rep);
			var form2 = rep.closest('[data-thimbleform]');
			if (form2) {
				recalculateIn(form2);
			}
		}
	});
	window.thimbleformSteps = {
		getSteps: getSteps,
		getStepIndex: getStepIndex,
		setStepIndex: setStepIndex,
	};

	window.thimbleformInitProFront = function (form) {
		initSteps(form);
		initCalculated(form);
		initRepeaters(form);
	};
})();
