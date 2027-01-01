/**
 * Single-Source-of-Truth Live Audit Progress Card Controller for `/articles/{id}`
 * - Strictly ONE poller per auditId (never spawns duplicate intervals)
 * - Stops immediately upon terminal status (completed / partial / failed / blocked / cancelled)
 * - Live duration ticker ("5 dtk" / "1 mnt 05 dtk") synced to server start timestamp
 * - Honest rotating copy with smooth CSS opacity/transform fade (never claims unverified checks)
 * - Stuck-in-queue detection (>= 25s in queued state)
 * - Live in-place update of Audit History table rows (desktop & mobile) WITHOUT page reload
 * - Disables/re-enables "Jalankan Audit" header button automatically
 */

const activeAuditPollers = new Map();

const QUEUED_MESSAGES = [
    'Menunggu antrean worker latar belakang untuk memulai pemeriksaan...',
    'Anda dapat meninggalkan halaman ini tanpa menghentikan proses pemeriksaan.',
];

const RUNNING_MESSAGES = [
    'Sedang memproses pemeriksaan SEO untuk halaman artikel ini...',
    'Mengambil dokumen halaman dan mengevaluasi aturan SEO internal...',
    'Hasil akan langsung muncul di kartu ini dan tabel riwayat setelah selesai.',
];

function formatIndoDuration(totalSeconds) {
    const sec = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    if (sec < 60) {
        return `${sec} dtk`;
    }
    const mins = Math.floor(sec / 60);
    const rem = sec % 60;
    return `${mins} mnt ${String(rem).padStart(2, '0')} dtk`;
}

function swapMessageWithFade(el, nextText) {
    if (!el || el.textContent.trim() === nextText.trim()) {
        return;
    }
    el.classList.add('is-fading');
    window.setTimeout(() => {
        el.textContent = nextText;
        el.classList.remove('is-fading');
    }, 220);
}

function setHeaderAuditButtonsDisabled(articleId, disabled) {
    document.querySelectorAll(`[data-article-audit-trigger="${articleId}"]`).forEach((btn) => {
        btn.disabled = disabled;
        btn.setAttribute('aria-disabled', disabled ? 'true' : 'false');
        const label = btn.querySelector('[data-audit-btn-label]');
        if (label) {
            if (!btn.dataset.defaultLabel) {
                btn.dataset.defaultLabel = label.textContent.trim();
            }
            label.textContent = disabled ? 'Audit Berjalan...' : btn.dataset.defaultLabel;
        }
    });
}

function syncHistoryTableRows(payload) {
    const auditId = String(payload.id || '');
    if (!auditId) {
        return;
    }

    document.querySelectorAll(`[data-audit-row-id="${CSS.escape(auditId)}"]`).forEach((row) => {
        const badgeEl = row.querySelector('[data-audit-row-badge]');
        if (badgeEl) {
            badgeEl.className = `nb-badge nb-badge-${payload.badge_variant || 'info'}`;
            const span = badgeEl.querySelector('span');
            if (span) {
                span.textContent = payload.label || payload.status;
            } else {
                badgeEl.textContent = payload.label || payload.status;
            }
        }

        const scoreEl = row.querySelector('[data-audit-row-score]');
        if (scoreEl) {
            scoreEl.textContent = payload.seo_score_formatted ?? '—';
        }

        const coverageEl = row.querySelector('[data-audit-row-coverage]');
        if (coverageEl) {
            coverageEl.textContent = payload.coverage_formatted ?? '—';
        }

        const completedEl = row.querySelector('[data-audit-row-completed]');
        if (completedEl) {
            completedEl.textContent = payload.completed_at_formatted ?? 'Menunggu';
        }
    });
}

