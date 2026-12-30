@extends('layouts.app')

@section('title', 'Compare My Website vs '.$competitor->name)
@section('breadcrumb', 'SEO TRACKER / Competitor Analysis / Compare')
@section('page_title', 'Compare My Website')

@section('content')
    <x-nb.page-header
        :title="'Compare My Website vs '.$competitor->name"
        description="Perbandingan website-level, content gap berbasis topik konten aktual, dan rekomendasi perbaikan terprioritas berbasis bukti."
        :accent="true"
    >
        <x-slot:actions>
            <x-nb.button :href="route('competitors.show', $competitor)" size="sm" icon="bi-arrow-left">Detail Kompetitor</x-nb.button>
            @if ($ownWebsite)
                <x-nb.button :href="route('competitors.export', ['website' => $competitor, 'own_website_id' => $ownWebsite->id])" size="sm" variant="primary" icon="bi-download">
                    Export Report (.md)
                </x-nb.button>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    @if ($ownWebsites->count() > 1)
        <form method="GET" action="{{ route('competitors.compare', $competitor) }}" class="mb-4 d-flex flex-wrap gap-2 align-items-end">
            <div>
                <label for="own_website_id" class="nb-label">Website Milik Sendiri</label>
                <select id="own_website_id" name="own_website_id" class="form-select nb-input" data-auto-submit>
                    @foreach ($ownWebsites as $ow)
                        <option value="{{ $ow->id }}" @selected($ownWebsite && $ownWebsite->id === $ow->id)>{{ $ow->name }} ({{ $ow->domain }})</option>
                    @endforeach
                </select>
            </div>
        </form>
    @endif

    @if ($comparison === null)
        <x-nb.state variant="empty" icon="bi-globe2" title="Website milik sendiri belum tersedia" description="Tambahkan minimal satu website perusahaan pada menu Websites untuk membandingkannya dengan kompetitor ini." />
    @else
        <x-nb.alert variant="info" title="Metodologi Perbandingan Jujur" class="mb-4">
            {{ $comparison['disclaimer'] }}
        </x-nb.alert>

        {{-- 1. Website-Level Comparison --}}
        <x-nb.card title="1. Website-Level Comparison" class="mb-4">
            <div class="table-responsive">
                <table class="table nb-table mb-0 small">
                    <thead>
                        <tr>
                            <th>Dimensi Evaluasi</th>
                            <th class="text-end">Own: {{ $ownWebsite->domain }}</th>
                            <th class="text-end">Competitor: {{ $competitor->domain }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($comparison['own_overview']['pillars'] as $idx => $ownPillar)
                            @php $compPillar = $comparison['competitor_overview']['pillars'][$idx] ?? null; @endphp
                            <tr>
                                <td class="fw-semibold">{{ $ownPillar['label'] }}</td>
                                <td class="text-end fw-bold tabular-nums">
                                    {{ $ownPillar['score'] !== null ? number_format((float) $ownPillar['score'], 1).($ownPillar['key'] === 'search_performance' ? '% CTR' : '/100') : $ownPillar['status'] }}
                                </td>
                                <td class="text-end fw-bold tabular-nums">
                                    @if ($ownPillar['key'] === 'search_performance')
                                        <span class="text-muted fw-normal">Private Search Performance Data — Not Available</span>
                                    @else
                                        {{ ($compPillar['score'] ?? null) !== null ? number_format((float) $compPillar['score'], 1).'/100' : ($compPillar['status'] ?? '—') }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        <tr>
                            <td class="fw-semibold">Audited Public Pages</td>
                            <td class="text-end tabular-nums">{{ $comparison['own_overview']['audited_pages'] }} / {{ $comparison['own_overview']['total_pages'] }}</td>
                            <td class="text-end tabular-nums">{{ $comparison['competitor_overview']['audited_pages'] }} / {{ $comparison['competitor_overview']['total_pages'] }}</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Structured Data (Schema) Coverage</td>
                            <td class="text-end tabular-nums">{{ $comparison['own_deep']['schema']['schema_coverage_pct'] }}%</td>
                            <td class="text-end tabular-nums">{{ $comparison['competitor_deep']['schema']['schema_coverage_pct'] }}%</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Avg Response Time (Crawler Observation)</td>
                            <td class="text-end tabular-nums">{{ $comparison['own_deep']['performance']['avg_response_time_ms'] !== null ? $comparison['own_deep']['performance']['avg_response_time_ms'].' ms' : '—' }}</td>
                            <td class="text-end tabular-nums">{{ $comparison['competitor_deep']['performance']['avg_response_time_ms'] !== null ? $comparison['competitor_deep']['performance']['avg_response_time_ms'].' ms' : '—' }}</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold">Weekly Changes Detected</td>
                            <td class="text-end tabular-nums">{{ $comparison['own_recent_changes']->count() }}</td>
                            <td class="text-end tabular-nums">{{ $comparison['competitor_recent_changes']->count() }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </x-nb.card>

        {{-- 2. Content Gap Analysis --}}
        <div class="row g-4 mb-4">
            <div class="col-12 col-lg-6">
                <x-nb.card title="2A. Missing Topics on Own Website ({{ count($comparison['content_gap']['missing_on_own']) }})" subtitle="Topik yang ditemukan pada konten kompetitor tetapi belum muncul pada judul/heading website Anda.">
                    @if (empty($comparison['content_gap']['missing_on_own']))
                        <p class="small text-muted mb-0">Belum ada topik gap terdeteksi. Pastikan kedua website telah di-crawl.</p>
                    @else
                        <ul class="list-unstyled mb-0 small d-flex flex-column gap-2">
                            @foreach ($comparison['content_gap']['missing_on_own'] as $gap)
                                <li class="pb-2 border-bottom">
                                    <div class="d-flex justify-content-between gap-2">
                                        <span class="fw-bold">{{ $gap['topic'] }}</span>
                                        <x-nb.badge variant="warning">{{ $gap['frequency'] }} halaman kompetitor</x-nb.badge>
                                    </div>
                                    <div class="text-muted text-break">{{ $gap['sample_urls'][0] ?? '' }}</div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-nb.card>
            </div>
            <div class="col-12 col-lg-6">
                <x-nb.card title="2B. Shared Topics / Content Overlap ({{ count($comparison['content_gap']['shared_topics']) }})" subtitle="Topik yang dibahas oleh kedua website.">
                    @if (empty($comparison['content_gap']['shared_topics']))
                        <p class="small text-muted mb-0">Belum ada topik bersama terdeteksi pada cakupan crawl saat ini.</p>
                    @else
                        <ul class="list-unstyled mb-0 small d-flex flex-column gap-2">
                            @foreach ($comparison['content_gap']['shared_topics'] as $shared)
                                <li class="pb-2 border-bottom d-flex justify-content-between gap-2">
                                    <span class="fw-bold">{{ $shared['topic'] }}</span>
                                    <span class="text-muted tabular-nums">Own: {{ $shared['own_frequency'] }} · Comp: {{ $shared['competitor_frequency'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-nb.card>
            </div>
        </div>

        {{-- 3. Prioritized Recommendation Engine --}}
        <x-nb.card title="3. Prioritized Recommendation Engine" subtitle="Diurutkan berdasarkan dampak: Technical → On-Page → Structured Data → Content Gap → Internal Links → Performance.">
            <div class="d-flex flex-column gap-3">
                @foreach ($comparison['recommendations'] as $rec)
                    <div class="border rounded p-3 bg-white small">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <span class="fw-bold">{{ $rec['priority'] }} — {{ $rec['finding'] }}</span>
                            <x-nb.badge :variant="$rec['evidence_type'] === 'Verified Finding' ? 'fail' : ($rec['evidence_type'] === 'Potential Issue' ? 'warning' : 'info')">
                                {{ $rec['evidence_type'] }}
                            </x-nb.badge>
                        </div>
                        <dl class="row mb-0 g-1">
                            <dt class="col-sm-3 text-muted">Evidence</dt><dd class="col-sm-9 mb-1">{{ $rec['evidence'] }}</dd>
                            <dt class="col-sm-3 text-muted">Comparison</dt><dd class="col-sm-9 mb-1">{{ $rec['comparison'] }}</dd>
                            <dt class="col-sm-3 text-muted">Opportunity</dt><dd class="col-sm-9 mb-1">{{ $rec['opportunity'] }}</dd>
                            <dt class="col-sm-3 text-muted">Action</dt><dd class="col-sm-9 mb-1 fw-semibold">{{ $rec['action'] }}</dd>
                            <dt class="col-sm-3 text-muted">Validation</dt><dd class="col-sm-9 mb-0">{{ $rec['validation'] }}</dd>
                        </dl>
                    </div>
                @endforeach
            </div>
        </x-nb.card>
    @endif
@endsection
