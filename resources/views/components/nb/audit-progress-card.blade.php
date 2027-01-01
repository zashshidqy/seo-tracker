@props([
    'article',
    'audit' => null,
    'auditState' => [],
    'displayAudit' => null,
])

@php
    use App\Enums\AuditStatus;

    $stateKey = (string) ($auditState['state'] ?? 'not_audited');
    $targetAudit = $audit ?? ($auditState['in_flight_audit'] ?? $auditState['latest_failed_audit'] ?? null);

    if ($targetAudit === null) {
        return;
    }

    $auditStatus = $targetAudit->status ?? AuditStatus::Queued;
    $stage = match ($auditStatus) {
        AuditStatus::Queued => 'queued',
        AuditStatus::Running => 'running',
        AuditStatus::Completed, AuditStatus::Partial => 'completed',
        AuditStatus::Failed, AuditStatus::Blocked, AuditStatus::Cancelled => 'failed',
    };

    $isTerminal = $auditStatus->isTerminal();
    $isUpdating = $stateKey === 'updating' && ! $isTerminal;

    $statusLabel = match ($auditStatus) {
        AuditStatus::Queued => 'Antrean',
        AuditStatus::Running => 'Memeriksa',
        default => $auditStatus->label(),
    };

    $startRef = $targetAudit->started_at ?? $targetAudit->created_at;
    $endRef = $isTerminal ? ($targetAudit->completed_at ?? $targetAudit->updated_at ?? now()) : now();
    $elapsedSeconds = $startRef ? max(0, (int) $startRef->diffInSeconds($endRef)) : 0;
    $queuedSeconds = ($auditStatus === AuditStatus::Queued && $targetAudit->created_at !== null)
        ? max(0, (int) $targetAudit->created_at->diffInSeconds(now()))
        : 0;
    $showQueueWarning = $auditStatus === AuditStatus::Queued && $queuedSeconds >= 25;

    $formatDur = static function (int $sec): string {
        $sec = max(0, $sec);
        if ($sec < 60) {
            return $sec.' dtk';
        }
        $m = intdiv($sec, 60);
        $s = $sec % 60;

        return sprintf('%d mnt %02d dtk', $m, $s);
    };

    $initialMessage = match ($stage) {
        'queued' => 'Menunggu antrean worker latar belakang untuk memulai pemeriksaan...',
        'running' => 'Sedang memproses pemeriksaan SEO untuk halaman artikel ini...',
        'completed' => 'Pemeriksaan SEO selesai. Skor dan tabel riwayat telah diperbarui.',
        'failed' => filled($targetAudit->error_message)
            ? (string) $targetAudit->error_message
            : 'Pemeriksaan belum berhasil diselesaikan karena gangguan saat mengambil halaman.',
    };

    $titleText = match ($stage) {
        'queued' => $isUpdating ? 'Menunggu Pembaruan Audit' : 'Audit SEO dalam Antrean',
        'running' => $isUpdating ? 'Memeriksa Pembaruan Artikel' : 'Sedang Memeriksa Artikel',
        'completed' => 'Pemeriksaan SEO Selesai',
        'failed' => 'Pemeriksaan SEO Belum Berhasil',
    };

    $rulesVer = $targetAudit->scoring_version ?: ($auditState['rules_version'] ?? config('seo.scoring.version', '1.0'));
    $crawlerVer = $targetAudit->crawler_version ?: ($auditState['crawler_version'] ?? '1.0');
    $retryAction = route('articles.audits.store', $article);
    $detailUrl = route('audits.show', $targetAudit);
@endphp

<section
    class="apc-card is-stage-{{ $stage }} mb-4"
    data-audit-progress-card
    data-audit-id="{{ $targetAudit->id }}"
    data-article-id="{{ $article->id }}"
    data-status-url="{{ route('audits.status', $targetAudit) }}"
    data-detail-url="{{ $detailUrl }}"
    data-initial-stage="{{ $stage }}"
    data-initial-status="{{ $auditStatus->value }}"
    data-is-terminal="{{ $isTerminal ? '1' : '0' }}"
    data-started-at="{{ ($targetAudit->started_at ?? $targetAudit->created_at)?->toIso8601String() }}"
    data-created-at="{{ $targetAudit->created_at?->toIso8601String() }}"
    data-elapsed-seconds="{{ $elapsedSeconds }}"
    data-queued-seconds="{{ $queuedSeconds }}"
    aria-live="polite"
    aria-label="Progres pemeriksaan SEO"
