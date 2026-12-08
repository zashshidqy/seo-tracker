import './bootstrap';
import * as bootstrap from 'bootstrap';
import { Chart, registerables } from 'chart.js';

window.bootstrap = bootstrap;
Chart.register(...registerables);

document.addEventListener('DOMContentLoaded', () => {
    const sidebar = document.getElementById('nbSidebar');
    const backdrop = document.getElementById('nbSidebarBackdrop');
    const toggleBtn = document.getElementById('nbSidebarToggle');
    const closeBtn = document.getElementById('nbSidebarClose');

    const closeSidebar = () => {
        sidebar?.classList.remove('is-open');
        backdrop?.classList.remove('is-open');
        toggleBtn?.setAttribute('aria-expanded', 'false');
    };

    const openSidebar = () => {
        sidebar?.classList.add('is-open');
        backdrop?.classList.add('is-open');
        toggleBtn?.setAttribute('aria-expanded', 'true');
    };

    toggleBtn?.addEventListener('click', () => {
        if (sidebar?.classList.contains('is-open')) {
            closeSidebar();
        } else {
            openSidebar();
        }
    });

    closeBtn?.addEventListener('click', closeSidebar);
    backdrop?.addEventListener('click', closeSidebar);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebar?.classList.contains('is-open')) {
            closeSidebar();
        }
    });

    // Prevent accidental double submission on forms marked with data-submit-lock
    document.querySelectorAll('form[data-submit-lock]').forEach((form) => {
        form.addEventListener('submit', () => {
            const submitButton = form.querySelector('button[type="submit"]');
            if (submitButton && !submitButton.disabled) {
                submitButton.disabled = true;
                const loadingText = submitButton.getAttribute('data-loading-text');
                if (loadingText) {
                    submitButton.textContent = loadingText;
                }
            }
        });
    });

    // Bounded frontend status polling for queued/running async jobs (max 30 checks, every 4s)
    document.querySelectorAll('[data-job-poll-url]').forEach((container) => {
        const pollUrl = container.getAttribute('data-job-poll-url');
        if (!pollUrl) {
            return;
        }

        let attempts = 0;
        const maxAttempts = 30;
        const timer = window.setInterval(async () => {
            attempts += 1;
            if (attempts > maxAttempts) {
                window.clearInterval(timer);
                return;
            }

            try {
                const res = await fetch(pollUrl, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                });
                if (!res.ok) {
                    window.clearInterval(timer);
                    return;
                }
                const payload = await res.json();
                if (payload && payload.is_terminal === true) {
                    window.clearInterval(timer);
                    window.location.reload();
                }
            } catch {
                // Keep quiet on transient network error and stop after maxAttempts
            }
        }, 4000);
    });

    // Initialize GSC Performance Chart.js canvases (daily line trend or active-preset top-10 bar)
    document.querySelectorAll('canvas[data-gsc-trend-chart]').forEach((canvas) => {
        const rawPayload = canvas.getAttribute('data-gsc-trend-chart');
        if (!rawPayload) {
            return;
        }

        try {
            const data = JSON.parse(rawPayload);
            if (!Array.isArray(data.labels) || data.labels.length === 0) {
                return;
            }

            const chartType = data.mode === 'bar' ? 'bar' : 'line';
            const fullLabels = Array.isArray(data.full_labels) && data.full_labels.length === data.labels.length
                ? data.full_labels
                : data.labels;

            new Chart(canvas, {
                type: chartType,
                data: {
                    labels: data.labels,
                    datasets: [
                        {
                            label: 'Clicks',
                            data: data.clicks || [],
                            borderColor: '#171717',
                            backgroundColor: '#FACC15',
                            borderWidth: chartType === 'bar' ? 2 : 3,
                            pointRadius: 4,
                            pointBorderColor: '#171717',
                            pointBackgroundColor: '#FACC15',
                            tension: 0.15,
                            yAxisID: 'yClicks',
                        },
                        {
                            label: 'Impressions',
                            data: data.impressions || [],
                            borderColor: '#171717',
                            backgroundColor: '#93C5FD',
                            borderWidth: 2,
                            pointRadius: 3,
                            pointBorderColor: '#171717',
                            pointBackgroundColor: '#93C5FD',
                            tension: 0.15,
                            yAxisID: 'yImpressions',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: {
                                color: '#171717',
                                font: { family: 'Plus Jakarta Sans', weight: 'bold' },
                            },
                        },
                        tooltip: {
                            callbacks: {
                                title: (items) => {
                                    const idx = items[0]?.dataIndex ?? 0;
                                    return fullLabels[idx] ?? items[0]?.label ?? '';
                                },
                            },
                        },
                    },
                    scales: {
                        x: {
                            ticks: {
                                color: '#171717',
                                maxRotation: 35,
                                autoSkip: true,
                            },
                            grid: { color: '#E5E7EB' },
                        },
                        yClicks: {
                            type: 'linear',
                            position: 'left',
                            beginAtZero: true,
                            title: { display: true, text: 'Clicks', color: '#171717' },
                            ticks: { color: '#171717', precision: 0 },
                        },
                        yImpressions: {
                            type: 'linear',
                            position: 'right',
                            beginAtZero: true,
                            title: { display: true, text: 'Impressions', color: '#171717' },
                            grid: { drawOnChartArea: false },
                            ticks: { color: '#171717', precision: 0 },
                        },
                    },
                },
            });
        } catch {
            // Silently ignore invalid chart JSON
        }
    });
});