export function initAuditProgressCards(root = document) {
    root.querySelectorAll('[data-audit-progress-card]').forEach((card) => {
        const auditId = card.dataset.auditId || '';
        const articleId = card.dataset.articleId || '';
        const statusUrl = card.dataset.statusUrl || '';
        if (!auditId || !statusUrl) {
            return;
        }

        // Prevent duplicate pollers for the same audit
        if (activeAuditPollers.has(auditId)) {
            return;
        }

        const titleEl = card.querySelector('[data-apc-title]');
        const badgeEl = card.querySelector('[data-apc-status-badge]');
        const durationTextEl = card.querySelector('[data-apc-duration-text]');
        const messageEl = card.querySelector('[data-apc-message]');
        const scoreWrap = card.querySelector('[data-apc-score-wrap]');
        const scoreVal = card.querySelector('[data-apc-score-val]');
        const detailLink = card.querySelector('[data-apc-detail-link]');
        const retryForm = card.querySelector('[data-apc-retry-form]');
        const queueWarningEl = card.querySelector('[data-apc-queue-warning]');
        const queueWarningTextEl = card.querySelector('[data-apc-queue-warning-text]');
        const finalStageLabel = card.querySelector('[data-apc-final-label]');
        const footTextEl = card.querySelector('[data-apc-foot-text]');

        const stageQueued = card.querySelector('[data-apc-stage="queued"]');
        const stageRunning = card.querySelector('[data-apc-stage="running"]');
        const stageCompleted = card.querySelector('[data-apc-stage="completed"]');
        const line1 = card.querySelector('[data-apc-line="1"]');
        const line2 = card.querySelector('[data-apc-line="2"]');

        let currentStage = card.dataset.initialStage || 'queued';
        let isTerminal = card.dataset.isTerminal === '1';
        let elapsedSeconds = Number(card.dataset.elapsedSeconds || 0);
        let queuedSeconds = Number(card.dataset.queuedSeconds || 0);
        let msgIndex = 0;

        const startedAtMs = card.dataset.startedAt ? Date.parse(card.dataset.startedAt) : null;
        const createdAtMs = card.dataset.createdAt ? Date.parse(card.dataset.createdAt) : null;
        // Anchor local clock offset so browser clock skew never causes negative/jumping seconds
        const localBootMs = Date.now();
        const initialElapsed = elapsedSeconds;
        const initialQueued = queuedSeconds;

        const applyStageVisuals = (stage, payload = null) => {
            currentStage = stage;
            card.classList.remove('is-stage-queued', 'is-stage-running', 'is-stage-completed', 'is-stage-failed');
            card.classList.add(`is-stage-${stage}`);

            if (badgeEl) {
                badgeEl.className = `apc-status-pill is-${stage}`;
                if (payload?.label) {
                    badgeEl.textContent = payload.label;
                }
            }

            // Update 3-stage non-clickable stepper strictly from real status
            const resetStage = (el) => {
                if (!el) return;
                el.classList.remove('is-active', 'is-done', 'is-failed');
                el.removeAttribute('aria-current');
            };
            resetStage(stageQueued);
            resetStage(stageRunning);
            resetStage(stageCompleted);
            line1?.classList.remove('is-done');
            line2?.classList.remove('is-done');

            if (stage === 'queued') {
                stageQueued?.classList.add('is-active');
                stageQueued?.setAttribute('aria-current', 'step');
                if (titleEl) titleEl.textContent = 'Audit SEO dalam Antrean';
                if (finalStageLabel) finalStageLabel.textContent = 'Selesai';
            } else if (stage === 'running') {
                stageQueued?.classList.add('is-done');
                line1?.classList.add('is-done');
                stageRunning?.classList.add('is-active');
                stageRunning?.setAttribute('aria-current', 'step');
                if (titleEl) titleEl.textContent = 'Sedang Memeriksa Artikel';
                if (finalStageLabel) finalStageLabel.textContent = 'Selesai';
                queueWarningEl?.classList.add('d-none');
            } else if (stage === 'completed') {
                stageQueued?.classList.add('is-done');
                line1?.classList.add('is-done');
                stageRunning?.classList.add('is-done');
                line2?.classList.add('is-done');
                stageCompleted?.classList.add('is-done', 'is-active');
                stageCompleted?.setAttribute('aria-current', 'step');
                if (titleEl) titleEl.textContent = 'Pemeriksaan SEO Selesai';
                if (finalStageLabel) finalStageLabel.textContent = 'Selesai';
                queueWarningEl?.classList.add('d-none');

                if (payload && payload.seo_score !== null && scoreWrap && scoreVal) {
                    scoreVal.textContent = payload.seo_score_formatted || String(payload.seo_score);
                    scoreWrap.classList.remove('d-none');
                }
                if (detailLink) {
                    if (payload?.detail_url) detailLink.href = payload.detail_url;
                    detailLink.classList.remove('d-none');
                }
                retryForm?.classList.add('d-none');
                if (footTextEl) {
                    footTextEl.textContent = 'Hasil pemeriksaan terbaru telah tersimpan dan tabel riwayat di bawah sudah diperbarui.';
                }
                swapMessageWithFade(messageEl, 'Pemeriksaan SEO selesai. Skor dan tabel riwayat telah diperbarui.');
            } else if (stage === 'failed') {
                stageQueued?.classList.add('is-done');
                line1?.classList.add('is-done');
                stageRunning?.classList.add('is-failed');
                stageCompleted?.classList.add('is-failed');
                if (titleEl) titleEl.textContent = 'Pemeriksaan SEO Belum Berhasil';
                if (finalStageLabel) finalStageLabel.textContent = 'Gagal';
                queueWarningEl?.classList.add('d-none');
                scoreWrap?.classList.add('d-none');
                detailLink?.classList.add('d-none');
                retryForm?.classList.remove('d-none');
                if (footTextEl) {
                    footTextEl.textContent = 'Anda dapat mencoba menjalankan ulang pemeriksaan menggunakan tombol Coba lagi.';
                }
                const errMsg = payload?.error_message || 'Pemeriksaan belum berhasil diselesaikan karena gangguan saat mengambil halaman.';
                swapMessageWithFade(messageEl, errMsg);
            }
        };

        // Sync header "Jalankan Audit" disabled state immediately
        setHeaderAuditButtonsDisabled(articleId, !isTerminal);

        if (isTerminal) {
            return;
        }

        let pollTimer = null;
        let tickTimer = null;
        let msgTimer = null;
        let isFetching = false;

        const stopAllTimers = () => {
            if (pollTimer) window.clearInterval(pollTimer);
            if (tickTimer) window.clearInterval(tickTimer);
            if (msgTimer) window.clearInterval(msgTimer);
            pollTimer = null;
            tickTimer = null;
            msgTimer = null;
            activeAuditPollers.delete(auditId);
        };

        // 1s live duration ticker + stuck-queue warning check
        tickTimer = window.setInterval(() => {
            const deltaSec = Math.floor((Date.now() - localBootMs) / 1000);
            elapsedSeconds = initialElapsed + Math.max(0, deltaSec);
            if (durationTextEl) {
                durationTextEl.textContent = formatIndoDuration(elapsedSeconds);
            }
            if (currentStage === 'queued') {
                queuedSeconds = initialQueued + Math.max(0, deltaSec);
                if (queuedSeconds >= 25 && queueWarningEl) {
                    queueWarningEl.classList.remove('d-none');
                }
            }
        }, 1000);

        // Smooth honest supporting-copy rotation every 4.5s
        msgTimer = window.setInterval(() => {
            if (isTerminal) {
                return;
            }
            const pool = currentStage === 'running' ? RUNNING_MESSAGES : QUEUED_MESSAGES;
            msgIndex = (msgIndex + 1) % pool.length;
            swapMessageWithFade(messageEl, pool[msgIndex]);
        }, 4500);

        const pollStatus = async () => {
            if (isFetching || isTerminal) {
                return;
            }
            isFetching = true;
            try {
                const res = await fetch(statusUrl, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    cache: 'no-store',
                });
                if (!res.ok) {
                    if (res.status === 403 || res.status === 404) {
                        stopAllTimers();
                    }
                    return;
                }
                const payload = await res.json();
                if (!payload || !payload.stage) {
                    return;
                }

                // Sync duration from authoritative server elapsed_seconds
                if (typeof payload.elapsed_seconds === 'number' && durationTextEl) {
                    elapsedSeconds = Math.max(elapsedSeconds, payload.elapsed_seconds);
                    durationTextEl.textContent = formatIndoDuration(elapsedSeconds);
                }

                // Sync stuck-queue warning from server
                if (payload.queue_warning && queueWarningEl) {
                    if (payload.queue_warning_message && queueWarningTextEl) {
                        queueWarningTextEl.textContent = payload.queue_warning_message;
                    }
                    queueWarningEl.classList.remove('d-none');
                }

                const stageChanged = payload.stage !== currentStage;
                applyStageVisuals(payload.stage, payload);

                if (stageChanged && !payload.is_terminal) {
                    msgIndex = 0;
                    const pool = payload.stage === 'running' ? RUNNING_MESSAGES : QUEUED_MESSAGES;
                    swapMessageWithFade(messageEl, pool[0]);
                }

                // Live update Audit History table rows from the exact same response (NO page reload!)
                syncHistoryTableRows(payload);

                if (payload.is_terminal === true) {
                    isTerminal = true;
                    stopAllTimers();
                    setHeaderAuditButtonsDisabled(articleId, false);
                }
            } catch {
                // Keep quiet on transient hiccup; next poll will recover
            } finally {
                isFetching = false;
            }
        };

        pollTimer = window.setInterval(pollStatus, 2500);
        activeAuditPollers.set(auditId, { stop: stopAllTimers });
        // Immediate sync right after mount so refreshed pages reflect latest backend status instantly
        pollStatus();
    });
}
