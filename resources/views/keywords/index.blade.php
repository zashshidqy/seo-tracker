@extends('layouts.app')

@section('title', 'Keyword Monitor (Beta)')
@section('breadcrumb', 'SEO TRACKER / Monitoring / Keyword Monitor')
@section('page_title', 'Keyword Monitor')

@php
    $connected = (bool) ($overview['connected'] ?? false);
    $propertyUrl = $overview['property_url'] ?? null;
    $stats = $overview['stats'];
    $keywords = $overview['keywords'];
    $latestSync = $overview['latest_sync'];
    $activeSync = $overview['active_sync'];
    $recentSyncs = $overview['recent_syncs'];
    $latestDataDate = $overview['latest_data_date'];
    $hasData = (bool) ($overview['has_data'] ?? false);
@endphp

@section('content')
    @if (isset($serpOverview))
        @include('keywords._serp_section')
    @endif

    {{-- Header Card — Google Search Console (Terpisah) --}}
    <x-nb.card :accent="true" class="mb-4">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="h5 fw-bold mb-0">Keyword Monitor — Google Search Console</h2>
                    <x-nb.badge variant="warning" icon="bi-flask-fill">BETA</x-nb.badge>
                    <x-nb.badge variant="info">Terpisah dari SERP Ranking</x-nb.badge>
                    @if ($connected)
                        <x-nb.badge variant="pass" icon="bi-google">GSC Terhubung</x-nb.badge>
                    @else
                        <x-nb.badge variant="fail" icon="bi-plug">GSC Belum Terhubung</x-nb.badge>
                    @endif
                </div>
                <p class="small text-muted mb-2">
                    Pantau keyword yang mendatangkan pengunjung dari Google, posisi rata-rata, dan artikel yang muncul pada hasil pencarian.
                </p>
                <div class="d-flex flex-wrap gap-3 small">
                    @if ($propertyUrl)
                        <span>Properti: <strong class="text-break">{{ $propertyUrl }}</strong></span>
                    @endif
                    <span>
                        Sinkronisasi terakhir:
                        <strong>{{ $latestSync?->finished_at?->format('d M Y H:i') ?? ($latestSync ? $latestSync->statusLabelIndonesian() : 'Belum pernah') }}</strong>
                    </span>
                    <span>
                        Tanggal data terbaru:
                        <strong>{{ $latestDataDate ?: 'Belum tersedia' }}</strong>
                    </span>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                @if (! $connected)
                    @can('connect', App\Models\GscConnection::class)
                        <x-nb.button :href="route('google.connection.show')" variant="primary" icon="bi-google">
                            Hubungkan Google Search Console
                        </x-nb.button>
                    @endcan
                @else
                    @can('sync', App\Models\GscConnection::class)
                        <form method="POST" action="{{ route('keywords.sync') }}" data-submit-lock>
                            @csrf
                            <x-nb.button
                                type="submit"
                                variant="primary"
                                icon="bi-arrow-clockwise"
                                :disabled="$activeSync !== null"
                                loading-text="Memulai sinkronisasi..."
                            >
                                {{ $activeSync !== null ? 'Sinkronisasi Berjalan...' : 'Update Sekarang' }}
                            </x-nb.button>
                        </form>
                    @endcan
                @endif
            </div>
        </div>

        <div class="small text-muted border-top pt-2 mt-3">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            Posisi merupakan <strong>average position</strong> dari Google Search Console. Hasil pencarian aktual dapat berbeda berdasarkan lokasi, perangkat, waktu, dan konteks pencarian.
            <span class="d-block mt-1">
                <strong>Posisi Website</strong> dihitung dari query GSC tingkat properti (<code>query, date</code>), sedangkan <strong>Posisi Artikel</strong> diambil terpisah dari kombinasi <code>query, page, date</code> (sebagian data detail halaman dapat dibatasi oleh Google Search Console).
                Sinkronisasi otomatis dijadwalkan setiap <strong>Senin pukul 03:00 {{ config('app.timezone') }}</strong>.
            </span>
        </div>
    </x-nb.card>

    {{-- Live Async Sync Polling State --}}
    @if ($activeSync !== null)
        <x-nb.state
            variant="loading"
            :title="'Sinkronisasi Keyword Monitor #'.$activeSync->id.' — '.$activeSync->statusLabelIndonesian()"
            description="Mengambil kombinasi dimensi query, page, dan date dari Google Search Console API melalui queue worker. Halaman akan memperbarui otomatis setelah selesai."
            class="mb-4"
            data-job-poll-url="{{ route('keywords.sync.status', $activeSync) }}"
        >
            <x-slot:actions>
                <a href="{{ route('keywords.index') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                    <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                    Muat Ulang Status
                </a>
            </x-slot:actions>
        </x-nb.state>
    @endif

    {{-- Latest Sync Error Alert (preserves old data below) --}}
    @if ($latestSync !== null && $latestSync->status?->value === 'failed')
        <x-nb.alert variant="fail" title="Sinkronisasi Terbaru Gagal ({{ $latestSync->finished_at?->format('d M Y H:i') ?? $latestSync->created_at?->format('d M Y H:i') }})" class="mb-4">
            {{ $latestSync->error_message ?: 'Terjadi kesalahan saat mengambil data dari Google Search Console.' }}
            Data histori sebelumnya tetap dipertahankan di bawah.
        </x-nb.alert>
    @endif

    @if ($dateFilterError)
        <x-nb.alert variant="warning" title="Rentang Tanggal Tidak Valid" class="mb-4">
            {{ $dateFilterError }}
        </x-nb.alert>
    @endif

    @if (! $connected)
        <x-nb.state
            variant="empty"
            icon="bi-google"
            title="Google Search Console Belum Terhubung"
            description="Keyword Monitor mengambil data query dan posisi rata-rata langsung dari Google Search Console API. Hubungkan akun Google dan pilih properti aktif terlebih dahulu."
            class="mb-4"
        >
            @can('connect', App\Models\GscConnection::class)
                <x-slot:actions>
                    <x-nb.button :href="route('google.connection.show')" variant="primary" icon="bi-google">
                        Buka Google Connection
                    </x-nb.button>
                </x-slot:actions>
            @endcan
        </x-nb.state>
    @else
        {{-- 5 Summary Metric Cards --}}
        <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-xl-5 g-3 mb-4">
            <div class="col">
                <x-nb.metric-card
                    label="Total Keyword"
                    :value="number_format($stats['total_keywords'])"
                    icon="bi-key-fill"
                    accent="primary"
                    meta="Keyword unik pada periode aktif"
                    source="GSC API"
                />
            </div>
            <div class="col">
                <x-nb.metric-card
                    label="Keyword Halaman 1"
                    :value="number_format($stats['page_1'])"
                    icon="bi-trophy-fill"
                    accent="support"
                    meta="Posisi rata-rata 1–10"
                    source="Halaman 1"
                />
            </div>
            <div class="col">
                <x-nb.metric-card
                    label="Keyword Halaman 2"
                    :value="number_format($stats['page_2'])"
                    icon="bi-2-circle-fill"
                    meta="Posisi rata-rata 11–20"
                    source="Halaman 2"
                />
            </div>
            <div class="col">
                <x-nb.metric-card
                    label="Keyword Halaman 3"
                    :value="number_format($stats['page_3'])"
                    icon="bi-3-circle-fill"
                    accent="secondary"
                    meta="Posisi rata-rata 21–30"
                    source="Halaman 3"
                />
            </div>
            <div class="col">
                <x-nb.metric-card
                    label="Keyword 30+"
                    :value="number_format($stats['page_30_plus'])"
                    icon="bi-three-dots"
                    meta="Posisi rata-rata di atas 30"
                    source="30+"
                />
            </div>
        </div>

        {{-- Main Keyword Table --}}
        <x-nb.table caption="Daftar keyword Google Search Console, posisi rata-rata, halaman Google, dan artikel terkait" class="mb-4">
            <x-slot:toolbar>
                <form method="GET" action="{{ route('keywords.index') }}" class="row g-2 align-items-end">
                    <div class="col-12 col-md-3">
                        <label for="q" class="nb-label mb-1">Cari Keyword</label>
                        <input
                            id="q"
                            type="search"
                            name="q"
                            value="{{ $filters['q'] }}"
                            class="form-control nb-input"
                            placeholder="Cari search query..."
                        >
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="page_filter" class="nb-label mb-1">Halaman Google</label>
                        <select id="page_filter" name="page_filter" class="form-select nb-input">
                            <option value="">Semua Halaman</option>
                            <option value="page_1" @selected($filters['page_filter'] === 'page_1')>Halaman 1 (1–10)</option>
                            <option value="page_2" @selected($filters['page_filter'] === 'page_2')>Halaman 2 (11–20)</option>
                            <option value="page_3" @selected($filters['page_filter'] === 'page_3')>Halaman 3 (21–30)</option>
                            <option value="page_30_plus" @selected($filters['page_filter'] === 'page_30_plus')>30+ (&gt; 30)</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="sort" class="nb-label mb-1">Urutkan</label>
                        <select id="sort" name="sort" class="form-select nb-input">
                            <option value="impressions_desc" @selected($filters['sort'] === 'impressions_desc')>Impressions Tertinggi</option>
                            <option value="clicks_desc" @selected($filters['sort'] === 'clicks_desc')>Clicks Tertinggi</option>
                            <option value="rank_asc" @selected($filters['sort'] === 'rank_asc')>Ranking Terbaik (1 → 30+)</option>
                            <option value="rank_desc" @selected($filters['sort'] === 'rank_desc')>Ranking Terendah (30+ → 1)</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="start_date" class="nb-label mb-1">Dari Tanggal</label>
                        <input
                            id="start_date"
                            type="date"
                            name="start_date"
                            value="{{ $filters['start_date'] ?: ($overview['active_start_date'] ?? '') }}"
                            class="form-control nb-input"
                        >
                    </div>
                    <div class="col-6 col-md-2">
                        <label for="end_date" class="nb-label mb-1">Sampai Tanggal</label>
                        <input
                            id="end_date"
                            type="date"
                            name="end_date"
                            value="{{ $filters['end_date'] ?: ($overview['active_end_date'] ?? '') }}"
                            class="form-control nb-input"
                        >
                    </div>
                    <div class="col-12 col-md-1 d-flex gap-1">
                        <x-nb.button type="submit" variant="primary" class="w-100" icon="bi-funnel-fill" title="Terapkan filter">
                            <span class="d-md-none">Filter</span>
                        </x-nb.button>
                    </div>
                </form>

                @if ($overview['active_start_date'] && $overview['active_end_date'])
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small text-muted mt-2 pt-2 border-top">
                        <div>
                            Periode aktif: <strong>{{ $overview['active_start_date'] }}</strong> s/d <strong>{{ $overview['active_end_date'] }}</strong>
                            @if ($overview['previous_start_date'] && $overview['previous_end_date'])
                                · Pembanding: <strong>{{ $overview['previous_start_date'] }}</strong> s/d <strong>{{ $overview['previous_end_date'] }}</strong>
                            @endif
                        </div>
                        @if ($filters['q'] !== '' || $filters['page_filter'] !== '' || $filters['start_date'] !== '' || $filters['end_date'] !== '' || $filters['sort'] !== 'impressions_desc')
                            <a href="{{ route('keywords.index') }}" class="fw-bold text-decoration-underline text-dark">Reset Filter</a>
                        @endif
                    </div>
                @endif
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th>Keyword</th>
                    <th>Posisi Website</th>
                    <th>Halaman</th>
                    <th>Artikel &amp; Posisi Artikel</th>
                    <th class="text-end">Clicks</th>
                    <th class="text-end">Impressions</th>
                    <th class="text-end">CTR</th>
                    <th>Perubahan</th>
                    <th>Terakhir Diperbarui</th>
                </tr>
            </x-slot:head>

            @forelse ($keywords as $item)
                @php
                    $ranking = $item['ranking'];
                    $change = $item['change'];
                    $primaryPage = $item['primary_page'];
                    $detailUrl = route('keywords.show', array_filter([
                        'queryHash' => $item['query_hash'],
                        'start_date' => $filters['start_date'] ?: null,
                        'end_date' => $filters['end_date'] ?: null,
                    ]));
                @endphp
                <tr>
                    <td>
                        <a href="{{ $detailUrl }}" class="fw-bold text-decoration-underline text-dark">
                            {{ $item['query'] }}
                        </a>
                    </td>
                    <td>
                        <div class="fw-bold">
                            @if ($ranking['raw_position'] !== null)
                                {{ $ranking['position_display'] }}
                                <span class="small fw-normal text-muted">({{ $ranking['approx_rank_display'] }})</span>
                            @else
                                Tidak tersedia
                            @endif
                        </div>
                        <div class="small text-muted">
                            Periode {{ $overview['active_start_date'] }} s/d {{ $overview['active_end_date'] }}
                        </div>
                    </td>
                    <td>
                        <x-nb.badge :variant="$ranking['badge_variant']">
                            {{ $ranking['page_label'] }}
                        </x-nb.badge>
                    </td>
                    <td>
                        @if ($primaryPage)
                            <div class="fw-semibold text-break">
                                <a href="{{ $primaryPage['page_url'] }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline">
                                    {{ $primaryPage['page_title'] ?: $primaryPage['page_url'] }}
                                    <i class="bi bi-box-arrow-up-right small ms-1" aria-hidden="true"></i>
                                </a>
                            </div>
                            @if ($primaryPage['page_title'])
                                <div class="small text-muted text-break">{{ \Illuminate\Support\Str::limit($primaryPage['page_url'], 65) }}</div>
                            @else
                                <div class="small text-muted">Judul artikel tidak tersedia</div>
                            @endif
                            <div class="small text-muted mt-1">
                                Posisi Artikel:
                                <strong>{{ $primaryPage['ranking']['raw_position'] !== null ? $primaryPage['ranking']['position_display'] : 'Tidak tersedia' }}</strong>
                                ({{ $primaryPage['ranking']['page_label'] }})
                            </div>
                            @if ($item['articles_count'] > 1)
                                <div class="mt-1">
                                    <a href="{{ $detailUrl }}" class="text-decoration-none">
                                        <x-nb.badge variant="info">+{{ $item['articles_count'] - 1 }} artikel lainnya</x-nb.badge>
                                    </a>
                                </div>
                            @endif
                        @else
                            <span class="small text-muted">URL artikel tidak dikembalikan GSC</span>
                        @endif
                    </td>
                    <td class="text-end fw-bold">{{ number_format($item['clicks']) }}</td>
                    <td class="text-end">{{ number_format($item['impressions']) }}</td>
                    <td class="text-end">{{ number_format($item['ctr'] * 100, 2) }}%</td>
                    <td>
                        <x-nb.badge :variant="$change['badge_variant']">
                            {{ $change['label'] }}
                        </x-nb.badge>
                    </td>
                    <td class="small text-muted">{{ $item['last_data_date'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="p-4">
                        @if (! $hasData)
                            <x-nb.state
                                variant="empty"
                                icon="bi-binoculars"
                                title="Belum Ada Data Keyword Monitor"
                                description="Klik tombol Update Sekarang di atas untuk menarik data query, posisi rata-rata, dan halaman dari Google Search Console API."
                            />
                        @else
                            <x-nb.state
                                variant="empty"
                                icon="bi-funnel"
                                title="Tidak Ada Keyword yang Cocok dengan Filter"
                                description="Coba ubah kata kunci pencarian, pilihan halaman Google, atau rentang tanggal."
                            />
                        @endif
                    </td>
                </tr>
            @endforelse

            @if ($keywords->hasPages())
                <x-slot:pagination>
                    {{ $keywords->links('pagination::bootstrap-5') }}
                </x-slot:pagination>
            @endif
        </x-nb.table>

        {{-- Recent Sync History --}}
        <x-nb.table caption="Histori sinkronisasi Keyword Monitor terbaru">
            <x-slot:toolbar>
                <div class="fw-bold">Histori Sinkronisasi Terbaru ({{ $recentSyncs->count() }})</div>
            </x-slot:toolbar>

            <x-slot:head>
                <tr>
                    <th>ID &amp; Tipe</th>
                    <th>Status</th>
                    <th>Periode Data</th>
                    <th>Data Terbaru</th>
                    <th class="text-end">Keyword / Halaman</th>
                    <th>Waktu</th>
                    <th>Catatan</th>
                </tr>
            </x-slot:head>

            @forelse ($recentSyncs as $run)
                @php
                    $runVariant = match ($run->status?->value) {
                        'completed' => 'pass',
                        'failed' => 'fail',
                        'running' => 'info',
                        default => 'warning',
                    };
                @endphp
                <tr>
                    <td>
                        <div class="fw-bold">#{{ $run->id }}</div>
                        <div class="small text-muted">{{ $run->syncTypeLabel() }}</div>
                    </td>
                    <td>
                        <x-nb.badge :variant="$runVariant">{{ $run->statusLabelIndonesian() }}</x-nb.badge>
                    </td>
                    <td class="small">
                        {{ $run->start_date?->toDateString() }} s/d {{ $run->end_date?->toDateString() }}
                    </td>
                    <td class="small">
                        {{ $run->latest_data_date?->toDateString() ?? '—' }}
                    </td>
                    <td class="text-end small fw-semibold">
                        {{ number_format($run->keywords_processed) }} kw / {{ number_format($run->pages_processed) }} hal
                    </td>
                    <td class="small text-muted">
                        {{ $run->finished_at?->format('d M Y H:i') ?? $run->created_at?->format('d M Y H:i') }}
                    </td>
                    <td class="small">
                        @if ($run->error_message)
                            <span class="text-danger fw-semibold">{{ $run->error_message }}</span>
                        @else
                            <div class="text-muted">
                                {{ number_format($run->rows_received) }} baris · {{ $run->requests_count }} req · {{ $run->search_type ?? 'web' }}
                                @if ($run->duration_ms !== null)
                                    · {{ number_format($run->duration_ms) }}ms
                                @endif
                            </div>
                            @if (auth()->user()?->isAdmin())
                                <div class="text-muted">
                                    Simpan: {{ number_format($run->rows_saved) }} · Update: {{ number_format($run->rows_updated) }} · Duplikat dicegah: {{ number_format($run->duplicates_prevented) }}
                                    @if (! $run->fetch_completed && $run->status?->value === 'completed')
                                        <span class="text-warning fw-semibold">(batas halaman API tercapai)</span>
                                    @endif
                                </div>
                            @endif
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="p-3 text-center text-muted small">
                        Belum ada histori sinkronisasi Keyword Monitor.
                    </td>
                </tr>
            @endforelse
        </x-nb.table>
    @endif
@endsection
