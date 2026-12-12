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
            'label' => 'Bandingkan Desktop vs Mobile',
            'icon' => 'bi-layout-split',
            'href' => route('serp-ranking.index', ['tab' => 'compare']),
            'active' => $activeTab === 'compare',
            'count' => null,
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
        title="SERP Ranking"
        description="Kelola keyword dan catat posisi organik artikel website pada hasil pencarian Google."
        badge="BETA"
        badge-variant="warning"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="pass" icon="bi-cash-stack">Gratis (Rp0 · Observasi Manual)</x-nb.badge>
            <x-nb.badge variant="info">Indonesia Umum · id · Maks. 30 Hasil Organik</x-nb.badge>
        </x-slot:badges>

        <x-slot:meta>
            <span>
                Terakhir observasi Desktop:
                <strong class="text-dark">{{ $summary['desktop_last_checked'] ? \Carbon\CarbonImmutable::parse($summary['desktop_last_checked'])->timezone($tz)->format('d M Y H:i') : 'Belum pernah' }}</strong>
            </span>
            <span>
                Terakhir observasi Mobile:
                <strong class="text-dark">{{ $summary['mobile_last_checked'] ? \Carbon\CarbonImmutable::parse($summary['mobile_last_checked'])->timezone($tz)->format('d M Y H:i') : 'Belum pernah' }}</strong>
            </span>
            <span>
                Terakhir sinkronisasi GSC (terpisah):
                <strong class="text-dark">{{ $summary['gsc_last_sync'] ? \Carbon\CarbonImmutable::parse($summary['gsc_last_sync'])->timezone($tz)->format('d M Y H:i') : 'Belum pernah' }}</strong>
            </span>
        </x-slot:meta>

        <x-slot:actions>
            @can('sync', App\Models\ManagedKeyword::class)
                @if ($activeKeywords->isNotEmpty())
                    <button type="button" class="btn-nb btn-nb-sm" data-bs-toggle="modal" data-bs-target="#recordManualSerpModal">
                        <i class="bi bi-clipboard-check-fill" aria-hidden="true"></i>
                        Catat Posisi Manual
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

    @if ($summary['needs_manual_reminder'])
        <x-nb.alert variant="warning" title="Pengingat Pemeriksaan SERP Manual" class="mb-4">
            Observasi posisi SERP terakhir sudah lebih dari 7 hari lalu atau belum pernah dicatat. Sinkronisasi Google Search Console <strong>tidak otomatis memperbarui posisi SERP</strong> — gunakan tombol <strong>Periksa di Google</strong> lalu catat posisi organik (angka bulat 1–30).
        </x-nb.alert>
    @endif

    @if ($errors->any())
        <x-nb.alert variant="fail" title="Periksa Input Pencatatan SERP" class="mb-4">
            <ul class="mb-0 ps-3 small">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </x-nb.alert>
    @endif

    {{-- Summary Stats --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card label="Keyword Aktif" :value="number_format($summary['total_active'])" :meta="'Total terdaftar: '.$summary['total_all']" icon="bi-tags-fill" source="Manual" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card label="Ditemukan Desktop" :value="number_format($summary['found_desktop'])" meta="Posisi organik 1–30" icon="bi-laptop" source="Desktop" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card label="Ditemukan Mobile" :value="number_format($summary['found_mobile'])" meta="Posisi organik 1–30" icon="bi-phone" source="Mobile" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card label="Halaman 1 (#1–#10)" :value="number_format($summary['page_1'])" :meta="'Tab '.($activeTab === 'mobile' ? 'Mobile' : 'Desktop')" icon="bi-award-fill" source="Observasi" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card label="Hal 2 / Hal 3" :value="$summary['page_2'].' / '.$summary['page_3']" meta="#11–#20 · #21–#30" icon="bi-layers-fill" source="Observasi" />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card label="Belum / Tdk Ditemukan" :value="$summary['unchecked'].' / '.$summary['not_found']" :meta="'Belum: '.$summary['unchecked'].' · Tdk ada: '.$summary['not_found']" icon="bi-hourglass-split" source="Observasi" />
        </div>
    </div>

    {{-- Organic Counting Guidance --}}
    <x-nb.alert variant="info" title="Aturan Pencatatan Posisi Organik (Angka Bulat 1–30 · Tanpa API Berbayar)" class="mb-4">
        Hitung <strong>hanya hasil organik standar</strong> urutan #1 sampai #30 (jangan hitung Iklan/Sponsored, People Also Ask, Knowledge Panel, atau Related Searches).
        Posisi setiap artikel dicatat sebagai <strong>integer bulat</strong> terpisah dari GSC Average Position. Pengaturan <strong>Indonesia umum</strong> bukan jaminan urutan identik di setiap kota.
    </x-nb.alert>

    {{-- ====================================================================
         TAB: DESKTOP OR MOBILE
         ==================================================================== --}}
    @if (in_array($activeTab, ['desktop', 'mobile'], true))
        <x-nb.card class="mb-4" :title="'Filter Keyword — '.ucfirst($activeTab)">
            <form method="GET" action="{{ route('serp-ranking.index') }}" class="row g-3 align-items-end">
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                <div class="col-12 col-md-4">
                    <x-nb.input name="q" label="Cari Keyword" :value="$filters['q']" placeholder="Ketik keyword..." />
                </div>
                <div class="col-6 col-md-3">
                    <x-nb.select
                        name="page_filter"
                        label="Halaman Organik"
                        :options="[
                            '' => 'Semua Halaman',
                            'page_1' => 'Halaman 1 (#1–#10)',
                            'page_2' => 'Halaman 2 (#11–#20)',
                            'page_3' => 'Halaman 3 (#21–#30)',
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
                            'found' => 'Ditemukan (1–30)',
                            'not_found_within_limit' => 'Tidak ditemukan (30 hasil)',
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

        <x-nb.table :caption="'Daftar SERP Ranking '.ucfirst($activeTab)">
            <x-slot:toolbar>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="fw-bold">
                        <i class="bi {{ $activeTab === 'mobile' ? 'bi-phone' : 'bi-laptop' }} me-1" aria-hidden="true"></i>
                        Observasi Manual — {{ ucfirst($activeTab) }} ({{ number_format($rows->total()) }} keyword)
                    </span>
                    <x-nb.badge variant="info">Hasil Observasi Manual (Terpisah dari Mobile/Desktop lain)</x-nb.badge>
                </div>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th>Keyword &amp; Target URL</th>
                    <th>Artikel Ditemukan &amp; Posisi Artikel</th>
                    <th>Halaman</th>
                    <th>Perubahan</th>
                    <th>Terakhir Diperiksa</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </x-slot:head>

            @forelse ($rows as $row)
                @php
                    $kw = $row['keyword_model'];
                    $r = $row['ranking'];
                    $ch = $row['change'];
                    $urls = $row['urls'];
                    $latest = $row['latest_snapshot'];
                @endphp
                <tr>
                    <td>
                        <a href="{{ route('serp-ranking.show', ['managedKeyword' => $kw, 'tab' => $activeTab]) }}" class="fw-bold text-dark text-decoration-underline">
                            {{ $kw->keyword }}
                        </a>
                        @if (! $kw->is_active)
                            <x-nb.badge variant="neutral" class="ms-1">Nonaktif</x-nb.badge>
                        @endif
                        @if ($kw->target_url)
                            <div class="small text-muted mt-1 text-break">
                                Target URL:
                                @if ($latest === null)
                                    <span>Belum diperiksa</span>
                                @elseif ($latest->target_url_found && $latest->target_url_rank !== null)
                                    <strong class="text-dark">#{{ $latest->target_url_rank }}</strong>
                                @else
                                    <span>Tidak ditemukan dalam 30 hasil</span>
                                @endif
                            </div>
                        @endif
                    </td>
                    <td class="nb-url-cell">
                        @if ($urls !== [])
                            @foreach ($urls as $u)
                                <div class="mb-1">
                                    <span class="fw-bold">#{{ $u['position'] }}</span> —
                                    <span class="small fw-semibold">{{ $u['article_title'] ?: ($u['title'] !== '' ? $u['title'] : 'Judul belum tersedia') }}</span>
                                    @if ($u['is_target'])
                                        <x-nb.badge variant="info">Target</x-nb.badge>
                                    @endif
                                    <div class="small">
                                        <a href="{{ $u['url'] }}" target="_blank" rel="noopener noreferrer" class="text-muted text-decoration-underline">
                                            {{ \Illuminate\Support\Str::limit($u['url'], 55) }}
                                        </a>
                                    </div>
                                </div>
                            @endforeach
                        @else
                            <span class="small text-muted">{{ $r['detail_note'] ?? 'Belum diperiksa' }}</span>
                        @endif
                    </td>
                    <td><x-nb.badge :variant="$r['badge_variant']">{{ $r['page_label'] }}</x-nb.badge></td>
                    <td><x-nb.badge :variant="$ch['badge_variant']">{{ $ch['label'] }}</x-nb.badge></td>
                    <td class="small text-muted">
                        {{ $row['checked_at'] ? $row['checked_at']->timezone($tz)->format('d M Y H:i') : 'Belum diperiksa' }}
                    </td>
                    <td><x-nb.badge :variant="$r['badge_variant']">{{ $r['status_label'] }}</x-nb.badge></td>
                    <td class="text-end">
                        <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                            <a href="{{ $row['google_search_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                                <i class="bi bi-google" aria-hidden="true"></i>
                                Periksa di Google
                            </a>
                            <x-nb.button :href="route('serp-ranking.show', ['managedKeyword' => $kw, 'tab' => $activeTab])" size="sm" variant="primary" icon="bi-eye">
                                Detail &amp; Catat
                            </x-nb.button>
                            @can('update', $kw)
                                <x-nb.button :href="route('serp-ranking.edit', $kw)" size="sm" icon="bi-pencil">Edit</x-nb.button>
                                <form method="POST" action="{{ route('serp-ranking.toggle-active', $kw) }}">
                                    @csrf
                                    @method('PATCH')
                                    <x-nb.button type="submit" size="sm" :icon="$kw->is_active ? 'bi-pause-circle' : 'bi-play-circle'">
                                        {{ $kw->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </x-nb.button>
                                </form>
                            @endcan
                            @can('delete', $kw)
                                <form method="POST" action="{{ route('serp-ranking.destroy', $kw) }}" onsubmit="return confirm('Hapus keyword ini dari daftar aktif? Histori observasi manual tetap disimpan di arsip.');">
                                    @csrf
                                    @method('DELETE')
                                    <x-nb.button type="submit" size="sm" variant="danger" icon="bi-trash">Hapus</x-nb.button>
                                </form>
                            @endcan
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="p-4">
                        <x-nb.state
                            variant="empty"
                            icon="bi-trophy"
                            title="Belum ada keyword SERP pada filter ini"
                            description="Klik '+ Tambah Keyword' untuk mulai mengelola keyword dan mencatat posisi organik artikel di Google."
                        />
                    </td>
                </tr>
            @endforelse

            @if ($rows->hasPages())
                <x-slot:pagination>{{ $rows->links() }}</x-slot:pagination>
            @endif
        </x-nb.table>

    {{-- ====================================================================
         TAB: COMPARE DESKTOP VS MOBILE (Side-by-side only, never averaged)
         ==================================================================== --}}
    @elseif ($activeTab === 'compare')
        <x-nb.table caption="Perbandingan SERP Ranking Desktop vs Mobile">
            <x-slot:toolbar>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span class="fw-bold">
                        <i class="bi bi-layout-split me-1" aria-hidden="true"></i>
                        Komparasi Desktop vs Mobile (Tanpa Menggabungkan Data)
                    </span>
                    <span class="small text-muted">Menampilkan posisi observasi manual Desktop &amp; Mobile berdampingan tanpa merata-ratakan.</span>
                </div>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th>Keyword</th>
                    <th>Desktop (Manual)</th>
                    <th>Mobile (Manual)</th>
                    <th>Komparasi</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </x-slot:head>

            @forelse ($rows as $row)
                @php
                    $kw = $row['keyword_model'];
                @endphp
                <tr>
                    <td>
                        <a href="{{ route('serp-ranking.show', ['managedKeyword' => $kw, 'tab' => 'compare']) }}" class="fw-bold text-dark text-decoration-underline">
                            {{ $kw->keyword }}
                        </a>
                    </td>
                    <td>
                        <div class="fw-bold">{{ $row['desktop_ranking']['rank_display'] }}</div>
                        <div class="small text-muted">{{ $row['desktop_ranking']['page_label'] }}</div>
                    </td>
                    <td>
                        <div class="fw-bold">{{ $row['mobile_ranking']['rank_display'] }}</div>
                        <div class="small text-muted">{{ $row['mobile_ranking']['page_label'] }}</div>
                    </td>
                    <td><x-nb.badge :variant="$row['comparison']['badge_variant']">{{ $row['comparison']['label'] }}</x-nb.badge></td>
                    <td class="text-end">
                        <x-nb.button :href="route('serp-ranking.show', ['managedKeyword' => $kw, 'tab' => 'compare'])" size="sm" icon="bi-eye">
                            Detail
                        </x-nb.button>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="p-4">
                        <x-nb.state variant="empty" icon="bi-layout-split" title="Belum ada keyword untuk dibandingkan" description="Tambahkan keyword terlebih dahulu untuk membandingkan observasi Desktop dan Mobile." />
                    </td>
                </tr>
            @endforelse

            @if ($rows->hasPages())
                <x-slot:pagination>{{ $rows->links() }}</x-slot:pagination>
            @endif
        </x-nb.table>

    {{-- ====================================================================
         TAB: HISTORY (Strictly separated by Desktop / Mobile)
         ==================================================================== --}}
    @elseif ($activeTab === 'history')
        <x-nb.card class="mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
                <div class="d-flex flex-wrap gap-2">
                    <a
                        href="{{ route('serp-ranking.index', ['tab' => 'history', 'device' => 'desktop']) }}"
                        class="btn-nb btn-nb-sm {{ $histDevice === 'desktop' ? 'btn-nb-primary' : '' }}"
                    >
                        <i class="bi bi-laptop me-1" aria-hidden="true"></i>
                        Histori Desktop
                    </a>
                    <a
                        href="{{ route('serp-ranking.index', ['tab' => 'history', 'device' => 'mobile']) }}"
                        class="btn-nb btn-nb-sm {{ $histDevice === 'mobile' ? 'btn-nb-primary' : '' }}"
                    >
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

        <x-nb.table :caption="'Riwayat Observasi Manual — '.ucfirst($histDevice)">
            <x-slot:toolbar>
                <span class="fw-bold">
                    <i class="bi {{ $histDevice === 'mobile' ? 'bi-phone' : 'bi-laptop' }} me-1" aria-hidden="true"></i>
                    Histori Observasi Manual — {{ ucfirst($histDevice) }} ({{ number_format($historyRows->total()) }} snapshot)
                </span>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th>Waktu Periksa</th>
                    <th>Keyword</th>
                    <th>Artikel &amp; Posisi (Per URL)</th>
                    <th>Status &amp; Catatan</th>
                    <th>Pencatat</th>
                </tr>
            </x-slot:head>

            @forelse ($historyRows as $entry)
                @php
                    $snap = $entry['snapshot'];
                    $uList = $entry['urls'];
                @endphp
                <tr>
                    <td class="small">{{ $snap->checked_at?->timezone($tz)->format('d M Y H:i') }}</td>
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
                                <strong>#{{ $u['position'] }}</strong>
                                <x-nb.badge :variant="$u['change']['badge_variant']" class="ms-1">{{ $u['change']['label'] }}</x-nb.badge>
                                <div>
                                    <a href="{{ $u['url'] }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline">{{ \Illuminate\Support\Str::limit($u['url'], 55) }}</a>
                                </div>
                            </div>
                        @empty
                            <span class="text-muted">Tidak ditemukan dalam 30 hasil</span>
                        @endforelse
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
                    <td colspan="5" class="p-4">
                        <x-nb.state
                            variant="empty"
                            icon="bi-clock-history"
                            :title="'Belum ada histori observasi manual untuk '.ucfirst($histDevice)"
                            description="Catat observasi pertama melalui tombol 'Catat Posisi Manual' di atas."
                        />
                    </td>
                </tr>
            @endforelse

            @if ($historyRows->hasPages())
                <x-slot:pagination>{{ $historyRows->links() }}</x-slot:pagination>
            @endif
        </x-nb.table>
    @endif

    {{-- Modal: Record Manual SERP Observation --}}
    @can('sync', App\Models\ManagedKeyword::class)
        @if ($activeKeywords->isNotEmpty())
            <x-nb.modal id="recordManualSerpModal" title="Catat Hasil Observasi Manual (Angka Bulat 1–30)" size="lg">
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
