/**
 * Reusable AJAX Article Search Component (SEO TRACKER)
 * - Debounced server-side search (280ms)
 * - Cancels in-flight requests via AbortController + sequence guard
 * - Keyboard accessible (ArrowDown, ArrowUp, Enter, Escape)
 * - Pagination ("Muat hasil berikutnya")
 * - Works on desktop, tablet, and touch mobile screens without viewport overflow
 */
export function initArticleAjaxSearch(root = document) {
    root.querySelectorAll('[data-article-search]').forEach((container) => {
        if (container.dataset.articleSearchBound === '1') {
            return;
        }
        container.dataset.articleSearchBound = '1';

        const endpoint = container.dataset.endpoint || '/articles/search';
        const minChars = Number.parseInt(container.dataset.minChars || '2', 10);
        const hasAudits = container.dataset.hasAudits === '1';
        const autoSubmit = container.dataset.autoSubmit === '1';

        const hiddenInput = container.querySelector('[data-article-search-value]');
        const inputWrap = container.querySelector('[data-article-search-input-wrap]');
        const searchInput = container.querySelector('[data-article-search-input]');
        const loadingEl = container.querySelector('[data-article-search-loading]');
        const dropdownEl = container.querySelector('[data-article-search-dropdown]');
        const statusEl = container.querySelector('[data-article-search-status]');
        const resultsEl = container.querySelector('[data-article-search-results]');
        const moreWrapEl = container.querySelector('[data-article-search-more-wrap]');
        const moreBtn = container.querySelector('[data-article-search-more]');

        const selectedBox = container.querySelector('[data-article-search-selected]');
        const selectedTitle = container.querySelector('[data-article-search-selected-title]');
        const selectedUrl = container.querySelector('[data-article-search-selected-url]');
        const selectedKwWrap = container.querySelector('[data-article-search-selected-kw-wrap]');
        const selectedKw = container.querySelector('[data-article-search-selected-kw]');
        const clearBtn = container.querySelector('[data-article-search-clear]');

        if (!hiddenInput || !searchInput || !dropdownEl || !resultsEl) {
            return;
        }

        let debounceTimer = null;
        let abortController = null;
        let requestSeq = 0;
        let currentItems = [];
        let activeIndex = -1;
        let currentQuery = '';
        let currentPage = 1;
        let hasMore = false;

        const openDropdown = () => {
            dropdownEl.classList.remove('d-none');
            searchInput.setAttribute('aria-expanded', 'true');
        };

        const closeDropdown = () => {
            dropdownEl.classList.add('d-none');
            searchInput.setAttribute('aria-expanded', 'false');
            activeIndex = -1;
            updateActiveHighlight();
        };

        const setLoading = (isLoading) => {
            loadingEl?.classList.toggle('d-none', !isLoading);
        };

        const setStatus = (text, variant = 'neutral') => {
            if (!statusEl) {
                return;
            }
            if (!text) {
                statusEl.textContent = '';
                statusEl.className = 'nb-article-search-status d-none';
                return;
            }
            statusEl.textContent = text;
            statusEl.className = `nb-article-search-status nb-article-search-status-${variant}`;
        };

        const updateActiveHighlight = () => {
            const optionEls = resultsEl.querySelectorAll('[data-article-option]');
            optionEls.forEach((el, idx) => {
                const isActive = idx === activeIndex;
                el.classList.toggle('is-active', isActive);
                el.setAttribute('aria-selected', isActive ? 'true' : 'false');
                if (isActive) {
                    el.scrollIntoView({ block: 'nearest' });
                }
            });
        };

        const selectArticle = (article, { triggerAutoSubmit = true } = {}) => {
            hiddenInput.value = String(article.id);
            if (selectedTitle) {
                selectedTitle.textContent = article.title || '(Tanpa Judul)';
            }
            if (selectedUrl) {
                selectedUrl.textContent = article.url || '';
            }
            if (selectedKwWrap && selectedKw) {
                if (article.focus_keyword) {
                    const sourceSuffix = article.focus_keyword_source_label
                        ? ` (${article.focus_keyword_source_label})`
                        : '';
                    selectedKw.textContent = `Focus Keyword: ${article.focus_keyword}${sourceSuffix}`;
                    selectedKwWrap.classList.remove('d-none');
                } else {
                    selectedKw.textContent = '';
                    selectedKwWrap.classList.add('d-none');
                }
            }

            selectedBox?.classList.remove('d-none');
            inputWrap?.classList.add('d-none');
            searchInput.value = '';
            closeDropdown();

            container.dispatchEvent(
                new CustomEvent('nb:article-selected', {
                    bubbles: true,
                    detail: article,
                }),
            );

            if (triggerAutoSubmit && autoSubmit && hiddenInput.form) {
                hiddenInput.form.submit();
            }
        };

        const clearSelection = () => {
            hiddenInput.value = '';
            selectedBox?.classList.add('d-none');
            inputWrap?.classList.remove('d-none');
            searchInput.value = '';
            currentItems = [];
            resultsEl.innerHTML = '';
            moreWrapEl?.classList.add('d-none');
            setStatus('');

            container.dispatchEvent(
                new CustomEvent('nb:article-cleared', {
                    bubbles: true,
                }),
            );

            searchInput.focus();
            fetchArticles('', 1, false);
        };

        const renderItems = (items, append = false) => {
            if (!append) {
                resultsEl.innerHTML = '';
                currentItems = [];
                activeIndex = -1;
            }

            const startIdx = currentItems.length;
            currentItems = currentItems.concat(items);

            items.forEach((article, offset) => {
                const index = startIdx + offset;
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'nb-article-search-option';
                button.setAttribute('role', 'option');
                button.setAttribute('aria-selected', 'false');
                button.dataset.articleOption = String(index);

                const titleEl = document.createElement('div');
                titleEl.className = 'nb-article-search-option-title';
                titleEl.textContent = article.title || '(Tanpa Judul)';

                const metaEl = document.createElement('div');
                metaEl.className = 'nb-article-search-option-meta';
                metaEl.textContent = article.url || article.slug || '';

                button.appendChild(titleEl);
                button.appendChild(metaEl);

                if (article.focus_keyword) {
                    const kwEl = document.createElement('div');
                    kwEl.className = 'nb-article-search-option-kw';
                    kwEl.textContent = `Yoast/Keyword: ${article.focus_keyword}`;
                    button.appendChild(kwEl);
                }

                button.addEventListener('click', () => {
                    selectArticle(article);
                });

                resultsEl.appendChild(button);
            });

            if (moreWrapEl) {
                moreWrapEl.classList.toggle('d-none', !hasMore);
            }
        };

        const fetchArticles = async (query, page = 1, append = false) => {
            const trimmed = query.trim();

            if (trimmed.length > 0 && trimmed.length < minChars) {
                if (abortController) {
                    abortController.abort();
                }
                setLoading(false);
                resultsEl.innerHTML = '';
                currentItems = [];
                moreWrapEl?.classList.add('d-none');
                setStatus(`Ketik minimal ${minChars} karakter untuk mencari artikel.`, 'neutral');
                openDropdown();
                return;
            }

            if (abortController) {
                abortController.abort();
            }
            abortController = new AbortController();
            const seq = ++requestSeq;

            currentQuery = trimmed;
            currentPage = page;
            setLoading(true);
            if (!append) {
                setStatus('Mencari artikel published...', 'neutral');
                resultsEl.innerHTML = '';
                moreWrapEl?.classList.add('d-none');
            }
            openDropdown();

            try {
                const params = new URLSearchParams();
                if (trimmed !== '') {
                    params.set('q', trimmed);
                }
                params.set('page', String(page));
                params.set('per_page', '10');
                if (hasAudits) {
                    params.set('has_audits', '1');
                }

                const response = await fetch(`${endpoint}?${params.toString()}`, {
                    method: 'GET',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    signal: abortController.signal,
                });

                if (seq !== requestSeq) {
                    return;
                }

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const payload = await response.json();
                if (seq !== requestSeq) {
                    return;
                }

                const items = Array.isArray(payload.data) ? payload.data : [];
                hasMore = Boolean(payload.meta && payload.meta.has_more);

                if (!append && items.length === 0) {
                    resultsEl.innerHTML = '';
                    currentItems = [];
                    moreWrapEl?.classList.add('d-none');
                    setStatus(
                        trimmed !== ''
                            ? `Tidak ada artikel published yang cocok dengan "${trimmed}".`
                            : 'Belum ada artikel published yang tersedia.',
                        'empty',
                    );
                    return;
                }

                const total = payload.meta?.total ?? items.length;
                setStatus(
                    trimmed !== ''
                        ? `Menampilkan ${Math.min(currentItems.length + items.length, total)} dari ${total} artikel published`
                        : `10 artikel published terbaru (total ${total})`,
                    'info',
                );
                renderItems(items, append);
            } catch (error) {
                if (error && error.name === 'AbortError') {
                    return;
                }
                if (seq !== requestSeq) {
                    return;
                }
                moreWrapEl?.classList.add('d-none');
                setStatus('Gagal memuat daftar artikel. Periksa koneksi lalu coba ketik ulang.', 'error');
            } finally {
                if (seq === requestSeq) {
                    setLoading(false);
                }
            }
        };

        searchInput.addEventListener('input', () => {
            window.clearTimeout(debounceTimer);
            debounceTimer = window.setTimeout(() => {
                fetchArticles(searchInput.value, 1, false);
            }, 280);
        });

        searchInput.addEventListener('focus', () => {
            if (currentItems.length === 0 && searchInput.value.trim() === '') {
                fetchArticles('', 1, false);
            } else {
                openDropdown();
            }
        });

        searchInput.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeDropdown();
                return;
            }
            if (dropdownEl.classList.contains('d-none') || currentItems.length === 0) {
                return;
            }
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                activeIndex = Math.min(activeIndex + 1, currentItems.length - 1);
                updateActiveHighlight();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                activeIndex = Math.max(activeIndex - 1, 0);
                updateActiveHighlight();
            } else if (event.key === 'Enter' && activeIndex >= 0 && currentItems[activeIndex]) {
                event.preventDefault();
                selectArticle(currentItems[activeIndex]);
            }
        });

        moreBtn?.addEventListener('click', () => {
            if (hasMore) {
                fetchArticles(currentQuery, currentPage + 1, true);
            }
        });

        clearBtn?.addEventListener('click', clearSelection);

        document.addEventListener('click', (event) => {
            if (!container.contains(event.target)) {
                closeDropdown();
            }
        });
    });
}