>
    <div class="apc-head">
        {{-- Animated Magnifying Glass / Checkmark / Error Emblem --}}
        <div class="apc-emblem" aria-hidden="true">
            <span class="apc-emblem-pulse"></span>
            <span class="apc-emblem-ring"></span>

            <span class="apc-icon-active">
                <i class="bi bi-search"></i>
            </span>

            <span class="apc-icon-done">
                <svg class="apc-check-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round">
                    <path class="apc-check-path" d="M5 13l4 4L19 7" />
                </svg>
            </span>

            <span class="apc-icon-fail">
                <i class="bi bi-exclamation-triangle-fill"></i>
            </span>
        </div>

        {{-- Main Copy & Metadata --}}
        <div class="apc-body min-w-0 flex-grow-1">
            <div class="apc-title-row">
                <h2 class="apc-title" data-apc-title>{{ $titleText }}</h2>
                <span class="apc-status-pill is-{{ $stage }}" data-apc-status-badge>{{ $statusLabel }}</span>
                <span class="apc-duration" data-apc-duration aria-label="Durasi berjalan">
                    <i class="bi bi-clock" aria-hidden="true"></i>
                    <span data-apc-duration-text>{{ $formatDur($elapsedSeconds) }}</span>
                </span>
            </div>

            <div class="apc-article-ref">
                <span class="apc-article-name">{{ $article->title ?: 'Artikel #'.$article->id }}</span>
                <span class="text-muted" aria-hidden="true">·</span>
                <span class="text-muted text-nowrap">Run #{{ $targetAudit->id }}</span>
            </div>

            <p class="apc-message" data-apc-message>{{ $initialMessage }}</p>
        </div>

        {{-- Right Result Score / Actions --}}
        <div class="apc-right">
            <div class="apc-score-box {{ $stage === 'completed' && $targetAudit->seo_score !== null ? '' : 'd-none' }}" data-apc-score-wrap>
                <div class="apc-score-label">Skor SEO</div>
                <div class="apc-score-val" data-apc-score-val>
                    {{ $targetAudit->seo_score !== null ? number_format((float) $targetAudit->seo_score, 1) : '—' }}
                </div>
            </div>

            <a
                href="{{ $detailUrl }}"
                class="btn-nb btn-nb-sm btn-nb-outline {{ $stage === 'completed' ? '' : 'd-none' }}"
                data-apc-detail-link
            >
                <i class="bi bi-eye" aria-hidden="true"></i>
                <span>Lihat Detail</span>
            </a>

            @can('audit', $article)
                <form
                    method="POST"
                    action="{{ $retryAction }}"
                    class="{{ $stage === 'failed' ? '' : 'd-none' }}"
                    data-apc-retry-form
                >
                    @csrf
                    <input type="hidden" name="run_mode" value="queue">
                    <input type="hidden" name="return_to" value="article">
                    <button type="submit" class="btn-nb btn-nb-sm btn-nb-danger" data-loading-text="Menjadwalkan...">
                        <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                        <span>Coba lagi</span>
                    </button>
                </form>
            @endcan
        </div>
    </div>

    {{-- Non-Clickable 3-Stage Indicator: Antrean -> Memeriksa -> Selesai --}}
    <ol class="apc-stages" aria-label="Tahapan pemeriksaan SEO">
        <li
            class="apc-stage {{ $stage === 'queued' ? 'is-active' : 'is-done' }}"
            data-apc-stage="queued"
            @if ($stage === 'queued') aria-current="step" @endif
        >
            <span class="apc-stage-dot" aria-hidden="true">
                <i class="bi bi-check-lg apc-stage-check"></i>
                <span class="apc-stage-num">1</span>
            </span>
            <span class="apc-stage-label">Antrean</span>
        </li>
        <li class="apc-stage-line {{ in_array($stage, ['running', 'completed'], true) ? 'is-done' : '' }}" data-apc-line="1" aria-hidden="true"></li>
        <li
            class="apc-stage {{ $stage === 'running' ? 'is-active' : ($stage === 'completed' ? 'is-done' : ($stage === 'failed' ? 'is-failed' : '')) }}"
            data-apc-stage="running"
            @if ($stage === 'running') aria-current="step" @endif
        >
            <span class="apc-stage-dot" aria-hidden="true">
                <i class="bi bi-check-lg apc-stage-check"></i>
                <span class="apc-stage-num">2</span>
            </span>
            <span class="apc-stage-label">Memeriksa</span>
        </li>
        <li class="apc-stage-line {{ $stage === 'completed' ? 'is-done' : '' }}" data-apc-line="2" aria-hidden="true"></li>
        <li
            class="apc-stage {{ $stage === 'completed' ? 'is-done is-active' : ($stage === 'failed' ? 'is-failed' : '') }}"
            data-apc-stage="completed"
            @if ($stage === 'completed') aria-current="step" @endif
        >
            <span class="apc-stage-dot" aria-hidden="true">
                <i class="bi bi-check-lg apc-stage-check"></i>
                <span class="apc-stage-num">3</span>
            </span>
            <span class="apc-stage-label" data-apc-final-label>{{ $stage === 'failed' ? 'Gagal' : 'Selesai' }}</span>
        </li>
    </ol>

    {{-- Blue Gradient Shimmer Progress Track (Zero fake percentage!) --}}
    <div class="apc-progress-track" role="progressbar" aria-label="Progres audit SEO">
        <div class="apc-progress-fill" data-apc-progress-fill>
            <span class="apc-progress-shimmer" aria-hidden="true"></span>
        </div>
    </div>

    {{-- Long Queue Warning (Shown automatically if queued >= 25s) --}}
    <div class="apc-queue-warning {{ $showQueueWarning ? '' : 'd-none' }}" data-apc-queue-warning role="status">
        <i class="bi bi-exclamation-circle-fill flex-shrink-0" aria-hidden="true"></i>
        <span data-apc-queue-warning-text>
            Audit menunggu cukup lama di antrean. Periksa apakah queue worker (<code>php artisan queue:work</code>) sedang berjalan.
        </span>
    </div>

    {{-- Compact Footer Meta --}}
    <div class="apc-foot">
        <span data-apc-foot-text>
            @if ($isUpdating && $displayAudit)
                Snapshot #{{ $displayAudit->id }} (Outdated) tetap ditampilkan di bawah selama pemeriksaan baru berlangsung.
            @elseif ($stage === 'failed' && $displayAudit)
                Snapshot #{{ $displayAudit->id }} sebelumnya tetap aman dan ditampilkan di bawah.
            @else
                Anda dapat meninggalkan halaman ini tanpa menghentikan proses pemeriksaan.
            @endif
        </span>
        <span class="text-nowrap">Rules v{{ $rulesVer }} · Crawler v{{ $crawlerVer }}</span>
    </div>
</section>
