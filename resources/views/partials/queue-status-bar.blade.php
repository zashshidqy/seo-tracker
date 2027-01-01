@php
    $queueUser = auth()->user();
    $suppressArticleAuditId = isset($suppressQueueAuditArticleId) && is_numeric($suppressQueueAuditArticleId)
        ? (int) $suppressQueueAuditArticleId
        : null;
    $initialQueueJobs = $queueUser
        ? app(\App\Services\Queue\JobProgressTracker::class)->snapshotForUser($queueUser)
        : [];
    if ($suppressArticleAuditId !== null) {
        $initialQueueJobs = array_values(array_filter(
            $initialQueueJobs,
            static fn (array $job): bool => (int) ($job['article_id'] ?? 0) !== $suppressArticleAuditId
        ));
    }
    $hasActiveQueueJobs = collect($initialQueueJobs)->contains(static fn (array $job): bool => ! ($job['is_terminal'] ?? false));
@endphp

@if ($queueUser)
    <section
        id="nbQueueStatusRegion"
        class="nb-queue-bar-region mb-3 {{ $initialQueueJobs === [] ? 'd-none' : '' }}"
        aria-label="Status proses latar belakang"
        aria-live="polite"
        data-queue-poll-url="{{ route('jobs.status') }}"
        data-queue-has-active="{{ $hasActiveQueueJobs ? '1' : '0' }}"
        @if ($suppressArticleAuditId !== null) data-suppress-article-id="{{ $suppressArticleAuditId }}" @endif
    >
        <div id="nbQueueStatusList" class="nb-queue-list">
            @foreach ($initialQueueJobs as $job)
                @php
                    $isTerminal = (bool) ($job['is_terminal'] ?? false);
                    $isIndeterminate = (bool) ($job['is_indeterminate'] ?? true);
                    $pct = $job['progress_pct'] ?? null;
                @endphp
                <div class="nb-queue-item nb-queue-item-{{ $job['status'] }}" data-job-uuid="{{ $job['uuid'] }}">
                    <div class="nb-queue-item-head">
                        <div class="nb-queue-item-title-wrap">
                            @if (! $isTerminal)
                                <span class="nb-spinner" aria-hidden="true"></span>
                            @elseif ($job['status'] === 'completed')
                                <i class="bi bi-check-circle-fill text-success" aria-hidden="true"></i>
                            @elseif ($job['status'] === 'failed')
                                <i class="bi bi-exclamation-octagon-fill text-danger" aria-hidden="true"></i>
                            @else
                                <i class="bi bi-slash-circle-fill text-warning" aria-hidden="true"></i>
                            @endif
                            <div class="min-w-0">
                                <div class="nb-queue-title">{{ $job['job_name'] }}</div>
                                <div class="nb-queue-meta">
                                    <span>Modul: <strong>{{ $job['module'] }}</strong></span>
                                    @if (! empty($job['started_at']))
                                        <span>Mulai: <strong>{{ $job['started_at'] }}</strong></span>
                                    @endif
                                    <span>Durasi: <strong>{{ (int) ($job['duration_seconds'] ?? 0) }}d</strong></span>
                                    @if ($job['total_items'] !== null)
                                        <span>Diproses: <strong>{{ number_format((int) $job['processed_items']) }} / {{ number_format((int) $job['total_items']) }}</strong></span>
                                    @elseif ((int) ($job['processed_items'] ?? 0) > 0)
                                        <span>Diproses: <strong>{{ number_format((int) $job['processed_items']) }} item</strong></span>
                                    @endif
                                    @if ((int) ($job['failed_items'] ?? 0) > 0)
                                        <span class="text-danger">Gagal: <strong>{{ number_format((int) $job['failed_items']) }}</strong></span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-2 flex-shrink-0">
                            <x-nb.badge :variant="$job['badge_variant']">
                                {{ $job['status_label'] }}@if ($pct !== null && ! $isTerminal) ({{ $pct }}%)@endif
                            </x-nb.badge>
                            @if ($isTerminal)
                                <button type="button" class="btn-nb btn-nb-sm" data-queue-dismiss="{{ $job['uuid'] }}" aria-label="Tutup notifikasi proses">
                                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                                </button>
                            @endif
                        </div>
                    </div>

                    @if (! $isTerminal)
                        <div class="nb-queue-progress" role="progressbar" aria-label="Progres {{ $job['job_name'] }}" @if ($pct !== null) aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100" @endif>
                            @if ($isIndeterminate || $pct === null)
                                <div class="nb-queue-progress-indeterminate"></div>
                            @else
                                <div class="nb-queue-progress-bar" style="width: {{ $pct }}%;"></div>
                            @endif
                        </div>
                    @endif

                    @if (! empty($job['error_message']))
                        <div class="nb-queue-error">{{ $job['error_message'] }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    </section>
@endif
