/**
 * Builder hints for Pro field option formats.
 */
(function () {
	'use strict';

	var i18n = (window.thimbleformProFields && window.thimbleformProFields.i18n) || {};

	function tipFor(type) {
		if (type === 'rating') {
			return i18n.ratingOptions || '';
		}
		if (type === 'scale') {
			return i18n.scaleOptions || '';
		}
		if (type === 'ranking') {
			return i18n.rankingOptions || '';
		}
		if (type === 'matrix') {
			return i18n.matrixOptions || '';
		}
		if (type === 'payment') {
			return i18n.paymentOptions || '';
		}
		return '';
	}

	function syncCard(card) {
		var typeEl = card.querySelector('[data-thimbleform-type]');
		var type = typeEl ? typeEl.value : '';
		var tip = tipFor(type);
		var options = card.querySelector('[data-thimbleform-show="options"]');
		if (!options) {
			return;
		}
		var help = options.querySelector('.thimbleform-admin__tip, .thimbleform-pro-options-hint');
		if (!tip) {
			if (help && help.classList.contains('thimbleform-pro-options-hint')) {
				help.hidden = true;
			}
			return;
		}
		if (!help || !help.classList.contains('thimbleform-pro-options-hint')) {
			help = document.createElement('p');
			help.className = 'description thimbleform-pro-options-hint';
			options.appendChild(help);
		}
		help.hidden = false;
		help.textContent = tip;
	}

	function boot() {
		document.querySelectorAll('[data-thimbleform-field]').forEach(syncCard);
	}

	document.addEventListener('change', function (event) {
		if (!event.target.matches('[data-thimbleform-type]')) {
			return;
		}
		var card = event.target.closest('[data-thimbleform-field]');
		if (card) {
			syncCard(card);
		}
	});

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
