@extends('layouts.app')

@section('title', 'Detail Query GSC: '.$detail['query'])
@section('breadcrumb', 'SEO TRACKER / Search Performance / Keyword Monitor / Detail GSC')
@section('page_title', $detail['query'])

@php
    $pages = $detail['pages'];
    $trend = $detail['trend'];
    $serpId = $detail['serp_managed_keyword_id'] ?? null;
    $chartPayload = [
        'mode' => 'line',
        'labels' => array_column($trend['rows'], 'date'),
        'clicks' => array_map(static fn (array $r): int => (int) $r['clicks'], $trend['rows']),
        'impressions' => array_map(static fn (array $r): int => (int) $r['impressions'], $trend['rows']),
    ];
@endphp

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <x-nb.button :href="route('keywords.index')" size="sm" icon="bi-arrow-left">
            Kembali ke Keyword Monitor
        </x-nb.button>
        @if ($serpId)
            <x-nb.button :href="route('serp-ranking.show', $serpId)" size="sm" variant="support" icon="bi-trophy-fill">
                Lihat di SERP Ranking
            </x-nb.button>
        @endif
    </div>

    <x-nb.page-header
        :title="$detail['query']"
        description="Rincian performa klik, impresi, CTR, dan daftar artikel yang memperoleh impresi dari Google Search Console."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="info" icon="bi-google">Sumber: Google Search Console API</x-nb.badge>
        </x-slot:badges>
        <x-slot:meta>
            <span>Periode aktif: <strong class="text-dark">{{ $detail['active_start_date'] }}</strong> s.d. <strong class="text-dark">{{ $detail['active_end_date'] }}</strong></span>
            <span>Data terbaru: <strong class="text-dark">{{ $detail['last_data_date'] }}</strong></span>
        </x-slot:meta>
    </x-nb.page-header>

    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-4">
            <x-nb.metric-card
                label="Total Clicks"
                :value="number_format($detail['clicks'])"
                icon="bi-cursor-fill"
                accent="support"
                meta="Klik organik pada periode aktif"
                source="GSC API"
            />
        </div>
        <div class="col-12 col-sm-4">
            <x-nb.metric-card
                label="Total Impressions"
                :value="number_format($detail['impressions'])"
                icon="bi-eye-fill"
                accent="primary"
                meta="Tayangan pada hasil pencarian Google"
                source="GSC API"
            />
        </div>
        <div class="col-12 col-sm-4">
            <x-nb.metric-card
                label="CTR"
                :value="number_format($detail['ctr'] * 100, 2).'%'"
                icon="bi-percent"
                accent="secondary"
                meta="SUM(clicks) / SUM(impressions)"
                source="GSC API"
            />
        </div>
    </div>

    {{-- All Articles / URLs receiving impressions in GSC --}}
    <div class="nb-card mb-4">
        <div class="nb-table-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="fw-bold">Artikel / URL yang Memperoleh Impresi ({{ count($pages) }})</div>
            <span class="small text-muted">Sumber: dimensi <code>query, page, date</code> Google Search Console (bukan posisi ranking organik).</span>
        </div>

        <div class="table-responsive nb-sticky-table-wrap">
            <table class="table nb-table nb-table-compact mb-0">
                <caption class="visually-hidden">Seluruh artikel yang memperoleh impresi di GSC untuk keyword ini</caption>
                <thead>
                    <tr>
                        <th>Artikel &amp; URL</th>
                        <th class="text-end nb-col-num">Clicks</th>
                        <th class="text-end nb-col-num">Impressions</th>
                        <th class="text-end nb-col-num">CTR</th>
                        <th class="text-center nb-col-date">Data Terakhir</th>
                        <th class="text-end nb-col-actions">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pages as $page)
                        <tr>
                            <td class="nb-url-cell">
                                @if ($page['page_title'])
                                    <div class="fw-bold nb-clamp-2" title="{{ $page['page_title'] }}">{{ $page['page_title'] }}</div>
                                @else
                                    <span class="nb-subtle-label">Judul belum tersedia</span>
                                @endif
                                <div class="small nb-clamp-2" title="{{ $page['page_url'] }}">
                                    <a href="{{ $page['page_url'] }}" target="_blank" rel="noopener noreferrer" class="text-decoration-underline text-dark">
                                        {{ $page['page_url'] }}
                                        <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
                                    </a>
                                </div>
                            </td>
                            <td class="text-end fw-bold tabular-nums">{{ number_format($page['clicks']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($page['impressions']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($page['ctr'] * 100, 2) }}%</td>
                            <td class="text-center small text-muted text-nowrap">{{ $page['last_data_date'] }}</td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <a href="{{ $page['page_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                                        <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                        Buka
                                    </a>
                                    @if ($page['article_id'])
                                        <x-nb.button :href="route('articles.show', $page['article_id'])" size="sm" icon="bi-file-earmark-text">
                                            Artikel
                                        </x-nb.button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-4">
                                <x-nb.state
                                    variant="empty"
                                    icon="bi-link-45deg"
                                    title="Belum ada URL artikel pada periode ini"
                                    description="Data kombinasi query + page belum tersedia untuk rentang tanggal yang dipilih."
                                />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Historical Chart --}}
    @if (count($trend['rows']) > 0)
        <x-nb.card title="Grafik Historis Clicks &amp; Impressions (GSC)" class="mb-4">
            <div class="nb-chart-box">
                <canvas data-gsc-trend-chart='@json($chartPayload)' aria-label="Grafik historis query {{ $detail['query'] }}"></canvas>
            </div>
        </x-nb.card>
    @endif

    {{-- Daily Performance History --}}
    <div class="nb-card mb-3">
        <div class="nb-table-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="fw-bold">Riwayat Performa Harian ({{ count($trend['rows']) }} hari tersedia)</div>
            <span class="small text-muted">Menampilkan Clicks, Impressions, dan CTR harian dari GSC</span>
        </div>
        <div class="table-responsive nb-sticky-table-wrap">
            <table class="table nb-table nb-table-compact mb-0">
                <caption class="visually-hidden">Riwayat performa harian query di GSC</caption>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th class="text-end">Clicks</th>
                        <th class="text-end">Impressions</th>
                        <th class="text-end">CTR</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_reverse($trend['rows']) as $day)
                        <tr>
                            <td class="fw-semibold text-nowrap">{{ $day['date'] }}</td>
                            <td class="text-end fw-bold tabular-nums">{{ number_format($day['clicks']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($day['impressions']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($day['ctr'] * 100, 2) }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <p class="small text-muted mb-0">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        Keyword Monitor hanya menampilkan metrik performa dari Google Search Console dan tidak menampilkan perkiraan posisi ranking. Untuk memeriksa <strong>Organic Ranking</strong> aktual per artikel, gunakan menu <a href="{{ route('serp-ranking.index') }}" class="fw-bold text-dark text-decoration-underline">SERP Ranking</a>.
    </p>
@endsection
