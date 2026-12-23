@extends('layouts.app')

@section('title', $keyword->keyword.' — Ranking Monitor')
@section('breadcrumb', 'SEO TRACKER / SEO Tools / Ranking Monitor / Detail')
@section('page_title', 'Hasil & Riwayat Ranking')

@section('content')
    <x-nb.page-header
        :title="'Keyword: '.$keyword->keyword"
        :description="$keyword->article ? 'Artikel target: '.($keyword->article->title ?: '(Tanpa Judul)').' — '.$keyword->article->normalized_url : 'Pantau hasil posisi organik Desktop & Mobile secara terpisah beserta riwayat pemeriksaan.'"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="warning" icon="bi-flask-fill">BETA</x-nb.badge>
            <x-nb.badge variant="neutral" icon="bi-geo-alt-fill">{{ $keyword->location_name }}</x-nb.badge>
            <x-nb.badge variant="neutral" icon="bi-translate">Google ({{ strtoupper($keyword->language_code) }})</x-nb.badge>
        </x-slot:badges>

        <x-slot:actions>
            <a href="{{ route('ranking-monitor.index') }}" class="btn-nb btn-nb-sm">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                Kembali ke Ranking Monitor
            </a>
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Global Standardized Period Filter (Identical across Ranking Monitor & GSC Performance) --}}
    <x-nb.card class="mb-4" title="Periode Riwayat Ranking">
        <x-nb.period-filter
            id="ranking_detail_period_filter"
            :action="route('ranking-monitor.show', $keyword)"
            :period-range="$periodRange"
            :timezone-label="config('app.timezone')"
            :latest-data-date="$latestDataDate"
            delay-notice="Kartu posisi Desktop/Mobile, grafik riwayat, dan tabel histori di bawah mengikuti rentang tanggal terpilih tanpa mencampur data di luar periode."
        />
    </x-nb.card>

    {{-- Separate Desktop, Mobile, and GSC Reference Cards (NEVER Mixed or Averaged) --}}
    <div class="row g-4 mb-4">
        <div class="col-12 col-md-6 col-xl-4">
            <x-nb.card title="Organic Rank — Desktop" :accent="true" class="h-100">
                <x-slot:headerActions>
                    <x-nb.badge :variant="$desktopLatest['variant']">{{ $desktopLatest['rank_label'] }}</x-nb.badge>
                </x-slot:headerActions>

                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Status</dt>
                        <dd class="fw-semibold">{{ $desktopLatest['status_label'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Perubahan</dt>
                        <dd>
                            @if ($desktopDelta['delta'] !== null)
                                <x-nb.badge :variant="$desktopDelta['variant']">{{ $desktopDelta['label'] }}</x-nb.badge>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Halaman</dt>
                        <dd class="fw-bold">{{ $desktopLatest['page_label'] }}</dd>
                    </div>
                    @if ($desktopLatest['absolute_position'] !== null)
                        <div class="nb-kv-row">
                            <dt>Absolute SERP Pos</dt>
                            <dd>#{{ $desktopLatest['absolute_position'] }}</dd>
                        </div>
                    @endif
                    <div class="nb-kv-row">
                        <dt>Waktu Pemeriksaan</dt>
                        <dd>{{ $desktopLatest['checked_at_label'] ?? 'Belum pernah' }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Sumber / Provider</dt>
                        <dd>{{ $desktopLatest['source_label'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>URL Ditemukan</dt>
                        <dd class="text-break">{{ $desktopLatest['found_url'] ?? '—' }}</dd>
                    </div>
                </dl>

                @if ($desktopLatest['error_message'])
                    <div class="small text-danger mb-3">{{ $desktopLatest['error_message'] }}</div>
                @endif

                @if ($canManage)
                    <form method="POST" action="{{ route('ranking-monitor.keywords.check', $keyword) }}" data-submit-lock>
                        @csrf
                        <input type="hidden" name="device" value="desktop">
                        <input type="hidden" name="redirect" value="show">
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm w-100" data-loading-text="Memeriksa Desktop...">
                            <i class="bi bi-laptop" aria-hidden="true"></i>
                            Periksa Ulang Desktop
                        </button>
                    </form>
                @endif
            </x-nb.card>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <x-nb.card title="Organic Rank — Mobile" :accent="true" class="h-100">
                <x-slot:headerActions>
                    <x-nb.badge :variant="$mobileLatest['variant']">{{ $mobileLatest['rank_label'] }}</x-nb.badge>
                </x-slot:headerActions>

                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Status</dt>
                        <dd class="fw-semibold">{{ $mobileLatest['status_label'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Perubahan</dt>
                        <dd>
                            @if ($mobileDelta['delta'] !== null)
                                <x-nb.badge :variant="$mobileDelta['variant']">{{ $mobileDelta['label'] }}</x-nb.badge>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Halaman</dt>
                        <dd class="fw-bold">{{ $mobileLatest['page_label'] }}</dd>
                    </div>
                    @if ($mobileLatest['absolute_position'] !== null)
                        <div class="nb-kv-row">
                            <dt>Absolute SERP Pos</dt>
                            <dd>#{{ $mobileLatest['absolute_position'] }}</dd>
                        </div>
                    @endif
                    <div class="nb-kv-row">
                        <dt>Waktu Pemeriksaan</dt>
                        <dd>{{ $mobileLatest['checked_at_label'] ?? 'Belum pernah' }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Sumber / Provider</dt>
                        <dd>{{ $mobileLatest['source_label'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>URL Ditemukan</dt>
                        <dd class="text-break">{{ $mobileLatest['found_url'] ?? '—' }}</dd>
                    </div>
                </dl>

                @if ($mobileLatest['error_message'])
                    <div class="small text-danger mb-3">{{ $mobileLatest['error_message'] }}</div>
                @endif

                @if ($canManage)
                    <form method="POST" action="{{ route('ranking-monitor.keywords.check', $keyword) }}" data-submit-lock>
                        @csrf
                        <input type="hidden" name="device" value="mobile">
                        <input type="hidden" name="redirect" value="show">
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm w-100" data-loading-text="Memeriksa Mobile...">
                            <i class="bi bi-phone" aria-hidden="true"></i>
                            Periksa Ulang Mobile
                        </button>
                    </form>
                @endif
            </x-nb.card>
        </div>

        <div class="col-12 col-md-12 col-xl-4">
            <x-nb.card title="Referensi GSC (Terpisah)" class="h-100">
                <x-slot:headerActions>
                    <x-nb.badge variant="info">GSC API</x-nb.badge>
                </x-slot:headerActions>

                @if ($gscReference)
                    <dl class="nb-kv-list mb-3">
                        <div class="nb-kv-row">
                            <dt>Average Position</dt>
                            <dd class="fw-bold">{{ number_format($gscReference['avg_position'], 2) }}</dd>
                        </div>
                        <div class="nb-kv-row">
                            <dt>Clicks</dt>
                            <dd class="fw-bold">{{ number_format($gscReference['clicks']) }}</dd>
                        </div>
                        <div class="nb-kv-row">
                            <dt>Impressions</dt>
                            <dd class="fw-bold">{{ number_format($gscReference['impressions']) }}</dd>
                        </div>
                        <div class="nb-kv-row">
                            <dt>Periode GSC</dt>
                            <dd>{{ $gscReference['period_label'] }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="small text-muted mb-3">
                        Belum ditemukan baris query Google Search Console yang cocok persis dengan keyword ini pada periode terbaru.
                    </p>
                @endif

                <div class="p-2 border border-2 border-dark rounded bg-light small text-muted">
                    <strong>Catatan:</strong> Average Position GSC adalah rata-rata impresi dari Search Console (desimal) dan tidak pernah dipakai sebagai pengganti Organic SERP Rank.
                </div>
            </x-nb.card>
        </div>
    </div>

    {{-- Dual-Series Ranking History Chart --}}
    <x-nb.card title="Grafik Riwayat Organic Ranking (Desktop vs Mobile)" class="mb-4">
        <x-slot:headerActions>
            <span class="nb-badge nb-badge-neutral">
                {{ $periodRange->preset->label() }}: {{ $periodRange->displayRange() }}
            </span>
        </x-slot:headerActions>

        @if (count($historyChart['labels']) > 0)
            <div class="nb-chart-box">
                <canvas
                    aria-label="Grafik riwayat ranking organik Desktop dan Mobile"
                    role="img"
                    data-ranking-history-chart="{{ json_encode($historyChart, JSON_UNESCAPED_SLASHES) }}"
                ></canvas>
            </div>
            <div class="small text-muted mt-2">
                Posisi lebih kecil (#1) berada di atas. Titik hanya ditampilkan pada tanggal pemeriksaan aktual (tidak mengisi tanggal kosong dengan data perkiraan).
            </div>
        @else
            <x-nb.state
                variant="empty"
                icon="bi-graph-up"
                title="Belum Ada Data Grafik Riwayat"
                description="Grafik akan tampil otomatis setelah tersedia hasil pemeriksaan ranking organik yang valid untuk Desktop atau Mobile pada periode ini."
            />
        @endif
    </x-nb.card>

    {{-- Sibling Keywords on Same Article --}}
    @if ($siblingKeywords->isNotEmpty())
        <x-nb.card title="Keyword Lain untuk Artikel Ini" class="mb-4">
            <div class="d-flex flex-wrap gap-2">
                @foreach ($siblingKeywords as $sib)
                    <a href="{{ route('ranking-monitor.show', $sib) }}" class="btn-nb btn-nb-sm">
                        <i class="bi bi-key" aria-hidden="true"></i>
                        {{ $sib->keyword }}
                    </a>
                @endforeach
            </div>
        </x-nb.card>
    @endif

    {{-- Separate History Tables: Desktop & Mobile --}}
    <div class="row g-4 mb-4">
        <div class="col-12 col-xl-6">
            <x-nb.table caption="Histori pemeriksaan ranking Desktop">
                <x-slot:toolbar>
                    <div class="fw-bold">
                        <i class="bi bi-laptop me-1" aria-hidden="true"></i>
                        Riwayat Desktop
                    </div>
                    <span class="nb-badge nb-badge-neutral">{{ $desktopSnapshots->count() }} catatan</span>
                </x-slot:toolbar>

                <x-slot:mobileCards>
                    @forelse ($desktopSnapshots as $snap)
                        @php $fmt = $rankingService->formatSnapshot($snap); @endphp
                        <div class="nb-mobile-card-item">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span class="small fw-bold tabular-nums">{{ $fmt['checked_at_label'] ?? '—' }}</span>
                                <x-nb.badge :variant="$fmt['variant']">{{ $fmt['rank_label'] }}</x-nb.badge>
                            </div>
                            <div class="small fw-semibold">{{ $fmt['status_label'] }}</div>
                            @if ($fmt['found_url'])
                                <div class="nb-mobile-card-url">{{ $fmt['found_url'] }}</div>
                            @elseif ($fmt['error_message'])
                                <div class="small text-danger">{{ $fmt['error_message'] }}</div>
                            @endif
                        </div>
                    @empty
                        <x-nb.state variant="empty" title="Belum ada histori pemeriksaan Desktop pada periode ini." />
                    @endforelse
                </x-slot:mobileCards>

                <x-slot:head>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Organic Rank</th>
                        <th scope="col">Status &amp; URL</th>
                    </tr>
                </x-slot:head>

                @forelse ($desktopSnapshots as $snap)
                    @php $fmt = $rankingService->formatSnapshot($snap); @endphp
                    <tr>
                        <td class="small text-nowrap">{{ $fmt['checked_at_label'] ?? '—' }}</td>
                        <td>
                            <x-nb.badge :variant="$fmt['variant']">{{ $fmt['rank_label'] }}</x-nb.badge>
                        </td>
                        <td class="small">
                            <div class="fw-semibold">{{ $fmt['status_label'] }}</div>
                            @if ($fmt['found_url'])
                                <div class="text-muted text-break">{{ $fmt['found_url'] }}</div>
                            @elseif ($fmt['error_message'])
                                <div class="text-danger">{{ $fmt['error_message'] }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="text-center text-muted py-4 small">
                            Belum ada histori pemeriksaan Desktop pada periode ini.
                        </td>
                    </tr>
                @endforelse
            </x-nb.table>
        </div>

        <div class="col-12 col-xl-6">
            <x-nb.table caption="Histori pemeriksaan ranking Mobile">
                <x-slot:toolbar>
                    <div class="fw-bold">
                        <i class="bi bi-phone me-1" aria-hidden="true"></i>
                        Riwayat Mobile
                    </div>
                    <span class="nb-badge nb-badge-neutral">{{ $mobileSnapshots->count() }} catatan</span>
                </x-slot:toolbar>

                <x-slot:mobileCards>
                    @forelse ($mobileSnapshots as $snap)
                        @php $fmt = $rankingService->formatSnapshot($snap); @endphp
                        <div class="nb-mobile-card-item">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span class="small fw-bold tabular-nums">{{ $fmt['checked_at_label'] ?? '—' }}</span>
                                <x-nb.badge :variant="$fmt['variant']">{{ $fmt['rank_label'] }}</x-nb.badge>
                            </div>
                            <div class="small fw-semibold">{{ $fmt['status_label'] }}</div>
                            @if ($fmt['found_url'])
                                <div class="nb-mobile-card-url">{{ $fmt['found_url'] }}</div>
                            @elseif ($fmt['error_message'])
                                <div class="small text-danger">{{ $fmt['error_message'] }}</div>
                            @endif
                        </div>
                    @empty
                        <x-nb.state variant="empty" title="Belum ada histori pemeriksaan Mobile pada periode ini." />
                    @endforelse
                </x-slot:mobileCards>

                <x-slot:head>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Organic Rank</th>
                        <th scope="col">Status &amp; URL</th>
                    </tr>
                </x-slot:head>

                @forelse ($mobileSnapshots as $snap)
                    @php $fmt = $rankingService->formatSnapshot($snap); @endphp
                    <tr>
                        <td class="small text-nowrap">{{ $fmt['checked_at_label'] ?? '—' }}</td>
                        <td>
                            <x-nb.badge :variant="$fmt['variant']">{{ $fmt['rank_label'] }}</x-nb.badge>
                        </td>
                        <td class="small">
                            <div class="fw-semibold">{{ $fmt['status_label'] }}</div>
                            @if ($fmt['found_url'])
                                <div class="text-muted text-break">{{ $fmt['found_url'] }}</div>
                            @elseif ($fmt['error_message'])
                                <div class="text-danger">{{ $fmt['error_message'] }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="text-center text-muted py-4 small">
                            Belum ada histori pemeriksaan Mobile pada periode ini.
                        </td>
                    </tr>
                @endforelse
            </x-nb.table>
        </div>
    </div>

    {{-- Edit Keyword & Link Article --}}
    @if ($canManage)
        <div class="row g-4">
            <div class="col-12 col-lg-8">
                <x-nb.card title="Kelola Keyword & Tautan Artikel">
                    <form method="POST" action="{{ route('ranking-monitor.keywords.update', $keyword) }}" data-submit-lock>
                        @csrf
                        @method('PUT')

                        <x-nb.input
                            name="keyword"
                            label="Keyword Target"
                            :value="old('keyword', $keyword->keyword)"
                            :required="true"
                        />

                        <div class="mb-3">
                            <x-nb.article-search
                                id="edit_ranking_article_search"
                                name="article_id"
                                label="Artikel WordPress Published"
                                placeholder="Cari judul, slug, atau URL artikel..."
                                :selected-article="$keyword->article"
                                helper="Pilih artikel published target yang akan dicocokkan URL-nya pada hasil pencarian organik."
                            />
                        </div>

                        <x-nb.input
                            name="target_url"
                            type="url"
                            label="URL Target (Opsional)"
                            :value="old('target_url', $keyword->target_url)"
                        />

                        <x-nb.textarea
                            name="notes"
                            label="Catatan"
                            :value="old('notes', $keyword->notes)"
                            :rows="2"
                        />

                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <x-nb.button type="submit" variant="primary" size="sm" icon="bi-save" loading-text="Menyimpan...">
                                Simpan Perubahan
                            </x-nb.button>
                            <button
                                type="button"
                                class="btn-nb btn-nb-danger btn-nb-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#deleteKeywordModal"
                            >
                                <i class="bi bi-trash" aria-hidden="true"></i>
                                Hapus dari Pantauan
                            </button>
                        </div>
                    </form>
                </x-nb.card>
            </div>

            <div class="col-12 col-lg-4">
                <x-nb.card title="Status Provider SERP" class="h-100">
                    <p class="small fw-semibold mb-2">{{ $provider->providerLabel() }}</p>
                    <p class="small text-muted mb-0">{{ $provider->costNotice() }}</p>
                </x-nb.card>
            </div>
        </div>

        <x-nb.modal id="deleteKeywordModal" title="Hapus Keyword dari Daftar Pantauan" variant="danger">
            <p class="small mb-0">
                Keyword <strong>{{ $keyword->keyword }}</strong> akan dinonaktifkan dari daftar pantauan Ranking Monitor. Seluruh histori snapshot sebelumnya tetap tersimpan secara aman di basis data.
            </p>
            <x-slot:footer>
                <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
                <form method="POST" action="{{ route('ranking-monitor.keywords.destroy', $keyword) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-nb btn-nb-danger btn-nb-sm">Hapus Keyword</button>
                </form>
            </x-slot:footer>
        </x-nb.modal>
    @endif
@endsection
