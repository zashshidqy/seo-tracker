@extends('layouts.app')

@section('title', 'Ranking Monitor (Beta)')
@section('breadcrumb', 'SEO TRACKER / SEO Tools / Ranking Monitor')
@section('page_title', 'Ranking Monitor (Beta)')

@section('content')
    @php
        $isAdmin = auth()->user()?->isAdmin() ?? false;
    @endphp

    <x-nb.page-header
        title="Ranking Monitor"
        description="Cari artikel published WordPress, pilih Focus Keyphrase Yoast atau keyword manual, lalu periksa posisi organik artikel tersebut pada Google Desktop dan Mobile secara terpisah."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="warning" icon="bi-flask-fill">BETA</x-nb.badge>
            <x-nb.badge variant="neutral" icon="bi-geo-alt-fill">Indonesia (Nationwide)</x-nb.badge>
            <x-nb.badge variant="neutral" icon="bi-translate">Bahasa: id</x-nb.badge>
            <x-nb.badge :variant="$provider->isConfigured() ? 'pass' : 'warning'" icon="bi-plug">
                {{ $provider->isConfigured() ? $provider->providerLabel() : 'Provider SERP Belum Dikonfigurasi' }}
            </x-nb.badge>
        </x-slot:badges>

        <x-slot:actions>
            @if ($isAdmin)
                <a href="{{ route('settings.edit') }}#ranking-beta-control" class="btn-nb btn-nb-sm">
                    <i class="bi bi-sliders" aria-hidden="true"></i>
                    Kontrol Beta
                </a>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Honest Beta & Provider Status Notice --}}
    @if (! $provider->isConfigured())
        <x-nb.alert variant="warning" title="Status Integrasi — Provider SERP API Belum Tersedia" class="mb-4">
            <p class="mb-2">{{ $provider->costNotice() }}</p>
            <div class="small text-muted">
                Anda tetap dapat memilih artikel published, mengelola keyword target, melihat riwayat snapshot yang ada, dan membandingkan referensi <strong>GSC Average Position</strong> secara terpisah (tanpa mengubah Average Position menjadi exact ranking).
            </div>
        </x-nb.alert>
    @else
        <x-nb.alert variant="info" title="Metodologi Pemeriksaan Organic Ranking" class="mb-4">
            Posisi dihitung khusus untuk <strong>URL artikel target</strong> pada hasil organik Google (mengabaikan Google Ads / Sponsored, menormalisasi trailing slash &amp; parameter tracking).
            <strong>GSC Average Position</strong> ditampilkan terpisah sebagai metrik referensi Google Search Console.
        </x-nb.alert>
    @endif

    {{-- Article-First Quick Ranking Checker --}}
    @if ($canManage)
        <x-nb.card title="Periksa Posisi Artikel di Google" subtitle="Langkah 1: Cari artikel published → Langkah 2: Pilih Focus Keyphrase Yoast atau ketik keyword manual → Langkah 3: Jalankan pemeriksaan" :accent="true" class="mb-4">
            <form method="POST" action="{{ route('ranking-monitor.check-article') }}" data-submit-lock data-ranking-article-checker>
                @csrf

                <div class="row g-3 align-items-start">
                    <div class="col-12 col-lg-5">
                        <x-nb.article-search
                            id="ranking_checker_article"
                            name="article_id"
                            label="1. Cari Artikel Published"
                            placeholder="Ketik judul, slug, atau URL artikel..."
                            :selected-article="$checkerArticle"
                            :required="true"
                            helper="Hanya menampilkan blog post WordPress published (post_type=post)."
                        />

                        {{-- Dynamic Yoast Focus Keyphrase Suggestion Box --}}
                        <div
                            class="mt-2 p-2 border border-2 border-dark rounded bg-light small {{ $checkerArticle ? '' : 'd-none' }}"
                            data-ranking-yoast-box
                        >
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div>
                                    <span class="fw-bold">Yoast Focus Keyphrase:</span>
                                    <span data-ranking-yoast-text>
                                        {{ $checkerArticle?->focus_keyword ?: 'Belum ditentukan di Yoast' }}
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    class="btn-nb btn-nb-sm {{ $checkerArticle?->focus_keyword ? '' : 'd-none' }}"
                                    data-ranking-use-yoast
                                    data-keyword="{{ $checkerArticle?->focus_keyword ?? '' }}"
                                >
                                    <i class="bi bi-magic" aria-hidden="true"></i>
                                    Gunakan Keyword Ini
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="col-12 col-md-7 col-lg-4">
                        <label for="checker_keyword" class="nb-label">
                            2. Keyword yang Diperiksa <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="text"
                            id="checker_keyword"
                            name="keyword"
                            value="{{ old('keyword', $checkerArticle?->focus_keyword ?? '') }}"
                            class="form-control nb-input @error('keyword') is-invalid @enderror"
                            placeholder="Pilih Focus Keyphrase atau ketik keyword manual..."
                            required
                            data-ranking-keyword-input
                        >
                        <div class="nb-help-text">
                            Satu artikel dapat diperiksa untuk beberapa keyword berbeda (setiap keyword memiliki ranking terpisah).
                        </div>
                        @error('keyword')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror

                        @if ($articleKeywords->isNotEmpty())
                            <div class="mt-2 d-flex flex-wrap align-items-center gap-1">
                                <span class="small text-muted fw-semibold">Keyword tersimpan:</span>
                                @foreach ($articleKeywords as $ak)
                                    <button
                                        type="button"
                                        class="nb-badge nb-badge-neutral border-dark"
                                        data-ranking-quick-kw="{{ $ak->keyword }}"
                                    >
                                        {{ $ak->keyword }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="col-12 col-md-5 col-lg-3">
                        <label for="device_scope" class="nb-label">3. Perangkat</label>
                        <select id="device_scope" name="device_scope" class="form-select nb-input mb-2">
                            <option value="both" @selected(old('device_scope', 'both') === 'both')>Desktop &amp; Mobile (Terpisah)</option>
                            <option value="desktop" @selected(old('device_scope') === 'desktop')>Desktop Saja</option>
                            <option value="mobile" @selected(old('device_scope') === 'mobile')>Mobile Saja</option>
                        </select>
                        <button
                            type="submit"
                            class="btn-nb btn-nb-primary w-100"
                            data-loading-text="Memeriksa ranking..."
                        >
                            <i class="bi bi-search" aria-hidden="true"></i>
                            Periksa Ranking
                        </button>
                    </div>
                </div>
            </form>
        </x-nb.card>
    @endif

    {{-- Global Standardized Period Filter (Identical across Ranking Monitor & GSC Performance) --}}
    <x-nb.card class="mb-4" title="Periode Data Ranking">
        <x-nb.period-filter
            id="ranking_index_period_filter"
            :action="route('ranking-monitor.index')"
            :period-range="$periodRange"
            :preserve-params="[
                'device' => $activeDevice->value,
                'q' => $search,
                'article_id' => $selectedArticle?->id,
            ]"
            :timezone-label="config('app.timezone')"
            :latest-data-date="$latestDataDate"
            delay-notice="Seluruh statistik, hasil posisi organik, dan perubahan di bawah hanya menghitung snapshot pada rentang periode terpilih."
        />
    </x-nb.card>

    {{-- Device Switcher & Filter Bar --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div class="nb-segmented" role="tablist" aria-label="Pilih perangkat tracking">
            @foreach ($devices as $device)
                <a
                    href="{{ route('ranking-monitor.index', array_filter([
                        'device' => $device->value,
                        'q' => $search,
                        'article_id' => $selectedArticle?->id,
                        'period' => $periodRange->isExplicit ? $periodRange->preset->value : null,
                        'start_date' => $periodRange->preset === \App\Enums\PeriodPreset::Custom && $periodRange->isValid ? $periodRange->startDate : null,
                        'end_date' => $periodRange->preset === \App\Enums\PeriodPreset::Custom && $periodRange->isValid ? $periodRange->endDate : null,
                    ])) }}"
                    class="nb-segmented-item {{ $activeDevice === $device ? 'is-active' : '' }}"
                    role="tab"
                    aria-selected="{{ $activeDevice === $device ? 'true' : 'false' }}"
                >
                    <i class="bi {{ $device->icon() }}" aria-hidden="true"></i>
                    {{ $device->label() }}
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('ranking-monitor.index') }}" class="nb-search-inline">
            <input type="hidden" name="device" value="{{ $activeDevice->value }}">
            @if ($periodRange->isExplicit && $periodRange->isValid)
                <input type="hidden" name="period" value="{{ $periodRange->preset->value }}">
                @if ($periodRange->preset === \App\Enums\PeriodPreset::Custom)
                    <input type="hidden" name="start_date" value="{{ $periodRange->startDate }}">
                    <input type="hidden" name="end_date" value="{{ $periodRange->endDate }}">
                @endif
            @endif
            @if ($selectedArticle)
                <input type="hidden" name="article_id" value="{{ $selectedArticle->id }}">
            @endif
            <label for="rankingSearch" class="visually-hidden">Cari keyword atau artikel</label>
            <input
                type="search"
                id="rankingSearch"
                name="q"
                value="{{ $search }}"
                class="form-control nb-input nb-search-input"
                placeholder="Cari keyword, judul, atau URL..."
            >
            <button type="submit" class="btn-nb btn-nb-sm">
                <i class="bi bi-search" aria-hidden="true"></i>
                Filter
            </button>
            @if ($search !== '' || $selectedArticle !== null)
                <a href="{{ route('ranking-monitor.index', ['device' => $activeDevice->value]) }}" class="btn-nb btn-nb-sm">
                    Reset
                </a>
            @endif
        </form>
    </div>

    {{-- Summary Cards for Selected Device --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Keyword Dipantau"
                :value="number_format($summary['total'])"
                icon="bi-key-fill"
                accent="primary"
                meta="Daftar keyword aktif"
                source="Ranking Monitor"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                :label="'Ditemukan ('.$activeDevice->label().')'"
                :value="number_format($summary['found'])"
                icon="bi-trophy-fill"
                accent="support"
                meta="URL artikel target cocok"
                :source="$activeDevice->label()"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                :label="'Tidak Ditemukan ('.$activeDevice->label().')'"
                :value="number_format($summary['not_found'])"
                icon="bi-three-dots"
                meta="Di luar batas hasil organik"
                :source="$activeDevice->label()"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                :label="'Menunggu / Gagal ('.$activeDevice->label().')'"
                :value="number_format($summary['unchecked_or_failed'])"
                icon="bi-clock-history"
                accent="secondary"
                meta="Tidak dianggap tidak ditemukan"
                :source="$activeDevice->label()"
            />
        </div>
    </div>

    {{-- Main Keywords Table / Mobile Cards --}}
    @if ($rows->isEmpty())
        <x-nb.state
            variant="empty"
            icon="bi-bar-chart-steps"
            :title="$search !== '' ? 'Keyword Tidak Ditemukan' : 'Belum Ada Keyword yang Dipantau'"
            :description="$search !== ''
                ? 'Tidak ada keyword yang cocok dengan filter pencarian Anda.'
                : 'Cari artikel published pada formulir di atas, pilih Focus Keyphrase Yoast atau masukkan keyword manual, lalu jalankan pemeriksaan ranking.'"
            class="mb-4"
        />
    @else
        {{-- Mobile Card Layout (App-like) --}}
        <div class="d-md-none d-flex flex-column gap-3 mb-4">
            @foreach ($rows as $row)
                @php
                    $kw = $row['keyword'];
                    $display = $row['display'];
                    $delta = $row['delta'];
                    $gsc = $row['gsc'];
                @endphp
                <div class="nb-mobile-card-item">
                    <div class="d-flex align-items-start justify-content-between gap-2">
                        <a href="{{ route('ranking-monitor.show', $kw) }}" class="nb-mobile-card-title text-decoration-underline">
                            {{ $kw->keyword }}
                        </a>
                        <x-nb.badge :variant="$display['variant']">{{ $display['rank_label'] }}</x-nb.badge>
                    </div>

                    @if ($kw->article)
                        <div class="small">
                            <span class="fw-semibold text-dark">{{ $kw->article->title ?: '(Tanpa Judul)' }}</span>
                            <div class="nb-mobile-card-url">{{ $kw->article->normalized_url }}</div>
                        </div>
                    @elseif ($kw->target_url)
                        <div class="nb-mobile-card-url">{{ $kw->target_url }}</div>
                    @endif

                    <div class="nb-mobile-card-meta">
                        <span>Perangkat: <strong class="text-dark">{{ $activeDevice->label() }}</strong></span>
                        <span>Halaman: <strong class="text-dark">{{ $display['page_label'] }}</strong></span>
                        @if ($delta['delta'] !== null)
                            <x-nb.badge :variant="$delta['variant']">{{ $delta['label'] }}</x-nb.badge>
                        @endif
                    </div>

                    <div class="nb-mobile-card-meta">
                        <span>Diperiksa: <strong class="text-dark">{{ $display['checked_at_label'] ?? 'Belum pernah' }}</strong></span>
                        @if ($gsc)
                            <span>GSC Avg Pos: <strong class="text-dark">{{ number_format($gsc['avg_position'], 2) }}</strong></span>
                        @endif
                    </div>

                    <div class="nb-mobile-card-actions">
                        <a href="{{ route('ranking-monitor.show', $kw) }}" class="btn-nb btn-nb-sm flex-grow-1">
                            Detail &amp; Riwayat
                        </a>
                        @if ($canManage)
                            <form method="POST" action="{{ route('ranking-monitor.keywords.check', $kw) }}" data-submit-lock>
                                @csrf
                                <input type="hidden" name="device" value="{{ $activeDevice->value }}">
                                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Memeriksa...">
                                    <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                                    Periksa Ulang
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach

            @if ($keywords->hasPages())
                <div class="nb-pagination">{{ $keywords->links() }}</div>
            @endif
        </div>

        {{-- Desktop Table --}}
        <div class="d-none d-md-block">
            <x-nb.table caption="Daftar keyword yang dipantau pada Ranking Monitor">
                <x-slot:toolbar>
                    <div class="fw-bold">
                        Hasil Ranking Artikel ({{ $activeDevice->label() }} — Indonesia Nationwide)
                    </div>
                    <span class="nb-badge nb-badge-neutral">Sumber: {{ $provider->providerLabel() }}</span>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th scope="col">Keyword &amp; Artikel Target</th>
                        <th scope="col">Organic Rank ({{ $activeDevice->label() }})</th>
                        <th scope="col">Perubahan</th>
                        <th scope="col">Referensi GSC (Terpisah)</th>
                        <th scope="col">Diperiksa</th>
                        <th scope="col" class="text-end">Aksi</th>
                    </tr>
                </x-slot:head>

                @foreach ($rows as $row)
                    @php
                        $kw = $row['keyword'];
                        $display = $row['display'];
                        $delta = $row['delta'];
                        $gsc = $row['gsc'];
                    @endphp
                    <tr>
                        <td class="nb-url-cell">
                            <a href="{{ route('ranking-monitor.show', $kw) }}" class="fw-bold text-dark text-decoration-underline">
                                {{ $kw->keyword }}
                            </a>
                            @if ($kw->article)
                                <div class="small fw-semibold text-dark mt-1">
                                    {{ $kw->article->title ?: '(Tanpa Judul)' }}
                                </div>
                                <div class="small text-muted text-break">{{ $kw->article->normalized_url }}</div>
                            @elseif ($kw->target_url)
                                <div class="small text-muted text-break mt-1">{{ $kw->target_url }}</div>
                            @else
                                <div class="small text-muted mt-1">Belum ditautkan ke artikel target</div>
                            @endif
                        </td>
                        <td>
                            <div class="d-flex flex-column align-items-start gap-1">
                                <x-nb.badge :variant="$display['variant']">{{ $display['rank_label'] }}</x-nb.badge>
                                <span class="small text-muted">{{ $display['page_label'] }}</span>
                            </div>
                        </td>
                        <td class="small text-nowrap">
                            @if ($delta['delta'] !== null)
                                <x-nb.badge :variant="$delta['variant']">{{ $delta['label'] }}</x-nb.badge>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="small text-nowrap">
                            @if ($gsc)
                                <div class="fw-bold">Avg Pos: {{ number_format($gsc['avg_position'], 2) }}</div>
                                <div class="text-muted">
                                    {{ number_format($gsc['clicks']) }} klik &middot; {{ number_format($gsc['impressions']) }} impr
                                </div>
                            @else
                                <span class="text-muted">Tidak ada data GSC</span>
                            @endif
                        </td>
                        <td class="small text-nowrap">
                            @if ($display['checked_at_label'])
                                <div class="fw-semibold">{{ $display['checked_at_label'] }}</div>
                                <div class="text-muted">{{ $display['source_label'] }}</div>
                            @else
                                <span class="text-muted">Belum pernah</span>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">
                            <div class="d-inline-flex gap-1">
                                <a href="{{ route('ranking-monitor.show', $kw) }}" class="btn-nb btn-nb-sm">Riwayat</a>
                                @if ($canManage)
                                    <form method="POST" action="{{ route('ranking-monitor.keywords.check', $kw) }}" data-submit-lock>
                                        @csrf
                                        <input type="hidden" name="device" value="{{ $activeDevice->value }}">
                                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="...">
                                            <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                                            Cek
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach

                @if ($keywords->hasPages())
                    <x-slot:pagination>
                        {{ $keywords->links() }}
                    </x-slot:pagination>
                @endif
            </x-nb.table>
        </div>
    @endif
@endsection
