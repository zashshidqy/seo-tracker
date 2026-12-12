@extends('layouts.app')

@section('title', 'Manage Keywords (Beta)')

@section('content')
    <x-nb.card class="mb-4" :accent="true">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="d-flex align-items-center gap-2 flex-wrap mb-1">
                    <h1 class="h4 fw-bold mb-0">Manage Keywords</h1>
                    <x-nb.badge variant="warning">BETA</x-nb.badge>
                    <x-nb.badge variant="info">{{ $provider['location_label'] }}</x-nb.badge>
                    <x-nb.badge :variant="$provider['is_configured'] ? 'pass' : 'warning'">
                        {{ $provider['is_configured'] ? 'Provider: '.$provider['display_name'] : 'Provider belum dikonfigurasi' }}
                    </x-nb.badge>
                </div>
                <p class="mb-0 small text-muted">
                    Kelola daftar keyword manual untuk pelacakan posisi organik Google (<strong>Desktop</strong> &amp; <strong>Mobile</strong> terpisah, Indonesia umum, kedalaman 30 hasil).
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <x-nb.button :href="route('keywords.index')" icon="bi-binoculars-fill">
                    Buka Keyword Monitor
                </x-nb.button>
                @can('create', App\Models\ManagedKeyword::class)
                    <x-nb.button :href="route('manage-keywords.create')" variant="primary" icon="bi-plus-lg">
                        + Tambah Keyword
                    </x-nb.button>
                @endcan
            </div>
        </div>

        <div class="row g-3 mt-2 pt-3 border-top">
            <div class="col-6 col-lg-3">
                <div class="small text-muted">Keyword Aktif</div>
                <div class="fw-bold fs-5">{{ number_format($usage['active_keywords']) }}</div>
                <div class="small text-muted">Desktop: {{ $usage['active_desktop_configs'] }} · Mobile: {{ $usage['active_mobile_configs'] }}</div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="small text-muted">Estimasi Request Mingguan</div>
                <div class="fw-bold fs-5">{{ number_format($usage['weekly_requests']) }} req</div>
                <div class="small text-muted">~{{ number_format($usage['monthly_requests']) }} req / bulan (4x)</div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="small text-muted">Estimasi Biaya ({{ $provider['name'] }})</div>
                <div class="fw-bold fs-5">${{ number_format($usage['estimated_weekly_cost_usd'], 4) }} / minggu</div>
                <div class="small text-muted">~${{ number_format($usage['estimated_monthly_cost_usd'], 4) }} / bulan · ${{ number_format($usage['unit_cost_usd'], 4) }}/req</div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="small text-muted">Konfigurasi Default</div>
                <div class="fw-bold">Google · ID · id · Depth 30</div>
                <div class="small text-muted">
                    @if ($provider['indonesia_location_code'])
                        Location code resmi: <code>{{ $provider['indonesia_location_code'] }}</code>
                    @else
                        Lokasi: Indonesia (country-level)
                    @endif
                </div>
            </div>
        </div>
    </x-nb.card>

    @if (! $provider['is_configured'])
        <x-nb.alert variant="warning" title="Provider SERP Belum Dikonfigurasi" class="mb-4">
            Anda tetap dapat menambah, mengedit, dan mengatur daftar keyword manual sekarang. Namun pemeriksaan posisi SERP tidak akan berjalan (status <strong>Provider belum dikonfigurasi</strong>) hingga kredensial provider dikonfigurasi pada environment backend.
        </x-nb.alert>
    @endif

    <x-nb.card class="mb-4" title="Filter & Pencarian Keyword">
        <form method="GET" action="{{ route('manage-keywords.index') }}" class="row g-3 align-items-end">
            <div class="col-12 col-md-6">
                <x-nb.input
                    name="q"
                    label="Cari Keyword"
                    :value="$filters['q']"
                    placeholder="Ketik kata kunci..."
                />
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
                <x-nb.button type="submit" variant="primary" icon="bi-funnel-fill" class="flex-grow-1">
                    Terapkan
                </x-nb.button>
                <x-nb.button :href="route('manage-keywords.index')" icon="bi-arrow-counterclockwise">
                    Reset
                </x-nb.button>
            </div>
        </form>
    </x-nb.card>

    <x-nb.table caption="Daftar keyword manual SERP Rank Tracking">
        <x-slot:toolbar>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold">
                    <i class="bi bi-tags-fill me-1" aria-hidden="true"></i>
                    Daftar Managed Keywords ({{ number_format($keywords->total()) }})
                </span>
                @can('sync', App\Models\ManagedKeyword::class)
                    @if ($usage['requests_per_full_run'] > 0)
                        <form method="POST" action="{{ route('serp.sync.all') }}" data-submit-lock>
                            @csrf
                            <input type="hidden" name="device_scope" value="both">
                            <x-nb.button
                                type="submit"
                                size="sm"
                                variant="primary"
                                icon="bi-arrow-clockwise"
                                :disabled="! $provider['is_configured']"
                                loading-text="Memulai..."
                            >
                                Periksa Seluruh Keyword Aktif
                            </x-nb.button>
                        </form>
                    @endif
                @endcan
            </div>
        </x-slot:toolbar>

        <x-slot:head>
            <tr>
                <th>Keyword &amp; Target URL</th>
                <th>Konfigurasi</th>
                <th>Desktop</th>
                <th>Mobile</th>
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
                $desktopFmt = \App\Services\Serp\SerpRankFormatter::format(
                    $desktopSnap?->domain_rank,
                    $desktopSnap?->status ?? ($provider['is_configured'] ? null : \App\Enums\SerpCheckStatus::ProviderUnconfigured),
                    $desktopCfg?->search_depth ?? 30
                );
                $mobileFmt = \App\Services\Serp\SerpRankFormatter::format(
                    $mobileSnap?->domain_rank,
                    $mobileSnap?->status ?? ($provider['is_configured'] ? null : \App\Enums\SerpCheckStatus::ProviderUnconfigured),
                    $mobileCfg?->search_depth ?? 30
                );
            @endphp
            <tr>
                <td>
                    <a href="{{ route('manage-keywords.show', $item) }}" class="fw-bold text-dark text-decoration-underline">
                        {{ $item->keyword }}
                    </a>
                    @if ($item->target_url)
                        <div class="small text-muted text-break mt-1">
                            Target: <a href="{{ $item->target_url }}" target="_blank" rel="noopener noreferrer" class="text-dark">{{ $item->target_url }}</a>
                        </div>
                    @endif
                    @if ($item->notes)
                        <div class="small text-muted mt-1">{{ \Illuminate\Support\Str::limit($item->notes, 90) }}</div>
                    @endif
                </td>
                <td>
                    <div class="small fw-semibold">{{ $item->location_name }}</div>
                    <div class="small text-muted">
                        {{ $item->country_code }} · {{ $item->language_code }} · Depth {{ $item->search_depth }}
                    </div>
                    <div class="mt-1 d-flex gap-1">
                        @if ($desktopCfg?->is_active)
                            <x-nb.badge variant="info">Desktop</x-nb.badge>
                        @endif
                        @if ($mobileCfg?->is_active)
                            <x-nb.badge variant="info">Mobile</x-nb.badge>
                        @endif
                    </div>
                </td>
                <td>
                    <div class="fw-bold">{{ $desktopFmt['rank_display'] }}</div>
                    <div class="small text-muted">
                        {{ $desktopSnap?->checked_at ? $desktopSnap->checked_at->timezone(config('app.timezone'))->format('d M Y H:i') : $desktopFmt['status_label'] }}
                    </div>
                </td>
                <td>
                    <div class="fw-bold">{{ $mobileFmt['rank_display'] }}</div>
                    <div class="small text-muted">
                        {{ $mobileSnap?->checked_at ? $mobileSnap->checked_at->timezone(config('app.timezone'))->format('d M Y H:i') : $mobileFmt['status_label'] }}
                    </div>
                </td>
                <td>
                    <x-nb.badge :variant="$item->is_active ? 'pass' : 'neutral'">
                        {{ $item->is_active ? 'Active' : 'Inactive' }}
                    </x-nb.badge>
                </td>
                <td class="text-end">
                    <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                        <x-nb.button :href="route('manage-keywords.show', $item)" size="sm" icon="bi-eye">
                            Detail
                        </x-nb.button>
                        @can('sync', App\Models\ManagedKeyword::class)
                            @if ($item->is_active)
                                <form method="POST" action="{{ route('serp.sync.single', $item) }}" data-submit-lock>
                                    @csrf
                                    <input type="hidden" name="device_scope" value="both">
                                    <x-nb.button type="submit" size="sm" variant="primary" icon="bi-arrow-clockwise" :disabled="! $provider['is_configured']">
                                        Periksa
                                    </x-nb.button>
                                </form>
                            @endif
                        @endcan
                        @can('update', $item)
                            <x-nb.button :href="route('manage-keywords.edit', $item)" size="sm" icon="bi-pencil">
                                Edit
                            </x-nb.button>
                            <form method="POST" action="{{ route('manage-keywords.toggle-active', $item) }}">
                                @csrf
                                @method('PATCH')
                                <x-nb.button type="submit" size="sm" :icon="$item->is_active ? 'bi-pause-circle' : 'bi-play-circle'">
                                    {{ $item->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                </x-nb.button>
                            </form>
                        @endcan
                        @can('delete', $item)
                            <form
                                method="POST"
                                action="{{ route('manage-keywords.destroy', $item) }}"
                                onsubmit="return confirm('Hapus keyword ini dari daftar aktif? Histori snapshot tetap tersimpan di arsip database.');"
                            >
                                @csrf
                                @method('DELETE')
                                <x-nb.button type="submit" size="sm" variant="danger" icon="bi-trash">
                                    Hapus
                                </x-nb.button>
                            </form>
                        @endcan
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="p-4">
                    <x-nb.state
                        variant="empty"
                        icon="bi-tags"
                        title="Belum ada keyword manual terdaftar"
                        description="Klik tombol '+ Tambah Keyword' untuk mulai memantau posisi organik Google Indonesia (Desktop & Mobile)."
                    />
                </td>
            </tr>
        @endforelse

        @if ($keywords->hasPages())
            <x-slot:footer>
                {{ $keywords->links() }}
            </x-slot:footer>
        @endif
    </x-nb.table>
@endsection
