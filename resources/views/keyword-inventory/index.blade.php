@extends('layouts.app')

@section('title', 'Keyword Inventory')
@section('breadcrumb', 'SEO TRACKER / Search Intelligence / Keyword Inventory')
@section('page_title', 'Keyword Inventory')

@section('content')
    <x-nb.page-header
        title="Keyword Inventory per Website"
        description="Pusat pengelolaan keyword otomatis dari Google Search Console, import CSV manual, dan analisis artikel internal — terisolasi per website tanpa ketergantungan plugin Yoast."
        :accent="true"
    >
        <x-slot:actions>
            @if ($selectedWebsite && $canMutate)
                <form method="POST" action="{{ route('keyword-inventory.sync') }}" data-submit-lock>
                    @csrf
                    <input type="hidden" name="website_id" value="{{ $selectedWebsite->id }}">
                    <x-nb.button type="submit" size="sm" variant="support" icon="bi-arrow-repeat" loading-text="Menyinkronkan...">
                        Sync GSC &amp; Internal
                    </x-nb.button>
                </form>
                <x-nb.button
                    size="sm"
                    variant="primary"
                    icon="bi-plus-lg"
                    data-bs-toggle="modal"
                    data-bs-target="#addManualKeywordModal"
                >
                    Tambah Keyword Manual
                </x-nb.button>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    @if ($websites->isEmpty())
        <x-nb.state
            variant="empty"
            icon="bi-globe2"
            title="Belum ada website yang terdaftar"
            description="Tambahkan website melalui Website Connections terlebih dahulu agar inventaris keyword dapat dipisahkan secara akurat per website."
        >
            @if (auth()->user()?->isAdmin())
                <x-slot:actions>
                    <x-nb.button :href="route('websites.index')" size="sm" variant="primary" icon="bi-globe2">
                        Buka Website Connections
                    </x-nb.button>
                </x-slot:actions>
            @endif
        </x-nb.state>
    @else
        {{-- Real Keyword Overview Metrics (4 -> 2 -> 1 responsive grid, aligned card baselines) --}}
        @php
            $unsyncedCount = (int) ($overview['without_fresh_data'] ?? 0);
            $totalKwMeta = $unsyncedCount > 0
                ? number_format($unsyncedCount).' belum tersinkron'
                : 'Semua keyword tersinkron';
        @endphp
        <div class="row g-3 mb-4 nb-kpi-row">
            <div class="col-12 col-sm-6 col-xl-3">
                <x-nb.metric-card label="Total Keyword" :value="number_format($overview['total'])" icon="bi-key-fill" accent="primary" :meta="$totalKwMeta" />
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <x-nb.metric-card label="Dengan Clicks (GSC)" :value="number_format($overview['with_clicks'])" icon="bi-cursor-fill" :meta="number_format($overview['with_impressions']).' dengan impressions'" />
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <x-nb.metric-card label="Tren Meningkat" :value="number_format($overview['rising'])" icon="bi-graph-up-arrow" meta="vs periode sebelumnya" />
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <x-nb.metric-card label="Tren Menurun" :value="number_format($overview['declining'])" icon="bi-graph-down-arrow" meta="vs periode sebelumnya" />
            </div>
        </div>

        @if ($periodError)
            <x-nb.alert variant="warning" title="Rentang Periode Tidak Valid" class="mb-4">
                {{ $periodError }}
            </x-nb.alert>
        @endif

        @php
            $isAllPeriodActive = $filters['period'] === '' && $filters['start_date'] === '' && $filters['end_date'] === '';
            $isCustomPeriodActive = ! $isAllPeriodActive && ($filters['period'] === '' || $filters['period'] === 'custom');
            $activePeriodLabel = 'Semua Periode';
            if ($activePeriodRange && $activePeriodRange->isValid) {
                $activePeriodLabel = $activePeriodRange->label.' ('.$activePeriodRange->startDate.' s.d. '.$activePeriodRange->endDate.')';
            } elseif ($filters['start_date'] !== '' || $filters['end_date'] !== '') {
                $activePeriodLabel = trim(($filters['start_date'] ?: '…').' s.d. '.($filters['end_date'] ?: '…'));
            }
            $activeFilterCount = collect([
                $filters['q'],
                $filters['category'],
                $filters['status'],
                $filters['source'],
                $filters['article_id'] > 0 ? 'article' : '',
                $isAllPeriodActive ? '' : 'period',
            ])->filter(fn ($v) => $v !== '' && $v !== null)->count();
        @endphp

        <x-nb.filter-panel
            title="Filter Keyword & Periode"
            :active-count="$activeFilterCount"
            :reset-url="route('keyword-inventory.index', ['website_id' => $selectedWebsite?->id])"
        >
            {{-- Quick Period Preset Pills with clear active state --}}
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div class="d-flex flex-wrap align-items-center gap-2" role="group" aria-label="Pilih periode keyword">
                    <span class="small fw-bold text-muted me-1">Periode:</span>
                    <a
                        href="{{ route('keyword-inventory.index', array_merge(request()->except(['page', 'period', 'start_date', 'end_date']), ['website_id' => $selectedWebsite?->id])) }}"
                        class="btn-nb btn-nb-sm {{ $isAllPeriodActive ? 'btn-nb-primary is-period-active' : '' }}"
                        @if ($isAllPeriodActive) aria-current="true" @endif
                    >
                        Semua Periode
                    </a>
                    @foreach ($periodPresets as $preset)
                        @php
                            $isActivePreset = $filters['period'] === $preset->value;
                        @endphp
                        @if ($preset->value !== 'custom')
                            <a
                                href="{{ route('keyword-inventory.index', array_merge(request()->except(['page', 'start_date', 'end_date']), ['website_id' => $selectedWebsite?->id, 'period' => $preset->value])) }}"
                                class="btn-nb btn-nb-sm {{ $isActivePreset ? 'btn-nb-primary is-period-active' : '' }}"
                                @if ($isActivePreset) aria-current="true" @endif
                            >
                                {{ $preset->label() }}
                            </a>
                        @endif
                    @endforeach
                    @if ($isCustomPeriodActive)
                        <span class="nb-badge nb-badge-primary">Kustom Aktif</span>
                    @endif
                </div>
                <span class="small text-muted" data-active-period-indicator>
                    Periode aktif: <strong class="text-dark">{{ $activePeriodLabel }}</strong>
                </span>
            </div>

            <form method="GET" action="{{ route('keyword-inventory.index') }}" class="row g-3 align-items-end">
                @if ($websites->count() > 1)
                    <div class="col-12 col-md-4 col-lg-3">
                        <label for="website_id" class="nb-label mb-1">Website</label>
                        <select id="website_id" name="website_id" class="form-select nb-input" data-auto-submit>
                            @foreach ($websites as $site)
                                <option value="{{ $site->id }}" @selected($selectedWebsite?->id === $site->id)>
                                    {{ $site->name }} ({{ $site->domain }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input type="hidden" name="website_id" value="{{ $selectedWebsite?->id }}">
                @endif

                <div class="col-12 col-md-5 col-lg-3">
                    <label for="q" class="nb-label mb-1">Cari Keyword / URL (Server-side)</label>
                    <input
                        id="q"
                        type="search"
                        name="q"
                        value="{{ $filters['q'] }}"
                        class="form-control nb-input"
                        placeholder="Ketik kata kunci..."
                        data-keyword-ajax-url="{{ route('keyword-inventory.search', ['website_id' => $selectedWebsite?->id]) }}"
                    >
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="category" class="nb-label mb-1">Kategori</label>
                    <select id="category" name="category" class="form-select nb-input">
                        <option value="">Semua Kategori</option>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->value }}" @selected($filters['category'] === $cat->value)>
                                {{ $cat->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="source" class="nb-label mb-1">Sumber Data</label>
                    <select id="source" name="source" class="form-select nb-input">
                        <option value="">Semua Sumber</option>
                        @foreach ($sources as $src)
                            <option value="{{ $src->value }}" @selected($filters['source'] === $src->value)>
                                {{ $src->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="sort" class="nb-label mb-1">Urutkan</label>
                    <select id="sort" name="sort" class="form-select nb-input">
                        <option value="impressions" @selected($filters['sort'] === 'impressions')>Impressions</option>
                        <option value="clicks" @selected($filters['sort'] === 'clicks')>Clicks</option>
                        <option value="ctr" @selected($filters['sort'] === 'ctr')>CTR</option>
                        <option value="avg_position" @selected($filters['sort'] === 'avg_position')>Average Position</option>
                        <option value="keyword" @selected($filters['sort'] === 'keyword')>Keyword (A–Z)</option>
                    </select>
                </div>

                @if ($websiteArticles->isNotEmpty())
                    <div class="col-12 col-md-4 col-lg-3">
                        <label for="article_id" class="nb-label mb-1">Artikel</label>
                        <select id="article_id" name="article_id" class="form-select nb-input">
                            <option value="">Semua Artikel</option>
                            @foreach ($websiteArticles as $art)
                                <option value="{{ $art->id }}" @selected($filters['article_id'] === $art->id)>
                                    {{ \Illuminate\Support\Str::limit($art->title ?: $art->normalized_url, 48) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="start_date" class="nb-label mb-1">Kustom Mulai</label>
                    <input id="start_date" type="date" name="start_date" value="{{ $filters['start_date'] }}" class="form-control nb-input">
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="end_date" class="nb-label mb-1">Kustom Akhir</label>
                    <input id="end_date" type="date" name="end_date" value="{{ $filters['end_date'] }}" class="form-control nb-input">
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="status" class="nb-label mb-1">Status</label>
                    <select id="status" name="status" class="form-select nb-input">
                        <option value="">Semua Status</option>
                        <option value="active" @selected($filters['status'] === 'active')>Aktif</option>
                        <option value="monitoring" @selected($filters['status'] === 'monitoring')>Monitoring</option>
                        <option value="paused" @selected($filters['status'] === 'paused')>Dijeda</option>
                    </select>
                </div>

                <div class="col-12 col-lg-3 d-flex flex-wrap gap-2 justify-content-lg-end">
                    <x-nb.button :href="route('keyword-inventory.index', ['website_id' => $selectedWebsite?->id])" size="sm">Reset</x-nb.button>
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill">Terapkan Filter</x-nb.button>
                </div>
            </form>
        </x-nb.filter-panel>

        @if (! ($serpConfig['enabled'] ?? false))
            <x-nb.alert variant="info" title="Status SERP Provider: Belum Dikonfigurasi" class="mb-4">
                Data Google Search Console tetap berjalan penuh. Kolom <strong>Best Own Position (SERP)</strong> dan <strong>Competitors</strong> akan menampilkan hasil otomatis setelah SERP Provider diaktifkan oleh Master Admin, atau Anda dapat memasukkan snapshot manual pada halaman detail keyword.
            </x-nb.alert>
        @endif

        <x-nb.table caption="Daftar Keyword Inventory website terpilih">
            <x-slot:toolbar>
                <div class="fw-bold">
                    Keyword — {{ $selectedWebsite?->name }} ({{ $selectedWebsite?->domain }})
                </div>
                <span class="small text-muted">Best Own Position berasal dari SERP Snapshot; GSC Average Position berasal dari Google Search Console (bukan exact rank).</span>
            </x-slot:toolbar>

            <x-slot:mobileCards>
                @forelse ($items ?? [] as $item)
                    <div class="nb-mobile-card-item">
                        <div class="d-flex align-items-start justify-content-between gap-2">
                            <a href="{{ route('keyword-inventory.show', $item) }}" class="nb-mobile-card-title text-decoration-underline">
                                {{ $item->keyword }}
                            </a>
                            <x-nb.badge :variant="$item->best_own_position ? 'pass' : 'neutral'">
                                {{ $item->best_own_position ? '#'.$item->best_own_position.' SERP' : 'SERP —' }}
                            </x-nb.badge>
                        </div>
                        <div class="nb-mobile-card-meta">
                            @if ($item->search_intent)
                                <x-nb.badge variant="info">{{ ucfirst($item->search_intent) }}</x-nb.badge>
                            @endif
                            <span>GSC Avg: <strong class="text-dark">{{ $item->avg_position !== null ? number_format($item->avg_position, 1) : '—' }}</strong></span>
                            <span>Clicks: <strong class="text-dark">{{ $item->clicks !== null ? number_format($item->clicks) : '—' }}</strong></span>
                            <span>Own Pages: <strong class="text-dark">{{ $item->effectiveOwnPagesCount() }}</strong></span>
                            <span>Competitors: <strong class="text-dark">{{ (int) $item->competitors_count }}</strong></span>
                        </div>
                    </div>
                @empty
                    <x-nb.state
                        variant="empty"
                        icon="bi-key"
                        title="Belum ada keyword untuk website ini"
                        description="Hubungkan Google Search Console (otomatis terisi saat sync) atau tambahkan keyword manual."
                    />
                @endforelse
            </x-slot:mobileCards>

            <x-slot:head>
                <tr>
                    <th>Keyword</th>
                    <th>Search Intent</th>
                    <th class="text-end">Best Own Position</th>
                    <th class="text-end">GSC Avg. Position</th>
                    <th class="text-end">Clicks</th>
                    <th class="text-end">Impressions</th>
                    <th class="text-end">Own Pages</th>
                    <th class="text-end">Competitors</th>
                    <th>Last Checked</th>
                    <th class="text-end">Actions</th>
                </tr>
            </x-slot:head>

            @forelse ($items ?? [] as $item)
                <tr>
                    <td class="nb-url-cell">
                        <a href="{{ route('keyword-inventory.show', $item) }}" class="fw-bold text-decoration-underline text-dark">
                            {{ $item->keyword }}
                        </a>
                        <div class="small text-muted d-flex flex-wrap gap-1 mt-1">
                            <x-nb.badge :variant="$item->data_source->badgeVariant()">{{ $item->data_source->label() }}</x-nb.badge>
                        </div>
                    </td>
                    <td class="small">
                        <x-nb.badge variant="neutral">{{ $item->search_intent ? ucfirst($item->search_intent) : $item->category->label() }}</x-nb.badge>
                    </td>
                    <td class="text-end tabular-nums">
                        @if ($item->best_own_position !== null)
                            <x-nb.badge variant="pass">#{{ $item->best_own_position }}</x-nb.badge>
                        @elseif (! ($serpConfig['enabled'] ?? false))
                            <span class="small text-muted">Belum tersedia</span>
                        @else
                            <span class="small text-muted">Belum dicek</span>
                        @endif
                    </td>
                    <td class="text-end tabular-nums">{{ $item->avg_position !== null ? number_format($item->avg_position, 2) : '—' }}</td>
                    <td class="text-end tabular-nums fw-semibold">{{ $item->clicks !== null ? number_format($item->clicks) : '—' }}</td>
                    <td class="text-end tabular-nums">{{ $item->impressions !== null ? number_format($item->impressions) : '—' }}</td>
                    <td class="text-end tabular-nums fw-semibold">{{ $item->effectiveOwnPagesCount() }}</td>
                    <td class="text-end tabular-nums">
                        @if ((int) $item->competitors_count > 0)
                            <strong>{{ (int) $item->competitors_count }}</strong>
                        @elseif (! ($serpConfig['enabled'] ?? false))
                            <span class="small text-muted">Belum tersedia</span>
                        @else
                            <span class="small text-muted">0</span>
                        @endif
                    </td>
                    <td class="small text-muted text-nowrap">
                        {{ ($item->last_serp_checked_at ?? $item->last_synced_at ?? $item->updated_at)?->timezone(config('app.timezone'))->format('d M Y') }}
                    </td>
                    <td class="text-end">
                        <a href="{{ route('keyword-inventory.show', $item) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                            View Details
                        </a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="p-4">
                        <x-nb.state
                            variant="empty"
                            icon="bi-key"
                            title="Belum ada keyword untuk website ini"
                            description="Hubungkan Google Search Console (otomatis terisi saat sync), unggah CSV GSC, atau tambahkan keyword secara manual."
                        />
                    </td>
                </tr>
            @endforelse

            @if ($items && $items->hasPages())
                <x-slot:pagination>
                    {{ $items->links('pagination::bootstrap-5') }}
                </x-slot:pagination>
            @endif
        </x-nb.table>

        @if ($selectedWebsite && $canMutate)
            <x-nb.modal id="addManualKeywordModal" title="Tambah Keyword Manual — {{ $selectedWebsite->name }}">
                <form method="POST" action="{{ route('keyword-inventory.store') }}" data-submit-lock>
                    @csrf
                    <input type="hidden" name="website_id" value="{{ $selectedWebsite->id }}">
                    <x-nb.input name="keyword" label="Keyword" placeholder="Misal: jasa keamanan jaringan" :required="true" />
                    <x-nb.select
                        name="category"
                        label="Kategori Keyword"
                        :options="collect($categories)->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()"
                        selected="uncategorized"
                    />
                    <x-nb.input name="page_url" type="url" label="URL Halaman Terkait (Opsional)" placeholder="{{ rtrim($selectedWebsite->base_url, '/') }}/artikel-target" />
                    <div class="d-flex justify-content-end gap-2">
                        <x-nb.button data-bs-dismiss="modal">Batal</x-nb.button>
                        <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">
                            Simpan Keyword
                        </x-nb.button>
                    </div>
                </form>
            </x-nb.modal>
        @endif
    @endif
@endsection
