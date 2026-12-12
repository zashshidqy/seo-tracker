@extends('layouts.app')

@section('title', 'SERP Ranking (Beta)')
@section('breadcrumb', 'SEO TRACKER / Search Performance / SERP Ranking')
@section('page_title', 'SERP Ranking')

@php
    $activeTab = $data['active_tab'];
    $summary = $data['summary'];
    $rows = $data['rows'];
    $historyRows = $data['history_rows'];
    $histDevice = $data['history_device'];
    $activeKeywords = $data['active_keywords_list'];
    $tz = config('app.timezone');

    $tabs = [
        [
            'label' => 'Ringkasan Desktop & Mobile',
            'icon' => 'bi-table',
            'href' => route('serp-ranking.index', ['tab' => 'all']),
            'active' => $activeTab === 'all',
            'count' => $summary['total_active'],
        ],
        [
            'label' => 'Desktop',
            'icon' => 'bi-laptop',
            'href' => route('serp-ranking.index', ['tab' => 'desktop']),
            'active' => $activeTab === 'desktop',
            'count' => $summary['found_desktop'],
        ],
        [
            'label' => 'Mobile',
            'icon' => 'bi-phone',
            'href' => route('serp-ranking.index', ['tab' => 'mobile']),
            'active' => $activeTab === 'mobile',
            'count' => $summary['found_mobile'],
        ],
        [
            'label' => 'Histori',
            'icon' => 'bi-clock-history',
            'href' => route('serp-ranking.index', ['tab' => 'history', 'device' => $histDevice]),
            'active' => $activeTab === 'history',
            'count' => null,
        ],
    ];
@endphp

