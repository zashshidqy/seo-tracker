@extends('layouts.app')

@section('title', $report['report_title'] ?? 'Reports')
@section('breadcrumb', 'SEO TRACKER / Reports')
@section('page_title', 'Reports & Export')

@section('content')
    @php
        $filters = $report['filters'];
        $seo = $report['seo_summary'];
        $gsc = $report['gsc_report'];
        $gscSummary = $gsc['summary'] ?? null;
        $scope = $report['scope'];
        $comparison = $report['comparison'];
        $trendChart = $report['trend_chart'];
        $statusDist = $seo['status_distribution'] ?? [];
        $activePeriodType = $period->type;
    @endphp

    <x-nb.page-header
        :title="$report['report_title']"
        description="Ekspor ringkasan Audit SEO Internal dan performa Google Search Console berdasarkan periode aktif. Seluruh statistik, grafik, tabel, dan file export mengikuti rentang periode yang dipilih."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="primary" icon="bi-calendar-range">{{ $activePeriodType->label() }}</x-nb.badge>
            <x-nb.badge variant="neutral" icon="bi-calendar3" class="nb-badge-wrap">
                {{ $period->displayRange() }} ({{ $period->timezone }})
            </x-nb.badge>
            <x-nb.badge variant="info" icon="bi-shield-check">
                Excel Formula-Injection Safe
            </x-nb.badge>
        </x-slot:badges>

        <x-slot:meta>
            <span>
                <i class="bi bi-clock me-1" aria-hidden="true"></i>
                Pratinjau: <strong class="text-dark">{{ $report['generated_at']->format('d M Y H:i') }}</strong> ({{ $period->timezone }})
            </span>
        </x-slot:meta>

        <x-slot:actions>
            <a href="{{ route('reports.export.pdf', $queryParams) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                <i class="bi bi-file-earmark-pdf-fill" aria-hidden="true"></i>
                Export PDF
            </a>
            <a href="{{ route('reports.export.excel', $queryParams) }}" class="btn-nb btn-nb-secondary btn-nb-sm">
                <i class="bi bi-file-earmark-spreadsheet-fill" aria-hidden="true"></i>
                Export Excel (.xlsx)
            </a>
        </x-slot:actions>
    </x-nb.page-header>

    @if ($errors->any())
        <x-nb.alert variant="warning" title="Filter Laporan Tidak Valid" class="mb-4">
            <ul class="mb-0 ps-3 small">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-nb.alert>
    @endif

    {{-- 6 Structured Report Presets (Phase 9 Reporting Reconstruction) --}}
    <div class="d-flex flex-wrap gap-2 mb-4" role="navigation" aria-label="Jenis Laporan Cepat">
        <a href="{{ route('reports.index', ['scope' => 'combined', 'period_type' => 'monthly']) }}" class="btn-nb btn-nb-sm {{ $scope === 'combined' && $activePeriodType->value === 'monthly' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            <i class="bi bi-heart-pulse" aria-hidden="true"></i><span>Website Health Report</span>
        </a>
        <a href="{{ route('reports.index', ['scope' => 'seo_audit', 'period_type' => $activePeriodType->value]) }}" class="btn-nb btn-nb-sm {{ $scope === 'seo_audit' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            <i class="bi bi-clipboard-check" aria-hidden="true"></i><span>Technical Audit Report</span>
        </a>
        <a href="{{ route('reports.index', ['scope' => 'seo_issues', 'period_type' => $activePeriodType->value]) }}" class="btn-nb btn-nb-sm {{ $scope === 'seo_issues' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            <i class="bi bi-file-earmark-text" aria-hidden="true"></i><span>Article &amp; Issues Report</span>
        </a>
        <a href="{{ route('reports.index', ['scope' => 'gsc_performance', 'period_type' => $activePeriodType->value]) }}" class="btn-nb btn-nb-sm {{ $scope === 'gsc_performance' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            <i class="bi bi-key" aria-hidden="true"></i><span>Keyword &amp; Search Report</span>
        </a>
        <a href="{{ route('reports.index', ['scope' => 'combined', 'period_type' => 'weekly']) }}" class="btn-nb btn-nb-sm {{ $scope === 'combined' && $activePeriodType->value === 'weekly' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            <i class="bi bi-calendar-week" aria-hidden="true"></i><span>Weekly SEO Progress</span>
        </a>
        <a href="{{ route('competitors.index', ['tab' => 'compare']) }}" class="btn-nb btn-nb-sm btn-nb-outline">
            <i class="bi bi-binoculars" aria-hidden="true"></i><span>Competitor Comparison Report</span>
        </a>
    </div>

    {{-- Period & Filter Controls --}}
    <x-nb.card class="mb-4" title="Periode & Filter Laporan">
        {{-- Period Type Tabs: Mingguan, Bulanan, Tahunan, Kustom --}}
        <div class="nb-report-period-tabs mb-3" role="navigation" aria-label="Pilih jenis periode laporan">
            @foreach ($periodTypes as $periodOption)
                @php
                    $tabParams = array_filter([
                        'period_type' => $periodOption->value,
                        'scope' => $scope,
                        'issue_status' => $filters['issue_status'],
                        'issue_severity' => $filters['issue_severity'],
                        'gsc_preset' => $filters['gsc_preset']->value,
                        'gsc_report_type' => $filters['gsc_report_type']->value,
                        'start_date' => $periodOption === \App\Enums\ReportPeriodType::Custom ? $period->startDate : null,
                        'end_date' => $periodOption === \App\Enums\ReportPeriodType::Custom ? $period->endDate : null,
                    ], static fn (mixed $v): bool => $v !== null && $v !== '');
                @endphp
                <a
                    href="{{ route('reports.index', $tabParams) }}"
                    class="nb-period-pill {{ $activePeriodType === $periodOption ? 'is-active' : '' }}"
                    @if ($activePeriodType === $periodOption) aria-current="true" @endif
                >
                    {{ $periodOption->label() }}
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('reports.index') }}" class="row g-3 align-items-end">
            <input type="hidden" name="period_type" value="{{ $activePeriodType->value }}">

            {{-- Dynamic Period Value Selector --}}
            @if ($activePeriodType === \App\Enums\ReportPeriodType::Weekly)
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="week" class="nb-label mb-1">Pilih Minggu Kalender</label>
                    <input
                        type="week"
                        id="week"
                        name="week"
                        class="form-control nb-input"
                        value="{{ old('week', $period->weekValue) }}"
                    >
                </div>
            @elseif ($activePeriodType === \App\Enums\ReportPeriodType::Monthly)
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="month" class="nb-label mb-1">Pilih Bulan Kalender</label>
                    <input
                        type="month"
                        id="month"
                        name="month"
                        max="{{ $maxMonth }}"
                        class="form-control nb-input"
                        value="{{ old('month', $period->monthValue) }}"
                    >
                </div>
            @elseif ($activePeriodType === \App\Enums\ReportPeriodType::Yearly)
                <div class="col-12 col-md-4 col-lg-3">
                    <label for="year" class="nb-label mb-1">Pilih Tahun Kalender</label>
                    <select id="year" name="year" class="form-select nb-select">
                        @foreach ($availableYears as $yearOpt)
                            <option value="{{ $yearOpt }}" @selected((int) old('year', $period->yearValue) === (int) $yearOpt)>
                                Tahun {{ $yearOpt }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @else
                <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                    <label for="start_date" class="nb-label mb-1">Tanggal Mulai</label>
                    <input
                        type="date"
                        id="start_date"
                        name="start_date"
                        max="{{ $maxDate }}"
                        class="form-control nb-input @error('start_date') is-invalid @enderror"
                        value="{{ old('start_date', $period->startDate) }}"
                        required
                    >
                </div>
                <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                    <label for="end_date" class="nb-label mb-1">Tanggal Akhir</label>
                    <input
                        type="date"
                        id="end_date"
                        name="end_date"
                        max="{{ $maxDate }}"
                        class="form-control nb-input @error('end_date') is-invalid @enderror"
                        value="{{ old('end_date', $period->endDate) }}"
                        required
                    >
                </div>
            @endif

            <div class="col-12 col-md-4 col-lg-3">
                <label for="scope" class="nb-label mb-1">Cakupan Laporan</label>
                <select id="scope" name="scope" class="form-select nb-select">
                    @foreach ($scopes as $value => $label)
                        <option value="{{ $value }}" @selected($scope === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            @php
                $hasAdvancedReportFilters = filled($filters['issue_status'])
                    || filled($filters['issue_severity'])
                    || $filters['gsc_preset'] !== \App\Enums\GscDimensionPreset::PagePerformance
                    || $filters['gsc_report_type'] !== \App\Enums\GscReportType::Web;
            @endphp

            <div class="col-12">
                <details class="border rounded p-3 bg-light" @if ($hasAdvancedReportFilters) open @endif>
                    <summary class="small fw-bold" style="cursor: pointer;">
                        Filter Lanjutan (Opsional: Status Issue, Severity &amp; Dimensi GSC)
                    </summary>
                    <div class="row g-3 mt-1">
                        <div class="col-12 col-sm-6 col-md-3">
                            <label for="issue_status" class="nb-label mb-1">Status Issue</label>
                            <select id="issue_status" name="issue_status" class="form-select nb-select">
                                <option value="">Semua Status</option>
                                @foreach ($issueStatuses as $opt)
                                    <option value="{{ $opt->value }}" @selected($filters['issue_status'] === $opt->value)>
                                        {{ $opt->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-12 col-sm-6 col-md-3">
                            <label for="issue_severity" class="nb-label mb-1">Severity Issue</label>
                            <select id="issue_severity" name="issue_severity" class="form-select nb-select">
                                <option value="">Semua Severity</option>
                                @foreach ($issueSeverities as $opt)
                                    <option value="{{ $opt->value }}" @selected($filters['issue_severity'] === $opt->value)>
                                        {{ $opt->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-12 col-sm-6 col-md-3">
                            <label for="gsc_preset" class="nb-label mb-1">Preset Dimensi GSC</label>
                            <select id="gsc_preset" name="gsc_preset" class="form-select nb-select">
                                @foreach ($gscPresets as $opt)
                                    <option value="{{ $opt->value }}" @selected($filters['gsc_preset'] === $opt)>
                                        {{ $opt->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-12 col-sm-6 col-md-3">
                            <label for="gsc_report_type" class="nb-label mb-1">Tipe Report GSC</label>
                            <select id="gsc_report_type" name="gsc_report_type" class="form-select nb-select">
                                @foreach ($gscReportTypes as $opt)
                                    <option value="{{ $opt->value }}" @selected($filters['gsc_report_type'] === $opt)>
                                        {{ $opt->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </details>
            </div>

            <div class="col-12 col-lg-6 d-flex flex-wrap gap-2 justify-content-lg-end">
                <a href="{{ route('reports.index') }}" class="btn-nb btn-nb-sm">Reset</a>
                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm">
                    <i class="bi bi-funnel-fill" aria-hidden="true"></i>
                    Terapkan
                </button>
            </div>
        </form>
    </x-nb.card>

    {{-- Section A: Internal SEO Audit Preview --}}
    @if (in_array($scope, ['combined', 'seo_audit', 'seo_issues'], true))
        <div class="mb-4">
            <div class="nb-section-header">
                <div class="nb-section-heading">
                    <h2 class="nb-section-title">
                        <i class="bi bi-layers-fill" aria-hidden="true"></i>
                        <span>Bagian A — Ringkasan Audit SEO Internal (Rule-Based)</span>
                    </h2>
                    <p class="nb-section-desc">{{ $seo['disclaimer'] }}</p>
                </div>
                <div class="nb-section-meta">
                    <x-nb.badge variant="neutral">{{ $period->label }}</x-nb.badge>
                </div>
            </div>

            {{-- Primary Period KPIs --}}
            <div class="row g-3 mb-3">
                <div class="col-6 col-xl-3">
                    <x-nb.metric-card
                        label="Artikel Diaudit"
                        :value="number_format($seo['articles_audited'])"
                        icon="bi-file-earmark-check-fill"
                        accent="primary"
                        :meta="'Dari '.number_format($seo['active_articles']).' artikel published aktif'"
                        source="Periode Aktif"
                    >
                        @if ($comparison['articles_audited_delta'] !== null)
                            <x-slot:comparison>
                                <x-nb.badge :variant="$comparison['articles_audited_delta'] >= 0 ? 'pass' : 'warning'">
                                    {{ sprintf('%+d', $comparison['articles_audited_delta']) }}
                                </x-nb.badge>
                            </x-slot:comparison>
                        @endif
                    </x-nb.metric-card>
                </div>
                <div class="col-6 col-xl-3">
                    <x-nb.metric-card
                        label="Total Audit"
                        :value="number_format($seo['audits_in_scope'])"
                        icon="bi-search"
                        :meta="$seo['provisional_audits'].' provisional (<80% coverage)'"
                        source="Internal Audit"
                    >
                        @if ($comparison['audits_pct_change'] !== null)
                            <x-slot:comparison>
                                <x-nb.badge :variant="$comparison['audits_delta'] >= 0 ? 'pass' : 'warning'">
                                    {{ sprintf('%+.1f%%', $comparison['audits_pct_change']) }}
                                </x-nb.badge>
                            </x-slot:comparison>
                        @endif
                    </x-nb.metric-card>
                </div>
                <div class="col-6 col-xl-3">
                    <x-nb.metric-card
                        label="Rata-rata SEO Score"
                        :value="$seo['average_score'] !== null ? number_format($seo['average_score'], 1) . ' / 100' : '—'"
                        icon="bi-award"
                        accent="support"
                        meta="Bukan skor resmi Google"
                        source="Rule Engine"
                    >
                        @if ($comparison['score_delta'] !== null)
                            <x-slot:comparison>
                                <x-nb.badge :variant="$comparison['score_delta'] >= 0 ? 'pass' : 'fail'">
                                    {{ sprintf('%+.1f', $comparison['score_delta']) }}
                                </x-nb.badge>
                            </x-slot:comparison>
                        @endif
                    </x-nb.metric-card>
                </div>
                <div class="col-6 col-xl-3">
                    <x-nb.metric-card
                        label="SEO Issues"
                        :value="number_format($seo['issues_total'])"
                        icon="bi-exclamation-triangle"
                        accent="secondary"
                        :meta="'Critical: ' . $seo['issues_by_severity']['critical'] . ' • High: ' . $seo['issues_by_severity']['high']"
                        source="Periode Aktif"
                    >
                        @if ($comparison['issues_pct_change'] !== null)
                            <x-slot:comparison>
                                <x-nb.badge :variant="$comparison['issues_delta'] <= 0 ? 'pass' : 'warning'">
                                    {{ sprintf('%+.1f%%', $comparison['issues_pct_change']) }}
                                </x-nb.badge>
                            </x-slot:comparison>
                        @endif
                    </x-nb.metric-card>
                </div>
            </div>

            {{-- Status Distribution & Honest Previous-Period Comparison Strip --}}
            <div class="nb-info-strip mb-4 small">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div class="fw-bold">Distribusi Status Audit ({{ $period->label }})</div>
                    @if ($comparison['has_previous_data'])
                        <span class="text-muted">
                            Pembanding: <strong class="text-dark">{{ $comparison['previous_label'] }}</strong>
                            ({{ number_format($comparison['previous_audits']) }} audit,
                            skor {{ $comparison['previous_average_score'] !== null ? number_format($comparison['previous_average_score'], 1) : '—' }},
                            {{ number_format($comparison['previous_issues']) }} issues)
                        </span>
                    @else
                        <span class="text-muted">
                            Belum ada data pada periode pembanding ({{ $comparison['previous_label'] }}), sehingga persentase perubahan tidak ditampilkan.
                        </span>
                    @endif
                </div>
                <div class="nb-status-strip">
                    <x-nb.badge variant="pass">Selesai: {{ number_format((int) ($statusDist['completed'] ?? 0)) }}</x-nb.badge>
                    <x-nb.badge variant="warning">Parsial: {{ number_format((int) ($statusDist['partial'] ?? 0)) }}</x-nb.badge>
                    <x-nb.badge variant="fail">Gagal: {{ number_format((int) ($statusDist['failed'] ?? 0)) }}</x-nb.badge>
                    <x-nb.badge variant="fail">Diblokir: {{ number_format((int) ($statusDist['blocked'] ?? 0)) }}</x-nb.badge>
                    <x-nb.badge variant="info">Antrean/Proses: {{ number_format((int) ($statusDist['queued'] ?? 0) + (int) ($statusDist['running'] ?? 0)) }}</x-nb.badge>
                </div>
            </div>

            {{-- Period Trend Chart --}}
            <x-nb.card class="mb-4" :title="$trendChart['title']">
                <x-slot:headerActions>
                    <x-nb.badge variant="neutral">
                        {{ $trendChart['mode'] === 'monthly' ? 'Agregasi Bulanan' : 'Agregasi Harian' }}
                    </x-nb.badge>
                </x-slot:headerActions>

                @if ($trendChart['has_data'])
                    <div class="nb-chart-box">
                        <canvas
                            aria-label="{{ $trendChart['title'] }}"
                            role="img"
                            data-report-trend-chart="{{ json_encode($trendChart, JSON_UNESCAPED_SLASHES) }}"
                        ></canvas>
                    </div>
                    <p class="text-muted small mt-2 mb-0">
                        Menampilkan jumlah audit, jumlah SEO issues, dan tren rata-rata SEO score berdasarkan data aktual dalam periode <strong>{{ $period->label }}</strong>.
                    </p>
                @else
                    <x-nb.state
                        variant="empty"
                        icon="bi-bar-chart-line"
                        title="Belum Ada Data Audit pada Periode {{ $period->label }}"
                        description="Tidak ditemukan snapshot audit maupun SEO issues pada rentang {{ $period->displayRange() }}. Pilih periode lain atau jalankan audit terlebih dahulu."
                    />
                @endif
            </x-nb.card>

            @if (in_array($scope, ['combined', 'seo_audit'], true))
                <x-nb.table caption="Pratinjau snapshot audit SEO internal sesuai periode aktif" class="mb-4">
                    <x-slot:toolbar>
                        <div class="fw-bold">Pratinjau Audit SEO Internal — {{ $period->label }} (Maks. 50 baris)</div>
                        <span class="nb-badge nb-badge-neutral">{{ number_format($seo['audits_in_scope']) }} total</span>
                    </x-slot:toolbar>

                    <x-slot:mobileCards>
                        @forelse ($report['article_audits'] as $audit)
                            @php
                                $auditVariant = match ($audit->status?->value) {
                                    'completed' => 'pass',
                                    'partial' => 'warning',
                                    'failed', 'blocked' => 'fail',
                                    default => 'info',
                                };
                            @endphp
                            <div class="nb-mobile-card-item">
                                <div class="nb-card-item-head">
                                    <a href="{{ route('audits.show', $audit) }}" class="nb-mobile-card-title text-decoration-none">
                                        #{{ $audit->id }} — {{ $audit->article?->title ?: '(Tanpa Judul)' }}
                                    </a>
                                    <x-nb.badge :variant="$auditVariant">{{ $audit->status->label() }}</x-nb.badge>
                                </div>
                                @if ($audit->article?->url)
                                    <div class="nb-mobile-card-url">
                                        <a href="{{ $audit->article->url }}" target="_blank" rel="noopener noreferrer" class="nb-url-link">
                                            <i class="bi bi-link-45deg me-1" aria-hidden="true"></i>{{ $audit->article->url }}
                                        </a>
                                    </div>
                                @endif
                                <div class="nb-mobile-metric-grid">
                                    <div class="nb-mobile-metric-cell">
                                        <div class="nb-mobile-metric-label">SEO Score</div>
                                        <div class="nb-mobile-metric-value">{{ $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—' }}</div>
                                    </div>
                                    <div class="nb-mobile-metric-cell">
                                        <div class="nb-mobile-metric-label">Coverage</div>
                                        <div class="nb-mobile-metric-value">{{ $audit->coverage_pct !== null ? number_format((float) $audit->coverage_pct, 1) . '%' : '—' }}</div>
                                    </div>
                                </div>
                                <div class="nb-mobile-card-meta">
                                    <span>{{ $audit->created_at?->timezone($period->timezone)->format('d M Y H:i') }}</span>
                                </div>
                            </div>
                        @empty
                            <x-nb.state variant="empty" title="Belum ada snapshot audit SEO pada periode ini." />
                        @endforelse
                    </x-slot:mobileCards>

                    <x-slot:head>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Artikel</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-end">Internal Score</th>
                            <th scope="col" class="text-end">Coverage</th>
                            <th scope="col">Waktu Audit</th>
                        </tr>
                    </x-slot:head>

                    @forelse ($report['article_audits'] as $audit)
                        @php
                            $auditVariant = match ($audit->status?->value) {
                                'completed' => 'pass',
                                'partial' => 'warning',
                                'failed', 'blocked' => 'fail',
                                default => 'info',
                            };
                        @endphp
                        <tr>
                            <td class="fw-bold tabular-nums">#{{ $audit->id }}</td>
                            <td class="nb-url-cell">
                                <a href="{{ route('audits.show', $audit) }}" class="fw-semibold text-dark text-decoration-none">
                                    {{ $audit->article?->title ?: '(Tanpa Judul)' }}
                                </a>
                                @if ($audit->article?->url)
                                    <div class="small mt-1">
                                        <a href="{{ $audit->article->url }}" target="_blank" rel="noopener noreferrer" class="nb-url-link">
                                            {{ $audit->article->url }}
                                        </a>
                                    </div>
                                @endif
                            </td>
                            <td class="text-nowrap"><x-nb.badge :variant="$auditVariant">{{ $audit->status->label() }}</x-nb.badge></td>
                            <td class="text-end fw-bold tabular-nums text-nowrap">
                                {{ $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—' }}
                                @if ($audit->isProvisional())
                                    <span class="nb-badge nb-badge-warning ms-1">Parsial</span>
                                @endif
                            </td>
                            <td class="text-end tabular-nums text-nowrap">
                                {{ $audit->coverage_pct !== null ? number_format((float) $audit->coverage_pct, 1) . '%' : '—' }}
                            </td>
                            <td class="small text-nowrap tabular-nums">
                                {{ $audit->created_at?->timezone($period->timezone)->format('d M Y H:i') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                Belum ada snapshot audit SEO pada periode {{ $period->label }}.
                            </td>
                        </tr>
                    @endforelse
                </x-nb.table>
            @endif

            @if (in_array($scope, ['combined', 'seo_issues'], true))
                <x-nb.table caption="Pratinjau SEO issues sesuai periode aktif">
                    <x-slot:toolbar>
                        <div class="fw-bold">Pratinjau SEO Issues — {{ $period->label }} (Maks. 50 baris)</div>
                        <span class="nb-badge nb-badge-neutral">{{ number_format($seo['issues_total']) }} issue</span>
                    </x-slot:toolbar>

                    <x-slot:mobileCards>
                        @forelse ($report['seo_issues'] as $issue)
                            @php
                                $sevVariant = match ($issue->severity?->value) {
                                    'critical', 'high' => 'fail',
                                    'medium' => 'warning',
                                    default => 'info',
                                };
                            @endphp
                            <div class="nb-mobile-card-item">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <x-nb.badge :variant="$sevVariant">{{ $issue->severity->label() }}</x-nb.badge>
                                    <x-nb.badge variant="neutral">{{ $issue->status->label() }}</x-nb.badge>
                                </div>
                                <div class="nb-mobile-card-title">#{{ $issue->id }} — {{ $issue->title }}</div>
                                <div class="nb-mobile-card-url">
                                    {{ $issue->audit?->article?->url ?? '—' }} &middot; <code>{{ $issue->issue_key }}</code>
                                </div>
                                <div class="nb-mobile-card-meta">
                                    <span>{{ $issue->created_at?->timezone($period->timezone)->format('d M Y H:i') }}</span>
                                </div>
                            </div>
                        @empty
                            <x-nb.state variant="empty" title="Tidak ada SEO issue pada periode ini." />
                        @endforelse
                    </x-slot:mobileCards>

                    <x-slot:head>
                        <tr>
                            <th scope="col">ID</th>
                            <th scope="col">Artikel &amp; Issue</th>
                            <th scope="col">Severity</th>
                            <th scope="col">Status</th>
                            <th scope="col">Tanggal</th>
                        </tr>
                    </x-slot:head>

                    @forelse ($report['seo_issues'] as $issue)
                        @php
                            $sevVariant = match ($issue->severity?->value) {
                                'critical', 'high' => 'fail',
                                'medium' => 'warning',
                                default => 'info',
                            };
                        @endphp
                        <tr>
                            <td class="fw-bold tabular-nums">#{{ $issue->id }}</td>
                            <td class="nb-url-cell">
                                <div class="fw-semibold">{{ $issue->title }}</div>
                                <div class="small text-muted">
                                    {{ $issue->audit?->article?->url ?? '—' }} &middot; <code>{{ $issue->issue_key }}</code>
                                </div>
                            </td>
                            <td class="text-nowrap"><x-nb.badge :variant="$sevVariant">{{ $issue->severity->label() }}</x-nb.badge></td>
                            <td class="text-nowrap"><x-nb.badge variant="neutral">{{ $issue->status->label() }}</x-nb.badge></td>
                            <td class="small text-nowrap tabular-nums">{{ $issue->created_at?->timezone($period->timezone)->format('d M Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                Tidak ada SEO issue pada periode {{ $period->label }}.
                            </td>
                        </tr>
                    @endforelse
                </x-nb.table>
            @endif
        </div>
    @endif

    {{-- Section B: Official GSC Performance Preview --}}
    @if (in_array($scope, ['combined', 'gsc_performance'], true))
        <div>
            <div class="nb-section-header">
                <div class="nb-section-heading">
                    <h2 class="nb-section-title">
                        <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>
                        <span>Bagian B — Performa Google Search Console (API Resmi)</span>
                    </h2>
                    <p class="nb-section-desc">
                        Preset: <strong class="text-dark">{{ $filters['gsc_preset']->label() }}</strong> &middot;
                        Tipe: <strong class="text-dark">{{ $filters['gsc_report_type']->label() }}</strong> &middot;
                        Status: <strong class="text-dark">{{ strtoupper((string) $gsc['state']) }}</strong>
                    </p>
                </div>
            </div>

            @if ($gscSummary === null)
                <x-nb.state
                    variant="empty"
                    icon="bi-google"
                    title="Data GSC Tidak Tersedia untuk Filter Ini ({{ $gsc['state'] }})"
                    description="Laporan PDF dan Excel akan mencatat status GSC ini secara jujur tanpa menggantinya dengan angka 0 buatan."
                />
            @else
                <div class="row g-3">
                    <div class="col-6 col-xl-3">
                        <x-nb.metric-card
                            label="Total Clicks"
                            :value="number_format($gscSummary['clicks'])"
                            icon="bi-cursor-fill"
                            accent="primary"
                            source="GSC API"
                        />
                    </div>
                    <div class="col-6 col-xl-3">
                        <x-nb.metric-card
                            label="Total Impressions"
                            :value="number_format($gscSummary['impressions'])"
                            icon="bi-eye-fill"
                            accent="secondary"
                            source="GSC API"
                        />
                    </div>
                    <div class="col-6 col-xl-3">
                        <x-nb.metric-card
                            label="Aggregate CTR"
                            :value="$gscSummary['ctr_pct'] !== null ? number_format($gscSummary['ctr_pct'], 2) . '%' : '—'"
                            icon="bi-percent"
                            accent="support"
                            source="GSC API"
                        />
                    </div>
                    <div class="col-6 col-xl-3">
                        <x-nb.metric-card
                            label="Weighted Avg. Position"
                            :value="$gscSummary['avg_position'] !== null ? number_format($gscSummary['avg_position'], 2) : '—'"
                            icon="bi-bar-chart-line-fill"
                            source="GSC API"
                        />
                    </div>
                </div>
            @endif
        </div>
    @endif
@endsection
