@extends('layouts.app')

@section('title', 'Detail Artikel')
@section('breadcrumb', 'SEO TRACKER / Articles / Detail #'.$article->id)
@section('page_title', $article->title ?: 'Detail Artikel #'.$article->id)

@php
    $kwSource = $article->effectiveFocusKeywordSource();
    $availabilityLabel = match ($kwSource->value) {
        'yoast' => 'Tersedia (Sinkron dari Yoast SEO)',
        'manual' => 'Tersedia (Fallback Manual)',
        default => 'Belum Ditentukan',
    };
    $state = $auditState['state'] ?? 'not_audited';
    $inFlight = $auditState['in_flight_audit'] ?? null;
    $failedAudit = $auditState['latest_failed_audit'] ?? null;
    $hasInFlightAudit = $inFlight !== null && in_array($state, ['queued', 'updating'], true);
@endphp

@section('content')
    <x-nb.page-header
        :title="$article->title ?: 'Detail Artikel #'.$article->id"
        :description="$article->normalized_url"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$article->is_active ? 'pass' : 'neutral'">
                {{ $article->is_active ? 'Aktif' : 'Nonaktif' }}
            </x-nb.badge>
            <x-nb.badge variant="neutral" icon="bi-tag">
                Sumber Artikel: {{ $article->source?->label() }}
            </x-nb.badge>
        </x-slot:badges>

        <x-slot:actions>
            <x-nb.button :href="route('articles.index')" size="sm" icon="bi-arrow-left">Kembali</x-nb.button>
            @if (config('seo.features.ai_assistant'))
                <x-nb.button :href="route('ai.assistant.index', ['article_id' => $article->id])" size="sm" variant="support" icon="bi-stars">
                    AI SEO Assistant
                </x-nb.button>
            @endif
            @can('audit', $article)
                <form method="POST" action="{{ route('articles.audits.store', $article) }}">
                    @csrf
                    <input type="hidden" name="run_mode" value="queue">
                    <input type="hidden" name="return_to" value="article">
                    <button
                        type="submit"
                        class="btn-nb btn-nb-sm btn-nb-primary"
                        data-article-audit-trigger="{{ $article->id }}"
                        data-default-label="Jalankan Audit"
                        data-loading-text="Menjadwalkan..."
                        @if ($hasInFlightAudit) disabled aria-disabled="true" @endif
                    >
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span data-audit-btn-label>{{ $hasInFlightAudit ? 'Audit Berjalan...' : 'Jalankan Audit' }}</span>
                    </button>
                </form>
            @endcan
            @can('update', $article)
                <x-nb.button :href="route('articles.edit', $article)" size="sm" variant="secondary" icon="bi-pencil-square">
                    Edit Artikel
                </x-nb.button>
            @endcan
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Unified Single-Source-of-Truth Live Audit Progress Card (replaces duplicate queue card + blue banner) --}}
    @if ($hasInFlightAudit)
        <x-nb.audit-progress-card
            :article="$article"
            :audit="$inFlight"
            :audit-state="$auditState"
            :display-audit="$displayAudit"
        />
    @elseif ($failedAudit !== null)
        <x-nb.audit-progress-card
            :article="$article"
            :audit="$failedAudit"
            :audit-state="$auditState"
            :display-audit="$displayAudit"
        />
    @elseif ($state === 'fresh' && $displayAudit)
        <div class="nb-card mb-4">
            <div class="nb-card-body py-2 px-3 d-flex flex-wrap align-items-center justify-content-between gap-2 small">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <x-nb.badge variant="pass" icon="bi-check-circle-fill">Audit Terbaru</x-nb.badge>
                    <span class="text-muted">Diperiksa: <strong class="text-dark">{{ ($displayAudit->completed_at ?? $displayAudit->created_at)?->timezone(config('app.timezone'))->format('d M Y H:i') }}</strong></span>
                    <span class="text-muted">· Rules v{{ $displayAudit->scoring_version ?: $auditState['rules_version'] }}</span>
                    <span class="text-muted">· Crawler v{{ $displayAudit->crawler_version ?: $auditState['crawler_version'] }}</span>
                </div>
                <span class="text-muted">Hasil bersama (TTL {{ $auditState['freshness_ttl_hours'] }} jam)</span>
            </div>
        </div>
    @endif

    @if (! $article->hasFocusKeyword())
        <x-nb.alert variant="warning" title="Focus Keyword Belum Ditentukan" class="mb-4">
            Penilaian kategori <strong>Keyword Optimization</strong> pada SEO Checker akan berstatus <strong>Not Applicable</strong> sampai Focus Keyword tersedia.
            Isi <strong>Focus Keyphrase</strong> pada plugin <strong>Yoast SEO</strong> di WordPress lalu klik <strong>Sinkronkan dari Yoast SEO</strong>, atau tetapkan fallback keyword manual menggunakan form di bawah.
        </x-nb.alert>
    @elseif ($article->hasKeywordConflict())
        <x-nb.alert variant="info" title="Prioritas Sumber Keyword: Yoast SEO Aktif di Atas Fallback Manual" class="mb-4">
            Artikel ini memiliki Focus Keyphrase dari <strong>Yoast SEO</strong> (<code>{{ $article->yoast_focus_keyword }}</code>) sekaligus fallback keyword manual (<code>{{ $article->manual_focus_keyword }}</code>).
            Sesuai aturan prioritas, <strong>Yoast SEO</strong> digunakan sebagai sumber utama SEO Checker, sedangkan keyword manual tetap disimpan sebagai cadangan apabila metadata Yoast kosong.
        </x-nb.alert>
    @endif

    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-7">
            <x-nb.card title="Focus Keyword & Integrasi Yoast SEO" :accent="true">
                <x-slot:headerActions>
                    <x-nb.badge :variant="$kwSource->badgeVariant()" icon="bi-key-fill">
                        {{ $kwSource->label() }}
                    </x-nb.badge>
                </x-slot:headerActions>

                <dl class="nb-kv-list mb-4">
                    <div class="nb-kv-row">
                        <dt>Focus Keyword Aktif</dt>
                        <dd>
                            @if ($article->hasFocusKeyword())
                                <span class="fw-bold">{{ $article->focus_keyword }}</span>
                            @else
                                <span class="text-muted fw-semibold">Belum ditentukan</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Sumber Keyword</dt>
                        <dd>
                            <x-nb.badge :variant="$kwSource->badgeVariant()">{{ $kwSource->label() }}</x-nb.badge>
                            <span class="text-muted ms-1">(kode: <code>{{ $kwSource->value }}</code>)</span>
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Status Ketersediaan</dt>
                        <dd class="fw-semibold">{{ $availabilityLabel }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Yoast Focus Keyphrase</dt>
                        <dd>
                            @if (filled($article->yoast_focus_keyword))
                                <span class="fw-semibold">{{ $article->yoast_focus_keyword }}</span>
                            @else
                                <span class="text-muted">Belum tersedia dari WordPress REST API</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Fallback Manual</dt>
                        <dd>
                            @if (filled($article->manual_focus_keyword))
                                <span class="fw-semibold">{{ $article->manual_focus_keyword }}</span>
                            @else
                                <span class="text-muted">Tidak diatur</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Sinkronisasi Yoast Terakhir</dt>
                        <dd>{{ $article->focus_keyword_synced_at?->format('d M Y H:i') ?? 'Belum pernah disinkronkan' }}</dd>
                    </div>
                </dl>

                @can('update', $article)
                    <form method="POST" action="{{ route('articles.sync-yoast-keyword', $article) }}" data-submit-lock>
                        @csrf
                        <x-nb.button type="submit" variant="support" icon="bi-arrow-repeat" loading-text="Menyinkronkan Yoast...">
                            Sinkronkan dari Yoast SEO
                        </x-nb.button>
                    </form>
                @endcan
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-5">
            <x-nb.card title="Ubah Focus Keyword Manual" subtitle="Digunakan sebagai fallback saat Yoast SEO belum tersedia">
                @can('update', $article)
                    <form method="POST" action="{{ route('articles.focus-keyword.update', $article) }}" data-submit-lock>
                        @csrf
                        @method('PATCH')

                        <x-nb.input
                            name="focus_keyword"
                            label="Focus Keyword Manual"
                            :value="$article->manual_focus_keyword ?? ($kwSource->value === 'manual' ? $article->focus_keyword : '')"
                            placeholder="Contoh: jasa pasang cctv cikarang"
                            helper="Kosongkan untuk menghapus fallback manual. Tidak akan menimpa Focus Keyphrase Yoast jika tersedia."
                        />

                        <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">
                            Simpan Keyword Manual
                        </x-nb.button>
                    </form>
                @else
                    <p class="small text-muted mb-0">
                        Hanya Admin atau SEO Staff yang dapat mengubah Focus Keyword manual atau menjalankan sinkronisasi Yoast.
                    </p>
                @endcan
            </x-nb.card>
        </div>
    </div>

    <x-nb.table caption="Riwayat audit SEO terbaru untuk artikel ini">
        <x-slot:toolbar>
            <div class="fw-bold">Riwayat Audit Terakhir ({{ $recentAudits->count() }})</div>
        </x-slot:toolbar>

        <x-slot:mobileCards>
            @forelse ($recentAudits as $audit)
                @php
                    $rowIsTerminal = $audit->status?->isTerminal() ?? false;
                    $auditVariant = match ($audit->status?->value) {
                        'queued' => 'neutral',
                        'running' => 'info',
                        'completed' => 'pass',
                        'partial' => 'warning',
                        'failed', 'blocked' => 'fail',
                        default => 'neutral',
                    };
                    $auditDisplayLabel = match ($audit->status?->value) {
                        'queued' => 'Antrean',
                        'running' => 'Memeriksa',
                        default => $audit->status?->label() ?? '—',
                    };
                    $hasRowResult = in_array($audit->status?->value, ['completed', 'partial'], true);
                    $coverageDisplay = ($hasRowResult && $audit->coverage_pct !== null && (float) $audit->coverage_pct > 0.0)
                        ? number_format((float) $audit->coverage_pct, 1).'%'
                        : '—';
                    $scoreDisplay = ($hasRowResult && $audit->seo_score !== null)
                        ? number_format((float) $audit->seo_score, 1)
                        : '—';
                @endphp
                <div class="nb-mobile-card-item" data-audit-row-id="{{ $audit->id }}">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <span class="nb-mobile-card-title">Snapshot #{{ $audit->id }}</span>
                        <span class="nb-badge nb-badge-{{ $auditVariant }}" data-audit-row-badge><span>{{ $auditDisplayLabel }}</span></span>
                    </div>
                    <div class="nb-mobile-metric-grid">
                        <div class="nb-mobile-metric-cell">
                            <div class="nb-mobile-metric-label">SEO Score</div>
                            <div class="nb-mobile-metric-value" data-audit-row-score>{{ $scoreDisplay }}</div>
                        </div>
                        <div class="nb-mobile-metric-cell">
                            <div class="nb-mobile-metric-label">Coverage</div>
                            <div class="nb-mobile-metric-value" data-audit-row-coverage>{{ $coverageDisplay }}</div>
                        </div>
                    </div>
                    <div class="nb-mobile-card-meta">
                        <span>Selesai: <span data-audit-row-completed>{{ $audit->completed_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? ($audit->status?->value === 'running' ? 'Memeriksa...' : 'Menunggu') }}</span></span>
                    </div>
                    <div class="nb-mobile-card-actions">
                        <x-nb.button :href="route('audits.show', $audit)" size="sm" variant="primary" icon="bi-eye">
                            Detail Audit
                        </x-nb.button>
                    </div>
                </div>
            @empty
                <x-nb.state
                    variant="empty"
                    icon="bi-clipboard-data"
                    title="Belum ada riwayat audit untuk artikel ini"
                    description="Klik tombol Jalankan Audit untuk memulai pemeriksaan SEO."
                />
            @endforelse
        </x-slot:mobileCards>

        <x-slot:head>
            <tr>
                <th>Snapshot</th>
                <th>Status</th>
                <th class="text-end">SEO Score</th>
                <th class="text-end">Coverage</th>
                <th>Waktu Selesai</th>
                <th class="text-end">Aksi</th>
            </tr>
        </x-slot:head>

        @forelse ($recentAudits as $audit)
            @php
                $rowIsTerminal = $audit->status?->isTerminal() ?? false;
                $auditVariant = match ($audit->status?->value) {
                    'queued' => 'neutral',
                    'running' => 'info',
                    'completed' => 'pass',
                    'partial' => 'warning',
                    'failed', 'blocked' => 'fail',
                    default => 'neutral',
                };
                $auditDisplayLabel = match ($audit->status?->value) {
                    'queued' => 'Antrean',
                    'running' => 'Memeriksa',
                    default => $audit->status?->label() ?? '—',
                };
                $hasRowResult = in_array($audit->status?->value, ['completed', 'partial'], true);
                $coverageDisplay = ($hasRowResult && $audit->coverage_pct !== null && (float) $audit->coverage_pct > 0.0)
                    ? number_format((float) $audit->coverage_pct, 1).'%'
                    : '—';
                $scoreDisplay = ($hasRowResult && $audit->seo_score !== null)
                    ? number_format((float) $audit->seo_score, 1)
                    : '—';
            @endphp
            <tr data-audit-row-id="{{ $audit->id }}">
                <td class="fw-bold">#{{ $audit->id }}</td>
                <td>
                    <span class="nb-badge nb-badge-{{ $auditVariant }}" data-audit-row-badge><span>{{ $auditDisplayLabel }}</span></span>
                </td>
                <td class="text-end fw-bold tabular-nums" data-audit-row-score>
                    {{ $scoreDisplay }}
                </td>
                <td class="text-end tabular-nums" data-audit-row-coverage>{{ $coverageDisplay }}</td>
                <td class="small text-muted" data-audit-row-completed>{{ $audit->completed_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? ($audit->status?->value === 'running' ? 'Memeriksa...' : 'Menunggu') }}</td>
                <td class="text-end">
                    <x-nb.button :href="route('audits.show', $audit)" size="sm" icon="bi-eye">
                        Detail Audit
                    </x-nb.button>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="p-4">
                    <x-nb.state
                        variant="empty"
                        icon="bi-clipboard-data"
                        title="Belum ada riwayat audit untuk artikel ini"
                        description="Klik tombol Jalankan Audit di kanan atas untuk memulai pemeriksaan SEO."
                    />
                </td>
            </tr>
        @endforelse
    </x-nb.table>

    {{-- Native SEO Intelligence Findings (Critical / Needs Improvement / Opportunities / Passed) --}}
    @if (! empty($findings) && ($displayAudit !== null))
        <div class="mt-4">
            <x-nb.card title="Temuan Audit SEO Mandiri (Snapshot #{{ $displayAudit->id }})" subtitle="Analisis berbasis bukti HTML teraudit — independen dari plugin Yoast SEO / Rank Math.">
                @if (! empty($findings['pillars']))
                    <div class="row g-2 mb-4">
                        @foreach ($findings['pillars'] as $p)
                            <div class="col-6 col-md-3">
                                <div class="p-2 border rounded bg-light h-100">
                                    <div class="small text-muted">{{ $p['label'] }}</div>
                                    <div class="fw-bold fs-5 tabular-nums">{{ $p['score'] !== null ? number_format((float) $p['score'], 1).'/100' : '—' }}</div>
                                    <x-nb.badge :variant="$p['variant']">{{ $p['status'] }}</x-nb.badge>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="row g-3">
                    @php
                        $findingBuckets = [
                            ['key' => 'critical', 'label' => 'Critical', 'variant' => 'fail', 'icon' => 'bi-x-octagon-fill'],
                            ['key' => 'needs_improvement', 'label' => 'Needs Improvement', 'variant' => 'warning', 'icon' => 'bi-exclamation-triangle-fill'],
                            ['key' => 'optimization_opportunities', 'label' => 'Optimization Opportunities', 'variant' => 'info', 'icon' => 'bi-lightbulb-fill'],
                            ['key' => 'passed', 'label' => 'Passed', 'variant' => 'pass', 'icon' => 'bi-check-circle-fill'],
                        ];
                    @endphp
                    @foreach ($findingBuckets as $bucket)
                        @php $items = $findings[$bucket['key']] ?? []; @endphp
                        <div class="col-12 col-lg-6">
                            <div class="border rounded p-3 h-100 bg-white">
                                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                    <span class="fw-bold small">
                                        <i class="bi {{ $bucket['icon'] }} me-1" aria-hidden="true"></i>{{ $bucket['label'] }}
                                    </span>
                                    <x-nb.badge :variant="$bucket['variant']">{{ count($items) }}</x-nb.badge>
                                </div>
                                @if (empty($items))
                                    <p class="small text-muted mb-0">Tidak ada item pada kategori ini.</p>
                                @else
                                    <ul class="list-unstyled mb-0 d-flex flex-column gap-2 small">
                                        @foreach (array_slice($items, 0, 6) as $f)
                                            <li class="pb-2 border-bottom">
                                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-1">
                                                    <span class="fw-semibold">{{ $f['check_key'] }}</span>
                                                    <x-nb.badge variant="neutral">{{ $f['evidence_type'] }}</x-nb.badge>
                                                </div>
                                                <div class="text-dark">{{ $f['message'] }}</div>
                                                @if (! empty($f['recommendation']) && $bucket['key'] !== 'passed')
                                                    <div class="text-muted mt-1"><i class="bi bi-arrow-return-right me-1" aria-hidden="true"></i>{{ $f['recommendation'] }}</div>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-nb.card>
        </div>
    @endif

    {{-- SEO Improvement Tracking (Before & After Workflow + Validate Fix) --}}
    <div class="mt-4">
        <x-nb.card title="SEO Improvement Tracking (Before & After)" subtitle="Catat perubahan yang sudah Anda terapkan di website, lalu jalankan Validate Fix (Re-crawl) untuk memverifikasi dampaknya secara objektif.">
            @can('update', $article)
                <form method="POST" action="{{ route('articles.improvements.store', $article) }}" class="row g-2 align-items-end mb-4" data-submit-lock>
                    @csrf
                    <div class="col-12 col-md-5">
                        <label for="imp_action" class="nb-label">Perubahan yang Diterapkan</label>
                        <input id="imp_action" type="text" name="action_taken" class="form-control nb-input" required maxlength="255" placeholder="Contoh: Menambahkan meta description 150 karakter & memperbaiki H2">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="imp_issue" class="nb-label">Terkait Issue (Opsional)</label>
                        <select id="imp_issue" name="seo_issue_id" class="form-select nb-input">
                            <option value="">Umum / Multi-perbaikan</option>
                            @foreach ($openIssues ?? [] as $iss)
                                <option value="{{ $iss->id }}">[{{ strtoupper((string) $iss->severity?->value) }}] {{ $iss->issue_key }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <button type="submit" class="btn-nb btn-nb-primary w-100" data-loading-text="Menyimpan...">
                            <i class="bi bi-journal-plus" aria-hidden="true"></i>
                            <span>Catat Perbaikan</span>
                        </button>
                    </div>
                </form>
            @endcan

            @if (($improvementLogs ?? collect())->isEmpty())
                <x-nb.state
                    variant="empty"
                    icon="bi-arrow-left-right"
                    title="Belum ada catatan perbaikan untuk halaman ini"
                    description="Catat perbaikan SEO yang Anda lakukan agar sistem dapat membandingkan snapshot sebelum dan sesudah re-crawl."
                />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Tindakan Perbaikan</th>
                                <th class="text-end">Before → After</th>
                                <th>Observasi</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($improvementLogs as $log)
                                @php
                                    $bScore = $log->before_snapshot['seo_score'] ?? null;
                                    $aScore = $log->after_snapshot['seo_score'] ?? null;
                                @endphp
                                <tr>
                                    <td class="text-nowrap text-muted">{{ $log->implemented_at?->format('d M Y H:i') }}</td>
                                    <td>
                                        <div class="fw-bold">{{ $log->action_taken }}</div>
                                        @if ($log->outcome_summary)
                                            <div class="text-muted mt-1">{{ $log->outcome_summary }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap tabular-nums fw-semibold">
                                        {{ $bScore !== null ? number_format((float) $bScore, 1) : '—' }}
                                        &rarr;
                                        {{ $aScore !== null ? number_format((float) $aScore, 1) : 'Menunggu' }}
                                    </td>
                                    <td><x-nb.badge :variant="$log->outcomeBadgeVariant()">{{ $log->outcomeLabel() }}</x-nb.badge></td>
                                    <td class="text-end text-nowrap">
                                        @can('audit', $article)
                                            <form method="POST" action="{{ route('improvements.validate-fix', $log) }}" data-submit-lock>
                                                @csrf
                                                <button type="submit" class="btn-nb btn-nb-sm btn-nb-outline" data-loading-text="Re-crawling...">
                                                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                                                    <span>Validate Fix</span>
                                                </button>
                                            </form>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>
    </div>
@endsection
