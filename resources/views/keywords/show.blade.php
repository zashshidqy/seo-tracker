@extends('layouts.app')

@section('title', 'Detail Keyword (GSC): '.$detail['query'])
@section('breadcrumb', 'SEO TRACKER / Search Performance / Keyword Monitor / Detail')
@section('page_title', $detail['query'])

@php
    $pages = $detail['pages'];
    $trend = $detail['trend'];
    $posMeta = $detail['position_meta'];
    $activeDevice = $detail['device'] ?? 'desktop';
    $activeCountry = $detail['country_code'] ?? 'ID';

    $chartPayload = [
        'mode' => 'line',
        'labels' => array_column($trend['rows'], 'date'),
        'clicks' => array_map(static fn (array $r): int => (int) $r['clicks'], $trend['rows']),
        'impressions' => array_map(static fn (array $r): int => (int) $r['impressions'], $trend['rows']),
    ];

    $backUrl = route('keywords.index', ['device' => $activeDevice, 'country' => $activeCountry]);
    $articlePerfUrl = route('article-performance.show', [
        'queryHash' => $detail['query_hash'],
        'device' => $activeDevice,
        'country' => $activeCountry,
    ]);
@endphp

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <x-nb.button :href="$backUrl" size="sm" icon="bi-arrow-left">
            Kembali ke Keyword Monitor
        </x-nb.button>
        @if (count($pages) > 0)
            <x-nb.button :href="$articlePerfUrl" size="sm" variant="primary" icon="bi-file-earmark-bar-graph">
                Buka di Article Performance ({{ count($pages) }} URL)
            </x-nb.button>
        @endif
    </div>

    <x-nb.page-header
        :title="$detail['query']"
        description="Rincian performa tingkat website (dimensi query) dan daftar URL artikel terkait dari Google Search Console."
        badge="GSC"
        badge-variant="info"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="neutral">{{ $detail['device_label'] }}</x-nb.badge>
            <x-nb.badge variant="neutral">{{ $detail['country_label'] }}</x-nb.badge>
        </x-slot:badges>
        <x-slot:meta>
            <span>Periode aktif: <strong class="text-dark">{{ $detail['active_start_date'] }}</strong> s.d. <strong class="text-dark">{{ $detail['active_end_date'] }}</strong></span>
            <span>Data terbaru: <strong class="text-dark">{{ $detail['last_data_date'] }}</strong></span>
        </x-slot:meta>

        <div class="small text-muted">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            Posisi yang ditampilkan merupakan posisi rata-rata dari Google Search Console, bukan posisi aktual yang selalu sama pada setiap pencarian.
        </div>
    </x-nb.page-header>

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Clicks"
                :value="number_format($detail['clicks'])"
                icon="bi-cursor-fill"
                accent="support"
                meta="Total klik pada periode aktif"
                source="GSC API"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Impressions"
                :value="number_format($detail['impressions'])"
                icon="bi-eye-fill"
                accent="primary"
                meta="Total tayangan pencarian"
                source="GSC API"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="CTR"
                :value="number_format($detail['ctr'] * 100, 2).'%'"
                icon="bi-percent"
                accent="secondary"
                meta="SUM(clicks) / SUM(impressions)"
                source="GSC API"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Average Position (GSC)"
                :value="$posMeta['position_display']"
                icon="bi-bar-chart-line-fill"
                :meta="$posMeta['range_label']"
                source="GSC API (query)"
            />
        </div>
    </div>

    {{-- All URLs returned by GSC for this keyword (query + page) --}}
    <div class="nb-card mb-4">
        <div class="nb-table-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="fw-bold">Seluruh URL Artikel yang Ditampilkan GSC ({{ count($pages) }})</div>
            <span class="small text-muted">Masing-masing URL memiliki Posisi Rata-rata (GSC) tersendiri dari dimensi <code>query + page</code>.</span>
        </div>

        <div class="table-responsive nb-sticky-table-wrap">
            <table class="table nb-table nb-table-compact mb-0">
                <caption class="visually-hidden">Seluruh artikel yang ditampilkan GSC untuk keyword ini</caption>
                <thead>
                    <tr>
                        <th>Artikel / URL</th>
                        <th class="text-end nb-col-num">Clicks</th>
                        <th class="text-end nb-col-num">Impressions</th>
                        <th class="text-end nb-col-num">CTR</th>
                        <th class="text-end nb-col-rank">Posisi Rata-rata</th>
                        <th class="text-end nb-col-actions">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pages as $page)
                        @php
                            $pMeta = $page['position_meta'];
                        @endphp
                        <tr>
                            <td class="nb-url-cell">
                                @if ($page['page_title'])
                                    <div class="fw-bold nb-clamp-2" title="{{ $page['page_title'] }}">{{ $page['page_title'] }}</div>
                                @else
                                    <span class="nb-subtle-label">Judul belum tersedia</span>
                                @endif
                                <div class="small" title="{{ $page['page_url'] }}">
                                    <a href="{{ $page['page_url'] }}" target="_blank" rel="noopener noreferrer" class="text-decoration-underline text-dark nb-truncate-url">
                                        {{ $page['page_url'] }}
                                    </a>
                                </div>
                            </td>
                            <td class="text-end fw-bold tabular-nums">{{ number_format($page['clicks']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($page['impressions']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($page['ctr'] * 100, 2) }}%</td>
                            <td class="text-end tabular-nums">
                                <div class="fw-bold">{{ $pMeta['position_display'] }}</div>
                                <div class="small text-muted" style="font-size: 0.72rem;">{{ $pMeta['range_short'] }}</div>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <a href="{{ $page['page_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">Buka</a>
                                    @if ($page['article_id'])
                                        <x-nb.button :href="route('articles.show', $page['article_id'])" size="sm" icon="bi-file-earmark-text">Artikel</x-nb.button>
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
                                    title="Belum ada data URL pada periode &amp; perangkat ini"
                                    description="Jalankan sinkronisasi pada menu Article Performance untuk memuat rincian per URL artikel."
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
            <div class="fw-bold">Riwayat Performa Harian GSC ({{ count($trend['rows']) }} hari tersedia)</div>
            <span class="small text-muted">Menampilkan Clicks, Impressions, CTR, dan Posisi Rata-rata (GSC) harian</span>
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
                        <th class="text-end">Posisi Rata-rata (GSC)</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_reverse($trend['rows']) as $day)
                        <tr>
                            <td class="fw-semibold text-nowrap">{{ $day['date'] }}</td>
                            <td class="text-end fw-bold tabular-nums">{{ number_format($day['clicks']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($day['impressions']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($day['ctr'] * 100, 2) }}%</td>
                            <td class="text-end fw-semibold tabular-nums">{{ $day['position_meta']['position_display'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
