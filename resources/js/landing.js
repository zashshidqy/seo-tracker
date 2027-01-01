/**
 * Interactive Landing Page Controller (Zero heavy libraries)
 * - Mobile/tablet navigation drawer toggle (<= 1024px)
 * - Interactive live preview tabs (Ringkasan / Audit Artikel / Keyword)
 * - Interactive FAQ accordion with ARIA states
 * - Optional Monthly/Annual pricing toggle (when annual prices exist in DB)
 * - IntersectionObserver scroll-reveal respecting prefers-reduced-motion
 * - Smooth button loading feedback for navigation CTAs & quick-start form
 */

export function initLandingPage(root = document) {
    const landingRoot = root.querySelector('[data-landing-page]');
    if (!landingRoot) {
        return;
    }

    const prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // 1. Mobile / Tablet Navigation Menu Toggle
    const navToggle = landingRoot.querySelector('[data-lp-nav-toggle]');
    const mobileMenu = landingRoot.querySelector('[data-lp-mobile-menu]');

    const closeMobileMenu = (restoreFocus = false) => {
        if (!mobileMenu || !navToggle) return;
        mobileMenu.classList.remove('is-open');
        mobileMenu.setAttribute('aria-hidden', 'true');
        navToggle.setAttribute('aria-expanded', 'false');
        if (restoreFocus && navToggle instanceof HTMLElement) {
            navToggle.focus();
        }
    };

    navToggle?.addEventListener('click', () => {
        if (!mobileMenu) return;
        const willOpen = !mobileMenu.classList.contains('is-open');
        mobileMenu.classList.toggle('is-open', willOpen);
        mobileMenu.setAttribute('aria-hidden', willOpen ? 'false' : 'true');
        navToggle.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });

    mobileMenu?.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => closeMobileMenu(false));
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && mobileMenu?.classList.contains('is-open')) {
            closeMobileMenu(true);
        }
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth > 1024 && mobileMenu?.classList.contains('is-open')) {
            closeMobileMenu(false);
        }
    }, { passive: true });

    // 2. Interactive Dashboard Preview Tabs
    const previewTabs = Array.from(landingRoot.querySelectorAll('[data-lp-preview-tab]'));
    const previewPanels = Array.from(landingRoot.querySelectorAll('[data-lp-preview-panel]'));

    previewTabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const target = tab.getAttribute('data-lp-preview-tab');
            previewTabs.forEach((t) => {
                const active = t === tab;
                t.classList.toggle('is-active', active);
                t.setAttribute('aria-selected', active ? 'true' : 'false');
            });
            previewPanels.forEach((panel) => {
                const match = panel.getAttribute('data-lp-preview-panel') === target;
                panel.classList.toggle('is-active', match);
                panel.hidden = !match;
            });
        });
    });

    // 3. Billing Cycle Toggle (only present when at least one DB plan has annual_price_amount > 0)
    const billingBtns = Array.from(landingRoot.querySelectorAll('[data-lp-billing]'));
    const priceNodes = Array.from(landingRoot.querySelectorAll('[data-lp-plan-price]'));
    const planCtas = Array.from(landingRoot.querySelectorAll('[data-lp-plan-cta]'));

    billingBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            const cycle = btn.getAttribute('data-lp-billing') || 'monthly';
            billingBtns.forEach((b) => {
                const active = b === btn;
                b.classList.toggle('is-active', active);
                b.setAttribute('aria-pressed', active ? 'true' : 'false');
            });

            priceNodes.forEach((node) => {
                const monthly = node.getAttribute('data-price-monthly') || '';
                const annual = node.getAttribute('data-price-annual') || monthly;
                node.innerHTML = cycle === 'annual' ? annual : monthly;
            });

            planCtas.forEach((cta) => {
                const baseHref = cta.getAttribute('data-base-href');
                if (!baseHref) return;
                const url = new URL(baseHref, window.location.origin);
                if (cycle === 'annual') {
                    url.searchParams.set('billing', 'annual');
                } else {
                    url.searchParams.delete('billing');
                }
                cta.setAttribute('href', url.pathname + url.search);
            });
        });
    });

    // 4. Accessible FAQ Accordion
    const faqTriggers = Array.from(landingRoot.querySelectorAll('[data-lp-faq-trigger]'));
    faqTriggers.forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const panelId = trigger.getAttribute('aria-controls');
            const panel = panelId ? document.getElementById(panelId) : null;
            if (!panel) return;

            const willOpen = trigger.getAttribute('aria-expanded') !== 'true';
            faqTriggers.forEach((other) => {
                const otherId = other.getAttribute('aria-controls');
                const otherPanel = otherId ? document.getElementById(otherId) : null;
                const openThis = other === trigger && willOpen;
                other.setAttribute('aria-expanded', openThis ? 'true' : 'false');
                other.closest('.lp-faq-item')?.classList.toggle('is-open', openThis);
                if (otherPanel) {
                    otherPanel.hidden = !openThis;
                }
            });
        });
    });

    // 5. Scroll Reveal (transform & opacity only, respects prefers-reduced-motion)
    const revealEls = Array.from(landingRoot.querySelectorAll('[data-lp-reveal]'));
    if (prefersReducedMotion || typeof IntersectionObserver === 'undefined') {
        revealEls.forEach((el) => el.classList.add('is-visible'));
    } else {
        const observer = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('is-visible');
                        observer.unobserve(entry.target);
                    }
                });
            },
            { threshold: 0.12, rootMargin: '0px 0px -30px 0px' }
        );
        revealEls.forEach((el) => observer.observe(el));
    }

    // 6. Loading feedback on CTA links that navigate away & on Quick-Start Form
    landingRoot.querySelectorAll('a[data-lp-loading-cta]').forEach((link) => {
        link.addEventListener('click', () => {
            link.classList.add('is-loading');
            link.setAttribute('aria-busy', 'true');
        });
    });

    const quickForm = landingRoot.querySelector('[data-lp-quick-form]');
    quickForm?.addEventListener('submit', () => {
        const submitBtn = quickForm.querySelector('button[type="submit"]');
        if (submitBtn instanceof HTMLButtonElement) {
            submitBtn.classList.add('is-loading');
            submitBtn.disabled = true;
            const label = submitBtn.querySelector('[data-lp-btn-label]');
            if (label) {
                label.textContent = 'Membuka Pendaftaran...';
            }
        }
    });
}
