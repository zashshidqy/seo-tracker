@extends('layouts.app')

@section('title', 'Reports')
@section('breadcrumb', 'SEO TRACKER / Reports')
@section('page_title', 'Reports & Export')

@section('content')
    @php
        $filters = $report['filters'];
        $seo = $report['seo_summary'];
        $gsc = $report['gsc_report'];
        $gscSummary = $gsc['summary'] ?? null;
        $scope = $report['scope'];
    @endphp

    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <p class="text-muted small mb-1">
                Ekspor laporan berdasarkan filter aktif dengan stempel waktu ({{ config('app.timezone') }}).
                Data <strong>Google Search Console Performance</strong> dan <strong>Audit SEO Internal</strong>
                dipisahkan secara tegas.
            </p>
            <div class="d-flex flex-wrap gap-2">
                <span class="nb-badge nb-badge-neutral">
                    <i class="bi bi-clock" aria-hidden="true"></i>
                    Pratinjau: {{ $report['generated_at']->format('d M Y H:i') }} ({{ config('app.timezone') }})
                </span>
                <span class="nb-badge nb-badge-info">
                    <i class="bi bi-shield-check" aria-hidden="true"></i>
                    Excel Formula-Injection Safe
                </span>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('reports.export.pdf', $queryParams) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                <i class="bi bi-file-earmark-pdf-fill" aria-hidden="true"></i>
                Export PDF
            </a>
            <a href="{{ route('reports.export.excel', $queryParams) }}" class="btn-nb btn-nb-secondary btn-nb-sm">
                <i class="bi bi-file-earmark-spreadsheet-fill" aria-hidden="true"></i>
                Export Excel (.xlsx)
            </a>
        </div>
    </div>

    {{-- Filter Form --}}
    <x-nb.card class="mb-4" title="Filter Laporan">
        <form method="GET" action="{{ route('reports.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-4 col-lg-3">
                <label for="scope" class="form-label fw-bold small mb-1">Cakupan Laporan</label>
                <select id="scope" name="scope" class="form-select nb-select">
                    @foreach ($scopes as $value => $label)
                        <option value="{{ $value }}" @selected($scope === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                <label for="start_date" class="form-label fw-bold small mb-1">Start Date</label>
                <input
                    type="date"
                    id="start_date"
                    name="start_date"
                    class="form-control nb-input"
                    value="{{ $filters['start_date'] ?? '' }}"
                >
            </div>

            <div class="col-12 col-sm-6 col-md-4 col-lg-2">
                <label for="end_date" class="form-label fw-bold small mb-1">End Date</label>
                <input
                    type="date"
                    id="end_date"
                    name="end_date"
                    class="form-control nb-input"
                    value="{{ $filters['end_date'] ?? '' }}"
                >
            </div>

            <div class="col-12 col-sm-6 col-md-3 col-lg-2">
                <label for="issue_status" class="form-label fw-bold small mb-1">Status Issue</label>
                <select id="issue_status" name="issue_status" class="form-select nb-select">
                    <option value="">Semua Status</option>
                    @foreach ($issueStatuses as $opt)
                        <option value="{{ $opt->value }}" @selected($filters['issue_status'] === $opt->value)>
                            {{ $opt->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-sm-6 col-md-3 col-lg-3">
                <label for="issue_severity" class="form-label fw-bold small mb-1">Severity Issue</label>
                <select id="issue_severity" name="issue_severity" class="form-select nb-select">
                    <option value="">Semua Severity</option>
                    @foreach ($issueSeverities as $opt)
                        <option value="{{ $opt->value }}" @selected($filters['issue_severity'] === $opt->value)>
                            {{ $opt->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-6 col-lg-4">
                <label for="gsc_preset" class="form-label fw-bold small mb-1">Preset Dimensi GSC</label>
                <select id="gsc_preset" name="gsc_preset" class="form-select nb-select">
                    @foreach ($gscPresets as $opt)
                        <option value="{{ $opt->value }}" @selected($filters['gsc_preset'] === $opt)>
                            {{ $opt->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-6 col-lg-3">
                <label for="gsc_report_type" class="form-label fw-bold small mb-1">Tipe Report GSC</label>
                <select id="gsc_report_type" name="gsc_report_type" class="form-select nb-select">
                    @foreach ($gscReportTypes as $opt)
                        <option value="{{ $opt->value }}" @selected($filters['gsc_report_type'] === $opt)>
                            {{ $opt->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-lg-5 d-flex gap-2 justify-content-lg-end">
                <a href="{{ route('reports.index') }}" class="btn-nb btn-nb-sm">Reset</a>
                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm">
                    <i class="bi bi-funnel-fill" aria-hidden="true"></i>
                    Terapkan Filter
                </button>
            </div>
        </form>
    </x-nb.card>

    {{-- Section A: Internal SEO Audit Preview --}}
    @if (in_array($scope, ['combined', 'seo_audit', 'seo_issues'], true))
        <div class="mb-4">
            <h2 class="h5 fw-bold mb-2">Bagian A — Ringkasan Audit SEO Internal (Rule-Based)</h2>
            <p class="small text-muted mb-3">{{ $seo['disclaimer'] }}</p>

            <div class="row g-3 mb-4">
                <div class="col-12 col-sm-6 col-xl-3">
                    <x-nb.metric-card
                        label="Artikel Aktif"
                        :value="number_format($seo['active_articles'])"
                        icon="bi-file-earmark-text"
                        accent="primary"
                        source="Internal DB"
                    />
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <x-nb.metric-card
                        label="Snapshot Audit"
                        :value="number_format($seo['audits_in_scope'])"
                        icon="bi-search"
                        :meta="$seo['provisional_audits'] . ' provisional (<80% coverage)'"
                        source="Internal Audit"
                    />
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <x-nb.metric-card
                        label="Rata-rata Skor Internal"
                        :value="$seo['average_score'] !== null ? number_format($seo['average_score'], 1) . ' / 100' : '—'"
                        icon="bi-award"
                        accent="support"
                        meta="Bukan skor resmi Google"
                        source="Internal Rule Engine"
                    />
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <x-nb.metric-card
                        label="SEO Issues Sesuai Filter"
                        :value="number_format($seo['issues_total'])"
                        icon="bi-exclamation-triangle"
                        accent="secondary"
                        :meta="'Critical: ' . $seo['issues_by_severity']['critical'] . ' • High: ' . $seo['issues_by_severity']['high']"
                        source="Internal Audit"
                    />
                </div>
            </div>

            @if (in_array($scope, ['combined', 'seo_audit'], true))
                <x-nb.table caption="Pratinjau snapshot audit SEO internal sesuai filter" class="mb-4">
                    <x-slot:toolbar>
                        <div class="fw-bold">Pratinjau Audit SEO Internal (Maks. 50 baris)</div>
                        <span class="nb-badge nb-badge-neutral">{{ $report['article_audits']->count() }} baris</span>
                    </x-slot:toolbar>

                    <x-slot:mobileCards>
                        @forelse ($report['article_audits'] as $audit)
                            <div class="nb-mobile-card-item">
                                <div class="d-flex align-items-start justify-content-between gap-2">
                                    <div class="nb-mobile-card-title">#{{ $audit->id }} — {{ $audit->article?->title ?: '(Tanpa Judul)' }}</div>
                                    <x-nb.badge variant="neutral">{{ $audit->status->label() }}</x-nb.badge>
                                </div>
                                <div class="nb-mobile-card-url">{{ $audit->article?->url }}</div>
                                <div class="nb-mobile-card-meta">
                                    <span>Score: <strong class="text-dark">{{ $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—' }}</strong></span>
                                    <span>Coverage: <strong class="text-dark">{{ $audit->coverage_pct !== null ? number_format((float) $audit->coverage_pct, 1) . '%' : '—' }}</strong></span>
                                    <span>{{ $audit->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</span>
                                </div>
                            </div>
                        @empty
                            <x-nb.state variant="empty" title="Belum ada snapshot audit SEO pada rentang filter ini." />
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
                        <tr>
                            <td class="fw-bold">#{{ $audit->id }}</td>
                            <td>
                                <div class="fw-semibold">{{ $audit->article?->title ?: '(Tanpa Judul)' }}</div>
                                <div class="small text-muted text-break">{{ $audit->article?->url }}</div>
                            </td>
                            <td><x-nb.badge variant="neutral">{{ $audit->status->label() }}</x-nb.badge></td>
                            <td class="text-end fw-bold">
                                {{ $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—' }}
                                @if ($audit->isProvisional())
                                    <span class="nb-badge nb-badge-warning ms-1">Parsial</span>
                                @endif
                            </td>
                            <td class="text-end">
                                {{ $audit->coverage_pct !== null ? number_format((float) $audit->coverage_pct, 1) . '%' : '—' }}
                            </td>
                            <td class="small">
                                {{ $audit->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                Belum ada snapshot audit SEO pada rentang filter ini.
                            </td>
                        </tr>
                    @endforelse
                </x-nb.table>
            @endif

            @if (in_array($scope, ['combined', 'seo_issues'], true))
                <x-nb.table caption="Pratinjau SEO issues sesuai filter">
                    <x-slot:toolbar>
                        <div class="fw-bold">Pratinjau SEO Issues (Maks. 50 baris)</div>
                        <span class="nb-badge nb-badge-neutral">{{ $report['seo_issues']->count() }} issue</span>
                    </x-slot:toolbar>

                    <x-slot:mobileCards>
                        @forelse ($report['seo_issues'] as $issue)
                            <div class="nb-mobile-card-item">
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <x-nb.badge variant="warning">{{ $issue->severity->label() }}</x-nb.badge>
                                    <x-nb.badge variant="neutral">{{ $issue->status->label() }}</x-nb.badge>
                                </div>
                                <div class="nb-mobile-card-title">#{{ $issue->id }} — {{ $issue->title }}</div>
                                <div class="nb-mobile-card-url">
                                    {{ $issue->audit?->article?->url ?? '—' }} &middot; <code>{{ $issue->issue_key }}</code>
                                </div>
                                <div class="nb-mobile-card-meta">
                                    <span>{{ $issue->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</span>
                                </div>
                            </div>
                        @empty
                            <x-nb.state variant="empty" title="Tidak ada SEO issue pada filter aktif ini." />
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
                        <tr>
                            <td class="fw-bold">#{{ $issue->id }}</td>
                            <td>
                                <div class="fw-semibold">{{ $issue->title }}</div>
                                <div class="small text-muted text-break">
                                    {{ $issue->audit?->article?->url ?? '—' }} • <code>{{ $issue->issue_key }}</code>
                                </div>
                            </td>
                            <td><x-nb.badge variant="warning">{{ $issue->severity->label() }}</x-nb.badge></td>
                            <td><x-nb.badge variant="neutral">{{ $issue->status->label() }}</x-nb.badge></td>
                            <td class="small">{{ $issue->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                Tidak ada SEO issue pada filter aktif ini.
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
            <h2 class="h5 fw-bold mb-2">Bagian B — Performa Google Search Console (API Resmi)</h2>
            <p class="small text-muted mb-3">
                Preset: <strong>{{ $filters['gsc_preset']->label() }}</strong> •
                Tipe: <strong>{{ $filters['gsc_report_type']->label() }}</strong> •
                Status: <strong>{{ strtoupper((string) $gsc['state']) }}</strong>
            </p>

            @if ($gscSummary === null)
                <x-nb.state
                    variant="empty"
                    icon="bi-google"
                    title="Data GSC Tidak Tersedia untuk Filter Ini ({{ $gsc['state'] }})"
                    description="Laporan PDF dan Excel akan mencatat status GSC ini secara jujur tanpa menggantinya dengan angka 0 buatan."
                />
            @else
                <div class="row g-3">
                    <div class="col-12 col-sm-6 col-xl-3">
                        <x-nb.metric-card
                            label="Total Clicks"
                            :value="number_format($gscSummary['clicks'])"
                            icon="bi-cursor-fill"
                            accent="primary"
                            source="GSC API"
                        />
                    </div>
                    <div class="col-12 col-sm-6 col-xl-3">
                        <x-nb.metric-card
                            label="Total Impressions"
                            :value="number_format($gscSummary['impressions'])"
                            icon="bi-eye-fill"
                            accent="secondary"
                            source="GSC API"
                        />
                    </div>
                    <div class="col-12 col-sm-6 col-xl-3">
                        <x-nb.metric-card
                            label="Aggregate CTR"
                            :value="$gscSummary['ctr_pct'] !== null ? number_format($gscSummary['ctr_pct'], 2) . '%' : '—'"
                            icon="bi-percent"
                            accent="support"
                            source="GSC API"
                        />
                    </div>
                    <div class="col-12 col-sm-6 col-xl-3">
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
