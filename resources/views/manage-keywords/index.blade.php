@extends('layouts.app')

@section('title', 'Manage Keywords')
@section('breadcrumb', 'SEO TRACKER / Search Performance / Keyword Monitor / Manage Keywords')
@section('page_title', 'Manage Keywords')

@section('content')
    <x-nb.page-header
        title="Manage Keywords"
        description="Kelola daftar keyword target untuk pemantauan posisi organik Google Indonesia (Desktop & Mobile terpisah, 100% gratis melalui observasi manual & GSC)."
        badge="BETA"
        :accent="true"
    >
        <x-slot:actions>
            <x-nb.button :href="route('keywords.index', ['tab' => 'overview'])" size="sm" icon="bi-binoculars-fill">
                Keyword Monitor
            </x-nb.button>
            @can('create', App\Models\ManagedKeyword::class)
                <x-nb.button :href="route('manage-keywords.create')" size="sm" variant="primary" icon="bi-plus-lg">
                    + Tambah Keyword
                </x-nb.button>
            @endcan
        </x-slot:actions>
    </x-nb.page-header>

    <x-nb.card class="mb-4" title="Filter &amp; Pencarian Keyword">
        <form method="GET" action="{{ route('manage-keywords.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-6">
                <x-nb.input name="q" label="Cari Keyword" :value="$filters['q']" placeholder="Ketik kata kunci..." />
            </div>
            <div class="col-12 col-md-3">
                <x-nb.select
                    name="status"
                    label="Status Monitoring"
                    :options="['' => 'Semua Status', 'active' => 'Aktif', 'inactive' => 'Nonaktif']"
                    :selected="$filters['status']"
                />
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill" class="flex-grow-1">Terapkan</x-nb.button>
                <x-nb.button :href="route('manage-keywords.index')" size="sm" icon="bi-arrow-counterclockwise">Reset</x-nb.button>
            </div>
        </form>
    </x-nb.card>

    <x-nb.table caption="Daftar keyword manual">
        <x-slot:toolbar>
            <span class="fw-bold">Daftar Managed Keywords ({{ number_format($keywords->total()) }})</span>
        </x-slot:toolbar>

        <x-slot:head>
            <tr>
                <th>Keyword &amp; Target URL</th>
                <th>Konfigurasi</th>
                <th>Desktop (Manual)</th>
                <th>Mobile (Manual)</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
            </tr>
        </x-slot:head>

        @forelse ($keywords as $item)
            @php
                $desktopCfg = $item->configurationFor(\App\Enums\SerpDevice::Desktop);
                $mobileCfg = $item->configurationFor(\App\Enums\SerpDevice::Mobile);
                $desktopSnap = $desktopCfg?->latestSnapshot;
                $mobileSnap = $mobileCfg?->latestSnapshot;
                $desktopFmt = \App\Services\Serp\SerpRankFormatter::format($desktopSnap?->domain_rank, $desktopSnap?->status);
                $mobileFmt = \App\Services\Serp\SerpRankFormatter::format($mobileSnap?->domain_rank, $mobileSnap?->status);
                $googleUrl = \App\Services\Serp\GoogleSearchUrlBuilder::build($item->keyword, $item->country_code, $item->language_code);
            @endphp
            <tr>
                <td class="nb-url-cell">
                    <a href="{{ route('manage-keywords.show', $item) }}" class="fw-bold text-dark text-decoration-underline">{{ $item->keyword }}</a>
                    @if ($item->target_url)
                        <div class="small text-muted mt-1">Target: {{ $item->target_url }}</div>
                    @endif
                </td>
                <td class="small">
                    <div class="fw-semibold">{{ $item->location_name }}</div>
                    <div class="text-muted">{{ $item->country_code }} · {{ $item->language_code }} · Maks 30</div>
                </td>
                <td><span class="fw-bold">{{ $desktopFmt['rank_display'] }}</span></td>
                <td><span class="fw-bold">{{ $mobileFmt['rank_display'] }}</span></td>
                <td>
                    <x-nb.badge :variant="$item->is_active ? 'pass' : 'neutral'">
                        {{ $item->is_active ? 'Aktif' : 'Nonaktif' }}
                    </x-nb.badge>
                </td>
                <td class="text-end">
                    <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                        <a href="{{ $googleUrl }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                            <i class="bi bi-google" aria-hidden="true"></i>
                            Periksa di Google
                        </a>
                        <x-nb.button :href="route('manage-keywords.show', $item)" size="sm" icon="bi-eye">Detail</x-nb.button>
                        @can('update', $item)
                            <x-nb.button :href="route('manage-keywords.edit', $item)" size="sm" icon="bi-pencil">Edit</x-nb.button>
                        @endcan
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="p-4">
                    <x-nb.state variant="empty" icon="bi-tags" title="Belum ada keyword manual terdaftar" description="Klik '+ Tambah Keyword' untuk menambahkan keyword target baru." />
                </td>
            </tr>
        @endforelse

        @if ($keywords->hasPages())
            <x-slot:pagination>{{ $keywords->links() }}</x-slot:pagination>
        @endif
    </x-nb.table>
@endsection
