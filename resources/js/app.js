import './bootstrap';
import * as bootstrap from 'bootstrap';
import { Chart, registerables } from 'chart.js';
import { initArticleAjaxSearch } from './article-search';
import { initAuditProgressCards } from './audit-progress';
import { initLandingPage } from './landing';
import { initSeoOverviewCharts } from './seo-overview-chart';
import { initSaasWizards } from './wizard';

window.bootstrap = bootstrap;
Chart.register(...registerables);

document.addEventListener('DOMContentLoaded', () => {
    initLandingPage(document);
    initArticleAjaxSearch(document);
    initAuditProgressCards(document);
    initSaasWizards(document);
    initSeoOverviewCharts(document);

    // Initialize clean Bootstrap 5 tooltips for subtle metric explanations
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => {
        bootstrap.Tooltip.getOrCreateInstance(el, { trigger: 'hover focus' });
    });

    const shell = document.querySelector('.nb-shell');
    const collapseBtn = document.getElementById('nbSidebarCollapse');

    // Desktop sidebar scroll position preservation across full-page navigation (both Customer & Master Admin)
    document.querySelectorAll('[data-sidebar-scroll]').forEach((sidebarScroll) => {
        const storageKey = `nb-sidebar-scroll-top:${sidebarScroll.id || 'default'}`;
        const persistSidebarScroll = () => {
            try {
                window.sessionStorage.setItem(storageKey, String(Math.max(0, Math.round(sidebarScroll.scrollTop))));
            } catch {
                // Ignore storage restrictions
            }
        };

        try {
            const savedRaw = window.sessionStorage.getItem(storageKey);
            if (savedRaw !== null && /^\d+$/.test(savedRaw)) {
                sidebarScroll.scrollTop = Number(savedRaw);
            }
        } catch {
            // Ignore storage restrictions
        }

        const activeNavLink = sidebarScroll.querySelector('.nb-nav-link.is-active');
        if (activeNavLink) {
            const containerRect = sidebarScroll.getBoundingClientRect();
            const itemRect = activeNavLink.getBoundingClientRect();
            const isAbove = itemRect.top < containerRect.top + 8;
            const isBelow = itemRect.bottom > containerRect.bottom - 8;
            if (isAbove || isBelow) {
                activeNavLink.scrollIntoView({ block: 'nearest', inline: 'nearest' });
                persistSidebarScroll();
            }
        }

        sidebarScroll.addEventListener('scroll', persistSidebarScroll, { passive: true });
        sidebarScroll.addEventListener('click', (event) => {
            if (event.target instanceof Element && event.target.closest('a.nb-nav-link')) {
                persistSidebarScroll();
            }
        });
        window.addEventListener('pagehide', persistSidebarScroll);
    });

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

    // Responsive Sidebar Drawer for Mobile & Tablet (<= 1024px) — Customer & Master Admin
    const drawerBackdrops = Array.from(document.querySelectorAll('[data-drawer-backdrop]'));
    let lastDrawerTrigger = null;

    const closeAllDrawers = (restoreFocus = false) => {
        document.querySelectorAll('[data-drawer-panel].is-drawer-open').forEach((panel) => {
            panel.classList.remove('is-drawer-open');
        });
        document.querySelectorAll('[data-drawer-open]').forEach((btn) => {
            btn.setAttribute('aria-expanded', 'false');
        });
        drawerBackdrops.forEach((bd) => {
            bd.classList.remove('is-open');
            bd.setAttribute('aria-hidden', 'true');
        });
        document.body.classList.remove('nb-body-lock');
        if (restoreFocus && lastDrawerTrigger instanceof HTMLElement) {
            lastDrawerTrigger.focus();
            lastDrawerTrigger = null;
        }
    };

    document.querySelectorAll('[data-drawer-open]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const targetId = trigger.getAttribute('data-drawer-open');
            const panel = targetId ? document.getElementById(targetId) : null;
            if (!panel) {
                return;
            }
            const isOpen = panel.classList.contains('is-drawer-open');
            closeAllSheets();
            closeAllDrawers(false);
            if (!isOpen) {
                lastDrawerTrigger = trigger;
                panel.classList.add('is-drawer-open');
                trigger.setAttribute('aria-expanded', 'true');
                drawerBackdrops.forEach((bd) => {
                    bd.classList.add('is-open');
                    bd.setAttribute('aria-hidden', 'false');
                });
                document.body.classList.add('nb-body-lock');
                const closeBtn = panel.querySelector('[data-drawer-close]');
                if (closeBtn instanceof HTMLElement) {
                    closeBtn.focus();
                }
            }
        });
    });

    document.querySelectorAll('[data-drawer-close]').forEach((btn) => {
        btn.addEventListener('click', () => closeAllDrawers(true));
    });
    drawerBackdrops.forEach((bd) => {
        bd.addEventListener('click', () => closeAllDrawers(true));
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && document.querySelector('[data-drawer-panel].is-drawer-open')) {
            closeAllDrawers(true);
        }
    });
    window.addEventListener('resize', () => {
        if (window.innerWidth > 1024 && document.querySelector('[data-drawer-panel].is-drawer-open')) {
            closeAllDrawers(false);
        }
    }, { passive: true });

    // Collapsible Mobile Filter Panels (< 768px)
    document.querySelectorAll('[data-filter-toggle]').forEach((toggle) => {
        toggle.addEventListener('click', () => {
            const panel = toggle.closest('[data-filter-panel]');
            if (!panel) {
                return;
            }
            const willOpen = !panel.classList.contains('is-open');
            panel.classList.toggle('is-open', willOpen);
            toggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        });
    });

    // Collapsible sidebar navigation groups (strictly independent of top-level items & active route state)
    document.querySelectorAll('[data-nav-accordion]').forEach((toggle) => {
        toggle.addEventListener('click', (event) => {
            event.preventDefault();
            event.stopPropagation();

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

    // Prevent submenu link clicks from bubbling to parent accordion toggles
    document.querySelectorAll('.nb-nav-submenu a.nb-nav-link').forEach((sublink) => {
        sublink.addEventListener('click', (event) => {
            event.stopPropagation();
        });
    });

    // Provider adapter select: show only the credential fields of the chosen adapter
    document.querySelectorAll('[data-adapter-select]').forEach((select) => {
        const sync = () => {
            document.querySelectorAll('[data-adapter-fieldset]').forEach((set) => {
                const active = set.getAttribute('data-adapter-fieldset') === select.value;
                set.classList.toggle('d-none', !active);
                set.querySelectorAll('input').forEach((input) => {
                    input.disabled = !active;
                });
            });
        };
        select.addEventListener('change', sync);
        sync();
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

    // Universal double-submission protection + loading state for ALL mutating forms & [data-submit-lock] forms
    document.querySelectorAll('form').forEach((form) => {
        if (form.hasAttribute('data-wizard-form') || form.hasAttribute('data-no-submit-lock')) {
            return;
        }
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        const isMutating = method !== 'GET' || form.hasAttribute('data-submit-lock');
        if (!isMutating) {
            return;
        }

        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented) {
                return;
            }
            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }

            const submitButton = event.submitter instanceof HTMLElement
                ? event.submitter
                : form.querySelector('button[type="submit"], input[type="submit"]');

            form.dataset.submitting = '1';

            if (submitButton && !submitButton.disabled) {
                submitButton.dataset.originalHtml = submitButton.innerHTML;
                submitButton.disabled = true;
                submitButton.classList.add('is-loading');
                submitButton.setAttribute('aria-busy', 'true');
                const loadingText = submitButton.getAttribute('data-loading-text');
                if (loadingText && submitButton.tagName === 'BUTTON') {
                    submitButton.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span><span>${loadingText}</span>`;
                }
            }
        });
    });

    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) {
            return;
        }
        document.querySelectorAll('form[data-submitting="1"]').forEach((form) => {
            delete form.dataset.submitting;
        });
        document.querySelectorAll('button.is-loading[data-original-html]').forEach((btn) => {
            btn.innerHTML = btn.dataset.originalHtml;
            btn.disabled = false;
            btn.classList.remove('is-loading');
            btn.removeAttribute('aria-busy');
        });
    });

    // Password visibility toggle buttons (Auth forms)
    document.querySelectorAll('[data-password-toggle]').forEach((toggleBtn) => {
        toggleBtn.addEventListener('click', () => {
            const targetId = toggleBtn.getAttribute('data-password-toggle');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) {
                return;
            }
            const show = input.getAttribute('type') === 'password';
            input.setAttribute('type', show ? 'text' : 'password');
            toggleBtn.setAttribute('aria-pressed', show ? 'true' : 'false');
            const icon = toggleBtn.querySelector('i');
            if (icon) {
                icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
            }
        });
    });

    // 6-digit OTP numeric-only input & paste sanitizer (smooth mobile & desktop UX)
    document.querySelectorAll('[data-otp-input]').forEach((otpInput) => {
        const sanitize = () => {
            const digits = (otpInput.value || '').replace(/\D/g, '').slice(0, 6);
            if (otpInput.value !== digits) {
                otpInput.value = digits;
            }
        };
        otpInput.addEventListener('input', sanitize);
        otpInput.addEventListener('paste', () => {
            window.setTimeout(sanitize, 0);
        });
    });

    // Live 60s resend OTP countdown timer
    document.querySelectorAll('[data-resend-countdown]').forEach((resendBtn) => {
        let remaining = Number.parseInt(resendBtn.getAttribute('data-resend-countdown') || '0', 10);
        if (!Number.isFinite(remaining) || remaining <= 0) {
            return;
        }
        const label = resendBtn.querySelector('[data-resend-label]');
        resendBtn.disabled = true;
        const timer = window.setInterval(() => {
            remaining -= 1;
            if (remaining <= 0) {
                window.clearInterval(timer);
                resendBtn.disabled = false;
                if (label) {
                    label.textContent = 'Kirim Ulang Kode OTP';
                }
            } else if (label) {
                label.textContent = `Kirim ulang (${remaining}d)`;
            }
        }, 1000);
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
                            borderColor: '#2563EB',
                            backgroundColor: chartType === 'bar' ? 'rgba(37, 99, 235, 0.85)' : 'rgba(37, 99, 235, 0.08)',
                            borderWidth: 2,
                            fill: chartType === 'line',
                            pointRadius: chartType === 'line' ? 0 : 3,
                            pointHoverRadius: 4,
                            pointHoverBackgroundColor: '#2563EB',
                            tension: 0.25,
                            yAxisID: 'yClicks',
                        },
                        {
                            label: 'Impressions',
                            data: data.impressions || [],
                            borderColor: '#6366F1',
                            backgroundColor: chartType === 'bar' ? 'rgba(99, 102, 241, 0.35)' : 'transparent',
                            borderWidth: 1.75,
                            borderDash: chartType === 'line' ? [4, 3] : [],
                            fill: false,
                            pointRadius: 0,
                            pointHoverRadius: 4,
                            pointHoverBackgroundColor: '#6366F1',
                            tension: 0.25,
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
                            align: 'end',
                            labels: {
                                color: '#334155',
                                usePointStyle: true,
                                pointStyle: 'circle',
                                boxWidth: 7,
                                boxHeight: 7,
                                font: { family: 'Plus Jakarta Sans', size: 12, weight: '600' },
                            },
                        },
                        tooltip: {
                            backgroundColor: '#0F172A',
                            titleColor: '#F8FAFC',
                            bodyColor: '#E2E8F0',
                            padding: 10,
                            cornerRadius: 8,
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
                                color: '#64748B',
                                maxRotation: 0,
                                autoSkip: true,
                                maxTicksLimit: 8,
                                font: { family: 'Plus Jakarta Sans', size: 11 },
                            },
                            grid: { display: false },
                        },
                        yClicks: {
                            type: 'linear',
                            position: 'left',
                            beginAtZero: true,
                            border: { display: false },
                            grid: { color: 'rgba(15, 23, 42, 0.06)' },
                            title: { display: true, text: 'Clicks', color: '#64748B', font: { size: 11 } },
                            ticks: { color: '#64748B', precision: 0, font: { size: 11 } },
                        },
                        yImpressions: {
                            type: 'linear',
                            position: 'right',
                            beginAtZero: true,
                            border: { display: false },
                            title: { display: true, text: 'Impressions', color: '#64748B', font: { size: 11 } },
                            grid: { drawOnChartArea: false },
                            ticks: { color: '#64748B', precision: 0, font: { size: 11 } },
                        },
                    },
                },
            });
        } catch {
            // Silently ignore invalid chart JSON
        }
    });

    // Persistent Queue Activity Bar (bounded polling while active, stops on terminal)
    const queueRegion = document.getElementById('nbQueueStatusRegion');
    const queueList = document.getElementById('nbQueueStatusList');
    if (queueRegion && queueList) {
        const pollUrl = queueRegion.getAttribute('data-queue-poll-url');
        const dismissKey = 'nb-dismissed-queue-runs';
        const getDismissed = () => {
            try {
                const raw = window.sessionStorage.getItem(dismissKey);
                const parsed = raw ? JSON.parse(raw) : [];
                return Array.isArray(parsed) ? new Set(parsed) : new Set();
            } catch {
                return new Set();
            }
        };
        const saveDismissed = (set) => {
            try {
                window.sessionStorage.setItem(dismissKey, JSON.stringify(Array.from(set).slice(-30)));
            } catch {
                // Ignore storage errors
            }
        };
        const escapeHtml = (str) => String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');

        const formatDuration = (seconds) => {
            const total = Math.max(0, Number(seconds) || 0);
            if (total < 60) return `${total}d`;
            const m = Math.floor(total / 60);
            const s = total % 60;
            return `${m}m ${s}d`;
        };

        const suppressArticleId = Number(queueRegion.getAttribute('data-suppress-article-id') || 0);
        const renderQueueJobs = (jobs) => {
            const dismissed = getDismissed();
            const visible = (Array.isArray(jobs) ? jobs : []).filter((job) => {
                if (suppressArticleId > 0 && Number(job.article_id || 0) === suppressArticleId) {
                    return false;
                }
                return !(job.is_terminal && dismissed.has(job.uuid));
            });
            if (visible.length === 0) {
                queueRegion.classList.add('d-none');
                queueList.innerHTML = '';
                return;
            }
            queueRegion.classList.remove('d-none');
            queueList.innerHTML = visible.map((job) => {
                const isTerminal = Boolean(job.is_terminal);
                const pct = typeof job.progress_pct === 'number' ? job.progress_pct : null;
                const iconHtml = !isTerminal
                    ? '<span class="nb-spinner" aria-hidden="true"></span>'
                    : (job.status === 'completed'
                        ? '<i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i>'
                        : (job.status === 'failed'
                            ? '<i class="bi bi-exclamation-octagon-fill text-danger" aria-hidden="true"></i>'
                            : '<i class="bi bi-slash-circle-fill text-warning" aria-hidden="true"></i>'));
                const metaParts = [`<span>Modul: <strong>${escapeHtml(job.module)}</strong></span>`];
                if (job.started_at) metaParts.push(`<span>Mulai: <strong>${escapeHtml(job.started_at)}</strong></span>`);
                metaParts.push(`<span>Durasi: <strong>${formatDuration(job.duration_seconds)}</strong></span>`);
                if (job.total_items !== null && job.total_items !== undefined) {
                    metaParts.push(`<span>Diproses: <strong>${Number(job.processed_items || 0)} / ${Number(job.total_items)}</strong></span>`);
                } else if (Number(job.processed_items || 0) > 0) {
                    metaParts.push(`<span>Diproses: <strong>${Number(job.processed_items)} item</strong></span>`);
                }
                if (Number(job.failed_items || 0) > 0) {
                    metaParts.push(`<span class="text-danger">Gagal: <strong>${Number(job.failed_items)}</strong></span>`);
                }
                const badgeClass = `nb-badge nb-badge-${escapeHtml(job.badge_variant || 'neutral')}`;
                const badgeText = escapeHtml(job.status_label) + (pct !== null && !isTerminal ? ` (${pct}%)` : '');
                const dismissBtn = isTerminal
                    ? `<button type="button" class="btn-nb btn-nb-sm" data-queue-dismiss="${escapeHtml(job.uuid)}" aria-label="Tutup notifikasi proses"><i class="bi bi-x-lg" aria-hidden="true"></i></button>`
                    : '';
                const progressHtml = !isTerminal
                    ? `<div class="nb-queue-progress" role="progressbar" aria-label="Progres ${escapeHtml(job.job_name)}" ${pct !== null ? `aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100"` : ''}>${pct === null || job.is_indeterminate ? '<div class="nb-queue-progress-indeterminate"></div>' : `<div class="nb-queue-progress-bar" style="width: ${pct}%;"></div>`}</div>`
                    : '';
                const errorHtml = job.error_message ? `<div class="nb-queue-error">${escapeHtml(job.error_message)}</div>` : '';

                return `<div class="nb-queue-item nb-queue-item-${escapeHtml(job.status)}" data-job-uuid="${escapeHtml(job.uuid)}">
                    <div class="nb-queue-item-head">
                        <div class="nb-queue-item-title-wrap">
                            ${iconHtml}
                            <div class="min-w-0">
                                <div class="nb-queue-title">${escapeHtml(job.job_name)}</div>
                                <div class="nb-queue-meta">${metaParts.join('')}</div>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-2 flex-shrink-0">
                            <span class="${badgeClass}"><span>${badgeText}</span></span>
                            ${dismissBtn}
                        </div>
                    </div>
                    ${progressHtml}
                    ${errorHtml}
                </div>`;
            }).join('');
        };

        queueRegion.addEventListener('click', (event) => {
            const btn = event.target instanceof Element ? event.target.closest('[data-queue-dismiss]') : null;
            if (!btn) return;
            const uuid = btn.getAttribute('data-queue-dismiss');
            if (!uuid) return;
            const dismissed = getDismissed();
            dismissed.add(uuid);
            saveDismissed(dismissed);
            btn.closest('.nb-queue-item')?.remove();
            if (!queueList.querySelector('.nb-queue-item')) {
                queueRegion.classList.add('d-none');
            }
        });

        // Hide already-dismissed terminal items on initial SSR render
        const initialDismissed = getDismissed();
        queueList.querySelectorAll('.nb-queue-item[data-job-uuid]').forEach((el) => {
            const uuid = el.getAttribute('data-job-uuid');
            if (uuid && initialDismissed.has(uuid) && el.querySelector('[data-queue-dismiss]')) {
                el.remove();
            }
        });
        if (!queueList.querySelector('.nb-queue-item')) {
            queueRegion.classList.add('d-none');
        }

        if (pollUrl && queueRegion.getAttribute('data-queue-has-active') === '1') {
            let pollCount = 0;
            const maxPolls = 60;
            const queueTimer = window.setInterval(async () => {
                pollCount += 1;
                if (pollCount > maxPolls) {
                    window.clearInterval(queueTimer);
                    return;
                }
                try {
                    const res = await fetch(pollUrl, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    if (!res.ok) {
                        window.clearInterval(queueTimer);
                        return;
                    }
                    const payload = await res.json();
                    renderQueueJobs(payload.jobs || []);
                    if (!payload.has_active) {
                        window.clearInterval(queueTimer);
                    }
                } catch {
                    // Stop quietly on repeated failures after maxPolls
                }
            }, 3000);
        }
    }
});
