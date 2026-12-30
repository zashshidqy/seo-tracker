@extends('layouts.app')

@section('title', 'Competitor Analysis')
@section('breadcrumb', 'SEO TRACKER / Competitor Analysis')
@section('page_title', 'Competitor Analysis')

@section('content')
    <x-nb.page-header
        title="Competitor Intelligence Overview"
        description="Temukan domain kompetitor yang bersaing pada keyword website Anda berdasarkan snapshot SERP aktual. Tanpa angka estimasi traffic palsu."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$serpConfig['status_badge']">{{ $serpConfig['status_label'] }}</x-nb.badge>
            @if ($activeWebsite)
                <x-nb.badge variant="neutral" icon="bi-globe2">{{ $activeWebsite->domain }}</x-nb.badge>
            @endif
        </x-slot:badges>

        <x-slot:actions>
            <x-nb.button :href="route('keyword-inventory.index')" size="sm" variant="primary" icon="bi-key-fill">
                Buka Keyword Inventory
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Kompetitor Terdeteksi" :value="number_format($competitors->count())" icon="bi-people" source="Dari SERP snapshot" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Keyword Tersnapshot" :value="number_format($totalSnapshots)" icon="bi-camera" source="Latest completed snapshots" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Kompetitor Dipantau" :value="number_format($competitors->where('is_tracked', true)->count())" icon="bi-bookmark-check" source="Tracked domains" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="SERP Provider" :value="$serpConfig['provider_label']" icon="bi-search" :source="$serpConfig['status_label']" />
        </div>
    </div>

    <x-nb.card title="Daftar Domain Kompetitor" subtitle="Kompetitor dideteksi otomatis dari hasil organik SERP snapshot (API resmi maupun Manual Import) yang bukan domain milik Anda sendiri.">
        <form method="GET" action="{{ route('competitors.index') }}" class="row g-2 align-items-end mb-3">
            <div class="col-12 col-md-6">
                <label for="comp_q" class="nb-label">Cari Domain Kompetitor</label>
                <input id="comp_q" type="text" name="q" value="{{ $search }}" class="form-control nb-input" placeholder="contoh: kompetitor.com">
            </div>
            <div class="col-12 col-md-3">
                <div class="form-check mb-2">
                    <input id="show_ignored" type="checkbox" name="show_ignored" value="1" class="form-check-input nb-checkbox" @checked($showIgnored)>
                    <label for="show_ignored" class="form-check-label small fw-semibold">Tampilkan domain diabaikan</label>
                </div>
            </div>
            <div class="col-12 col-md-3">
                <button type="submit" class="btn-nb btn-nb-primary w-100">Terapkan Filter</button>
            </div>
        </form>

        @if ($competitors->isEmpty())
            <x-nb.state
                variant="empty"
                icon="bi-binoculars"
                title="Belum ada data kompetitor dari SERP snapshot"
                :description="($serpConfig['enabled'] ?? false)
                    ? 'Buka Keyword Inventory lalu klik Refresh Ranking pada keyword target untuk mendeteksi kompetitor di hasil organik Google.'
                    : 'SERP provider belum dikonfigurasi oleh Master Admin. Anda tetap dapat mengimpor snapshot SERP manual pada detail keyword di Keyword Inventory.'"
            />
        @else
            <div class="table-responsive">
                <table class="table nb-table mb-0">
                    <thead>
                        <tr>
                            <th>Competitor Domain</th>
                            <th class="text-end">Shared Keywords</th>
                            <th class="text-end">Ranks Higher</th>
                            <th class="text-end">Own Pages Ranking</th>
                            <th class="text-end">Competitor Pages</th>
                            <th>Last SERP Check</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($competitors as $row)
                            <tr>
                                <td>
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="fw-bold">{{ $row['domain'] }}</span>
                                        @if ($row['is_tracked'])
                                            <x-nb.badge variant="pass">Tracked</x-nb.badge>
                                        @endif
                                        @if ($row['is_ignored'])
                                            <x-nb.badge variant="neutral">Ignored</x-nb.badge>
                                        @endif
                                    </div>
                                    <div class="small text-muted">
                                        Posisi terbaik: <strong>#{{ $row['best_position'] }}</strong> pada <em>{{ $row['sample_keyword'] }}</em>
                                    </div>
                                </td>
                                <td class="text-end fw-bold tabular-nums">{{ number_format($row['shared_keywords']) }}</td>
                                <td class="text-end tabular-nums">
                                    <x-nb.badge :variant="$row['ranks_higher_count'] > 0 ? 'warning' : 'pass'">
                                        {{ number_format($row['ranks_higher_count']) }}
                                    </x-nb.badge>
                                </td>
                                <td class="text-end tabular-nums">{{ number_format($row['own_pages_ranking']) }}</td>
                                <td class="text-end tabular-nums">{{ number_format($row['competitor_pages_count']) }}</td>
                                <td class="small text-muted text-nowrap">
                                    {{ $row['last_checked_at']?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <a href="{{ route('keyword-inventory.show', ['keywordItem' => $row['sample_keyword_id'], 'tab' => 'compare']) }}" class="btn-nb btn-nb-sm btn-nb-primary">
                                            Compare Page
                                        </a>
                                        @if ($canMutate)
                                            @if (! $row['is_tracked'] && ! $row['is_ignored'])
                                                <form method="POST" action="{{ route('competitors.toggle-domain') }}">
                                                    @csrf
                                                    <input type="hidden" name="domain" value="{{ $row['domain'] }}">
                                                    <input type="hidden" name="action" value="track">
                                                    <input type="hidden" name="sample_keyword_id" value="{{ $row['sample_keyword_id'] }}">
                                                    <button type="submit" class="btn-nb btn-nb-sm btn-nb-outline">Track</button>
                                                </form>
                                            @endif
                                            <form method="POST" action="{{ route('competitors.toggle-domain') }}">
                                                @csrf
                                                <input type="hidden" name="domain" value="{{ $row['domain'] }}">
                                                <input type="hidden" name="action" value="{{ $row['is_ignored'] ? 'unignore' : 'ignore' }}">
                                                <button type="submit" class="btn-nb btn-nb-sm btn-nb-ghost">
                                                    {{ $row['is_ignored'] ? 'Aktifkan' : 'Ignore' }}
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-nb.card>
@endsection
