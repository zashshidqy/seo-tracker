@php
    $serpProvider = $serpOverview['provider'];
    $serpUsage = $serpOverview['usage'];
    $serpSummary = $serpOverview['summary'];
    $serpTab = $serpOverview['active_tab'];
    $serpRows = $serpOverview['rows'];
    $serpActiveSync = $serpOverview['active_sync'];
    $serpRecentSyncs = $serpOverview['recent_syncs'];
    $tz = config('app.timezone');
@endphp

<div class="mb-5">
    {{-- SERP Ranking Header Card --}}
    <x-nb.card :accent="true" class="mb-4">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h2 class="h5 fw-bold mb-0">
                        <i class="bi bi-trophy-fill me-1" aria-hidden="true"></i>
                        SERP Ranking — Google Indonesia
                    </h2>
                    <x-nb.badge variant="warning" icon="bi-flask-fill">BETA</x-nb.badge>
                    <x-nb.badge variant="info">{{ $serpProvider['location_label'] }}</x-nb.badge>
                    <x-nb.badge :variant="$serpProvider['is_configured'] ? 'pass' : 'warning'">
                        {{ $serpProvider['is_configured'] ? 'Provider: '.$serpProvider['display_name'] : 'Provider belum dikonfigurasi' }}
                    </x-nb.badge>
                </div>
                <p class="small text-muted mb-2">
                    Pelacakan posisi organik aktual Google menggunakan SERP API (angka bulat, kedalaman 30 hasil, Desktop &amp; Mobile terpisah).
                    <strong>Metode pengukuran ini terpisah dari Google Search Console</strong> dan tidak pernah menggunakan GSC Average Position sebagai fallback.
                </p>
                <div class="d-flex flex-wrap gap-3 small">
                    <span>Lokasi: <strong>{{ $serpProvider['location_label'] }}</strong> (ID · id · Depth 30)</span>
                    <span>
                        Desktop terakhir:
                        <strong>{{ $serpOverview['desktop_last_checked'] ? $serpOverview['desktop_last_checked']->timezone($tz)->format('d M Y H:i') : 'Belum pernah' }}</strong>
                    </span>
                    <span>
                        Mobile terakhir:
                        <strong>{{ $serpOverview['mobile_last_checked'] ? $serpOverview['mobile_last_checked']->timezone($tz)->format('d M Y H:i') : 'Belum pernah' }}</strong>
                    </span>
                    <span>
                        Estimasi mingguan: <strong>{{ $serpUsage['weekly_requests'] }} req (~${{ number_format($serpUsage['estimated_weekly_cost_usd'], 4) }})</strong>
                    </span>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <x-nb.button :href="route('manage-keywords.index')" size="sm" icon="bi-tags-fill">
                    Manage Keywords
                </x-nb.button>
                @can('create', App\Models\ManagedKeyword::class)
                    <x-nb.button :href="route('manage-keywords.create')" size="sm" icon="bi-plus-lg">
                        + Tambah Keyword
                    </x-nb.button>
                @endcan
                @can('sync', App\Models\ManagedKeyword::class)
                    <form method="POST" action="{{ route('serp.sync.all') }}" data-submit-lock>
                        @csrf
                        <input type="hidden" name="device_scope" value="desktop">
                        <x-nb.button type="submit" size="sm" icon="bi-laptop" :disabled="$serpActiveSync !== null || ! $serpProvider['is_configured'] || $serpUsage['active_desktop_configs'] === 0">
                            Update Desktop
                        </x-nb.button>
                    </form>
                    <form method="POST" action="{{ route('serp.sync.all') }}" data-submit-lock>
                        @csrf
                        <input type="hidden" name="device_scope" value="mobile">
                        <x-nb.button type="submit" size="sm" icon="bi-phone" :disabled="$serpActiveSync !== null || ! $serpProvider['is_configured'] || $serpUsage['active_mobile_configs'] === 0">
                            Update Mobile
                        </x-nb.button>
                    </form>
                    <form method="POST" action="{{ route('serp.sync.all') }}" data-submit-lock>
                        @csrf
                        <input type="hidden" name="device_scope" value="both">
                        <x-nb.button type="submit" size="sm" variant="primary" icon="bi-arrow-clockwise" :disabled="$serpActiveSync !== null || ! $serpProvider['is_configured'] || $serpUsage['requests_per_full_run'] === 0">
                            Update Keduanya
                        </x-nb.button>
                    </form>
                @endcan
            </div>
        </div>
    </x-nb.card>

    @if (! $serpProvider['is_configured'])
        <x-nb.alert variant="warning" title="Provider SERP Belum Dikonfigurasi" class="mb-4">
            Status pelacakan SERP: <strong>Provider belum dikonfigurasi</strong>. Kelola keyword manual melalui <strong>Manage Keywords</strong>, lalu aktifkan kredensial <code>DATAFORSEO_LOGIN</code> / <code>DATAFORSEO_PASSWORD</code> (atau <code>SERPAPI_API_KEY</code>) pada backend untuk memulai pemeriksaan posisi nyata.
        </x-nb.alert>
    @endif

    @if ($serpActiveSync !== null)
        <x-nb.state
            variant="loading"
            :title="'Pemeriksaan SERP #'.$serpActiveSync->id.' ('.$serpActiveSync->deviceScopeLabel().') — '.$serpActiveSync->statusLabelIndonesian()"
            description="Memeriksa posisi organik Google Indonesia (Nationwide) hingga 30 hasil secara terpisah per perangkat. Halaman akan diperbarui otomatis setelah selesai."
            class="mb-4"
            data-job-poll-url="{{ route('serp.sync.status', $serpActiveSync) }}"
        />
    @endif

    {{-- Summary Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card
                label="Keyword Aktif"
                :value="number_format($serpSummary['total_active'])"
                :meta="'Desktop: '.$serpSummary['found_desktop'].' · Mobile: '.$serpSummary['found_mobile']"
                icon="bi-tags-fill"
                source="SERP"
            />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card
                label="Ditemukan Desktop"
                :value="number_format($serpSummary['found_desktop'])"
                meta="Dalam 30 hasil organik"
                icon="bi-laptop"
                source="Desktop"
            />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card
                label="Ditemukan Mobile"
                :value="number_format($serpSummary['found_mobile'])"
                meta="Dalam 30 hasil organik"
                icon="bi-phone"
                source="Mobile"
            />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card
                label="Halaman 1 (#1–#10)"
                :value="number_format($serpSummary['page_1'])"
                :meta="'Tab '.($serpTab === 'mobile' ? 'Mobile' : 'Desktop')"
                icon="bi-award-fill"
                source="SERP"
            />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card
                label="Hal 2 / Hal 3 / 30+"
                :value="$serpSummary['page_2'].' / '.$serpSummary['page_3'].' / '.$serpSummary['page_30_plus']"
                meta="#11–20 · #21–30 · >30"
                icon="bi-layers-fill"
                source="SERP"
            />
        </div>
        <div class="col-6 col-md-4 col-xl-2">
            <x-nb.metric-card
                label="Tidak Ditemukan / Gagal"
                :value="$serpSummary['not_found'].' / '.$serpSummary['failed']"
                :meta="'Tidak ditemukan: '.$serpSummary['not_found'].' · Gagal: '.$serpSummary['failed']"
                icon="bi-exclamation-circle"
                source="SERP"
            />
        </div>
    </div>

    {{-- Device Tabs + Filters --}}
    <x-nb.card class="mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
            <div class="d-flex flex-wrap gap-2" role="tablist" aria-label="Tab perangkat SERP">
                <a
                    href="{{ route('keywords.index', array_merge(request()->except('serp_page'), ['tab' => 'desktop'])) }}"
                    class="btn-nb btn-nb-sm {{ $serpTab === 'desktop' ? 'btn-nb-primary' : '' }}"
                >
                    <i class="bi bi-laptop me-1" aria-hidden="true"></i>
                    Desktop
                </a>
                <a
                    href="{{ route('keywords.index', array_merge(request()->except('serp_page'), ['tab' => 'mobile'])) }}"
                    class="btn-nb btn-nb-sm {{ $serpTab === 'mobile' ? 'btn-nb-primary' : '' }}"
                >
                    <i class="bi bi-phone me-1" aria-hidden="true"></i>
                    Mobile
                </a>
                <a
                    href="{{ route('keywords.index', array_merge(request()->except('serp_page'), ['tab' => 'compare'])) }}"
                    class="btn-nb btn-nb-sm {{ $serpTab === 'compare' ? 'btn-nb-primary' : '' }}"
                >
                    <i class="bi bi-layout-split me-1" aria-hidden="true"></i>
                    Bandingkan Desktop vs Mobile
                </a>
            </div>
            <div class="small text-muted">
                @if ($serpTab === 'desktop')
                    Menampilkan snapshot khusus <strong>Desktop</strong> · Terakhir: {{ $serpOverview['desktop_last_checked'] ? $serpOverview['desktop_last_checked']->timezone($tz)->format('d M Y H:i') : 'Belum diperiksa' }}
                @elseif ($serpTab === 'mobile')
                    Menampilkan snapshot khusus <strong>Mobile</strong> · Terakhir: {{ $serpOverview['mobile_last_checked'] ? $serpOverview['mobile_last_checked']->timezone($tz)->format('d M Y H:i') : 'Belum diperiksa' }}
                @else
                    Membandingkan hasil <strong>Desktop</strong> dan <strong>Mobile</strong> berdampingan tanpa mencampurkan data.
                @endif
            </div>
        </div>

        <form method="GET" action="{{ route('keywords.index') }}" class="row g-3 align-items-end">
            <input type="hidden" name="tab" value="{{ $serpTab }}">
            <div class="col-12 col-md-4">
                <x-nb.input
                    name="serp_q"
                    label="Cari Keyword SERP"
                    :value="$serpFilters['serp_q']"
                    placeholder="Ketik keyword..."
                />
            </div>
            @if ($serpTab !== 'compare')
                <div class="col-6 col-md-3">
                    <x-nb.select
                        name="serp_page_filter"
                        label="Filter Halaman"
                        :options="[
                            '' => 'Semua Halaman',
                            'page_1' => 'Halaman 1 (#1–#10)',
                            'page_2' => 'Halaman 2 (#11–#20)',
                            'page_3' => 'Halaman 3 (#21–#30)',
                            '30_plus' => '30+',
                        ]"
                        :selected="$serpFilters['serp_page_filter']"
                    />
                </div>
                <div class="col-6 col-md-3">
                    <x-nb.select
                        name="serp_status"
                        label="Filter Status"
                        :options="[
                            '' => 'Semua Status',
                            'found' => 'Ditemukan',
                            'not_found_within_limit' => 'Tidak ditemukan',
                            'failed' => 'Gagal diperiksa',
                            'unchecked' => 'Belum diperiksa',
                        ]"
                        :selected="$serpFilters['serp_status']"
                    />
                </div>
            @endif
            <div class="col-12 col-md-2 d-flex gap-2">
                <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill" class="flex-grow-1">
                    Filter
                </x-nb.button>
                <x-nb.button :href="route('keywords.index', ['tab' => $serpTab])" size="sm" icon="bi-arrow-counterclockwise">
                    Reset
                </x-nb.button>
            </div>
        </form>
    </x-nb.card>

    {{-- SERP Table (Device Tab or Comparison Tab) --}}
    @if ($serpTab === 'compare')
        <x-nb.table caption="Perbandingan SERP Ranking Desktop vs Mobile" class="mb-4">
            <x-slot:toolbar>
                <span class="fw-bold">
                    <i class="bi bi-layout-split me-1" aria-hidden="true"></i>
                    Bandingkan Desktop vs Mobile ({{ number_format($serpOverview['total_filtered']) }} keyword)
                </span>
            </x-slot:toolbar>
            <x-slot:head>
                <tr>
                    <th>Keyword</th>
                    <th>Desktop</th>
                    <th>Mobile</th>
                    <th>Perbandingan</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </x-slot:head>
            @forelse ($serpRows as $row)
                @php
                    $kw = $row['keyword_model'];
                @endphp
                <tr>
                    <td>
                        <a href="{{ route('manage-keywords.show', ['managedKeyword' => $kw, 'tab' => 'compare']) }}" class="fw-bold text-dark text-decoration-underline">
                            {{ $kw->keyword }}
                        </a>
                        <div class="small text-muted">{{ $kw->location_name }}</div>
                    </td>
                    <td>
                        <div class="fw-bold fs-6">{{ $row['desktop_ranking']['rank_display'] }}</div>
                        <div class="small text-muted">{{ $row['desktop_ranking']['page_label'] }}</div>
                        @if ($row['desktop_snapshot']?->best_url)
                            <div class="small text-truncate" style="max-width: 240px;" title="{{ $row['desktop_snapshot']->best_url }}">{{ $row['desktop_snapshot']->best_url }}</div>
                        @endif
                    </td>
                    <td>
                        <div class="fw-bold fs-6">{{ $row['mobile_ranking']['rank_display'] }}</div>
                        <div class="small text-muted">{{ $row['mobile_ranking']['page_label'] }}</div>
                        @if ($row['mobile_snapshot']?->best_url)
                            <div class="small text-truncate" style="max-width: 240px;" title="{{ $row['mobile_snapshot']->best_url }}">{{ $row['mobile_snapshot']->best_url }}</div>
                        @endif
                    </td>
                    <td>
                        <x-nb.badge :variant="$row['comparison']['badge_variant']">{{ $row['comparison']['label'] }}</x-nb.badge>
                    </td>
                    <td class="text-end">
                        <x-nb.button :href="route('manage-keywords.show', ['managedKeyword' => $kw, 'tab' => 'compare'])" size="sm" icon="bi-eye">
                            Detail
                        </x-nb.button>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="p-4">
                        <x-nb.state
                            variant="empty"
                            icon="bi-tags"
                            title="Belum ada keyword manual aktif"
                            description="Tambahkan keyword melalui Manage Keywords untuk membandingkan posisi Desktop dan Mobile."
                        />
                    </td>
                </tr>
            @endforelse
            @if ($serpRows->hasPages())
                <x-slot:footer>{{ $serpRows->links() }}</x-slot:footer>
            @endif
        </x-nb.table>
    @else
        <x-nb.table :caption="'Daftar SERP Ranking '.($serpTab === 'mobile' ? 'Mobile' : 'Desktop')" class="mb-4">
            <x-slot:toolbar>
                <span class="fw-bold">
                    <i class="bi {{ $serpTab === 'mobile' ? 'bi-phone' : 'bi-laptop' }} me-1" aria-hidden="true"></i>
                    SERP Ranking — {{ $serpTab === 'mobile' ? 'Mobile' : 'Desktop' }} ({{ number_format($serpOverview['total_filtered']) }} keyword)
                </span>
            </x-slot:toolbar>
            <x-slot:head>
                <tr>
                    <th>Keyword</th>
                    <th>Ranking</th>
                    <th>Halaman</th>
                    <th>Artikel Terbaik &amp; URL</th>
                    <th>Perubahan</th>
                    <th>Terakhir Diperiksa</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </x-slot:head>
            @forelse ($serpRows as $row)
                @php
                    $kw = $row['keyword_model'];
                    $r = $row['ranking'];
                    $ch = $row['change'];
                @endphp
                <tr>
                    <td>
                        <a href="{{ route('manage-keywords.show', ['managedKeyword' => $kw, 'tab' => $serpTab]) }}" class="fw-bold text-dark text-decoration-underline">
                            {{ $kw->keyword }}
                        </a>
                        @if ($kw->target_url)
                            <div class="small text-muted">
                                Target URL: {{ $row['target_url_found'] ? '#'.$row['target_url_rank'] : 'Belum ditemukan' }}
                            </div>
                        @endif
                    </td>
                    <td class="fw-bold fs-6">{{ $r['rank_display'] }}</td>
                    <td><x-nb.badge :variant="$r['badge_variant']">{{ $r['page_label'] }}</x-nb.badge></td>
                    <td>
                        @if ($row['best_url'])
                            <div class="fw-semibold small">{{ $row['best_title'] ?: 'Judul artikel tidak tersedia' }}</div>
                            <div class="small text-break">
                                <a href="{{ $row['best_url'] }}" target="_blank" rel="noopener noreferrer" class="text-dark text-decoration-underline">
                                    {{ \Illuminate\Support\Str::limit($row['best_url'], 65) }}
                                </a>
                            </div>
                            @if ($row['matched_urls_count'] > 1)
                                <div class="small text-muted">+{{ $row['matched_urls_count'] - 1 }} URL lainnya ditemukan</div>
                            @endif
                        @else
                            <span class="small text-muted">{{ $r['detail_note'] ?? ($row['error_message'] ?: '—') }}</span>
                        @endif
                    </td>
                    <td><x-nb.badge :variant="$ch['badge_variant']">{{ $ch['label'] }}</x-nb.badge></td>
                    <td class="small text-muted">
                        {{ $row['checked_at'] ? $row['checked_at']->timezone($tz)->format('d M Y H:i') : 'Belum pernah' }}
                    </td>
                    <td><x-nb.badge :variant="$r['badge_variant']">{{ $r['status_label'] }}</x-nb.badge></td>
                    <td class="text-end">
                        <div class="d-inline-flex gap-1">
                            <x-nb.button :href="route('manage-keywords.show', ['managedKeyword' => $kw, 'tab' => $serpTab])" size="sm" icon="bi-eye">
                                Detail
                            </x-nb.button>
                            @can('sync', App\Models\ManagedKeyword::class)
                                <form method="POST" action="{{ route('serp.sync.single', $kw) }}" data-submit-lock>
                                    @csrf
                                    <input type="hidden" name="device_scope" value="{{ $serpTab }}">
                                    <x-nb.button type="submit" size="sm" icon="bi-arrow-clockwise" :disabled="! $serpProvider['is_configured'] || $serpActiveSync !== null" aria-label="Periksa {{ $kw->keyword }}">
                                        Update
                                    </x-nb.button>
                                </form>
                            @endcan
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="p-4">
                        <x-nb.state
                            variant="empty"
                            icon="bi-binoculars"
                            title="Belum ada keyword SERP pada filter ini"
                            description="Tambahkan keyword manual melalui tombol '+ Tambah Keyword' atau sesuaikan filter di atas."
                        />
                    </td>
                </tr>
            @endforelse
            @if ($serpRows->hasPages())
                <x-slot:footer>{{ $serpRows->links() }}</x-slot:footer>
            @endif
        </x-nb.table>
    @endif

    {{-- Recent SERP Sync Batches --}}
    @if ($serpRecentSyncs->isNotEmpty())
        <x-nb.table caption="Histori pemeriksaan SERP terbaru" class="mb-4">
            <x-slot:toolbar>
                <span class="fw-bold">
                    <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
                    Histori Sinkronisasi SERP Terbaru
                </span>
            </x-slot:toolbar>
            <x-slot:head>
                <tr>
                    <th>ID</th>
                    <th>Tipe &amp; Perangkat</th>
                    <th>Provider</th>
                    <th>Status</th>
                    <th>Hasil (OK / Gagal)</th>
                    <th>API Req &amp; Estimasi</th>
                    <th>Waktu</th>
                </tr>
            </x-slot:head>
            @foreach ($serpRecentSyncs as $s)
                <tr>
                    <td class="fw-bold">#{{ $s->id }}</td>
                    <td class="small">
                        {{ $s->sync_type === 'automatic' ? 'Otomatis' : 'Manual' }} · <strong>{{ $s->deviceScopeLabel() }}</strong>
                        @if ($s->managedKeyword)
                            <div class="text-muted">Keyword: {{ $s->managedKeyword->keyword }}</div>
                        @endif
                    </td>
                    <td class="small">{{ strtoupper($s->provider) }}</td>
                    <td><x-nb.badge :variant="$s->statusBadgeVariant()">{{ $s->statusLabelIndonesian() }}</x-nb.badge></td>
                    <td class="small">{{ $s->completed_checks }} OK / {{ $s->failed_checks }} Gagal (dari {{ $s->total_checks }})</td>
                    <td class="small">{{ $s->api_requests_count }} req · ${{ number_format((float) $s->estimated_cost_usd, 4) }}</td>
                    <td class="small text-muted">
                        {{ $s->finished_at ? $s->finished_at->timezone($tz)->format('d M Y H:i') : $s->created_at?->timezone($tz)->format('d M Y H:i') }}
                        @if ($s->error_message)
                            <div class="text-danger">{{ \Illuminate\Support\Str::limit($s->error_message, 80) }}</div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-nb.table>
    @endif
</div>

<hr class="border-2 border-dark my-4">
