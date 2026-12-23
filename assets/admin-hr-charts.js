/**
 * Thimbleform Pro — Recruiting dashboard charts (Chart.js from Free).
 */
(function () {
	'use strict';

	var ChartLib = window.Chart;
	if (!ChartLib) {
		return;
	}

	function parseJson(node) {
		if (!node) {
			return null;
		}
		try {
			return JSON.parse(node.textContent || '{}');
		} catch (e) {
			return null;
		}
	}

	function isDark() {
		var body = document.body;
		if (!body) {
			return false;
		}
		if (body.classList.contains('thimbleform-theme-dark')) {
			return true;
		}
		if (body.classList.contains('thimbleform-theme-light')) {
			return false;
		}
		return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
	}

	function pixelRatio() {
		var dpr = window.devicePixelRatio || 1;
		return dpr > 1 ? dpr : 1;
	}

	function theme() {
		var dark = isDark();
		return {
			grid: dark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(15, 23, 42, 0.06)',
			tick: dark ? '#9aa3b5' : '#64748b',
			line: '#2563eb',
			fill: dark ? 'rgba(59, 130, 246, 0.18)' : 'rgba(37, 99, 235, 0.12)',
			pointBg: dark ? '#161921' : '#ffffff',
			tooltipBg: dark ? '#1c2030' : '#0f172a',
			tooltipTitle: dark ? '#eef0f5' : '#f8fafc',
			tooltipBody: dark ? '#c5cdd8' : '#e2e8f0',
			tooltipBorder: dark ? 'rgba(148, 163, 184, 0.28)' : 'rgba(148, 163, 184, 0.35)',
		};
	}

	function formatDay(iso) {
		if (!iso) {
			return '';
		}
		try {
			return new Date(iso + 'T12:00:00').toLocaleDateString(undefined, {
				day: 'numeric',
				month: 'short',
			});
		} catch (e) {
			return iso;
		}
	}

	function niceYMax(values) {
		var max = 0;
		(values || []).forEach(function (v) {
			var n = Number(v) || 0;
			if (n > max) {
				max = n;
			}
		});
		if (max <= 0) {
			return 1;
		}
		if (max <= 2) {
			return max + 1;
		}
		if (max <= 5) {
			return max + 1;
		}
		return Math.ceil(max * 1.15);
	}

	function mountLine(canvas, payload) {
		if (!canvas || !payload || !payload.labels) {
			return;
		}
		var c = theme();
		var values = payload.values || [];
		var yMax = niceYMax(values);

		new ChartLib(canvas.getContext('2d'), {
			type: 'line',
			data: {
				labels: payload.labels,
				datasets: [
					{
						label: payload.label || 'Applications',
						data: values,
						borderColor: c.line,
						backgroundColor: c.fill,
						borderWidth: 2,
						fill: true,
						tension: 0.28,
						spanGaps: true,
						clip: false,
						pointRadius: function (ctx) {
							var v = ctx.parsed && typeof ctx.parsed.y === 'number' ? ctx.parsed.y : 0;
							return v > 0 ? 3.5 : 0;
						},
						pointHoverRadius: 5,
						pointHitRadius: 14,
						pointBackgroundColor: c.pointBg,
						pointBorderColor: c.line,
						pointBorderWidth: 2,
					},
				],
			},
			options: {
				responsive: true,
				maintainAspectRatio: false,
				devicePixelRatio: pixelRatio(),
				animation: false,
				layout: {
					padding: {
						top: 16,
						right: 14,
						bottom: 4,
						left: 2,
					},
				},
				interaction: { mode: 'index', intersect: false },
				plugins: {
					legend: { display: false },
					tooltip: {
						backgroundColor: c.tooltipBg,
						titleColor: c.tooltipTitle,
						bodyColor: c.tooltipBody,
						borderColor: c.tooltipBorder,
						borderWidth: 1,
						padding: 10,
						displayColors: false,
						caretPadding: 8,
						callbacks: {
							title: function (items) {
								return items.length ? formatDay(String(items[0].label || '')) : '';
							},
							label: function (item) {
								var y = item.parsed && item.parsed.y;
								if (y === null || y === undefined || (typeof y === 'number' && isNaN(y))) {
									return '0';
								}
								return String(y);
							},
						},
					},
				},
				scales: {
					x: {
						offset: true,
						grid: { display: false },
						border: { display: false },
						ticks: {
							color: c.tick,
							font: { size: 11 },
							padding: 8,
							maxRotation: 0,
							autoSkip: true,
							maxTicksLimit: 6,
							callback: function (value) {
								return formatDay(String(this.getLabelForValue(value) || ''));
							},
						},
					},
					y: {
						beginAtZero: true,
						suggestedMax: yMax,
						border: { display: false },
						grid: {
							color: c.grid,
							drawTicks: false,
							lineWidth: 1,
						},
						ticks: {
							color: c.tick,
							font: { size: 11 },
							precision: 0,
							maxTicksLimit: 4,
							padding: 8,
							stepSize: yMax <= 4 ? 1 : undefined,
						},
					},
				},
			},
		});
	}

	function boot() {
		var root = document.querySelector('[data-thimbleform-hr-charts]');
		if (!root) {
			return;
		}
		mountLine(
			root.querySelector('[data-thimbleform-hr-line-canvas]'),
			parseJson(root.querySelector('[data-thimbleform-hr-line]'))
		);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
