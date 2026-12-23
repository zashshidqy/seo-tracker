import './bootstrap';
import * as bootstrap from 'bootstrap';
import { Chart, registerables } from 'chart.js';
import { initArticleAjaxSearch } from './article-search';

window.bootstrap = bootstrap;
Chart.register(...registerables);

document.addEventListener('DOMContentLoaded', () => {
    initArticleAjaxSearch(document);

    const shell = document.querySelector('.nb-shell');
    const collapseBtn = document.getElementById('nbSidebarCollapse');

    // Desktop collapsible sidebar persisted in localStorage
    const collapseStorageKey = 'nb-sidebar-collapsed';
    try {
        if (shell && window.localStorage.getItem(collapseStorageKey) === '1') {
            shell.classList.add('is-sidebar-collapsed');
            collapseBtn?.setAttribute('aria-expanded', 'false');
        }
    } catch {
        // Ignore storage restrictions
    }

    collapseBtn?.addEventListener('click', () => {
        if (!shell) {
            return;
        }
        const collapsed = shell.classList.toggle('is-sidebar-collapsed');
        collapseBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
        try {
            window.localStorage.setItem(collapseStorageKey, collapsed ? '1' : '0');
        } catch {
            // Ignore storage restrictions
        }
    });

    // Mobile Bottom Sheets for SEO Tools & More menus
    const sheetBackdrop = document.getElementById('nbSheetBackdrop');
    const closeAllSheets = () => {
        document.querySelectorAll('.nb-bottom-sheet.is-open').forEach((sheet) => {
            sheet.classList.remove('is-open');
            sheet.setAttribute('aria-hidden', 'true');
        });
        document.querySelectorAll('[data-sheet-open]').forEach((btn) => {
            btn.setAttribute('aria-expanded', 'false');
        });
        sheetBackdrop?.classList.remove('is-open');
        document.body.classList.remove('nb-body-lock');
    };

    document.querySelectorAll('[data-sheet-open]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const targetId = trigger.getAttribute('data-sheet-open');
            const sheet = targetId ? document.getElementById(targetId) : null;
            if (!sheet) {
                return;
            }
            const alreadyOpen = sheet.classList.contains('is-open');
            closeAllSheets();
            if (!alreadyOpen) {
                sheet.classList.add('is-open');
                sheet.setAttribute('aria-hidden', 'false');
                trigger.setAttribute('aria-expanded', 'true');
                sheetBackdrop?.classList.add('is-open');
                document.body.classList.add('nb-body-lock');
            }
        });
    });

    document.querySelectorAll('[data-sheet-close]').forEach((btn) => {
        btn.addEventListener('click', closeAllSheets);
    });
    sheetBackdrop?.addEventListener('click', closeAllSheets);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.querySelector('.nb-bottom-sheet.is-open')) {
            closeAllSheets();
        }
    });

    // Collapsible sidebar navigation groups (e.g. SEO Tools for Staff & Management)
    document.querySelectorAll('[data-nav-accordion]').forEach((toggle) => {
        toggle.addEventListener('click', () => {
            const targetId = toggle.getAttribute('data-nav-accordion');
            if (!targetId) {
                return;
            }
            const submenu = document.getElementById(targetId);
            if (!submenu) {
                return;
            }
            const willOpen = submenu.classList.contains('d-none');
            submenu.classList.toggle('d-none', !willOpen);
            toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            toggle.closest('.nb-nav-group')?.classList.toggle('is-open', willOpen);
        });
    });

    // CSP-safe confirmation prompts on destructive forms (replaces inline onsubmit)
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const message = form.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?';
            if (!window.confirm(message)) {
                event.preventDefault();
            }
        });
    });

    // CSP-safe auto-submit on selects (replaces inline onchange)
    document.querySelectorAll('[data-auto-submit]').forEach((control) => {
        control.addEventListener('change', () => {
            if (control.form) {
                control.form.submit();
            }
        });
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

    // Copy-to-clipboard buttons for AI recommendations & meta tags
    document.querySelectorAll('[data-copy-text]').forEach((button) => {
        button.addEventListener('click', async () => {
            const text = button.getAttribute('data-copy-text') || '';
            if (!text) {
                return;
            }
            const originalHtml = button.innerHTML;
            try {
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    await navigator.clipboard.writeText(text);
                } else {
                    const helper = document.createElement('textarea');
                    helper.value = text;
                    helper.setAttribute('readonly', '');
                    helper.style.position = 'absolute';
                    helper.style.left = '-9999px';
                    document.body.appendChild(helper);
                    helper.select();
                    document.execCommand('copy');
                    document.body.removeChild(helper);
                }
                button.textContent = 'Tersalin!';
                window.setTimeout(() => {
                    button.innerHTML = originalHtml;
                }, 1500);
            } catch {
                // Keep UI clean if clipboard permission is denied
            }
        });
    });

    // Initialize Admin AI Daily Usage Chart.js canvas
    document.querySelectorAll('canvas[data-ai-usage-chart]').forEach((canvas) => {
        const rawPayload = canvas.getAttribute('data-ai-usage-chart');
        if (!rawPayload) {
            return;
        }
        try {
            const data = JSON.parse(rawPayload);
            if (!Array.isArray(data.labels) || data.labels.length === 0) {
                return;
            }
            new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: data.labels,
                    datasets: [
                        {
                            label: 'Analisis Sukses (Kredit)',
                            data: data.used_credits || [],
                            backgroundColor: '#FACC15',
                            borderColor: '#171717',
                            borderWidth: 2,
                        },
                        {
                            label: 'Cache Hits (0 Kredit)',
                            data: data.cache_hits || [],
                            backgroundColor: '#93C5FD',
                            borderColor: '#171717',
                            borderWidth: 2,
                        },
                        {
                            label: 'Gagal API',
                            data: data.failed_requests || [],
                            backgroundColor: '#FCA5A5',
                            borderColor: '#171717',
                            borderWidth: 2,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: { color: '#171717', font: { family: 'Plus Jakarta Sans', weight: 'bold' } },
                        },
                    },
                    scales: {
                        x: { ticks: { color: '#171717' }, grid: { color: '#E5E7EB' } },
                        y: { beginAtZero: true, ticks: { color: '#171717', precision: 0 } },
                    },
                },
            });
        } catch {
            // Ignore malformed chart payload
        }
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

    // Auto-open Bootstrap modal when server-side validation failed inside a modal form (e.g. Admin Data Reset)
    document.querySelectorAll('.modal[data-auto-open="1"]').forEach((modalEl) => {
        const instance = bootstrap.Modal.getOrCreateInstance(modalEl);
        instance.show();
    });

    // Global Standardized Period Filter (Custom date panel toggle + client-side validation + loading cue)
    document.querySelectorAll('[data-period-filter]').forEach((container) => {
        const customToggle = container.querySelector('[data-period-custom-toggle]');
        const customPanel = container.querySelector('[data-period-custom-panel]');
        const customForm = container.querySelector('[data-period-custom-form]');
        const startInput = container.querySelector('[data-period-start]');
        const endInput = container.querySelector('[data-period-end]');
        const errorWrap = container.querySelector('[data-period-client-error]');
        const errorText = container.querySelector('[data-period-client-error-text]');
        const maxDate = container.dataset.maxDate || '';
        const minDate = container.dataset.minDate || '';

        const showClientError = (msg) => {
            if (!errorWrap || !errorText) {
                return;
            }
            if (!msg) {
                errorWrap.classList.add('d-none');
                errorText.textContent = '';
                return;
            }
            errorText.textContent = msg;
            errorWrap.classList.remove('d-none');
        };

        customToggle?.addEventListener('click', () => {
            if (!customPanel) {
                return;
            }
            const willOpen = customPanel.classList.contains('d-none');
            customPanel.classList.toggle('d-none', !willOpen);
            customToggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            customToggle.classList.toggle('is-active', willOpen);
            if (willOpen) {
                startInput?.focus();
            }
        });

        customForm?.addEventListener('submit', (event) => {
            const startVal = (startInput?.value || '').trim();
            const endVal = (endInput?.value || '').trim();
            showClientError('');

            if (!startVal || !endVal) {
                event.preventDefault();
                showClientError('Tanggal mulai dan tanggal akhir wajib diisi.');
                return;
            }
            if (startVal > endVal) {
                event.preventDefault();
                showClientError('Tanggal mulai tidak boleh melebihi tanggal akhir.');
                return;
            }
            if (maxDate && (startVal > maxDate || endVal > maxDate)) {
                event.preventDefault();
                showClientError(`Tanggal masa depan tidak diperbolehkan (maksimal ${maxDate}).`);
                return;
            }
            if (minDate && startVal < minDate) {
                event.preventDefault();
                showClientError(`Tanggal mulai melewati batas histori data yang tersedia (mulai ${minDate}).`);
            }
        });

        container.querySelectorAll('[data-period-link]').forEach((link) => {
            link.addEventListener('click', () => {
                link.classList.add('is-loading');
            });
        });
    });

    // Ranking Monitor: Article-first Yoast Focus Keyphrase autofill & quick-keyword chips
    document.querySelectorAll('[data-ranking-article-checker]').forEach((form) => {
        const keywordInput = form.querySelector('[data-ranking-keyword-input]');
        const yoastBox = form.querySelector('[data-ranking-yoast-box]');
        const yoastText = form.querySelector('[data-ranking-yoast-text]');
        const useYoastBtn = form.querySelector('[data-ranking-use-yoast]');

        form.addEventListener('nb:article-selected', (event) => {
            const article = event.detail || {};
            if (yoastBox) {
                yoastBox.classList.remove('d-none');
            }
            if (article.focus_keyword) {
                if (yoastText) {
                    yoastText.textContent = article.focus_keyword;
                }
                if (useYoastBtn) {
                    useYoastBtn.classList.remove('d-none');
                    useYoastBtn.dataset.keyword = article.focus_keyword;
                }
                if (keywordInput && keywordInput.value.trim() === '') {
                    keywordInput.value = article.focus_keyword;
                }
            } else {
                if (yoastText) {
                    yoastText.textContent = 'Belum ditentukan di Yoast (isi keyword manual di samping)';
                }
                if (useYoastBtn) {
                    useYoastBtn.classList.add('d-none');
                    useYoastBtn.dataset.keyword = '';
                }
            }
        });

        form.addEventListener('nb:article-cleared', () => {
            yoastBox?.classList.add('d-none');
        });

        useYoastBtn?.addEventListener('click', () => {
            const kw = useYoastBtn.dataset.keyword || '';
            if (keywordInput && kw !== '') {
                keywordInput.value = kw;
                keywordInput.focus();
            }
        });

        form.querySelectorAll('[data-ranking-quick-kw]').forEach((chip) => {
            chip.addEventListener('click', () => {
                if (keywordInput) {
                    keywordInput.value = chip.getAttribute('data-ranking-quick-kw') || '';
                    keywordInput.focus();
                }
            });
        });
    });

    // Ranking Monitor: Dual-Series Desktop vs Mobile History Chart (inverted Y-axis, no interpolated fake dates)
    document.querySelectorAll('canvas[data-ranking-history-chart]').forEach((canvas) => {
        const rawPayload = canvas.getAttribute('data-ranking-history-chart');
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
                            label: 'Desktop (Organic Rank)',
                            data: data.desktop || [],
                            borderColor: '#171717',
                            backgroundColor: '#FACC15',
                            borderWidth: 3,
                            pointRadius: 5,
                            pointBorderColor: '#171717',
                            pointBackgroundColor: '#FACC15',
                            spanGaps: false,
                            tension: 0.15,
                        },
                        {
                            label: 'Mobile (Organic Rank)',
                            data: data.mobile || [],
                            borderColor: '#1D4ED8',
                            backgroundColor: '#93C5FD',
                            borderWidth: 3,
                            pointRadius: 5,
                            pointBorderColor: '#171717',
                            pointBackgroundColor: '#93C5FD',
                            spanGaps: false,
                            tension: 0.15,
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
                            labels: { color: '#171717', font: { family: 'Plus Jakarta Sans', weight: 'bold' } },
                        },
                    },
                    scales: {
                        x: { ticks: { color: '#171717' }, grid: { color: '#E5E7EB' } },
                        y: {
                            reverse: true,
                            min: 1,
                            ticks: { color: '#171717', precision: 0, callback: (val) => `#${val}` },
                            title: { display: true, text: 'Organic Position (#1 Terbaik)', color: '#171717' },
                        },
                    },
                },
            });
        } catch {
            // Ignore malformed chart payload
        }
    });

    // Reports Period Trend Chart (Audits + Issues bars & Avg SEO Score line)
    document.querySelectorAll('canvas[data-report-trend-chart]').forEach((canvas) => {
        const rawPayload = canvas.getAttribute('data-report-trend-chart');
        if (!rawPayload) {
            return;
        }
        try {
            const data = JSON.parse(rawPayload);
            if (!Array.isArray(data.labels) || data.labels.length === 0) {
                return;
            }
            new Chart(canvas, {
                type: 'bar',
                data: {
                    labels: data.labels,
                    datasets: [
                        {
                            type: 'bar',
                            label: 'Total Audit',
                            data: data.audits || [],
                            backgroundColor: '#FACC15',
                            borderColor: '#171717',
                            borderWidth: 2,
                            yAxisID: 'yCount',
                        },
                        {
                            type: 'bar',
                            label: 'SEO Issues',
                            data: data.issues || [],
                            backgroundColor: '#FCA5A5',
                            borderColor: '#171717',
                            borderWidth: 2,
                            yAxisID: 'yCount',
                        },
                        {
                            type: 'line',
                            label: 'Rata-rata SEO Score',
                            data: data.avg_score || [],
                            borderColor: '#1D4ED8',
                            backgroundColor: '#93C5FD',
                            borderWidth: 3,
                            pointRadius: 4,
                            pointBorderColor: '#171717',
                            pointBackgroundColor: '#93C5FD',
                            spanGaps: true,
                            tension: 0.2,
                            yAxisID: 'yScore',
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
                            labels: { color: '#171717', font: { family: 'Plus Jakarta Sans', weight: 'bold' } },
                        },
                    },
                    scales: {
                        x: {
                            ticks: { color: '#171717', maxRotation: 35, autoSkip: true },
                            grid: { color: '#E5E7EB' },
                        },
                        yCount: {
                            type: 'linear',
                            position: 'left',
                            beginAtZero: true,
                            title: { display: true, text: 'Jumlah Audit / Issues', color: '#171717' },
                            ticks: { color: '#171717', precision: 0 },
                        },
                        yScore: {
                            type: 'linear',
                            position: 'right',
                            min: 0,
                            max: 100,
                            title: { display: true, text: 'Rata-rata SEO Score', color: '#171717' },
                            grid: { drawOnChartArea: false },
                            ticks: { color: '#171717' },
                        },
                    },
                },
            });
        } catch {
            // Ignore malformed chart payload
        }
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
