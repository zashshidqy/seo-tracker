@extends('layouts.app')

@section('title', 'Detail Article Performance: '.$detail['query'])
@section('breadcrumb', 'SEO TRACKER / Search Performance / Article Performance / Detail')
@section('page_title', $detail['query'])

@php
    $articles = $detail['articles'];
    $activeDevice = $detail['device'] ?? 'desktop';
    $activeCountry = $detail['country_code'] ?? 'ID';

    $backUrl = route('article-performance.index', ['device' => $activeDevice, 'country' => $activeCountry]);
    $keywordMonitorUrl = route('keywords.show', [
        'queryHash' => $detail['query_hash'],
        'device' => $activeDevice,
        'country' => $activeCountry,
    ]);
@endphp

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <x-nb.button :href="$backUrl" size="sm" icon="bi-arrow-left">
            Kembali ke Article Performance
        </x-nb.button>
        <x-nb.button :href="$keywordMonitorUrl" size="sm" icon="bi-binoculars-fill">
            Lihat Ringkasan Query di Keyword Monitor
        </x-nb.button>
    </div>

    <x-nb.page-header
        :title="$detail['query']"
        description="Seluruh URL artikel yang ditampilkan Google Search Console untuk keyword ini (dimensi query + page), lengkap dengan metrik dan histori harian per URL."
        badge="GSC"
        badge-variant="info"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="neutral">{{ $detail['device_label'] }}</x-nb.badge>
            <x-nb.badge variant="neutral">{{ $detail['country_label'] }}</x-nb.badge>
            <x-nb.badge variant="pass">{{ $detail['total_articles'] }} URL Terdeteksi</x-nb.badge>
        </x-slot:badges>
        <x-slot:meta>
            <span>Periode data: <strong class="text-dark">{{ $detail['active_start_date'] }}</strong> s.d. <strong class="text-dark">{{ $detail['active_end_date'] }}</strong></span>
            <span>Data terbaru: <strong class="text-dark">{{ $detail['last_data_date'] }}</strong></span>
        </x-slot:meta>

        <div class="small text-muted">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            Posisi yang ditampilkan merupakan posisi rata-rata dari Google Search Console, bukan posisi aktual yang selalu sama pada setiap pencarian.
        </div>
    </x-nb.page-header>

    {{-- Summary Table of ALL URLs returned by GSC for this query --}}
    <div class="nb-card mb-4">
        <div class="nb-table-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold">Semua Artikel / URL untuk Keyword Ini ({{ count($articles) }})</span>
            <span class="small text-muted">Setiap URL berdiri sendiri — posisi rata-rata tidak disalin antar URL.</span>
        </div>

        <div class="table-responsive nb-sticky-table-wrap">
            <table class="table nb-table nb-table-compact mb-0">
                <caption class="visually-hidden">Daftar semua URL artikel GSC untuk keyword {{ $detail['query'] }}</caption>
                <thead>
                    <tr>
                        <th>Artikel / URL</th>
                        <th class="text-end nb-col-num">Clicks</th>
                        <th class="text-end nb-col-num">Impressions</th>
                        <th class="text-end nb-col-num">CTR</th>
                        <th class="text-end nb-col-rank">Posisi Rata-rata (GSC)</th>
                        <th class="text-end nb-col-actions">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($articles as $article)
                        @php
                            $posMeta = $article['position_meta'];
                        @endphp
                        <tr>
                            <td class="nb-url-cell">
                                @if ($article['page_title'])
                                    <div class="fw-bold">{{ $article['page_title'] }}</div>
                                @else
                                    <span class="nb-subtle-label">Judul belum tersedia</span>
                                @endif
                                <div class="small text-break">
                                    <a href="{{ $article['page_url'] }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline">
                                        {{ $article['page_url'] }}
                                        <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
                                    </a>
                                </div>
                            </td>
                            <td class="text-end fw-bold tabular-nums">{{ number_format($article['clicks']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($article['impressions']) }}</td>
                            <td class="text-end tabular-nums">{{ number_format($article['ctr'] * 100, 2) }}%</td>
                            <td class="text-end tabular-nums">
                                <div class="fw-bold">{{ $posMeta['position_display'] }}</div>
                                <div class="small text-muted" style="font-size: 0.72rem;">{{ $posMeta['range_label'] }}</div>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="d-inline-flex gap-1">
                                    <a href="{{ $article['page_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">Buka</a>
                                    @if ($article['article_id'])
                                        <x-nb.button :href="route('articles.show', $article['article_id'])" size="sm" icon="bi-file-earmark-text">Artikel</x-nb.button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Per-URL Period History --}}
    @foreach ($articles as $idx => $article)
        <div class="nb-card mb-3">
            <div class="nb-table-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="min-w-0">
                    <div class="fw-bold text-truncate">
                        Histori Periode — {{ $article['page_title'] ?: $article['page_url'] }}
                    </div>
                    <div class="small text-muted text-truncate">{{ $article['page_url'] }}</div>
                </div>
                <span class="nb-badge nb-badge-info">
                    Posisi Rata-rata: {{ $article['position_meta']['position_display'] }}
                </span>
            </div>
            <div class="table-responsive">
                <table class="table nb-table nb-table-compact mb-0">
                    <caption class="visually-hidden">Histori harian GSC untuk URL {{ $article['page_url'] }}</caption>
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
                        @foreach ($article['history'] as $day)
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
    @endforeach
@endsection
