@extends('layouts.app')

@section('title', 'SEO Audit & Health')
@section('breadcrumb', 'SEO TRACKER / SEO Analysis')
@section('page_title', 'SEO Audit & Health')

@php
    $tz = (string) config('app.timezone', 'Asia/Jakarta');
    $score = $auditSummary['overall_score'];
    $auditedPages = (int) $auditSummary['audited_pages'];
    $totalPages = (int) $auditSummary['total_pages'];
    $unauditedPages = (int) $auditSummary['unaudited_pages'];
    $coveragePct = (float) $auditSummary['coverage_pct'];
    $issuesByPriority = $auditSummary['issues_by_priority'];
    $lastAuditedLabel = $auditSummary['last_audited_at'] !== null
        ? \Carbon\CarbonImmutable::parse($auditSummary['last_audited_at'])->setTimezone($tz)->format('d M Y, H:i')
        : 'Belum ada';

    $scoreVariant = $score === null ? 'neutral' : ($score >= 80 ? 'pass' : ($score >= 60 ? 'warning' : 'fail'));
@endphp

@section('content')
    {{-- Focused Audit Header (Strictly separated from GSC Organic Dashboard) --}}
    <header class="seo-ov-header">
        <div class="seo-ov-header-top">
            <div class="min-w-0">
                <h1 class="seo-ov-title">SEO Audit &amp; Health</h1>
                <div class="seo-ov-subtitle">
                    @if ($accessibleWebsites->count() > 1)
                        <form method="POST" action="{{ route('websites.switch') }}" class="d-inline-flex align-items-center">
                            @csrf
                            <label for="auditWebsiteSelect" class="visually-hidden">Pilih Website</label>
                            <select
                                id="auditWebsiteSelect"
                                name="website_id"
                                class="form-select form-select-sm nb-input py-1 pe-4"
                                style="height: 30px; font-size: 0.78rem;"
                                data-auto-submit
                            >
                                @foreach ($accessibleWebsites as $siteOption)
                                    <option value="{{ $siteOption->id }}" @selected($activeWebsite?->id === $siteOption->id)>
                                        {{ $siteOption->domain ?: $siteOption->name }}
                                    </option>
                                @endforeach
                            </select>
                        </form>
                    @elseif ($activeWebsite)
                        <span class="fw-semibold text-dark">{{ $activeWebsite->domain ?: $activeWebsite->name }}</span>
                    @endif
                    <span class="text-muted" aria-hidden="true">·</span>
                    <span>Pemeriksaan HTML internal ({{ $overview['engine_version'] }})</span>
                    <span class="text-muted" aria-hidden="true">·</span>
                    <span>Audit terakhir: {{ $lastAuditedLabel }}</span>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <x-nb.button :href="route('audits.index')" size="sm" variant="primary" icon="bi-search">
                    Jalankan SEO Checker
                </x-nb.button>
            </div>
        </div>
    </header>

    {{-- Minimalist Horizontal Underline Navigation --}}
    <nav class="seo-ov-tabs" aria-label="Tab Audit SEO">
        <a href="{{ route('seo-analysis.index', ['tab' => 'overview']) }}" class="seo-ov-tab {{ $activeTab === 'overview' ? 'is-active' : '' }}">
            <span>Ringkasan Audit</span>
        </a>
        <a href="{{ route('seo-analysis.index', ['tab' => 'site-audit']) }}" class="seo-ov-tab {{ $activeTab === 'site-audit' ? 'is-active' : '' }}">
            <span>Riwayat Audit</span>
            <span class="seo-ov-tab-count">{{ number_format($auditSummary['total_snapshots']) }}</span>
        </a>
        <a href="{{ route('seo-analysis.index', ['tab' => 'pages']) }}" class="seo-ov-tab {{ $activeTab === 'pages' ? 'is-active' : '' }}">
            <span>Pages &amp; Content</span>
            <span class="seo-ov-tab-count">{{ number_format($totalPages) }}</span>
        </a>
        <a href="{{ route('seo-analysis.index', ['tab' => 'issues']) }}" class="seo-ov-tab {{ $activeTab === 'issues' ? 'is-active' : '' }}">
            <span>SEO Issues</span>
            <span class="seo-ov-tab-count">{{ number_format($auditSummary['open_issues_total']) }}</span>
        </a>
    </nav>

    @if ($activeTab === 'overview')
        {{-- 1. Unified 4-Metric Audit & Coverage Strip --}}
        <section class="seo-ov-kpi-strip" aria-label="Ringkasan Skor dan Cakupan Audit SEO">
            <div class="seo-ov-kpi-cell">
                <div class="seo-ov-kpi-label">
                    <span>Skor Audit Internal</span>
                    <button
                        type="button"
                        class="seo-ov-info-trigger"
                        data-bs-toggle="tooltip"
                        data-bs-placement="top"
                        title="{{ $overview['disclaimer'] }}"
                        aria-label="Penjelasan skor audit internal"
                    >
                        <i class="bi bi-info-circle" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="seo-ov-kpi-value {{ $score === null ? 'is-empty' : '' }}">
                    {{ $score !== null ? number_format($score, 1, ',', '.') : '—' }}
                </div>
                <div class="seo-ov-kpi-delta">
                    <span>{{ $score !== null ? 'Dari '.$auditedPages.' halaman teraudit (bukan skor Google)' : 'Belum ada audit selesai' }}</span>
                </div>
            </div>

            <div class="seo-ov-kpi-cell">
                <div class="seo-ov-kpi-label">
                    <span>Cakupan Audit</span>
                    <span class="fw-bold text-dark tabular-nums">{{ number_format($coveragePct, 1, ',', '.') }}%</span>
                </div>
                <div class="seo-ov-kpi-value">
                    {{ number_format($auditedPages) }} <span class="fs-6 fw-semibold text-muted">/ {{ number_format($totalPages) }}</span>
                </div>
                <div class="progress mt-1" style="height: 6px;" role="progressbar" aria-valuenow="{{ (int) round($coveragePct) }}" aria-valuemin="0" aria-valuemax="100" aria-label="Persentase cakupan audit">
                    <div class="progress-bar {{ $coveragePct >= 80 ? 'bg-success' : ($coveragePct >= 40 ? 'bg-primary' : 'bg-warning') }}" style="width: {{ min(100, max(0, $coveragePct)) }}%"></div>
                </div>
                <div class="seo-ov-kpi-delta">
                    <span>{{ $unauditedPages > 0 ? number_format($unauditedPages).' halaman belum diaudit' : 'Seluruh halaman aktif sudah diaudit' }}</span>
                </div>
            </div>

            <div class="seo-ov-kpi-cell">
                <div class="seo-ov-kpi-label">
                    <span>SEO Issues Terbuka</span>
                </div>
                <div class="seo-ov-kpi-value">
                    {{ number_format($auditSummary['open_issues_total']) }}
                </div>
                <div class="seo-ov-kpi-delta {{ ($issuesByPriority['critical'] + $issuesByPriority['high']) > 0 ? 'is-down' : '' }}">
                    <span>
                        {{ ($issuesByPriority['critical'] + $issuesByPriority['high']) > 0
                            ? number_format($issuesByPriority['critical']).' critical · '.number_format($issuesByPriority['high']).' high'
                            : 'Tidak ada issue critical / high' }}
                    </span>
                </div>
            </div>

            <div class="seo-ov-kpi-cell">
                <div class="seo-ov-kpi-label">
                    <span>Total Snapshot &amp; Passed</span>
                </div>
                <div class="seo-ov-kpi-value">
                    {{ number_format($auditSummary['total_snapshots']) }}
                </div>
                <div class="seo-ov-kpi-delta is-up">
                    <span>{{ number_format($auditSummary['passed_checks']) }} pemeriksaan HTML lulus</span>
                </div>
            </div>
        </section>

        {{-- 2. Issues Breakdown by Priority (Directly Actionable) --}}
        <section class="seo-ov-panel" aria-label="Distribusi SEO Issue per Prioritas">
            <div class="seo-ov-panel-head">
                <div>
                    <h2 class="seo-ov-panel-title">Issue per Prioritas</h2>
                    <p class="seo-ov-panel-sub">Klik tingkat keparahan untuk langsung membuka daftar perbaikan terkait.</p>
                </div>
                <a href="{{ route('seo-issues.index') }}" class="btn-nb btn-nb-sm btn-nb-outline">
                    Kelola Semua Issues
                </a>
            </div>
            <div class="seo-ov-panel-body">
                <div class="row g-3">
                    @foreach ([
                        'critical' => ['label' => 'Critical', 'cls' => 'text-danger', 'desc' => 'Hambatan indeksasi / teknis fatal'],
                        'high' => ['label' => 'High', 'cls' => 'text-danger', 'desc' => 'Dampak tinggi pada on-page & CTR'],
                        'medium' => ['label' => 'Medium', 'cls' => 'text-warning', 'desc' => 'Perlu optimasi struktur & konten'],
                        'low' => ['label' => 'Low', 'cls' => 'text-secondary', 'desc' => 'Peningkatan kualitas tambahan'],
                    ] as $sevKey => $sevMeta)
                        <div class="col-6 col-lg-3">
                            <a href="{{ route('seo-issues.index', ['severity' => $sevKey, 'status' => 'open']) }}" class="d-block p-3 border rounded-3 text-decoration-none bg-white h-100">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <span class="small fw-semibold text-muted">{{ $sevMeta['label'] }}</span>
                                    <i class="bi bi-arrow-up-right small text-muted" aria-hidden="true"></i>
                                </div>
                                <div class="fs-4 fw-bold tabular-nums {{ $issuesByPriority[$sevKey] > 0 ? $sevMeta['cls'] : 'text-dark' }}">
                                    {{ number_format($issuesByPriority[$sevKey]) }}
                                </div>
                                <div class="small text-muted mt-1">{{ $sevMeta['desc'] }}</div>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 3. 4 Deterministic Audit Pillars + Architecture Facts --}}
        <section class="seo-ov-panel" aria-label="Pilar Audit HTML Internal">
            <div class="seo-ov-panel-head">
                <div>
                    <h2 class="seo-ov-panel-title">Rincian 4 Pilar Audit Internal</h2>
                    <p class="seo-ov-panel-sub">Dihitung dari {{ number_format($auditedPages) }} halaman teraudit · {{ number_format($overview['architecture_facts']['duplicate_titles']) }} judul duplikat · {{ number_format($overview['architecture_facts']['missing_meta_issues']) }} temuan meta · {{ number_format($overview['architecture_facts']['low_internal_link_pages']) }} halaman internal link lemah.</p>
                </div>
            </div>
            <div class="seo-ov-panel-body">
                <div class="seo-ov-pillars-mini-grid mt-0">
                    @foreach ($auditPillars as $pillar)
                        <div class="seo-ov-pillar-mini">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                <span class="small fw-semibold text-dark">{{ $pillar['label'] }}</span>
                                <span class="small fw-bold tabular-nums">
                                    {{ $pillar['score'] !== null ? number_format((float) $pillar['score'], 1).'/100' : '—' }}
                                </span>
                            </div>
                            <div class="small text-muted">{{ $pillar['summary'] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- 4. Recent Immutable Audit History + Direct Audit Actions --}}
        <section class="seo-ov-panel mb-0" aria-label="Riwayat Audit Terbaru">
            <div class="seo-ov-panel-head">
                <div>
                    <h2 class="seo-ov-panel-title">Riwayat Audit Terbaru</h2>
                    <p class="seo-ov-panel-sub">Setiap snapshot audit bersifat permanen untuk membandingkan perbaikan sebelum dan sesudah.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('seo-analysis.index', ['tab' => 'site-audit']) }}" class="btn-nb btn-nb-sm btn-nb-outline">
                        Semua Riwayat ({{ number_format($auditSummary['total_snapshots']) }})
                    </a>
                    <a href="{{ route('articles.index') }}" class="btn-nb btn-nb-sm btn-nb-outline">
                        Audit Halaman Lain
                    </a>
                </div>
            </div>

            @if ($recentAudits->isEmpty())
                <div class="seo-ov-panel-body">
                    <x-nb.state
                        variant="empty"
                        icon="bi-clipboard-data"
                        title="Belum ada audit tersimpan"
                        description="Jalankan SEO Checker untuk mulai menganalisis kesehatan HTML halaman website Anda."
                    >
                        <x-nb.button :href="route('audits.index')" size="sm" variant="primary" icon="bi-search">
                            Jalankan SEO Checker
                        </x-nb.button>
                    </x-nb.state>
                </div>
            @else
                <div class="table-responsive">
                    <table class="seo-ov-table">
                        <thead>
                            <tr>
                                <th>Snapshot</th>
                                <th>Halaman</th>
                                <th>Status</th>
                                <th class="text-end">Skor Audit</th>
                                <th class="text-end">Coverage</th>
                                <th>Selesai</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentAudits as $audit)
                                <tr>
                                    <td class="fw-semibold tabular-nums">#{{ $audit->id }}</td>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $audit->article?->title ?: 'Tanpa Judul' }}</div>
                                        <div class="small text-muted text-break">{{ $audit->article?->normalized_url }}</div>
                                    </td>
                                    <td>
                                        <x-nb.badge :variant="$audit->status?->value === 'completed' ? 'pass' : ($audit->status?->value === 'partial' ? 'warning' : 'fail')">
                                            {{ $audit->status?->label() }}
                                        </x-nb.badge>
                                    </td>
                                    <td class="text-end fw-semibold tabular-nums">{{ $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—' }}</td>
                                    <td class="text-end tabular-nums">{{ number_format((float) $audit->coverage_pct, 0) }}%</td>
                                    <td class="small text-muted text-nowrap">{{ $audit->completed_at?->timezone($tz)->format('d M Y, H:i') ?? 'Antrean' }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('audits.show', $audit) }}" class="btn-nb btn-nb-sm btn-nb-outline">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

    @elseif ($activeTab === 'site-audit')
        <section class="seo-ov-panel mb-0">
            <div class="seo-ov-panel-head">
                <div>
                    <h2 class="seo-ov-panel-title">Riwayat Site Audit Lengkap</h2>
                    <p class="seo-ov-panel-sub">Engine: {{ $overview['engine_version'] }} · Cakupan {{ number_format($auditedPages) }}/{{ number_format($totalPages) }} halaman ({{ number_format($coveragePct, 1, ',', '.') }}%).</p>
                </div>
                <a href="{{ route('audits.index') }}" class="btn-nb btn-nb-sm btn-nb-primary">Jalankan Audit Baru</a>
            </div>
            @if ($recentAudits->isEmpty())
                <div class="seo-ov-panel-body">
                    <x-nb.state variant="empty" icon="bi-clipboard-data" title="Belum ada audit tersimpan" description="Buka SEO Checker untuk menjalankan audit pertama." />
                </div>
            @else
                <div class="table-responsive">
                    <table class="seo-ov-table">
                        <thead>
                            <tr>
                                <th>Snapshot</th>
                                <th>Halaman</th>
                                <th>Status</th>
                                <th class="text-end">Skor Audit</th>
                                <th class="text-end">Coverage</th>
                                <th>Selesai</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentAudits as $audit)
                                <tr>
                                    <td class="fw-semibold tabular-nums">#{{ $audit->id }}</td>
                                    <td>
                                        <div class="fw-semibold">{{ $audit->article?->title ?: 'Tanpa Judul' }}</div>
                                        <div class="small text-muted text-break">{{ $audit->article?->normalized_url }}</div>
                                    </td>
                                    <td><x-nb.badge :variant="$audit->status?->value === 'completed' ? 'pass' : ($audit->status?->value === 'partial' ? 'warning' : 'fail')">{{ $audit->status?->label() }}</x-nb.badge></td>
                                    <td class="text-end fw-semibold tabular-nums">{{ $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—' }}</td>
                                    <td class="text-end tabular-nums">{{ number_format((float) $audit->coverage_pct, 1) }}%</td>
                                    <td class="small text-muted text-nowrap">{{ $audit->completed_at?->timezone($tz)->format('d M Y, H:i') ?? 'Antrean' }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('audits.show', $audit) }}" class="btn-nb btn-nb-sm btn-nb-outline">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

    @elseif ($activeTab === 'pages')
        <section class="seo-ov-panel mb-0">
            <div class="seo-ov-panel-head">
                <div>
                    <h2 class="seo-ov-panel-title">Pages &amp; Content Inventory</h2>
                    <p class="seo-ov-panel-sub">Klasifikasi otomatis halaman publik website berdasarkan struktur URL dan metadata.</p>
                </div>
            </div>
            <div class="seo-ov-panel-body pb-0">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <a href="{{ route('seo-analysis.index', ['tab' => 'pages']) }}" class="seo-ov-seg-btn border {{ $pageTypeFilter === 'all' ? 'is-active' : '' }}">
                        Semua ({{ $totalPages }})
                    </a>
                    @foreach ($pageTypes as $typeKey => $typeLabel)
                        <a href="{{ route('seo-analysis.index', ['tab' => 'pages', 'page_type' => $typeKey]) }}" class="seo-ov-seg-btn border {{ $pageTypeFilter === $typeKey ? 'is-active' : '' }}">
                            {{ $typeLabel }} ({{ $overview['page_counts'][$typeKey] ?? 0 }})
                        </a>
                    @endforeach
                </div>

                <form method="GET" action="{{ route('seo-analysis.index') }}" class="row g-2 align-items-end mb-3">
                    <input type="hidden" name="tab" value="pages">
                    <div class="col-12 col-md-5">
                        <label for="pages_q" class="nb-label">Cari Judul atau URL</label>
                        <input id="pages_q" type="text" name="q" value="{{ $search }}" class="form-control nb-input" placeholder="Ketik judul atau path URL...">
                    </div>
                    <div class="col-12 col-md-4">
                        <label for="pages_type" class="nb-label">Kategori Halaman</label>
                        <select id="pages_type" name="page_type" class="form-select nb-input">
                            <option value="all" @selected($pageTypeFilter === 'all')>Semua Halaman ({{ $totalPages }})</option>
                            @foreach ($pageTypes as $typeKey => $typeLabel)
                                <option value="{{ $typeKey }}" @selected($pageTypeFilter === $typeKey)>{{ $typeLabel }} ({{ $overview['page_counts'][$typeKey] ?? 0 }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-3">
                        <button type="submit" class="btn-nb btn-nb-primary w-100">Filter Halaman</button>
                    </div>
                </form>
            </div>

            @if ($pages->isEmpty())
                <div class="seo-ov-panel-body">
                    <x-nb.state variant="empty" icon="bi-files" title="Tidak ada halaman yang cocok" description="Tambahkan halaman via Sitemap, WordPress, atau input manual di Article Management." />
                </div>
            @else
                <div class="table-responsive">
                    <table class="seo-ov-table">
                        <thead>
                            <tr>
                                <th>Halaman</th>
                                <th>Kategori</th>
                                <th class="text-end">Skor Audit</th>
                                <th>Status Audit</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pages as $row)
                                @php $art = $row['article']; @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('articles.show', $art) }}" class="fw-semibold text-dark text-decoration-none">{{ $art->title ?: 'Halaman #'.$art->id }}</a>
                                        <div class="small text-muted text-break">{{ $art->normalized_url }}</div>
                                    </td>
                                    <td><x-nb.badge variant="neutral">{{ $row['page_type_label'] }}</x-nb.badge></td>
                                    <td class="text-end fw-semibold tabular-nums">{{ $art->latestAudit?->seo_score !== null ? number_format((float) $art->latestAudit->seo_score, 1) : '—' }}</td>
                                    <td>
                                        @if ($art->latestAudit)
                                            <x-nb.badge :variant="$art->latestAudit->status?->value === 'completed' ? 'pass' : 'warning'">{{ $art->latestAudit->status?->label() }}</x-nb.badge>
                                        @else
                                            <x-nb.badge variant="neutral">Belum Diaudit</x-nb.badge>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('articles.show', $art) }}" class="btn-nb btn-nb-sm btn-nb-outline">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

    @elseif ($activeTab === 'issues')
        <section class="seo-ov-panel mb-0">
            <div class="seo-ov-panel-head">
                <div>
                    <h2 class="seo-ov-panel-title">Open SEO Issues Prioritas</h2>
                    <p class="seo-ov-panel-sub">Temuan terbuka diurutkan dari dampak tertinggi (Critical → High → Medium → Low).</p>
                </div>
                <a href="{{ route('seo-issues.index') }}" class="btn-nb btn-nb-sm btn-nb-outline">Buka Manajemen Issues</a>
            </div>
            @if ($openIssues->isEmpty())
                <div class="seo-ov-panel-body">
                    <x-nb.state variant="empty" icon="bi-check-circle" title="Tidak ada SEO Issue terbuka" description="Semua temuan pada audit terakhir sudah ditangani atau belum ada audit berjalan." />
                </div>
            @else
                <div class="table-responsive">
                    <table class="seo-ov-table">
                        <thead>
                            <tr>
                                <th>Prioritas</th>
                                <th>Temuan</th>
                                <th>Halaman</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($openIssues as $issue)
                                <tr>
                                    <td>
                                        <x-nb.badge :variant="in_array($issue->severity?->value, ['critical', 'high'], true) ? 'fail' : 'warning'">
                                            {{ strtoupper((string) $issue->severity?->value) }}
                                        </x-nb.badge>
                                    </td>
                                    <td>
                                        <div class="fw-semibold">{{ $issue->title ?: $issue->issue_key }}</div>
                                        <div class="small text-muted">{{ $issue->recommendation ?: $issue->description }}</div>
                                    </td>
                                    <td class="small">
                                        @if ($issue->audit?->article)
                                            <a href="{{ route('articles.show', $issue->audit->article) }}" class="fw-semibold text-decoration-none">{{ $issue->audit->article->title ?: $issue->audit->article->normalized_url }}</a>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('seo-issues.show', $issue) }}" class="btn-nb btn-nb-sm btn-nb-outline">Tinjau</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
@endsection
