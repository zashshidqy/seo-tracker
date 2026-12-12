@extends('layouts.app')

@section('title', 'Detail Keyword: '.$detail['query'])
@section('breadcrumb', 'SEO TRACKER / Keyword Monitor / Detail')
@section('page_title', $detail['query'])

@php
    $ranking = $detail['ranking'];
    $change = $detail['change'];
    $pages = $detail['pages'];
    $trend = $detail['trend'];
@endphp

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <x-nb.badge variant="warning" icon="bi-flask-fill">BETA</x-nb.badge>
                <x-nb.badge :variant="$ranking['badge_variant']">
                    {{ $ranking['page_label'] }} ({{ $ranking['rank_display'] }})
                </x-nb.badge>
                <x-nb.badge :variant="$change['badge_variant']">
                    Perubahan: {{ $change['label'] }}
                </x-nb.badge>
            </div>
            <div class="small text-muted mt-1">
                Periode: <strong>{{ $detail['active_start_date'] }}</strong> s/d <strong>{{ $detail['active_end_date'] }}</strong>
                · Pembanding: <strong>{{ $detail['previous_start_date'] }}</strong> s/d <strong>{{ $detail['previous_end_date'] }}</strong>
                · Data terbaru: <strong>{{ $detail['last_data_date'] }}</strong>
            </div>
        </div>

        <x-nb.button :href="route('keywords.index')" icon="bi-arrow-left">
            Kembali ke Keyword Monitor
        </x-nb.button>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Posisi Rata-rata"
                :value="$ranking['raw_position'] !== null ? $ranking['position_display'] : '—'"
                icon="bi-bullseye"
                accent="primary"
                :meta="'Ranking: '.$ranking['rank_display'].' · '.$ranking['page_label']"
                source="GSC Average Position"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Total Clicks"
                :value="number_format($detail['clicks'])"
                icon="bi-cursor-fill"
                accent="support"
                meta="Klik organik pada periode aktif"
                source="GSC API"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Total Impressions"
                :value="number_format($detail['impressions'])"
                icon="bi-eye-fill"
                meta="Impresi pada hasil pencarian Google"
                source="GSC API"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="CTR"
                :value="number_format($detail['ctr'] * 100, 2).'%'"
                icon="bi-percent"
                accent="secondary"
                :meta="'Perubahan: '.$change['label']"
                source="Clicks / Impressions"
            />
        </div>
    </div>

    {{-- All Articles / URLs appearing for this keyword --}}
    <x-nb.table caption="Seluruh artikel atau URL yang muncul di Google untuk keyword ini" class="mb-4">
        <x-slot:toolbar>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="fw-bold">Artikel / URL yang Muncul ({{ count($pages) }})</div>
                <span class="small text-muted">Menampilkan seluruh kombinasi query + page yang dikembalikan Google Search Console</span>
            </div>
        </x-slot:toolbar>

        <x-slot:head>
            <tr>
                <th>Artikel &amp; URL</th>
                <th>Ranking Artikel</th>
                <th>Halaman</th>
                <th class="text-end">Clicks</th>
                <th class="text-end">Impressions</th>
                <th class="text-end">CTR</th>
                <th>Data Terakhir</th>
                <th class="text-end">Aksi</th>
            </tr>
        </x-slot:head>

        @forelse ($pages as $page)
            @php($pRank = $page['ranking'])
            <tr>
                <td>
                    @if ($page['page_title'])
                        <div class="fw-bold">{{ $page['page_title'] }}</div>
                    @endif
                    <div class="small text-break">
                        <a href="{{ $page['page_url'] }}" target="_blank" rel="noopener noreferrer" class="text-decoration-underline text-dark">
                            {{ $page['page_url'] }}
                            <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
                        </a>
                    </div>
                </td>
                <td>
                    <div class="fw-bold">{{ $pRank['rank_display'] }}</div>
                    <div class="small text-muted">
                        {{ $pRank['raw_position'] !== null ? 'Rata-rata '.$pRank['position_display'] : 'Tidak tersedia' }}
                    </div>
                </td>
                <td>
                    <x-nb.badge :variant="$pRank['badge_variant']">{{ $pRank['page_label'] }}</x-nb.badge>
                </td>
                <td class="text-end fw-bold">{{ number_format($page['clicks']) }}</td>
                <td class="text-end">{{ number_format($page['impressions']) }}</td>
                <td class="text-end">{{ number_format($page['ctr'] * 100, 2) }}%</td>
                <td class="small text-muted">{{ $page['last_data_date'] }}</td>
                <td class="text-end">
                    <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                        <a href="{{ $page['page_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                            Buka Artikel
                        </a>
                        @if ($page['article_id'])
                            <x-nb.button :href="route('articles.show', $page['article_id'])" size="sm" icon="bi-file-earmark-text">
                                Detail Internal
                            </x-nb.button>
                        @endif
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="p-4">
                    <x-nb.state
                        variant="empty"
                        icon="bi-link-45deg"
                        title="Belum ada URL artikel pada periode ini"
                        description="Data kombinasi query + page belum tersedia untuk rentang tanggal yang dipilih."
                    />
                </td>
            </tr>
        @endforelse
    </x-nb.table>

    {{-- Daily Position Trend --}}
    <x-nb.table caption="Tren posisi rata-rata harian untuk keyword ini">
        <x-slot:toolbar>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="fw-bold">Tren Posisi Harian ({{ count($trend['rows']) }} hari tersedia)</div>
                <span class="small text-muted">Angka posisi lebih kecil menunjukkan posisi Google lebih baik</span>
            </div>
        </x-slot:toolbar>

        <x-slot:head>
            <tr>
                <th>Tanggal</th>
                <th>Posisi Rata-rata</th>
                <th>Ranking</th>
                <th>Halaman</th>
                <th class="text-end">Clicks</th>
                <th class="text-end">Impressions</th>
                <th class="text-end">CTR</th>
            </tr>
        </x-slot:head>

        @foreach (array_reverse($trend['rows']) as $day)
            @php($dRank = $day['ranking'])
            <tr>
                <td class="fw-semibold">{{ $day['date'] }}</td>
                <td>{{ $dRank['position_display'] }}</td>
                <td class="fw-bold">{{ $dRank['rank_display'] }}</td>
                <td><x-nb.badge :variant="$dRank['badge_variant']">{{ $dRank['page_label'] }}</x-nb.badge></td>
                <td class="text-end fw-semibold">{{ number_format($day['clicks']) }}</td>
                <td class="text-end">{{ number_format($day['impressions']) }}</td>
                <td class="text-end">{{ number_format($day['ctr'] * 100, 2) }}%</td>
            </tr>
        @endforeach
    </x-nb.table>

    <p class="small text-muted mt-3 mb-0">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        Keyword Monitor saat ini menggunakan data performa Google Search Console. Posisi yang ditampilkan merupakan posisi rata-rata berdasarkan periode data, bukan posisi real-time.
    </p>
@endsection
