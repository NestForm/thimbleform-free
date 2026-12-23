/**
 * Apply the collapsed sidebar class before first paint.
 */
(function () {
	'use strict';

	// The full sidebar leaves no room for content on phones.
	if (window.innerWidth <= 782) {
		document.documentElement.classList.add('thimbleform-sidebar-collapsed');
	}

	try {
		if (window.localStorage.getItem('thimbleform_sidebar_collapsed') === '1') {
			document.documentElement.classList.add('thimbleform-sidebar-collapsed');
		}
	} catch (err) {
		/* ignore */
	}
})();
