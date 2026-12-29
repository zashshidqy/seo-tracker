@extends('layouts.app')

@section('title', $item->keyword.' — Keyword Inventory')
@section('breadcrumb', 'SEO TRACKER / Keyword Inventory / Detail')
@section('page_title', $item->keyword)

@section('content')
    <x-nb.page-header
        :title="$item->keyword"
        :description="'Website: '.$item->website->name.' ('.$item->website->domain.')'"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$item->data_source->badgeVariant()">{{ $item->data_source->label() }}</x-nb.badge>
            <x-nb.badge variant="neutral">{{ $item->category->label() }}</x-nb.badge>
        </x-slot:badges>
        <x-slot:actions>
            <x-nb.button :href="route('keyword-inventory.index', ['website_id' => $item->website_id])" size="sm" icon="bi-arrow-left">
                Kembali ke Inventory
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="Clicks" :value="$item->clicks !== null ? number_format($item->clicks) : '—'" icon="bi-cursor-fill" accent="primary" :source="$item->data_source->label()" />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="Impressions" :value="$item->impressions !== null ? number_format($item->impressions) : '—'" icon="bi-eye-fill" accent="support" :source="$item->data_source->label()" />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="CTR" :value="$item->ctr !== null ? number_format($item->ctr * 100, 2).'%' : '—'" icon="bi-percent" accent="secondary" :source="$item->data_source->label()" />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="Average Position" :value="$item->avg_position !== null ? number_format($item->avg_position, 2) : '—'" icon="bi-bar-chart-line-fill" meta="Posisi rata-rata GSC (bukan exact rank)" :source="$item->data_source->label()" />
        </div>
    </div>

    <div class="row g-4">
        <div class="col-12 col-lg-6 d-flex flex-column gap-4">
            <x-nb.card title="Informasi Keyword & Kategori" :accent="true">
                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Website</dt>
                        <dd class="fw-bold">{{ $item->website->name }} ({{ $item->website->domain }})</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>URL Halaman</dt>
                        <dd>{{ $item->page_url ?: 'Belum tertaut' }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Periode Data</dt>
                        <dd>
                            @if ($item->period_start && $item->period_end)
                                {{ $item->period_start->format('d M Y') }} s.d. {{ $item->period_end->format('d M Y') }}
                            @else
                                <span class="text-muted">Belum ada periode GSC</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Diperbarui Terakhir</dt>
                        <dd>{{ ($item->last_synced_at ?? $item->updated_at)?->timezone(config('app.timezone'))->format('d M Y H:i') }}</dd>
                    </div>
                </dl>

                @if ($canMutate)
                    <form method="POST" action="{{ route('keyword-inventory.update', $item) }}" class="row g-2 align-items-end">
                        @csrf
                        @method('PATCH')
                        <div class="col-12 col-sm-6">
                            <label for="category" class="nb-label mb-1">Kategori</label>
                            <select id="category" name="category" class="form-select nb-input">
                                @foreach ($categories as $cat)
                                    <option value="{{ $cat->value }}" @selected($item->category === $cat)>{{ $cat->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="status" class="nb-label mb-1">Status</label>
                            <select id="status" name="status" class="form-select nb-input">
                                <option value="active" @selected($item->status === 'active')>Aktif</option>
                                <option value="monitoring" @selected($item->status === 'monitoring')>Monitoring</option>
                                <option value="paused" @selected($item->status === 'paused')>Dijeda</option>
                                <option value="archived" @selected($item->status === 'archived')>Arsip</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <x-nb.button type="submit" variant="primary" size="sm" icon="bi-save">Simpan Perubahan</x-nb.button>
                        </div>
                    </form>
                @endif
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-6 d-flex flex-column gap-4">
            <x-nb.card title="Informasi Kompetitor (Halaman Pertama Google)">
                @if (! ($competitorLookup['available'] ?? false))
                    <x-nb.alert variant="info" title="Sumber Data Kompetitor Otomatis Belum Tersedia" class="mb-3">
                        {{ $competitorLookup['message'] }}
                        <div class="small mt-1">
                            Google Search Console tidak menyediakan posisi domain pihak lain. Anda tetap dapat mencatat domain kompetitor secara manual di bawah ini.
                        </div>
                    </x-nb.alert>
                @endif

                @if ($item->competitors->isNotEmpty())
                    <div class="d-flex flex-column gap-2 mb-3">
                        @foreach ($item->competitors as $comp)
                            <div class="nb-mobile-card-item">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <div class="fw-bold">{{ $comp->competitor_domain }}</div>
                                    <div class="d-flex align-items-center gap-2">
                                        <x-nb.badge variant="neutral">{{ strtoupper($comp->provider) }}</x-nb.badge>
                                        @if ($canMutate)
                                            <form method="POST" action="{{ route('keyword-inventory.competitors.destroy', [$item, $comp]) }}">
                                                @csrf
                                                @method('DELETE')
                                                <x-nb.button type="submit" size="sm" variant="danger" icon="bi-trash3" aria-label="Hapus kompetitor"></x-nb.button>
                                            </form>
                                        @endif
                                    </div>
                                </div>
                                @if ($comp->competitor_url)
                                    <div class="nb-mobile-card-url">{{ $comp->competitor_url }}</div>
                                @endif
                                @if ($comp->notes)
                                    <div class="small text-muted">{{ $comp->notes }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($canMutate)
                    <form method="POST" action="{{ route('keyword-inventory.competitors.store', $item) }}" class="row g-2">
                        @csrf
                        <div class="col-12 col-sm-6">
                            <label for="competitor_domain" class="nb-label mb-1">Domain Kompetitor (Manual)</label>
                            <input id="competitor_domain" type="text" name="competitor_domain" class="form-control nb-input" placeholder="kompetitor.com" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="competitor_url" class="nb-label mb-1">URL Halaman (Opsional)</label>
                            <input id="competitor_url" type="url" name="competitor_url" class="form-control nb-input" placeholder="https://kompetitor.com/artikel">
                        </div>
                        <div class="col-12">
                            <label for="notes" class="nb-label mb-1">Catatan (Opsional)</label>
                            <input id="notes" type="text" name="notes" class="form-control nb-input" placeholder="Observasi konten kompetitor...">
                        </div>
                        <div class="col-12">
                            <x-nb.button type="submit" size="sm" variant="secondary" icon="bi-plus-lg">Catat Kompetitor Manual</x-nb.button>
                        </div>
                    </form>
                @endif
            </x-nb.card>
        </div>
    </div>
@endsection
