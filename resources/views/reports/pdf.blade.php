<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>SEO TRACKER Report</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #171717;
            margin: 16px;
        }
        .header {
            border: 2px solid #171717;
            background: #facc15;
            padding: 10px 14px;
            margin-bottom: 14px;
        }
        .header h1 {
            margin: 0 0 4px 0;
            font-size: 16px;
        }
        .meta {
            font-size: 9px;
            margin: 0;
        }
        h2 {
            font-size: 12px;
            margin: 14px 0 6px 0;
            padding-bottom: 3px;
            border-bottom: 2px solid #171717;
        }
        .disclaimer {
            border: 1px solid #171717;
            background: #fef9c3;
            padding: 6px 8px;
            font-size: 9px;
            margin-bottom: 10px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }
        th, td {
            border: 1px solid #171717;
            padding: 5px 6px;
            text-align: left;
            vertical-align: top;
            word-wrap: break-word;
        }
        th {
            background: #f3f4f6;
            font-weight: bold;
        }
        .num {
            text-align: right;
            white-space: nowrap;
        }
        .muted {
            color: #525252;
        }
    </style>
</head>
<body>
    @php
        $filters = $report['filters'];
        $seo = $report['seo_summary'];
        $gsc = $report['gsc_report'];
        $gscSummary = $gsc['summary'] ?? null;
        $scope = $report['scope'];
        $period = $report['period'] ?? null;
        $comparison = $report['comparison'] ?? null;
        $statusDist = $seo['status_distribution'] ?? [];
    @endphp

    <div class="header">
        <h1>{{ config('app.name', 'SEO TRACKER') }} — {{ $report['report_title'] ?? 'Laporan Monitoring SEO & GSC' }}</h1>
        <p class="meta">
            Periode: {{ $period ? $period->type->label().' ('.$period->label.')' : (($filters['start_date'] ?? 'Semua').' s.d. '.($filters['end_date'] ?? 'Semua')) }} |
            Rentang Tanggal: {{ $filters['start_date'] ?? 'Semua' }} s.d. {{ $filters['end_date'] ?? 'Semua' }} ({{ config('app.timezone') }}) |
            Cakupan: {{ $scope }} |
            Dibuat: {{ $report['generated_at']->format('d M Y H:i:s') }} oleh {{ $report['generated_by']['name'] }} ({{ $report['generated_by']['role'] }})
        </p>
    </div>

    @if (in_array($scope, ['combined', 'seo_audit', 'seo_issues'], true))
        <h2>Bagian A — Ringkasan Audit SEO Internal (Rule-Based)</h2>
        <div class="disclaimer">{{ $seo['disclaimer'] }}</div>

        <table>
            <thead>
                <tr>
                    <th>Artikel Aktif</th>
                    <th>Artikel Diaudit</th>
                    <th>Total Audit</th>
                    <th>Rata-rata Skor</th>
                    <th>Status (Selesai / Parsial / Gagal / Diblokir)</th>
                    <th>Total Issue (C / H / M / L)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="num">{{ number_format($seo['active_articles']) }}</td>
                    <td class="num">{{ number_format($seo['articles_audited'] ?? 0) }}</td>
                    <td class="num">{{ number_format($seo['audits_in_scope']) }}</td>
                    <td class="num">{{ $seo['average_score'] !== null ? number_format($seo['average_score'], 1) . ' / 100' : 'Belum tersedia' }}</td>
                    <td>
                        {{ (int) ($statusDist['completed'] ?? 0) }} /
                        {{ (int) ($statusDist['partial'] ?? 0) }} /
                        {{ (int) ($statusDist['failed'] ?? 0) }} /
                        {{ (int) ($statusDist['blocked'] ?? 0) }}
                    </td>
                    <td>
                        {{ number_format($seo['issues_total']) }}
                        ({{ $seo['issues_by_severity']['critical'] }} /
                        {{ $seo['issues_by_severity']['high'] }} /
                        {{ $seo['issues_by_severity']['medium'] }} /
                        {{ $seo['issues_by_severity']['low'] }})
                    </td>
                </tr>
            </tbody>
        </table>

        @if ($comparison && $comparison['has_previous_data'])
            <p class="meta" style="margin-bottom: 10px;">
                <strong>Perbandingan vs Periode Sebelumnya ({{ $comparison['previous_label'] }}):</strong>
                Audit: {{ $comparison['audits_delta'] !== null ? sprintf('%+d', $comparison['audits_delta']) : 'N/A' }}
                @if ($comparison['audits_pct_change'] !== null) ({{ sprintf('%+.1f%%', $comparison['audits_pct_change']) }}) @endif |
                Rata-rata Skor: {{ $comparison['score_delta'] !== null ? sprintf('%+.1f poin', $comparison['score_delta']) : 'N/A' }} |
                Issues: {{ $comparison['issues_delta'] !== null ? sprintf('%+d', $comparison['issues_delta']) : 'N/A' }}
                @if ($comparison['issues_pct_change'] !== null) ({{ sprintf('%+.1f%%', $comparison['issues_pct_change']) }}) @endif
            </p>
        @endif

        @if (in_array($scope, ['combined', 'seo_audit'], true))
            <h2>Daftar Snapshot Audit SEO Internal</h2>
            <table>
                <thead>
                    <tr>
                        <th style="width: 6%;">ID</th>
                        <th style="width: 34%;">Artikel &amp; URL</th>
                        <th style="width: 12%;">Status</th>
                        <th style="width: 12%;" class="num">Internal Score</th>
                        <th style="width: 12%;" class="num">Coverage</th>
                        <th style="width: 10%;">Versi</th>
                        <th style="width: 14%;">Waktu</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['article_audits'] as $audit)
                        <tr>
                            <td>#{{ $audit->id }}</td>
                            <td>
                                <strong>{{ $audit->article?->title ?: '(Tanpa Judul)' }}</strong><br>
                                <span class="muted">{{ $audit->article?->url }}</span>
                            </td>
                            <td>{{ $audit->status->label() }}</td>
                            <td class="num">
                                {{ $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—' }}
                                {{ $audit->isProvisional() ? '(Parsial)' : '' }}
                            </td>
                            <td class="num">{{ $audit->coverage_pct !== null ? number_format((float) $audit->coverage_pct, 1) . '%' : '—' }}</td>
                            <td>{{ $audit->scoring_version ?? '—' }}</td>
                            <td>{{ $audit->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="muted">Tidak ada snapshot audit pada filter ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        @endif

        @if (in_array($scope, ['combined', 'seo_issues'], true))
            <h2>Daftar SEO Issues Internal</h2>
            <table>
                <thead>
                    <tr>
                        <th style="width: 6%;">ID</th>
                        <th style="width: 28%;">Artikel / Issue Key</th>
                        <th style="width: 10%;">Severity</th>
                        <th style="width: 11%;">Status</th>
                        <th style="width: 22%;">Temuan</th>
                        <th style="width: 23%;">Rekomendasi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($report['seo_issues'] as $issue)
                        <tr>
                            <td>#{{ $issue->id }}</td>
                            <td>
                                <strong>{{ $issue->audit?->article?->title ?: '—' }}</strong><br>
                                <span class="muted">{{ $issue->issue_key }}</span>
                            </td>
                            <td>{{ $issue->severity->label() }}</td>
                            <td>{{ $issue->status->label() }}</td>
                            <td>{{ $issue->title }}</td>
                            <td>{{ $issue->recommendation ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="muted">Tidak ada SEO issue pada filter ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        @endif
    @endif

    @if (in_array($scope, ['combined', 'gsc_performance'], true))
        <h2>Bagian B — Google Search Console Performance (API Resmi)</h2>
        <p class="meta">
            Properti: {{ $gsc['connection']?->property_url ?? 'Belum terhubung / belum dipilih' }} |
            Preset: {{ $filters['gsc_preset']->label() }} |
            Tipe: {{ $filters['gsc_report_type']->label() }} |
            Status: {{ strtoupper((string) $gsc['state']) }}
        </p>

        @if ($gscSummary === null)
            <div class="disclaimer">
                Data GSC tidak tersedia (status: {{ $gsc['state'] }}). Laporan ini tidak mengganti data kosong/gagal dengan angka 0 buatan.
            </div>
        @else
            <table>
                <thead>
                    <tr>
                        <th>Periode GSC (PT)</th>
                        <th class="num">Total Clicks</th>
                        <th class="num">Total Impressions</th>
                        <th class="num">Aggregate CTR</th>
                        <th class="num">Weighted Avg. Position</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ $gscSummary['start_date'] }} s.d. {{ $gscSummary['end_date'] }}</td>
                        <td class="num">{{ number_format($gscSummary['clicks']) }}</td>
                        <td class="num">{{ number_format($gscSummary['impressions']) }}</td>
                        <td class="num">{{ $gscSummary['ctr_pct'] !== null ? number_format($gscSummary['ctr_pct'], 2) . '%' : '—' }}</td>
                        <td class="num">{{ $gscSummary['avg_position'] !== null ? number_format($gscSummary['avg_position'], 2) : '—' }}</td>
                    </tr>
                </tbody>
            </table>

            @if (($gsc['rows'] ?? null) !== null && $gsc['rows']->count() > 0)
                @php $dims = $filters['gsc_preset']->dimensions(); @endphp
                <table>
                    <thead>
                        <tr>
                            @foreach ($dims as $dim)
                                <th>{{ strtoupper($dim) }}</th>
                            @endforeach
                            <th class="num">Clicks</th>
                            <th class="num">Impressions</th>
                            <th class="num">CTR</th>
                            <th class="num">Position</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($gsc['rows']->items() as $row)
                            <tr>
                                @foreach ($dims as $dim)
                                    <td>{{ $row->dimensions[$dim] ?? '—' }}</td>
                                @endforeach
                                <td class="num">{{ number_format((int) $row->clicks) }}</td>
                                <td class="num">{{ number_format((int) $row->impressions) }}</td>
                                <td class="num">{{ $row->ctr !== null ? number_format(((float) $row->ctr) * 100, 2) . '%' : '—' }}</td>
                                <td class="num">{{ $row->position !== null ? number_format((float) $row->position, 2) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @endif
    @endif
</body>
</html>
