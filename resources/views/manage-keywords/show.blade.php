@extends('layouts.app')

@section('title', 'SERP Detail: '.$detail['keyword']->keyword)
@section('breadcrumb', 'SEO TRACKER / Search Performance / SERP Ranking / Detail')
@section('page_title', $detail['keyword']->keyword)

@section('content')
    @php
        $kw = $detail['keyword'];
        $googleUrl = $detail['google_search_url'];
        $desktop = $detail['desktop'];
        $mobile = $detail['mobile'];
        $comparison = $detail['comparison'];
        $tz = config('app.timezone');

        $deviceTabs = [
            [
                'label' => 'Desktop ('.$desktop['ranking']['rank_display'].')',
                'icon' => 'bi-laptop',
                'href' => route('serp-ranking.show', ['managedKeyword' => $kw, 'tab' => 'desktop']),
                'active' => $activeTab === 'desktop',
            ],
            [
                'label' => 'Mobile ('.$mobile['ranking']['rank_display'].')',
                'icon' => 'bi-phone',
                'href' => route('serp-ranking.show', ['managedKeyword' => $kw, 'tab' => 'mobile']),
                'active' => $activeTab === 'mobile',
            ],
            [
                'label' => 'Bandingkan Desktop vs Mobile',
                'icon' => 'bi-layout-split',
                'href' => route('serp-ranking.show', ['managedKeyword' => $kw, 'tab' => 'compare']),
                'active' => $activeTab === 'compare',
            ],
        ];
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <x-nb.button :href="route('serp-ranking.index', ['tab' => $activeTab === 'mobile' ? 'mobile' : 'desktop'])" size="sm" icon="bi-arrow-left">
            Kembali ke SERP Ranking
        </x-nb.button>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ $googleUrl }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm btn-nb-primary">
                <i class="bi bi-google" aria-hidden="true"></i>
                Periksa di Google
                <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
            </a>
            @can('update', $kw)
                <x-nb.button :href="route('serp-ranking.edit', $kw)" size="sm" icon="bi-pencil">
                    Edit Konfigurasi
                </x-nb.button>
            @endcan
        </div>
    </div>

    <x-nb.page-header
        :title="$kw->keyword"
        description="Posisi organik artikel Google Indonesia dari Hasil Observasi Manual (Desktop & Mobile terpisah, angka bulat 1–30, tanpa average position GSC)."
        badge="Hasil Observasi Manual"
        badge-variant="info"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$kw->is_active ? 'pass' : 'neutral'">
                {{ $kw->is_active ? 'Aktif' : 'Nonaktif' }}
            </x-nb.badge>
            <x-nb.badge variant="pass">Gratis (Rp0)</x-nb.badge>
        </x-slot:badges>

        <x-slot:meta>
            <span>Negara: <strong class="text-dark">{{ $kw->location_name }} ({{ $kw->country_code }})</strong></span>
            <span>Bahasa: <strong class="text-dark">{{ $kw->language_code }}</strong></span>
            <span>Batas: <strong class="text-dark">30 hasil organik</strong></span>
            @if ($kw->target_url)
                <span>Target URL: <a href="{{ $kw->target_url }}" target="_blank" rel="noopener noreferrer" class="text-dark fw-semibold text-decoration-underline">{{ $kw->target_url }}</a></span>
            @endif
        </x-slot:meta>

        <x-nb.tabs :items="$deviceTabs" label="Tab perangkat observasi manual" />
    </x-nb.page-header>

    @if ($errors->any())
        <x-nb.alert variant="fail" title="Validasi Pencatatan Gagal" class="mb-4">
            <ul class="mb-0 ps-3 small">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </x-nb.alert>
    @endif

    @if ($activeTab === 'compare')
        <x-nb.card title="Komparasi Desktop vs Mobile (Tanpa Menggabungkan Data)" class="mb-4">
            <div class="mb-3">
                <x-nb.badge :variant="$comparison['badge_variant']">{{ $comparison['label'] }}</x-nb.badge>
                <span class="small text-muted ms-2">Hanya menampilkan hasil observasi Desktop dan Mobile berdampingan tanpa merata-ratakan posisi.</span>
            </div>
            <div class="row g-3">
                @foreach (['desktop' => ['label' => 'Desktop', 'icon' => 'bi-laptop', 'data' => $desktop], 'mobile' => ['label' => 'Mobile', 'icon' => 'bi-phone', 'data' => $mobile]] as $devKey => $dev)
                    @php
                        $d = $dev['data'];
                    @endphp
                    <div class="col-12 col-md-6">
                        <div class="border border-2 border-dark p-3 bg-white h-100">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-bold"><i class="bi {{ $dev['icon'] }} me-1" aria-hidden="true"></i>{{ $dev['label'] }}</span>
                                <x-nb.badge :variant="$d['ranking']['badge_variant']">{{ $d['ranking']['page_label'] }}</x-nb.badge>
                            </div>
                            <div class="fs-3 fw-bold mb-1">{{ $d['ranking']['rank_display'] }}</div>
                            <div class="small text-muted mb-2">Posisi Terbaik Domain · Perubahan: <strong>{{ $d['change']['label'] }}</strong></div>
                            @if ($kw->target_url)
                                <div class="small mb-2">
                                    Target URL:
                                    <strong>
                                        @if ($d['latest'] === null)
                                            Belum diperiksa
                                        @elseif ($d['latest']->target_url_found)
                                            #{{ $d['latest']->target_url_rank }}
                                        @elseif ($d['latest']->status === \App\Enums\SerpCheckStatus::IncompleteCheck)
                                            Belum diperiksa lengkap
                                        @elseif ($d['latest']->status === \App\Enums\SerpCheckStatus::Failed)
                                            Gagal diperiksa
                                        @else
                                            30+
                                        @endif
                                    </strong>
                                </div>
                            @endif
                            <div class="small text-muted">
                                Terakhir dicatat: {{ $d['latest']?->checked_at ? $d['latest']->checked_at->timezone($tz)->format('d M Y H:i') : 'Belum diperiksa' }}
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-nb.card>
    @else
        @php
            $devData = $activeTab === 'mobile' ? $mobile : $desktop;
            $devLabel = $activeTab === 'mobile' ? 'Mobile' : 'Desktop';
            $latest = $devData['latest'];
            $ranking = $devData['ranking'];
            $change = $devData['change'];
            $matchedUrls = $devData['matched_urls'];
            $history = $devData['history'];
            $chartPoints = $devData['chart_points'];
        @endphp

        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    :label="'Target URL ('.$devLabel.')'"
                    :value="$kw->target_url ? ($latest === null ? 'Belum diperiksa' : ($latest->target_url_found ? '#'.$latest->target_url_rank : ($latest->status === \App\Enums\SerpCheckStatus::IncompleteCheck ? 'Belum lengkap' : ($latest->status === \App\Enums\SerpCheckStatus::Failed ? 'Gagal' : '30+')))) : 'Tidak diatur'"
                    :meta="$kw->target_url ? 'Posisi khusus Target URL (tidak diganti ranking domain)' : 'Opsional di Edit Konfigurasi'"
                    icon="bi-bullseye"
                    source="Article Target"
                />
            </div>
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    :label="'Posisi Terbaik Domain ('.$devLabel.')'"
                    :value="$ranking['rank_display']"
                    :meta="'Info tambahan domain · '.$ranking['page_label']"
                    :icon="$activeTab === 'mobile' ? 'bi-phone' : 'bi-laptop'"
                    source="Observasi Manual"
                />
            </div>
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Perubahan (URL Sama)"
                    :value="$change['label']"
                    :meta="'Terbaik tercatat: '.($devData['best_ever_rank'] !== null ? '#'.$devData['best_ever_rank'] : '—')"
                    icon="bi-arrow-left-right"
                    :source="$devLabel.' History'"
                />
            </div>
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Terakhir Diperiksa"
                    :value="$latest?->checked_at ? $latest->checked_at->timezone($tz)->format('d M Y') : 'Belum diperiksa'"
                    :meta="$latest?->checked_at ? $latest->checked_at->timezone($tz)->format('H:i').' '.$tz : 'Catat observasi di bawah'"
                    icon="bi-clock-history"
                    source="Observasi Manual"
                />
            </div>
        </div>

        {{-- Recorded Articles / URLs with Individual Integer Ranks --}}
        <x-nb.table :caption="'Seluruh artikel website yang diamati pada SERP '.$devLabel" class="mb-4">
            <x-slot:toolbar>
                <span class="fw-bold">
                    <i class="bi bi-link-45deg me-1" aria-hidden="true"></i>
                    Posisi per Artikel / URL — Observasi Terakhir {{ $devLabel }} ({{ count($matchedUrls) }})
                </span>
            </x-slot:toolbar>
            <x-slot:head>
                <tr>
                    <th>Posisi Artikel</th>
                    <th>Halaman</th>
                    <th>Perubahan (URL Sama)</th>
                    <th>Artikel &amp; URL</th>
                    <th>Penanda</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </x-slot:head>
            @forelse ($matchedUrls as $u)
                @php
                    $uFmt = \App\Services\Serp\SerpRankFormatter::format((int) $u['position'], \App\Enums\SerpCheckStatus::Found);
                @endphp
                <tr>
                    <td class="fw-bold fs-6">{{ $uFmt['rank_display'] }}</td>
                    <td><x-nb.badge :variant="$uFmt['badge_variant']">{{ $uFmt['page_label'] }}</x-nb.badge></td>
                    <td><x-nb.badge :variant="$u['change']['badge_variant']">{{ $u['change']['label'] }}</x-nb.badge></td>
                    <td class="nb-url-cell">
                        @if ($u['article_title'] || $u['title'] !== '')
                            <div class="fw-semibold">{{ $u['article_title'] ?: $u['title'] }}</div>
                        @else
                            <div class="nb-subtle-label">Judul belum tersedia</div>
                        @endif
                        <a href="{{ $u['url'] }}" target="_blank" rel="noopener noreferrer" class="small text-dark text-decoration-underline">{{ $u['url'] }}</a>
                    </td>
                    <td>
                        @if (! empty($u['is_best']))
                            <x-nb.badge variant="pass">Terbaik Domain</x-nb.badge>
                        @endif
                        @if (! empty($u['is_target']))
                            <x-nb.badge variant="info">Target URL</x-nb.badge>
                        @endif
                    </td>
                    <td class="text-end">
                        @if (! empty($u['article_id']))
                            <x-nb.button :href="route('articles.show', $u['article_id'])" size="sm" icon="bi-file-earmark-text">Detail Artikel</x-nb.button>
                        @else
                            <a href="{{ $u['url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">Buka URL</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="p-4">
                        <x-nb.state
                            variant="empty"
                            icon="bi-clipboard-check"
                            :title="$latest ? $latest->status->label() : 'Belum ada observasi manual untuk '.$devLabel"
                            description="Klik 'Periksa di Google' di atas lalu catat posisi organik artikel (1–30, abaikan iklan/Sponsored) melalui formulir di bawah."
                        />
                    </td>
                </tr>
            @endforelse
        </x-nb.table>

        {{-- SVG Trend Chart --}}
        @php
            $plottable = array_values(array_filter($chartPoints, static fn (array $pt): bool => $pt['rank'] !== null));
        @endphp
        <x-nb.card :title="'Grafik Tren Hasil Observasi Manual — '.$devLabel" class="mb-4">
            @if (count($plottable) >= 2)
                @php
                    $svgW = 680;
                    $svgH = 180;
                    $padX = 36;
                    $padY = 20;
                    $plotW = $svgW - ($padX * 2);
                    $plotH = $svgH - ($padY * 2);
                    $maxRank = max(10, min(30, max(array_column($plottable, 'rank'))));
                    $countPts = count($plottable);
                    $coords = [];
                    foreach ($plottable as $i => $pt) {
                        $x = $padX + ($countPts > 1 ? ($plotW * $i / ($countPts - 1)) : $plotW / 2);
                        $clamped = min(30, max(1, (int) $pt['rank']));
                        $y = $padY + (($clamped - 1) / max(1, $maxRank - 1)) * $plotH;
                        $coords[] = ['x' => round($x, 1), 'y' => round($y, 1), 'rank' => $pt['rank']];
                    }
                    $polyline = implode(' ', array_map(static fn (array $c): string => $c['x'].','.$c['y'], $coords));
                @endphp
                <div class="table-responsive">
                    <svg viewBox="0 0 {{ $svgW }} {{ $svgH }}" width="100%" height="180" role="img" aria-label="Grafik tren observasi manual {{ $devLabel }}">
                        <line x1="{{ $padX }}" y1="{{ $padY }}" x2="{{ $svgW - $padX }}" y2="{{ $padY }}" stroke="#d1d5db" stroke-dasharray="4 4" />
                        <line x1="{{ $padX }}" y1="{{ $svgH - $padY }}" x2="{{ $svgW - $padX }}" y2="{{ $svgH - $padY }}" stroke="#d1d5db" stroke-dasharray="4 4" />
                        <text x="4" y="{{ $padY + 4 }}" font-size="11" fill="#111">#1</text>
                        <text x="4" y="{{ $svgH - $padY + 4 }}" font-size="11" fill="#111">#{{ $maxRank }}</text>
                        <polyline fill="none" stroke="#111827" stroke-width="3" points="{{ $polyline }}" />
                        @foreach ($coords as $c)
                            <circle cx="{{ $c['x'] }}" cy="{{ $c['y'] }}" r="5" fill="#facc15" stroke="#111827" stroke-width="2" />
                            <text x="{{ $c['x'] }}" y="{{ max(12, $c['y'] - 9) }}" text-anchor="middle" font-size="11" font-weight="bold" fill="#111">#{{ $c['rank'] }}</text>
                        @endforeach
                    </svg>
                </div>
            @else
                <p class="small text-muted mb-0">Minimal 2 hasil observasi manual ditemukan untuk <strong>{{ $devLabel }}</strong> diperlukan untuk menampilkan grafik tren.</p>
            @endif
        </x-nb.card>

        {{-- Inline Manual Check Form --}}
        @can('sync', App\Models\ManagedKeyword::class)
            <x-nb.card :title="'Catat Hasil Observasi Manual Baru ('.$devLabel.')'" class="mb-4">
                @include('keywords._manual_check_form', [
                    'lockedKeyword' => $kw,
                    'activeKeywords' => collect([$kw]),
                    'selectedKeywordId' => $kw->id,
                    'defaultTargetUrl' => $kw->target_url,
                    'defaultDevice' => $activeTab,
                    'redirectTo' => 'detail',
                ])
            </x-nb.card>
        @endcan

        {{-- Separate History Table --}}
        <x-nb.table :caption="'Riwayat Observasi Manual — '.$devLabel" class="mb-4">
            <x-slot:toolbar>
                <span class="fw-bold">Riwayat Hasil Observasi Manual — {{ $devLabel }} ({{ $history->count() }})</span>
            </x-slot:toolbar>
            <x-slot:head>
                <tr>
                    <th>Waktu Periksa</th>
                    <th>Artikel &amp; Posisi</th>
                    <th>Status &amp; Catatan</th>
                    <th>Pencatat</th>
                </tr>
            </x-slot:head>
            @forelse ($history as $snap)
                <tr>
                    <td class="small">{{ $snap->checked_at?->timezone($tz)->format('d M Y H:i') }}</td>
                    <td class="nb-url-cell small">
                        @if ($snap->resultUrls->isNotEmpty())
                            @foreach ($snap->resultUrls as $u)
                                <div><strong>#{{ $u->position }}</strong> — <a href="{{ $u->url }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline">{{ $u->url }}</a></div>
                            @endforeach
                        @else
                            <span class="text-muted">{{ $snap->status->label() }}</span>
                        @endif
                    </td>
                    <td class="small">
                        <x-nb.badge :variant="$snap->status->badgeVariant()">{{ $snap->status->shortLabel() }}</x-nb.badge>
                        @if ($snap->notes)
                            <div class="text-muted mt-1">{{ $snap->notes }}</div>
                        @endif
                    </td>
                    <td class="small text-muted">{{ $snap->recorder?->name ?? 'Sistem' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="p-3 small text-muted text-center">Belum ada riwayat observasi manual untuk {{ $devLabel }}.</td>
                </tr>
            @endforelse
        </x-nb.table>
    @endif

    <div class="small text-muted">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        Data performa Google Search Console (Clicks, Impressions, CTR) dipisahkan sepenuhnya di menu
        <a href="{{ route('keywords.index') }}" class="fw-bold text-dark text-decoration-underline">Keyword Monitor</a>.
    </div>
@endsection
