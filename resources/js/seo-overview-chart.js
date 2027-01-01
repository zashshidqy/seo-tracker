import { Chart } from 'chart.js';

/**
 * Interactive Organic Search Performance Chart for `/seo-analysis`.
 *
 * Modes:
 * - combined : Dual-axis Clicks (left) + Impressions (right)
 * - clicks   : Single Clicks line (+ optional dashed previous-period comparison)
 * - impressions : Single Impressions line (+ optional dashed comparison)
 * - ctr      : Single CTR (%) line (+ optional dashed comparison)
 * - position : Single Average Position line with inverted Y-axis (lower = better)
 */
export function initSeoOverviewCharts(root = document) {
    root.querySelectorAll('[data-seo-overview-chart-wrap]').forEach((wrap) => {
        const canvas = wrap.querySelector('canvas[data-seo-overview-chart]');
        if (!canvas) {
            return;
        }

        const raw = canvas.getAttribute('data-seo-overview-chart');
        if (!raw) {
            return;
        }

        let payload;
        try {
            payload = JSON.parse(raw);
        } catch {
            return;
        }

        if (!payload || !payload.has_data || !Array.isArray(payload.labels) || payload.labels.length === 0) {
            return;
        }

        const buttons = Array.from(wrap.querySelectorAll('[data-chart-mode]'));
        const positionHint = wrap.querySelector('[data-position-hint]');
        let chartInstance = null;

        const nfInt = new Intl.NumberFormat('id-ID');
        const nfDec = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 2 });
        const fmtCompact = (v) => {
            const n = Number(v);
            if (!Number.isFinite(n)) return String(v);
            if (Math.abs(n) >= 1_000_000) return `${(n / 1_000_000).toFixed(1).replace(/\.0$/, '')}M`;
            if (Math.abs(n) >= 1_000) return `${(n / 1_000).toFixed(1).replace(/\.0$/, '')}k`;
            return nfInt.format(n);
        };

        const fontFamily = "'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif";
        const gridColor = 'rgba(15, 23, 42, 0.06)';
        const tickColor = '#64748B';

        const buildConfig = (mode) => {
            const hasCmp = Boolean(payload.has_comparison);
            const dates = Array.isArray(payload.dates) ? payload.dates : payload.labels;

            const baseOptions = {
                responsive: true,
                maintainAspectRatio: false,
                layout: {
                    padding: { top: 4, right: 14, bottom: 0, left: 4 },
                },
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        display: true,
                        position: 'top',
                        align: 'end',
                        labels: {
                            color: '#334155',
                            usePointStyle: true,
                            pointStyle: 'circle',
                            boxWidth: 7,
                            boxHeight: 7,
                            padding: 16,
                            font: { family: fontFamily, size: 12, weight: '600' },
                        },
                    },
                    tooltip: {
                        backgroundColor: '#0F172A',
                        titleColor: '#F8FAFC',
                        bodyColor: '#E2E8F0',
                        borderColor: 'rgba(148, 163, 184, 0.25)',
                        borderWidth: 1,
                        padding: 11,
                        cornerRadius: 8,
                        titleFont: { family: fontFamily, size: 12, weight: '700' },
                        bodyFont: { family: fontFamily, size: 12, weight: '500' },
                        callbacks: {
                            title: (items) => {
                                const idx = items[0]?.dataIndex ?? 0;
                                return dates[idx] || items[0]?.label || '';
                            },
                            label: (ctx) => {
                                const val = ctx.parsed?.y;
                                if (val === null || val === undefined || Number.isNaN(val)) {
                                    return `${ctx.dataset.label}: —`;
                                }
                                if (mode === 'ctr') {
                                    return `${ctx.dataset.label}: ${nfDec.format(val)}%`;
                                }
                                if (mode === 'position') {
                                    return `${ctx.dataset.label}: ${nfDec.format(val)}`;
                                }
                                return `${ctx.dataset.label}: ${nfInt.format(Math.round(val))}`;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        border: { color: 'rgba(15, 23, 42, 0.08)' },
                        ticks: {
                            color: tickColor,
                            maxRotation: 0,
                            autoSkip: true,
                            maxTicksLimit: 8,
                            font: { family: fontFamily, size: 11, weight: '500' },
                        },
                    },
                },
            };

            if (mode === 'combined') {
                return {
                    type: 'line',
                    data: {
                        labels: payload.labels,
                        datasets: [
                            {
                                label: 'Organic Clicks',
                                data: payload.clicks || [],
                                borderColor: '#2563EB',
                                backgroundColor: 'rgba(37, 99, 235, 0.08)',
                                borderWidth: 2,
                                fill: true,
                                tension: 0.25,
                                pointRadius: 0,
                                pointHoverRadius: 4,
                                pointHoverBackgroundColor: '#2563EB',
                                yAxisID: 'yLeft',
                            },
                            {
                                label: 'Impressions',
                                data: payload.impressions || [],
                                borderColor: '#6366F1',
                                backgroundColor: 'transparent',
                                borderWidth: 1.75,
                                borderDash: [4, 3],
                                fill: false,
                                tension: 0.25,
                                pointRadius: 0,
                                pointHoverRadius: 4,
                                pointHoverBackgroundColor: '#6366F1',
                                yAxisID: 'yRight',
                            },
                        ],
                    },
                    options: {
                        ...baseOptions,
                        scales: {
                            ...baseOptions.scales,
                            yLeft: {
                                type: 'linear',
                                position: 'left',
                                beginAtZero: true,
                                border: { display: false },
                                grid: { color: gridColor },
                                ticks: {
                                    color: tickColor,
                                    precision: 0,
                                    padding: 6,
                                    font: { family: fontFamily, size: 11 },
                                    callback: (v) => fmtCompact(v),
                                },
                            },
                            yRight: {
                                type: 'linear',
                                position: 'right',
                                beginAtZero: true,
                                border: { display: false },
                                grid: { drawOnChartArea: false },
                                ticks: {
                                    color: tickColor,
                                    precision: 0,
                                    padding: 6,
                                    font: { family: fontFamily, size: 11 },
                                    callback: (v) => fmtCompact(v),
                                },
                            },
                        },
                    },
                };
            }

            const modeMeta = {
                clicks: {
                    label: 'Organic Clicks',
                    prevLabel: 'Clicks (Periode Sebelumnya)',
                    series: payload.clicks || [],
                    prevSeries: payload.prev_clicks || [],
                    color: '#2563EB',
                    fill: 'rgba(37, 99, 235, 0.08)',
                    reverse: false,
                    tickFmt: (v) => nfInt.format(v),
                },
                impressions: {
                    label: 'Impressions',
                    prevLabel: 'Impressions (Periode Sebelumnya)',
                    series: payload.impressions || [],
                    prevSeries: payload.prev_impressions || [],
                    color: '#6366F1',
                    fill: 'rgba(99, 102, 241, 0.08)',
                    reverse: false,
                    tickFmt: (v) => nfInt.format(v),
                },
                ctr: {
                    label: 'Average CTR (%)',
                    prevLabel: 'CTR (Periode Sebelumnya)',
                    series: payload.ctr || [],
                    prevSeries: payload.prev_ctr || [],
                    color: '#0D9488',
                    fill: 'rgba(13, 148, 136, 0.08)',
                    reverse: false,
                    tickFmt: (v) => `${nfDec.format(v)}%`,
                },
                position: {
                    label: 'Average Position',
                    prevLabel: 'Position (Periode Sebelumnya)',
                    series: payload.position || [],
                    prevSeries: payload.prev_position || [],
                    color: '#D97706',
                    fill: 'rgba(217, 119, 6, 0.07)',
                    reverse: true,
                    tickFmt: (v) => nfDec.format(v),
                },
            }[mode];

            const datasets = [
                {
                    label: modeMeta.label,
                    data: modeMeta.series,
                    borderColor: modeMeta.color,
                    backgroundColor: modeMeta.fill,
                    borderWidth: 2,
                    fill: true,
                    tension: 0.25,
                    pointRadius: 0,
                    pointHoverRadius: 4,
                    pointHoverBackgroundColor: modeMeta.color,
                    spanGaps: true,
                },
            ];

            if (hasCmp && Array.isArray(modeMeta.prevSeries) && modeMeta.prevSeries.some((v) => v !== null)) {
                datasets.push({
                    label: modeMeta.prevLabel,
                    data: modeMeta.prevSeries,
                    borderColor: '#94A3B8',
                    backgroundColor: 'transparent',
                    borderWidth: 1.5,
                    borderDash: [5, 4],
                    fill: false,
                    tension: 0.25,
                    pointRadius: 0,
                    pointHoverRadius: 3,
                    spanGaps: true,
                });
            }

            return {
                type: 'line',
                data: {
                    labels: payload.labels,
                    datasets,
                },
                options: {
                    ...baseOptions,
                    scales: {
                        ...baseOptions.scales,
                        y: {
                            type: 'linear',
                            position: 'left',
                            reverse: modeMeta.reverse,
                            beginAtZero: !modeMeta.reverse,
                            min: modeMeta.reverse ? 1 : undefined,
                            border: { display: false },
                            grid: { color: gridColor },
                            ticks: {
                                color: tickColor,
                                font: { family: fontFamily, size: 11 },
                                callback: modeMeta.tickFmt,
                            },
                        },
                    },
                },
            };
        };

        const renderMode = (mode) => {
            if (chartInstance) {
                chartInstance.destroy();
            }
            chartInstance = new Chart(canvas, buildConfig(mode));

            buttons.forEach((btn) => {
                const active = btn.getAttribute('data-chart-mode') === mode;
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            if (positionHint) {
                positionHint.classList.toggle('d-none', mode !== 'position');
            }
        };

        buttons.forEach((btn) => {
            btn.addEventListener('click', () => {
                const mode = btn.getAttribute('data-chart-mode') || 'combined';
                renderMode(mode);
            });
        });

        renderMode('combined');
    });
}
