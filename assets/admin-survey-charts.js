/**
 * Thimbleform Pro — survey response charts on the dashboard.
 */
(function () {
	'use strict';

	var ChartLib = window.Chart;
	// Mid-tone hues that stay distinct from each other on light and dark cards.
	var COLORS = [
		'#3b76f6', // blue
		'#8b7cf6', // violet
		'#14b8a6', // teal
		'#f5a524', // amber
		'#f2694b', // coral
		'#38bdf8', // sky
		'#d466c4', // orchid
		'#84a83a', // olive
		'#5b6cc9', // indigo
		'#c98a5b', // clay
		'#4f9d8f', // pine
		'#94a3b8', // slate
	];
	var VIOLET = '#6366f1';
	var VIOLET_SOFT = 'rgba(99, 102, 241, 0.45)';
	var GRID = 'rgba(148, 163, 184, 0.18)';
	var TICK = '#8790a3';
	var MUTED = '#6b6b80';
	var INK = '#01123e';

	function parsePayload() {
		var node = document.querySelector('[data-thimbleform-survey-charts]');
		if (!node) {
			return null;
		}
		try {
			return JSON.parse(node.textContent || '{}');
		} catch (e) {
			return null;
		}
	}

	function palette(n) {
		var out = [];
		for (var i = 0; i < n; i++) {
			out.push(COLORS[i % COLORS.length]);
		}
		return out;
	}

	function sumValues(values) {
		var total = 0;
		(values || []).forEach(function (v) {
			total += Number(v) || 0;
		});
		return total;
	}

	function boot() {
		if (!ChartLib) {
			return;
		}
		var payload = parsePayload();
		if (!payload || !Array.isArray(payload.charts)) {
			return;
		}
		document.querySelectorAll('[data-thimbleform-survey-chart]').forEach(function (canvas) {
			var index = parseInt(canvas.getAttribute('data-chart-index') || '0', 10);
			var chart = payload.charts[index];
			if (!chart) {
				return;
			}
			var type = chart.chart === 'bar' ? 'bar' : 'doughnut';
			var labels = chart.labels || [];
			var values = chart.values || [];
			var colors = palette(labels.length);
			var plot = canvas.closest('.thimbleform-dash__response-plot');
			if (plot) {
				plot.classList.add(
					type === 'bar'
						? 'thimbleform-dash__response-plot--bar'
						: 'thimbleform-dash__response-plot--doughnut'
				);
			}

			var total = sumValues(values);
			var leadIdx = 0;
			var leadVal = -1;
			values.forEach(function (v, i) {
				var n = Number(v) || 0;
				if (n > leadVal) {
					leadVal = n;
					leadIdx = i;
				}
			});
			var leadPct = total > 0 ? Math.round((leadVal / total) * 100) : 0;

			var hubValue = plot ? plot.querySelector('[data-thimbleform-response-hub-value]') : null;
			var hubLabel = plot ? plot.querySelector('[data-thimbleform-response-hub-label]') : null;
			if (type === 'doughnut' && hubValue) {
				hubValue.textContent = leadPct + '%';
			}
			if (type === 'doughnut' && hubLabel) {
				hubLabel.textContent = labels[leadIdx] || '';
				hubLabel.setAttribute('title', labels[leadIdx] || '');
			}

			var card = canvas.closest('.thimbleform-dash__response-card');
			if (card && type === 'doughnut') {
				card.querySelectorAll('[data-thimbleform-answer-swatch]').forEach(function (el, i) {
					el.style.backgroundColor = colors[i] || COLORS[0];
				});
				card.querySelectorAll('[data-thimbleform-answer-fill]').forEach(function (el, i) {
					el.style.backgroundColor = colors[i] || COLORS[0];
				});
			}

			var dpr = window.devicePixelRatio || 1;
			new ChartLib(canvas.getContext('2d'), {
				type: type,
				data: {
					labels: labels,
					datasets: [
						{
							data: values,
							backgroundColor: type === 'bar' ? VIOLET_SOFT : colors,
							borderColor: type === 'bar' ? VIOLET : 'transparent',
							borderWidth: 0,
							borderRadius: type === 'bar' ? 4 : labels.length > 1 ? 6 : 0,
							borderSkipped: false,
							spacing: type === 'doughnut' && labels.length > 1 ? 4 : 0,
							hoverOffset: type === 'doughnut' ? 4 : 0,
							maxBarThickness: 18,
							hoverBackgroundColor: type === 'bar' ? VIOLET : undefined,
						},
					],
				},
				options: {
					responsive: true,
					maintainAspectRatio: false,
					devicePixelRatio: dpr > 1 ? dpr : 1,
					animation: false,
					cutout: type === 'doughnut' ? '72%' : undefined,
					rotation: type === 'doughnut' ? -0.5 * Math.PI : undefined,
					layout: {
						padding: type === 'doughnut' ? 6 : 0,
					},
					plugins: {
						legend: { display: false },
						tooltip: {
							backgroundColor: INK,
							titleColor: '#f8fafc',
							bodyColor: '#e2e8f0',
							padding: 10,
							cornerRadius: 8,
							displayColors: true,
							boxWidth: 8,
							boxHeight: 8,
							usePointStyle: true,
							callbacks: {
								label: function (ctx) {
									var v = 0;
									if (type === 'doughnut') {
										v = Number(ctx.parsed) || 0;
									} else if (ctx.parsed && typeof ctx.parsed.y === 'number') {
										v = ctx.parsed.y;
									}
									var pct = total > 0 ? Math.round((v / total) * 100) : 0;
									if (type === 'doughnut') {
										return (ctx.label || '') + ': ' + v + ' (' + pct + '%)';
									}
									return (ctx.label || '') + ': ' + v;
								},
							},
						},
					},
					scales:
						type === 'bar'
							? {
									x: {
										grid: { display: false },
										border: { display: false },
										ticks: {
											font: { size: 9 },
											color: TICK,
											maxRotation: 0,
											autoSkip: true,
											maxTicksLimit: 8,
										},
									},
									y: {
										beginAtZero: true,
										border: { display: false },
										ticks: { precision: 0, font: { size: 9 }, color: TICK },
										grid: { color: GRID, drawTicks: false },
									},
							  }
							: undefined,
				},
			});
		});
	}

	function bindFormSwitch() {
		document.querySelectorAll('[data-thimbleform-responses-form]').forEach(function (sel) {
			sel.addEventListener('change', function () {
				var url = sel.value;
				if (url) {
					window.location.href = url;
				}
			});
		});
	}

	function start() {
		bindFormSwitch();
		boot();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
