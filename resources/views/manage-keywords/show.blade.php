@extends('layouts.app')

@section('title', 'SERP Detail: '.$detail['keyword']->keyword)

@section('content')
    @php
        $kw = $detail['keyword'];
        $provider = $detail['provider'];
        $desktop = $detail['desktop'];
        $mobile = $detail['mobile'];
        $comparison = $detail['comparison'];
        $gsc = $detail['gsc'];
        $activeSync = $detail['active_sync'];
        $tz = config('app.timezone');
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex flex-wrap gap-2">
            <x-nb.button :href="route('keywords.index', ['tab' => $activeTab])" size="sm" icon="bi-arrow-left">
                Keyword Monitor
            </x-nb.button>
            <x-nb.button :href="route('manage-keywords.index')" size="sm" icon="bi-tags">
                Manage Keywords
            </x-nb.button>
        </div>
        @can('update', $kw)
            <x-nb.button :href="route('manage-keywords.edit', $kw)" size="sm" icon="bi-pencil">
                Edit Konfigurasi
            </x-nb.button>
        @endcan
    </div>

    {{-- Header --}}
    <x-nb.card class="mb-4" :accent="true">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                    <h1 class="h4 fw-bold mb-0">{{ $kw->keyword }}</h1>
                    <x-nb.badge variant="warning">BETA</x-nb.badge>
                    <x-nb.badge variant="info">{{ $kw->location_name }}</x-nb.badge>
                    <x-nb.badge :variant="$kw->is_active ? 'pass' : 'neutral'">
                        {{ $kw->is_active ? 'Active' : 'Inactive' }}
                    </x-nb.badge>
                </div>
                <p class="mb-1 small text-muted">
                    Google Organic · Country: <strong>{{ $kw->country_code }}</strong> · Language: <strong>{{ $kw->language_code }}</strong> · Kedalaman: <strong>{{ $kw->search_depth }} hasil organik</strong>
                    @if ($provider['indonesia_location_code'])
                        · Location Code: <code>{{ $provider['indonesia_location_code'] }}</code>
                    @endif
                </p>
                @if ($kw->target_url)
                    <div class="small">
                        <strong>Target URL Manual:</strong>
                        <a href="{{ $kw->target_url }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline text-break">
                            {{ $kw->target_url }}
                            <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
                        </a>
                    </div>
                @endif
                @if ($kw->notes)
                    <div class="small text-muted mt-1">Catatan: {{ $kw->notes }}</div>
                @endif
            </div>

            @can('sync', App\Models\ManagedKeyword::class)
                @if ($kw->is_active)
                    <div class="d-flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('serp.sync.single', $kw) }}" data-submit-lock>
                            @csrf
                            <input type="hidden" name="device_scope" value="desktop">
                            <x-nb.button type="submit" size="sm" icon="bi-laptop" :disabled="$activeSync !== null || ! $provider['is_configured']">
                                Update Desktop
                            </x-nb.button>
                        </form>
                        <form method="POST" action="{{ route('serp.sync.single', $kw) }}" data-submit-lock>
                            @csrf
                            <input type="hidden" name="device_scope" value="mobile">
                            <x-nb.button type="submit" size="sm" icon="bi-phone" :disabled="$activeSync !== null || ! $provider['is_configured']">
                                Update Mobile
                            </x-nb.button>
                        </form>
                        <form method="POST" action="{{ route('serp.sync.single', $kw) }}" data-submit-lock>
                            @csrf
                            <input type="hidden" name="device_scope" value="both">
                            <x-nb.button type="submit" size="sm" variant="primary" icon="bi-arrow-clockwise" :disabled="$activeSync !== null || ! $provider['is_configured']">
                                Update Keduanya
                            </x-nb.button>
                        </form>
                    </div>
                @endif
            @endcan
        </div>
    </x-nb.card>

    @if (! $provider['is_configured'])
        <x-nb.alert variant="warning" title="Provider SERP Belum Dikonfigurasi" class="mb-4">
            Status tracking saat ini: <strong>Provider belum dikonfigurasi</strong>. Tidak ada data ranking palsu yang ditampilkan dan GSC Average Position tidak pernah dipakai sebagai pengganti ranking SERP.
        </x-nb.alert>
    @endif

    @if ($activeSync !== null)
        <x-nb.state
            variant="loading"
            :title="'Pemeriksaan SERP #'.$activeSync->id.' ('.$activeSync->deviceScopeLabel().') — '.$activeSync->statusLabelIndonesian()"
            description="Mengambil posisi organik Google Indonesia (Nationwide) melalui queue worker. Halaman akan diperbarui otomatis setelah selesai."
            class="mb-4"
            data-job-poll-url="{{ route('serp.sync.status', $activeSync) }}"
        />
    @endif

    {{-- SECTION 1: SERP RANKING --}}
    <div class="mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h2 class="h5 fw-bold mb-0">
                    <i class="bi bi-trophy-fill me-1" aria-hidden="true"></i>
                    SERP Ranking (Posisi Organik Aktual)
                </h2>
                <div class="small text-muted">
                    Desktop dan Mobile disimpan dengan snapshot serta histori terpisah — tidak pernah digabung atau dirata-ratakan.
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2" role="tablist" aria-label="Pilih perangkat SERP">
                <a
                    href="{{ route('manage-keywords.show', ['managedKeyword' => $kw, 'tab' => 'desktop']) }}"
                    class="btn-nb btn-nb-sm {{ $activeTab === 'desktop' ? 'btn-nb-primary' : '' }}"
                >
                    <i class="bi bi-laptop me-1" aria-hidden="true"></i>
                    Desktop ({{ $desktop['ranking']['rank_display'] }})
                </a>
                <a
                    href="{{ route('manage-keywords.show', ['managedKeyword' => $kw, 'tab' => 'mobile']) }}"
                    class="btn-nb btn-nb-sm {{ $activeTab === 'mobile' ? 'btn-nb-primary' : '' }}"
                >
                    <i class="bi bi-phone me-1" aria-hidden="true"></i>
                    Mobile ({{ $mobile['ranking']['rank_display'] }})
                </a>
                <a
                    href="{{ route('manage-keywords.show', ['managedKeyword' => $kw, 'tab' => 'compare']) }}"
                    class="btn-nb btn-nb-sm {{ $activeTab === 'compare' ? 'btn-nb-primary' : '' }}"
                >
                    <i class="bi bi-layout-split me-1" aria-hidden="true"></i>
                    Bandingkan Desktop vs Mobile
                </a>
            </div>
        </div>

        @if ($activeTab === 'compare')
            <x-nb.card title="Perbandingan Desktop vs Mobile (Tanpa Menggabungkan Data)" class="mb-4">
                <div class="mb-3">
                    <x-nb.badge :variant="$comparison['badge_variant']">{{ $comparison['label'] }}</x-nb.badge>
                    <span class="small text-muted ms-2">Perbandingan ini hanya menampilkan kedua hasil berdampingan tanpa menghitung rata-rata posisi.</span>
                </div>
                <div class="row g-3">
                    @foreach (['desktop' => ['label' => 'Desktop', 'icon' => 'bi-laptop', 'data' => $desktop], 'mobile' => ['label' => 'Mobile', 'icon' => 'bi-phone', 'data' => $mobile]] as $devKey => $dev)
                        @php
                            $d = $dev['data'];
                        @endphp
                        <div class="col-12 col-md-6">
                            <div class="border border-2 border-dark p-3 bg-white h-100">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="fw-bold"><i class="bi {{ $dev['icon'] }} me-1"></i>{{ $dev['label'] }}</span>
                                    <x-nb.badge :variant="$d['ranking']['badge_variant']">{{ $d['ranking']['page_label'] }}</x-nb.badge>
                                </div>
                                <div class="display-6 fw-bold mb-1">{{ $d['ranking']['rank_display'] }}</div>
                                <div class="small text-muted mb-2">
                                    Domain Ranking · Perubahan: <strong>{{ $d['change']['label'] }}</strong>
                                </div>
                                @if ($kw->target_url)
                                    <div class="small mb-2">
                                        Target URL Ranking:
                                        <strong>{{ $d['latest']?->target_url_found ? '#'.$d['latest']->target_url_rank : 'Tidak ditemukan dalam '.$kw->search_depth.' hasil' }}</strong>
                                    </div>
                                @endif
                                <div class="small mb-1">
                                    URL Terbaik:
                                    @if ($d['latest']?->best_url)
                                        <a href="{{ $d['latest']->best_url }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline text-break">{{ $d['latest']->best_url }}</a>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </div>
                                <div class="small text-muted">
                                    Terakhir diperiksa: {{ $d['latest']?->checked_at ? $d['latest']->checked_at->timezone($tz)->format('d M Y H:i').' '.$tz : 'Belum pernah diperiksa' }}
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
                        :label="'Domain Ranking ('.$devLabel.')'"
                        :value="$ranking['rank_display']"
                        :meta="$ranking['page_label'].($ranking['detail_note'] ? ' — '.$ranking['detail_note'] : '')"
                        :icon="$activeTab === 'mobile' ? 'bi-phone' : 'bi-laptop'"
                        source="SERP Organik"
                    />
                </div>
                <div class="col-6 col-xl-3">
                    <x-nb.metric-card
                        label="Perubahan & Ranking Terbaik"
                        :value="$change['label']"
                        :meta="'Terbaik tercatat: '.($devData['best_ever_rank'] !== null ? '#'.$devData['best_ever_rank'] : '—')"
                        icon="bi-arrow-left-right"
                        :source="$devLabel.' History'"
                    />
                </div>
                <div class="col-6 col-xl-3">
                    <x-nb.metric-card
                        label="Target URL Ranking"
                        :value="$kw->target_url ? ($latest?->target_url_found ? '#'.$latest->target_url_rank : 'Tidak ditemukan') : 'Tidak diatur'"
                        :meta="$kw->target_url ? 'Terpisah dari Domain Ranking' : 'Isi Target URL di Edit jika ingin memantau URL spesifik'"
                        icon="bi-bullseye"
                        source="Article Target"
                    />
                </div>
                <div class="col-6 col-xl-3">
                    <x-nb.metric-card
                        :label="'Status Pemeriksaan ('.$devLabel.')'"
                        :value="$ranking['status_label']"
                        :meta="$latest?->checked_at ? $latest->checked_at->timezone($tz)->format('d M Y H:i').' '.$tz : 'Belum pernah diperiksa'"
                        icon="bi-clock-history"
                        :source="$latest?->provider ? strtoupper($latest->provider) : 'SERP API'"
                    />
                </div>
            </div>

            @if ($latest?->status === \App\Enums\SerpCheckStatus::Failed && $latest->error_message)
                <x-nb.alert variant="danger" :title="'Pemeriksaan '.$devLabel.' Terakhir Gagal'" class="mb-4">
                    {{ $latest->error_message }}
                    <span class="d-block small mt-1">Status gagal tidak pernah dianggap sebagai 30+ atau Tidak ditemukan.</span>
                </x-nb.alert>
            @endif

            {{-- All Matched Company URLs --}}
            <x-nb.table :caption="'Seluruh URL domain perusahaan pada SERP '.$devLabel" class="mb-4">
                <x-slot:toolbar>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span class="fw-bold">
                            <i class="bi bi-link-45deg me-1" aria-hidden="true"></i>
                            Artikel &amp; URL Website Ditemukan — {{ $devLabel }} ({{ count($matchedUrls) }})
                        </span>
                        <span class="small text-muted">
                            Menampilkan seluruh URL domain perusahaan yang muncul dalam {{ $kw->search_depth }} hasil organik.
                        </span>
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th>Article Ranking</th>
                        <th>Halaman</th>
                        <th>Artikel &amp; URL</th>
                        <th>Penanda</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </x-slot:head>

                @forelse ($matchedUrls as $u)
                    @php
                        $uFmt = \App\Services\Serp\SerpRankFormatter::format((int) $u['position'], \App\Enums\SerpCheckStatus::Found, $kw->search_depth);
                    @endphp
                    <tr>
                        <td class="fw-bold fs-6">{{ $uFmt['rank_display'] }}</td>
                        <td><x-nb.badge :variant="$uFmt['badge_variant']">{{ $uFmt['page_label'] }}</x-nb.badge></td>
                        <td>
                            <div class="fw-bold">
                                {{ $u['article_title'] ?: ($u['title'] !== '' ? $u['title'] : 'Judul artikel tidak tersedia') }}
                            </div>
                            <div class="small text-break">
                                <a href="{{ $u['url'] }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline">
                                    {{ $u['url'] }}
                                    <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
                                </a>
                            </div>
                        </td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                @if (! empty($u['is_best']))
                                    <x-nb.badge variant="pass">Posisi Terbaik (Domain)</x-nb.badge>
                                @endif
                                @if (! empty($u['is_target']))
                                    <x-nb.badge variant="info">Target URL</x-nb.badge>
                                @endif
                            </div>
                        </td>
                        <td class="text-end">
                            @if (! empty($u['article_id']))
                                <x-nb.button :href="route('articles.show', $u['article_id'])" size="sm" icon="bi-file-earmark-text">
                                    Detail Artikel
                                </x-nb.button>
                            @else
                                <a href="{{ $u['url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                                    Buka URL
                                </a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="p-4">
                            <x-nb.state
                                variant="empty"
                                icon="bi-search"
                                :title="$latest ? ($latest->status === \App\Enums\SerpCheckStatus::Failed ? 'Pemeriksaan gagal' : 'Tidak ditemukan dalam '.$kw->search_depth.' hasil organik') : 'Belum ada hasil pemeriksaan '.$devLabel"
                                description="Jalankan tombol Update di atas setelah provider SERP dikonfigurasi untuk memeriksa URL website pada Google Indonesia."
                            />
                        </td>
                    </tr>
                @endforelse
            </x-nb.table>

            {{-- SVG Trend Chart (Separate per Device) --}}
            @php
                $plottable = array_values(array_filter($chartPoints, static fn (array $pt): bool => $pt['rank'] !== null));
            @endphp
            <x-nb.card :title="'Grafik Tren Histori Ranking — '.$devLabel" class="mb-4">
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
                            $coords[] = ['x' => round($x, 1), 'y' => round($y, 1), 'rank' => $pt['rank'], 'label' => $pt['date_label']];
                        }
                        $polyline = implode(' ', array_map(static fn (array $c): string => $c['x'].','.$c['y'], $coords));
                    @endphp
                    <div class="table-responsive">
                        <svg viewBox="0 0 {{ $svgW }} {{ $svgH }}" width="100%" height="180" role="img" aria-label="Grafik tren posisi {{ $devLabel }}">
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
                    <div class="small text-muted mt-1">
                        Posisi lebih tinggi di grafik berarti ranking lebih baik (#1 di atas). Data khusus perangkat <strong>{{ $devLabel }}</strong>.
                    </div>
                @else
                    <p class="small text-muted mb-0">
                        Minimal 2 snapshot ditemukan pada perangkat <strong>{{ $devLabel }}</strong> diperlukan untuk menampilkan grafik garis tren ranking.
                    </p>
                @endif
            </x-nb.card>

            {{-- Separate Snapshot History Table --}}
            <x-nb.table :caption="'Riwayat Snapshot SERP '.$devLabel" class="mb-4">
                <x-slot:toolbar>
                    <span class="fw-bold">
                        <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
                        Riwayat Pemeriksaan — {{ $devLabel }} ({{ $history->count() }} snapshot terakhir)
                    </span>
                </x-slot:toolbar>
                <x-slot:head>
                    <tr>
                        <th>Waktu Periksa</th>
                        <th>Domain Ranking</th>
                        <th>Target URL</th>
                        <th>URL Terbaik</th>
                        <th>Status</th>
                        <th>Provider / Req ID</th>
                    </tr>
                </x-slot:head>
                @forelse ($history as $snap)
                    @php
                        $sFmt = \App\Services\Serp\SerpRankFormatter::format($snap->domain_rank, $snap->status, $snap->search_depth);
                    @endphp
                    <tr>
                        <td class="small">{{ $snap->checked_at?->timezone($tz)->format('d M Y H:i') }}</td>
                        <td class="fw-bold">{{ $sFmt['rank_display'] }}</td>
                        <td class="small">
                            @if ($snap->target_url)
                                {{ $snap->target_url_found ? '#'.$snap->target_url_rank : 'Tidak ditemukan' }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="small text-break">
                            @if ($snap->best_url)
                                <a href="{{ $snap->best_url }}" target="_blank" rel="noopener noreferrer" class="text-dark">{{ $snap->best_url }}</a>
                            @else
                                <span class="text-muted">{{ $snap->error_message ?: '—' }}</span>
                            @endif
                        </td>
                        <td><x-nb.badge :variant="$snap->status->badgeVariant()">{{ $snap->status->label() }}</x-nb.badge></td>
                        <td class="small text-muted">
                            {{ strtoupper($snap->provider) }}
                            @if ($snap->provider_request_id)
                                <div class="text-truncate" style="max-width: 140px;" title="{{ $snap->provider_request_id }}"><code>{{ $snap->provider_request_id }}</code></div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="p-3 small text-muted text-center">Belum ada snapshot tersimpan untuk {{ $devLabel }}.</td>
                    </tr>
                @endforelse
            </x-nb.table>
        @endif
    </div>

    {{-- SECTION 2: GOOGLE SEARCH CONSOLE (STRICTLY SEPARATE) --}}
    <x-nb.card title="Google Search Console (Data Performa Terpisah)" class="mb-4">
        <div class="small text-muted mb-3">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            <strong>SERP Ranking</strong> dan <strong>Google Search Console</strong> menggunakan metode pengukuran yang berbeda. Data GSC adalah rata-rata agregat historis dari seluruh impresi pengguna (bukan posisi organik langsung per perangkat/lokasi) dan <strong>tidak pernah digunakan sebagai fallback ranking SERP</strong>.
        </div>

        @if ($gsc !== null)
            <div class="row g-3 mb-3">
                <div class="col-6 col-md-3">
                    <x-nb.metric-card
                        label="GSC Average Position"
                        :value="$gsc['ranking']['position_display']"
                        :meta="$gsc['ranking']['page_label'].' ('.$gsc['active_start_date'].' s.d. '.$gsc['active_end_date'].')'"
                        icon="bi-graph-up"
                        source="GSC API"
                    />
                </div>
                <div class="col-6 col-md-3">
                    <x-nb.metric-card
                        label="Clicks"
                        :value="number_format($gsc['clicks'])"
                        meta="Total klik organik"
                        icon="bi-cursor-fill"
                        source="GSC API"
                    />
                </div>
                <div class="col-6 col-md-3">
                    <x-nb.metric-card
                        label="Impressions"
                        :value="number_format($gsc['impressions'])"
                        meta="Total tayangan pencarian"
                        icon="bi-eye-fill"
                        source="GSC API"
                    />
                </div>
                <div class="col-6 col-md-3">
                    <x-nb.metric-card
                        label="CTR"
                        :value="number_format($gsc['ctr'] * 100, 2).'%'"
                        meta="SUM(clicks) / SUM(impressions)"
                        icon="bi-percent"
                        source="GSC API"
                    />
                </div>
            </div>
            <x-nb.button :href="route('keywords.show', $kw->keyword_hash)" size="sm" icon="bi-google">
                Lihat Detail Lengkap di GSC
            </x-nb.button>
        @else
            <p class="small text-muted mb-0">
                Belum ditemukan data Google Search Console untuk query persis <strong>"{{ $kw->keyword }}"</strong> pada properti GSC aktif (atau GSC belum disinkronkan).
            </p>
        @endif
    </x-nb.card>
@endsection
