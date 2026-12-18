@extends('layouts.app')

@section('title', 'Detail Audit #'.$audit->id)
@section('breadcrumb', 'SEO TRACKER / SEO Audits / Snapshot #'.$audit->id)
@section('page_title', 'Detail Audit SEO #'.$audit->id)

@php
    $statusVariant = match ($audit->status?->value) {
        'completed' => 'pass',
        'partial' => 'warning',
        'failed', 'blocked' => 'fail',
        default => 'info',
    };
    $keywordChecks = $audit->checks->filter(fn ($check) => $check->category?->value === 'keyword');
    $focusKeywordMissingInAudit = $keywordChecks->isNotEmpty()
        && $keywordChecks->every(fn ($check) => $check->status?->value === 'not_applicable');
    $articleKwSource = $audit->article?->effectiveFocusKeywordSource();
@endphp

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <div class="fw-bold fs-5">{{ $audit->article?->title ?: 'Tanpa Judul' }}</div>
            <div class="small text-muted text-break">{{ $audit->final_url ?: $audit->article?->normalized_url }}</div>
            @if ($audit->article)
                <div class="d-flex flex-wrap align-items-center gap-2 mt-1 small">
                    <span class="text-muted">Focus Keyword:</span>
                    @if ($audit->article->hasFocusKeyword())
                        <span class="fw-bold">{{ $audit->article->focus_keyword }}</span>
                    @else
                        <span class="text-muted fw-semibold">Belum ditentukan</span>
                    @endif
                    @if ($articleKwSource)
                        <x-nb.badge :variant="$articleKwSource->badgeVariant()">{{ $articleKwSource->label() }}</x-nb.badge>
                    @endif
                </div>
            @endif
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <x-nb.button :href="route('audits.index')" icon="bi-arrow-left">Kembali ke Daftar</x-nb.button>
            @if ($audit->article)
                <x-nb.button :href="route('articles.show', $audit->article)" icon="bi-file-earmark-text">
                    Detail Artikel
                </x-nb.button>
                @if (config('seo.features.ai_assistant'))
                    <x-nb.button :href="route('ai.assistant.index', ['article_id' => $audit->article->id])" variant="support" icon="bi-stars">
                        AI SEO Assistant
                    </x-nb.button>
                @endif
                @can('audit', $audit->article)
                    <form method="POST" action="{{ route('articles.audits.store', $audit->article) }}">
                        @csrf
                        <input type="hidden" name="run_mode" value="queue">
                        <x-nb.button type="submit" variant="primary" icon="bi-arrow-clockwise">
                            Audit Ulang (Queue)
                        </x-nb.button>
                    </form>
                @endcan
            @endif
        </div>
    </div>

    @if (in_array($audit->status?->value, ['queued', 'running'], true))
        <x-nb.state
            variant="loading"
            :title="'Audit SEO #'.$audit->id.' — '.$audit->status->label()"
            description="Pekerjaan berada di antrean queue. Pastikan queue worker berjalan (php artisan queue:work). Halaman akan memperbarui status secara otomatis."
            class="mb-4"
            data-job-poll-url="{{ route('audits.status', $audit) }}"
        >
            <x-slot:actions>
                <a href="{{ route('audits.show', $audit) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                    <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                    Muat Ulang Status
                </a>
            </x-slot:actions>
        </x-nb.state>
    @elseif ($audit->status?->value === 'blocked' || $audit->status?->value === 'failed')
        <x-nb.state
            variant="error"
            :title="'Audit '.$audit->status->label().($audit->error_code ? ' ('.$audit->error_code.')' : '')"
            :description="$audit->error_message ?: 'Halaman tidak dapat diaudit oleh crawler.'"
            class="mb-4"
        />
    @elseif ($audit->isProvisional() && $audit->seo_score !== null)
        <x-nb.alert variant="warning" title="Skor Provisional / Parsial (Coverage {{ number_format((float) $audit->coverage_pct, 1) }}%)" class="mb-4">
            Coverage berada di bawah 80% (misal focus keyword belum diisi atau sebagian rule N/A/Error). Skor internal ini berlabel <strong>provisional</strong> dan tidak setara dengan audit lengkap.
        </x-nb.alert>
    @endif

    @if ($focusKeywordMissingInAudit)
        <x-nb.alert variant="warning" title="Focus Keyword Belum Ditentukan" class="mb-4">
            Penilaian kategori <strong>Keyword Optimization</strong> tidak dijalankan karena artikel belum memiliki Focus Keyword saat audit ini dibuat.
            Isi <strong>Focus Keyphrase</strong> pada plugin <strong>Yoast SEO</strong> di WordPress (lalu sinkronkan) atau tentukan keyword secara manual.
            @if ($audit->article)
                <div class="mt-2">
                    <a href="{{ route('articles.show', $audit->article) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                        <i class="bi bi-key-fill" aria-hidden="true"></i>
                        Atur Focus Keyword Artikel
                    </a>
                </div>
            @endif
        </x-nb.alert>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Internal SEO Score"
                :value="$audit->seo_score !== null ? number_format($audit->seo_score, 1) : '—'"
                icon="bi-speedometer2"
                accent="primary"
                :meta="'Band: '.$scoreBand.' (bukan skor resmi Google)'"
                :source="'v'.$audit->scoring_version"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Coverage"
                :value="number_format((float) $audit->coverage_pct, 1).'%'"
                icon="bi-pie-chart-fill"
                accent="support"
                meta="Persentase bobot rule yang berhasil dievaluasi"
                source="Rule Engine"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Status & HTTP"
                :value="$audit->http_status ? 'HTTP '.$audit->http_status : $audit->status?->label()"
                icon="bi-hdd-network-fill"
                :meta="'Status snapshot: '.$audit->status?->label()"
                source="Crawler"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="SEO Issues Ditemukan"
                :value="number_format($audit->issues->count())"
                icon="bi-exclamation-triangle-fill"
                accent="secondary"
                :meta="'Selesai: '.($audit->completed_at?->format('d M Y H:i') ?? 'Menunggu worker')"
                source="Snapshot #{{ $audit->id }}"
            />
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach ($categorySummary as $cat)
            <div class="col-12 col-md-6 col-xl-4">
                <x-nb.card :title="$cat['category']->label()" :subtitle="'Bobot maks: '.$cat['max_weight'].' poin'">
                    <div class="d-flex align-items-baseline justify-content-between">
                        <div class="fs-4 fw-bold">
                            {{ $cat['pct'] !== null ? number_format($cat['pct'], 1).'%' : 'N/A' }}
                        </div>
                        <div class="small text-muted fw-semibold">
                            {{ $cat['awarded'] }} / {{ $cat['possible'] }} poin terevaluasi
                        </div>
                    </div>
                </x-nb.card>
            </div>
        @endforeach
    </div>

    <x-nb.table caption="Detail hasil pemeriksaan tiap SEO rule" class="mb-4">
        <x-slot:toolbar>
            <div class="d-flex justify-content-between align-items-center">
                <div class="fw-bold">Detail Rule Checks ({{ $audit->checks->count() }} rule)</div>
                <x-nb.badge :variant="$statusVariant">{{ $audit->status?->label() }}</x-nb.badge>
            </div>
        </x-slot:toolbar>

        <x-slot:head>
            <tr>
                <th>Rule &amp; Kategori</th>
                <th>Status</th>
                <th class="text-end">Poin</th>
                <th>Temuan &amp; Rekomendasi</th>
            </tr>
        </x-slot:head>

        @forelse ($audit->checks as $check)
            @php
                $checkVariant = match ($check->status?->value) {
                    'pass' => 'pass',
                    'warning' => 'warning',
                    'fail', 'error' => 'fail',
                    default => 'neutral',
                };
            @endphp
            <tr>
                <td>
                    <div class="fw-bold">{{ $check->check_key }}</div>
                    <div class="small text-muted">{{ $check->category?->label() }}</div>
                </td>
                <td>
                    <x-nb.badge :variant="$checkVariant">{{ $check->status?->label() }}</x-nb.badge>
                </td>
                <td class="text-end fw-semibold">
                    {{ number_format((float) $check->score_awarded, 1) }} / {{ number_format((float) $check->score_possible, 1) }}
                </td>
                <td>
                    <div class="fw-semibold">{{ $check->message }}</div>
                    @if (! empty($check->details['skips']) && is_array($check->details['skips']))
                        <ul class="small mb-1 mt-1 ps-3">
                            @foreach ($check->details['skips'] as $skip)
                                <li>
                                    @if (isset($skip['from_position'], $skip['to_position']) && (int) $skip['from_position'] > 0)
                                        <span class="text-muted">[Urutan #{{ $skip['from_position'] }} → #{{ $skip['to_position'] }}]</span>
                                    @elseif (isset($skip['to_position']))
                                        <span class="text-muted">[Judul H1 → Urutan #{{ $skip['to_position'] }}]</span>
                                    @endif
                                    {{ $skip['summary'] ?? '' }}
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($check->recommendation)
                        <div class="small text-muted mt-1">{{ $check->recommendation }}</div>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="4" class="p-4">
                    <x-nb.state
                        :variant="$audit->status?->value === 'queued' || $audit->status?->value === 'running' ? 'loading' : 'empty'"
                        title="Belum ada detail pemeriksaan"
                        description="Snapshot ini masih dalam antrean atau berhenti sebelum tahap evaluasi rule."
                    />
                </td>
            </tr>
        @endforelse
    </x-nb.table>

    <x-nb.table caption="Daftar SEO Issues yang dihasilkan snapshot ini">
        <x-slot:toolbar>
            <div class="fw-bold">SEO Issues ({{ $audit->issues->count() }})</div>
        </x-slot:toolbar>

        <x-slot:head>
            <tr>
                <th>Severity</th>
                <th>Issue</th>
                <th>Status</th>
                <th>Rekomendasi</th>
            </tr>
        </x-slot:head>

        @forelse ($audit->issues as $issue)
            @php
                $sevVariant = match ($issue->severity?->value) {
                    'critical', 'high' => 'fail',
                    'medium' => 'warning',
                    default => 'info',
                };
            @endphp
            <tr>
                <td><x-nb.badge :variant="$sevVariant">{{ $issue->severity?->label() }}</x-nb.badge></td>
                <td>
                    <a href="{{ route('seo-issues.show', $issue) }}" class="fw-bold text-decoration-underline">
                        {{ $issue->title }}
                    </a>
                    <div class="small text-muted">{{ $issue->issue_key }}</div>
                </td>
                <td><x-nb.badge variant="neutral">{{ $issue->status?->label() }}</x-nb.badge></td>
                <td class="small">{{ $issue->recommendation }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="4" class="p-4">
                    <x-nb.state variant="empty" icon="bi-check2-circle" title="Tidak ada SEO issue pada snapshot ini" />
                </td>
            </tr>
        @endforelse
    </x-nb.table>
@endsection