@section('content')
    <x-nb.page-header
        title="SERP Ranking — Organic Ranking"
        description="Kelola keyword dan catat Organic Ranking (urutan hasil organik standar #1–#30, tanpa iklan/Sponsored) secara terpisah untuk Desktop dan Mobile."
        badge="BETA"
        badge-variant="warning"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="pass" icon="bi-cash-stack">Gratis (Rp0 · Observasi Manual)</x-nb.badge>
            <x-nb.badge variant="info">Indonesia Umum · id · 10 Organik / Halaman</x-nb.badge>
        </x-slot:badges>

        <x-slot:meta>
            <span>
                Observasi Desktop terakhir:
                <strong class="text-dark">{{ $summary['desktop_last_checked'] ? \Carbon\CarbonImmutable::parse($summary['desktop_last_checked'])->timezone($tz)->format('d M Y H:i') : 'Belum pernah' }}</strong>
            </span>
            <span>
                Observasi Mobile terakhir:
                <strong class="text-dark">{{ $summary['mobile_last_checked'] ? \Carbon\CarbonImmutable::parse($summary['mobile_last_checked'])->timezone($tz)->format('d M Y H:i') : 'Belum pernah' }}</strong>
            </span>
            <span>
                Sinkronisasi GSC (terpisah):
                <strong class="text-dark">{{ $summary['gsc_last_sync'] ? \Carbon\CarbonImmutable::parse($summary['gsc_last_sync'])->timezone($tz)->format('d M Y H:i') : 'Belum pernah' }}</strong>
            </span>
        </x-slot:meta>

        <x-slot:actions>
            @can('sync', App\Models\ManagedKeyword::class)
                @if ($activeKeywords->isNotEmpty())
                    <button type="button" class="btn-nb btn-nb-sm" data-bs-toggle="modal" data-bs-target="#recordManualSerpModal">
                        <i class="bi bi-clipboard-check-fill" aria-hidden="true"></i>
                        Catat Organic Ranking
                    </button>
                @endif
            @endcan
            @can('create', App\Models\ManagedKeyword::class)
                <x-nb.button :href="route('serp-ranking.create')" size="sm" variant="primary" icon="bi-plus-lg">
                    + Tambah Keyword
                </x-nb.button>
            @endcan
        </x-slot:actions>

        <x-nb.tabs :items="$tabs" label="Tab SERP Ranking" />
    </x-nb.page-header>

    @if (($summary['legacy_invalid_count'] ?? 0) > 0)
        <x-nb.alert variant="warning" title="Data Lama Memerlukan Pemeriksaan Ulang" class="mb-4">
            Terdapat {{ number_format($summary['legacy_invalid_count']) }} catatan lama yang sumber ranking-nya bukan observasi organik manual. Catatan tersebut otomatis disembunyikan dari tampilan Organic Ranking agar tidak menyesatkan; silakan lakukan pemeriksaan ulang manual.
        </x-nb.alert>
    @endif

    @if ($summary['needs_manual_reminder'])
        <x-nb.alert variant="warning" title="Pengingat Pemeriksaan Organic Ranking Manual" class="mb-4">
            Observasi posisi organik terakhir sudah lebih dari 7 hari lalu atau belum pernah dicatat. Sinkronisasi Google Search Console <strong>tidak memperbarui Organic Ranking</strong> — buka pencarian Google melalui tombol <strong>Periksa</strong> lalu catat hasil organik (#1–#30).
        </x-nb.alert>
    @endif

    @if ($errors->any())
        <x-nb.alert variant="fail" title="Validasi Pencatatan Organic Ranking Gagal" class="mb-4">
            <ul class="mb-0 ps-3 small">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </x-nb.alert>
    @endif

    {{-- Compact Summary Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="Keyword Aktif" :value="number_format($summary['total_active'])" :meta="'Total terdaftar: '.$summary['total_all']" icon="bi-tags-fill" source="Manual" />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="Ditemukan Desktop" :value="number_format($summary['found_desktop'])" meta="Organic Ranking #1–#30" icon="bi-laptop" source="Desktop" />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="Ditemukan Mobile" :value="number_format($summary['found_mobile'])" meta="Organic Ranking #1–#30" icon="bi-phone" source="Mobile" />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="Belum Diperiksa / 30+" :value="$summary['unchecked'].' / '.$summary['not_found']" :meta="'Belum diperiksa: '.$summary['unchecked'].' · 30+: '.$summary['not_found']" icon="bi-hourglass-split" source="Observasi" />
        </div>
    </div>

    <x-nb.alert variant="info" title="Definisi Organic Ranking &amp; Pengecualian Iklan (Sponsored)" class="mb-4">
        <strong>Organic Ranking</strong> hanya menghitung listing organik standar secara berurutan (#1–#30). <strong>Abaikan Sponsored/Ads/Iklan, People Also Ask, Knowledge Panel, Maps/Local Pack, Carousel, dan AI Overview.</strong>
        Klasifikasi halaman memakai <strong>10 listing organik per halaman</strong> (1–10 = Hal 1, 11–20 = Hal 2, 21–30 = Hal 3; <strong>30+</strong> hanya jika 30 hasil organik telah diperiksa). Satu pengamatan mencerminkan sesi pencarian tersebut, bukan jaminan urutan identik di seluruh Indonesia.
    </x-nb.alert>

    {{-- ====================================================================
         TAB: ALL / DESKTOP / MOBILE (Compact Sticky Table + Mobile Cards)
         ==================================================================== --}}
    @if (in_array($activeTab, ['all', 'desktop', 'mobile'], true))
        <x-nb.card class="mb-4" title="Filter &amp; Pencarian Keyword">
            <form method="GET" action="{{ route('serp-ranking.index') }}" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                <div class="col-12 col-md-4">
                    <x-nb.input name="q" label="Cari Keyword" :value="$filters['q']" placeholder="Ketik keyword..." />
                </div>
                <div class="col-6 col-md-3">
                    <x-nb.select
                        name="page_filter"
                        label="Halaman (10 Organik/Hal)"
                        :options="[
                            '' => 'Semua Halaman',
                            'page_1' => 'Halaman 1 (#1–#10)',
                            'page_2' => 'Halaman 2 (#11–#20)',
                            'page_3' => 'Halaman 3 (#21–#30)',
                            '30_plus' => '30+ (Setelah 30 hasil)',
                        ]"
                        :selected="$filters['page_filter']"
                    />
                </div>
                <div class="col-6 col-md-3">
                    <x-nb.select
                        name="status"
                        label="Status"
                        :options="[
                            '' => 'Keyword Aktif',
                            'found' => 'Ditemukan (#1–#30)',
                            'not_found_within_limit' => '30+ (Tidak ditemukan)',
                            'incomplete_check' => 'Belum diperiksa lengkap',
                            'failed' => 'Gagal diperiksa',
                            'unchecked' => 'Belum diperiksa',
                            'inactive' => 'Keyword Nonaktif',
                        ]"
                        :selected="$filters['status']"
                    />
                </div>
                <div class="col-12 col-md-2 d-flex gap-2">
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill" class="flex-grow-1">Filter</x-nb.button>
                    <x-nb.button :href="route('serp-ranking.index', ['tab' => $activeTab])" size="sm" icon="bi-arrow-counterclockwise">Reset</x-nb.button>
                </div>
            </form>
        </x-nb.card>

        {{-- Desktop & Tablet Compact Sticky Table --}}
        <div class="nb-card mb-4 d-none d-md-block">
            <div class="nb-table-toolbar d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold">
                    <i class="bi bi-trophy-fill me-1" aria-hidden="true"></i>
                    Organic Ranking — {{ $activeTab === 'all' ? 'Desktop & Mobile (Terpisah)' : ucfirst($activeTab) }} ({{ number_format($rows->total()) }} keyword)
                </span>
                <span class="small text-muted">10 hasil organik per halaman · Desktop &amp; Mobile tidak pernah dirata-ratakan</span>
            </div>

            <div class="table-responsive nb-sticky-table-wrap">
                <table class="table nb-table nb-table-compact mb-0">
                    <caption class="visually-hidden">Daftar Organic Ranking artikel per keyword</caption>
                    <thead>
                        <tr>
                            <th class="nb-col-keyword">Keyword</th>
                            <th>Artikel / URL</th>
                            @if ($activeTab !== 'mobile')
                                <th class="text-end nb-col-rank">Desktop</th>
                            @endif
                            @if ($activeTab !== 'desktop')
                                <th class="text-end nb-col-rank">Mobile</th>
                            @endif
                            <th class="text-center nb-col-page">Halaman</th>
                            <th class="text-center nb-col-date">Terakhir diperiksa</th>
                            <th class="text-end nb-col-actions">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @php
                                $kw = $row['keyword_model'];
                                $dRank = $row['desktop_ranking'];
                                $mRank = $row['mobile_ranking'];
                                $activeRank = $activeTab === 'mobile' ? $mRank : $dRank;
                                $pageDisplay = $activeTab === 'all'
                                    ? $row['combined_page_label']
                                    : $activeRank['page_short'];
                                $detailRoute = route('serp-ranking.show', [
                                    'managedKeyword' => $kw,
                                    'tab' => $activeTab === 'mobile' ? 'mobile' : 'desktop',
                                ]);
                            @endphp
                            <tr>
                                <td class="nb-col-keyword">
                                    <a href="{{ $detailRoute }}" class="fw-bold text-dark text-decoration-underline nb-clamp-2" title="{{ $kw->keyword }}">
                                        {{ $kw->keyword }}
                                    </a>
                                    @if (! $kw->is_active)
                                        <span class="nb-subtle-label mt-1">Nonaktif</span>
                                    @endif
                                </td>
                                <td class="nb-url-cell">
                                    @if ($row['primary_url'])
                                        @if ($row['primary_title'])
                                            <div class="fw-semibold small nb-clamp-2" title="{{ $row['primary_title'] }}">{{ $row['primary_title'] }}</div>
                                        @else
                                            <span class="nb-subtle-label">Judul belum tersedia</span>
                                        @endif
                                        <div class="small nb-clamp-2" title="{{ $row['primary_url'] }}">
                                            <a href="{{ $row['primary_url'] }}" target="_blank" rel="noopener noreferrer" class="text-muted text-decoration-underline">
                                                {{ $row['primary_url'] }}
                                            </a>
                                        </div>
                                    @else
                                        <span class="small text-muted">Belum ada URL tercatat</span>
                                    @endif
                                </td>
                                @if ($activeTab !== 'mobile')
                                    <td class="text-end">
                                        <span class="nb-rank-value" title="{{ $dRank['detail_note'] ?? $dRank['page_label'] }}">{{ $dRank['rank_display'] }}</span>
                                    </td>
                                @endif
                                @if ($activeTab !== 'desktop')
                                    <td class="text-end">
                                        <span class="nb-rank-value" title="{{ $mRank['detail_note'] ?? $mRank['page_label'] }}">{{ $mRank['rank_display'] }}</span>
                                    </td>
                                @endif
                                <td class="text-center">
                                    <x-nb.badge :variant="$activeTab === 'all' ? 'neutral' : $activeRank['badge_variant']">
                                        {{ $pageDisplay }}
                                    </x-nb.badge>
                                </td>
                                <td class="text-center small text-muted text-nowrap">
                                    {{ $row['checked_at'] ? $row['checked_at']->timezone($tz)->format('d M Y') : 'Belum diperiksa' }}
                                </td>
                                <td class="text-end nb-col-actions">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="{{ $row['google_search_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm" title="Periksa di Google Indonesia">
                                            <i class="bi bi-google" aria-hidden="true"></i>
                                            Periksa
                                        </a>
                                        <x-nb.button :href="$detailRoute" size="sm" variant="primary" icon="bi-eye">
                                            Detail
                                        </x-nb.button>
                                        @can('update', $kw)
                                            <div class="dropdown">
                                                <button class="btn-nb btn-nb-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Menu aksi {{ $kw->keyword }}">
                                                    <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end nb-dropdown">
                                                    <li>
                                                        <a class="dropdown-item" href="{{ route('serp-ranking.edit', $kw) }}">
                                                            <i class="bi bi-pencil me-2" aria-hidden="true"></i>Edit Keyword
                                                        </a>
                                                    </li>
                                                    <li>
                                                        <form method="POST" action="{{ route('serp-ranking.toggle-active', $kw) }}">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button type="submit" class="dropdown-item">
                                                                <i class="bi {{ $kw->is_active ? 'bi-pause-circle' : 'bi-play-circle' }} me-2" aria-hidden="true"></i>
                                                                {{ $kw->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                            </button>
                                                        </form>
                                                    </li>
                                                    @can('delete', $kw)
                                                        <li><hr class="dropdown-divider border-dark"></li>
                                                        <li>
                                                            <form method="POST" action="{{ route('serp-ranking.destroy', $kw) }}" onsubmit="return confirm('Hapus keyword dari daftar aktif? Histori observasi tetap aman di arsip.');">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="dropdown-item text-danger fw-bold">
                                                                    <i class="bi bi-trash me-2" aria-hidden="true"></i>Hapus
                                                                </button>
                                                            </form>
                                                        </li>
                                                    @endcan
                                                </ul>
                                            </div>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $activeTab === 'all' ? 7 : 6 }}" class="p-4">
                                    <x-nb.state
                                        variant="empty"
                                        icon="bi-trophy"
                                        title="Belum ada keyword SERP pada filter ini"
                                        description="Klik '+ Tambah Keyword' untuk mulai mengelola keyword dan mencatat Organic Ranking artikel."
                                    />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($rows->hasPages())
                <div class="nb-table-footer nb-pagination">{{ $rows->links() }}</div>
            @endif
        </div>

        {{-- Mobile Responsive Card List --}}
        <div class="d-md-none d-flex flex-column gap-3 mb-4">
            @forelse ($rows as $row)
                @php
                    $kw = $row['keyword_model'];
                    $dRank = $row['desktop_ranking'];
                    $mRank = $row['mobile_ranking'];
                    $detailRoute = route('serp-ranking.show', ['managedKeyword' => $kw, 'tab' => $activeTab === 'mobile' ? 'mobile' : 'desktop']);
                @endphp
                <div class="nb-card p-3">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <a href="{{ $detailRoute }}" class="fw-bold text-dark text-decoration-underline">{{ $kw->keyword }}</a>
                        <x-nb.badge variant="neutral">Hal {{ $row['combined_page_label'] }}</x-nb.badge>
                    </div>
                    @if ($row['primary_url'])
                        <div class="small mb-2">
                            @if ($row['primary_title'])
                                <div class="fw-semibold nb-clamp-2">{{ $row['primary_title'] }}</div>
                            @else
                                <span class="nb-subtle-label">Judul belum tersedia</span>
                            @endif
                            <div class="text-muted nb-clamp-2">{{ $row['primary_url'] }}</div>
                        </div>
                    @endif
                    <div class="row g-2 small mb-2">
                        <div class="col-6">
                            <div class="text-muted">Desktop</div>
                            <div class="nb-rank-value">{{ $dRank['rank_display'] }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted">Mobile</div>
                            <div class="nb-rank-value">{{ $mRank['rank_display'] }}</div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center gap-2 pt-2 border-top">
                        <span class="small text-muted">{{ $row['checked_at'] ? $row['checked_at']->timezone($tz)->format('d M Y') : 'Belum diperiksa' }}</span>
                        <div class="d-flex gap-1">
                            <a href="{{ $row['google_search_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                                <i class="bi bi-google" aria-hidden="true"></i>
                                Periksa
                            </a>
                            <x-nb.button :href="$detailRoute" size="sm" variant="primary" icon="bi-eye">Detail</x-nb.button>
                        </div>
                    </div>
                </div>
            @empty
                <x-nb.state variant="empty" icon="bi-trophy" title="Belum ada keyword SERP" description="Tambahkan keyword manual terlebih dahulu." />
            @endforelse

            @if ($rows->hasPages())
                <div class="nb-pagination">{{ $rows->links() }}</div>
            @endif
        </div>

    {{-- ====================================================================
         TAB: HISTORY (Strictly separated by Desktop / Mobile)
         ==================================================================== --}}
    @elseif ($activeTab === 'history')
        <x-nb.card class="mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('serp-ranking.index', ['tab' => 'history', 'device' => 'desktop']) }}" class="btn-nb btn-nb-sm {{ $histDevice === 'desktop' ? 'btn-nb-primary' : '' }}">
                        <i class="bi bi-laptop me-1" aria-hidden="true"></i>
                        Histori Desktop
                    </a>
                    <a href="{{ route('serp-ranking.index', ['tab' => 'history', 'device' => 'mobile']) }}" class="btn-nb btn-nb-sm {{ $histDevice === 'mobile' ? 'btn-nb-primary' : '' }}">
                        <i class="bi bi-phone me-1" aria-hidden="true"></i>
                        Histori Mobile
                    </a>
                </div>
                <x-nb.badge variant="info">Sumber: Hasil Observasi Manual (Terpisah per Perangkat)</x-nb.badge>
            </div>

            <form method="GET" action="{{ route('serp-ranking.index') }}" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="history">
                <input type="hidden" name="device" value="{{ $histDevice }}">
                <div class="col-12 col-md-5">
                    <x-nb.input name="q" label="Cari Keyword" :value="$filters['q']" placeholder="Filter keyword..." />
                </div>
                <div class="col-12 col-md-4">
                    <label for="hist_kw" class="form-label fw-bold small">Filter Keyword Spesifik</label>
                    <select id="hist_kw" name="keyword_id" class="form-select nb-input">
                        <option value="">Semua Keyword</option>
                        @foreach ($activeKeywords as $kwOpt)
                            <option value="{{ $kwOpt->id }}" @selected($filters['keyword_id'] === $kwOpt->id)>{{ $kwOpt->keyword }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill" class="flex-grow-1">Terapkan</x-nb.button>
                    <x-nb.button :href="route('serp-ranking.index', ['tab' => 'history', 'device' => $histDevice])" size="sm" icon="bi-arrow-counterclockwise">Reset</x-nb.button>
                </div>
            </form>
        </x-nb.card>

        <div class="nb-card mb-4">
            <div class="nb-table-toolbar">
                <span class="fw-bold">
                    <i class="bi {{ $histDevice === 'mobile' ? 'bi-phone' : 'bi-laptop' }} me-1" aria-hidden="true"></i>
                    Histori Observasi Manual — {{ ucfirst($histDevice) }} ({{ number_format($historyRows->total()) }} snapshot)
                </span>
            </div>
            <div class="table-responsive nb-sticky-table-wrap">
                <table class="table nb-table nb-table-compact mb-0">
                    <caption class="visually-hidden">Riwayat observasi manual SERP</caption>
                    <thead>
                        <tr>
                            <th>Waktu Periksa</th>
                            <th>Keyword</th>
                            <th>Artikel &amp; Organic Ranking (Per URL)</th>
                            <th>Status &amp; Catatan</th>
                            <th>Pencatat</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($historyRows as $entry)
                            @php
                                $snap = $entry['snapshot'];
                                $uList = $entry['urls'];
                            @endphp
                            <tr>
                                <td class="small text-nowrap">{{ $snap->checked_at?->timezone($tz)->format('d M Y H:i') }}</td>
                                <td>
                                    @if ($snap->managedKeyword)
                                        <a href="{{ route('serp-ranking.show', ['managedKeyword' => $snap->managedKeyword, 'tab' => $histDevice]) }}" class="fw-bold text-dark text-decoration-underline">
                                            {{ $snap->managedKeyword->keyword }}
                                        </a>
                                    @else
                                        <span class="text-muted">Keyword #{{ $snap->managed_keyword_id }}</span>
                                    @endif
                                </td>
                                <td class="nb-url-cell small">
                                    @forelse ($uList as $u)
                                        <div class="mb-1">
                                            <span class="fw-bold">#{{ $u['position'] }}</span>
                                            <x-nb.badge :variant="$u['change']['badge_variant']" class="ms-1">{{ $u['change']['label'] }}</x-nb.badge>
                                            <div class="nb-clamp-2" title="{{ $u['url'] }}">
                                                <a href="{{ $u['url'] }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline">{{ $u['url'] }}</a>
                                            </div>
                                        </div>
                                    @empty
                                        <span class="text-muted">{{ $snap->status->label() }}</span>
                                    @endforelse
                                </td>
                                <td class="small">
                                    <x-nb.badge :variant="$snap->status->badgeVariant()">{{ $snap->status->shortLabel() }}</x-nb.badge>
                                    @if ($snap->notes)
                                        <div class="text-muted mt-1">{{ $snap->notes }}</div>
                                    @endif
                                </td>
                                <td class="small text-muted text-nowrap">{{ $snap->recorder?->name ?? 'Sistem' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="p-4">
                                    <x-nb.state variant="empty" icon="bi-clock-history" :title="'Belum ada histori observasi manual untuk '.ucfirst($histDevice)" description="Catat observasi pertama melalui tombol 'Catat Organic Ranking' di atas." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($historyRows->hasPages())
                <div class="nb-table-footer nb-pagination">{{ $historyRows->links() }}</div>
            @endif
        </div>
    @endif

    {{-- Modal: Record Manual Organic Ranking --}}
    @can('sync', App\Models\ManagedKeyword::class)
        @if ($activeKeywords->isNotEmpty())
            <x-nb.modal id="recordManualSerpModal" title="Catat Organic Ranking Manual (Angka Bulat #1–#30)" size="lg">
                @include('keywords._manual_check_form', [
                    'activeKeywords' => $activeKeywords,
                    'selectedKeywordId' => $filters['keyword_id'] ?? $activeKeywords->first()?->id,
                    'defaultTargetUrl' => $activeKeywords->firstWhere('id', $filters['keyword_id'])?->target_url ?? $activeKeywords->first()?->target_url,
                    'defaultDevice' => in_array($activeTab, ['desktop', 'mobile'], true) ? $activeTab : 'desktop',
                    'redirectTo' => 'serp_index',
                ])
            </x-nb.modal>
        @endif
    @endcan
@endsection
