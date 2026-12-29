@extends('layouts.app')

@section('title', 'Keyword Inventory')
@section('breadcrumb', 'SEO TRACKER / Search Performance / Keyword Inventory')
@section('page_title', 'Keyword Inventory')

@section('content')
    <x-nb.page-header
        title="Keyword Inventory per Website"
        description="Pusat inventaris keyword terisolasi per website dari Google Search Console, input manual, dan analisis artikel internal — tanpa ketergantungan plugin Yoast dan tanpa angka dummy."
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
        <x-nb.card title="Pilih Website & Filter Keyword" class="mb-4">
            <form method="GET" action="{{ route('keyword-inventory.index') }}" class="row g-3 align-items-end">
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

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="start_date" class="nb-label mb-1">Periode Mulai</label>
                    <input id="start_date" type="date" name="start_date" value="{{ $filters['start_date'] }}" class="form-control nb-input">
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="end_date" class="nb-label mb-1">Periode Akhir</label>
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

                <div class="col-12 col-lg-6 d-flex flex-wrap gap-2 justify-content-lg-end">
                    <x-nb.button :href="route('keyword-inventory.index', ['website_id' => $selectedWebsite?->id])" size="sm">Reset</x-nb.button>
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill">Terapkan Filter</x-nb.button>
                </div>
            </form>
        </x-nb.card>

        <x-nb.table caption="Daftar Keyword Inventory website terpilih">
            <x-slot:toolbar>
                <div class="fw-bold">
                    Keyword — {{ $selectedWebsite?->name }} ({{ $selectedWebsite?->domain }})
                </div>
                <span class="small text-muted">Average Position adalah posisi rata-rata GSC, bukan exact ranking.</span>
            </x-slot:toolbar>

            <x-slot:mobileCards>
                @forelse ($items ?? [] as $item)
                    <div class="nb-mobile-card-item">
                        <div class="d-flex align-items-start justify-content-between gap-2">
                            <a href="{{ route('keyword-inventory.show', $item) }}" class="nb-mobile-card-title text-decoration-underline">
                                {{ $item->keyword }}
                            </a>
                            <x-nb.badge :variant="$item->data_source->badgeVariant()">
                                {{ $item->data_source->label() }}
                            </x-nb.badge>
                        </div>
                        <div class="nb-mobile-card-meta">
                            <x-nb.badge variant="neutral">{{ $item->category->label() }}</x-nb.badge>
                            <span>Clicks: <strong class="text-dark">{{ $item->clicks !== null ? number_format($item->clicks) : '—' }}</strong></span>
                            <span>Impr: <strong class="text-dark">{{ $item->impressions !== null ? number_format($item->impressions) : '—' }}</strong></span>
                            <span>Avg Pos: <strong class="text-dark">{{ $item->avg_position !== null ? number_format($item->avg_position, 1) : '—' }}</strong></span>
                        </div>
                        @if ($item->page_url)
                            <div class="nb-mobile-card-url">{{ $item->page_url }}</div>
                        @endif
                    </div>
                @empty
                    <x-nb.state
                        variant="empty"
                        icon="bi-key"
                        title="Belum ada keyword untuk website ini"
                        description="Jalankan Sync GSC & Internal atau tambahkan keyword secara manual (tidak wajib menghubungkan GSC atau Yoast)."
                    />
                @endforelse
            </x-slot:mobileCards>

            <x-slot:head>
                <tr>
                    <th>Keyword &amp; Halaman</th>
                    <th>Kategori &amp; Sumber</th>
                    <th class="text-end">Clicks</th>
                    <th class="text-end">Impressions</th>
                    <th class="text-end">CTR</th>
                    <th class="text-end">Avg. Position</th>
                    <th>Diperbarui</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </x-slot:head>

            @forelse ($items ?? [] as $item)
                <tr>
                    <td class="nb-url-cell">
                        <a href="{{ route('keyword-inventory.show', $item) }}" class="fw-bold text-decoration-underline text-dark">
                            {{ $item->keyword }}
                        </a>
                        <div class="small text-muted text-break">{{ $item->page_url ?: 'Belum tertaut ke URL' }}</div>
                    </td>
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                            <x-nb.badge variant="neutral">{{ $item->category->label() }}</x-nb.badge>
                            <x-nb.badge :variant="$item->data_source->badgeVariant()">{{ $item->data_source->label() }}</x-nb.badge>
                        </div>
                    </td>
                    <td class="text-end tabular-nums fw-semibold">{{ $item->clicks !== null ? number_format($item->clicks) : '—' }}</td>
                    <td class="text-end tabular-nums">{{ $item->impressions !== null ? number_format($item->impressions) : '—' }}</td>
                    <td class="text-end tabular-nums">{{ $item->ctr !== null ? number_format($item->ctr * 100, 2).'%' : '—' }}</td>
                    <td class="text-end tabular-nums">{{ $item->avg_position !== null ? number_format($item->avg_position, 2) : '—' }}</td>
                    <td class="small text-muted">
                        {{ ($item->last_synced_at ?? $item->updated_at)?->timezone(config('app.timezone'))->format('d M Y') }}
                    </td>
                    <td class="text-end">
                        <x-nb.button :href="route('keyword-inventory.show', $item)" size="sm" variant="primary" icon="bi-eye">
                            Detail
                        </x-nb.button>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="p-4">
                        <x-nb.state
                            variant="empty"
                            icon="bi-key"
                            title="Belum ada keyword untuk website ini"
                            description="Jalankan Sync GSC & Internal atau tambahkan keyword secara manual (tidak wajib menghubungkan GSC atau Yoast)."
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
