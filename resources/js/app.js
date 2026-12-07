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

    // Initialize GSC Performance Daily Trend Chart.js canvases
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

            new Chart(canvas, {
                type: 'line',
                data: {
                    labels: data.labels,
                    datasets: [
                        {
                            label: 'Clicks',
                            data: data.clicks || [],
                            borderColor: '#171717',
                            backgroundColor: '#FACC15',
                            borderWidth: 3,
                            pointRadius: 4,
                            pointBorderColor: '#171717',
                            pointBackgroundColor: '#FACC15',
                            tension: 0.15,
                            yAxisID: 'yClicks',
                        },
                        {
                            label: 'Impressions',
                            data: data.impressions || [],
                            borderColor: '#2563EB',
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
                    },
                    scales: {
                        x: {
                            ticks: { color: '#171717' },
                            grid: { color: '#E5E7EB' },
                        },
                        yClicks: {
                            type: 'linear',
                            position: 'left',
                            beginAtZero: true,
                            title: { display: true, text: 'Clicks', color: '#171717' },
                            ticks: { color: '#171717' },
                        },
                        yImpressions: {
                            type: 'linear',
                            position: 'right',
                            beginAtZero: true,
                            title: { display: true, text: 'Impressions', color: '#171717' },
                            grid: { drawOnChartArea: false },
                            ticks: { color: '#171717' },
                        },
                    },
                },
            });
        } catch {
            // Silently ignore invalid chart JSON
        }
    });
});
