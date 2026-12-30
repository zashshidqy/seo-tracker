@extends('layouts.app')

@section('title', 'Competitor Management & Analysis')
@section('breadcrumb', 'SEO TRACKER / Competitor Analysis')
@section('page_title', 'Competitor Analysis')

@section('content')
    <x-nb.page-header
        title="Competitor Management & Unified SEO Analysis"
        description="Tambahkan website kompetitor dan analisis seluruh halaman publiknya menggunakan Unified SEO Analysis Engine yang sama dengan website milik sendiri."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="info" icon="bi-cpu">Unified Public Engine</x-nb.badge>
            @if ($activeWebsite)
                <x-nb.badge variant="neutral" icon="bi-globe2">Own: {{ $activeWebsite->domain }}</x-nb.badge>
            @endif
        </x-slot:badges>

        <x-slot:actions>
            <x-nb.button :href="route('keyword-inventory.index')" size="sm" icon="bi-key-fill">
                Keyword Inventory
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    @if ($canMutate)
        <x-nb.card title="Tambah Website Kompetitor" subtitle="Cukup masukkan nama dan URL publik kompetitor. Tidak memerlukan akses CMS, API key, atau login kompetitor." class="mb-4">
            <form method="POST" action="{{ route('competitors.store') }}" class="row g-3 align-items-end" data-submit-lock>
                @csrf
                <div class="col-12 col-md-3">
                    <label for="comp_name" class="nb-label">Nama Kompetitor</label>
                    <input id="comp_name" type="text" name="name" value="{{ old('name') }}" class="form-control nb-input" required maxlength="120" placeholder="Contoh: Kompetitor A">
                </div>
                <div class="col-12 col-md-4">
                    <label for="comp_url" class="nb-label">Website URL</label>
                    <input id="comp_url" type="text" name="url" value="{{ old('url') }}" class="form-control nb-input" required maxlength="500" placeholder="https://kompetitor.com">
                </div>
                <div class="col-12 col-md-3">
                    <label for="comp_desc" class="nb-label">Deskripsi (Opsional)</label>
                    <input id="comp_desc" type="text" name="description" value="{{ old('description') }}" class="form-control nb-input" maxlength="1000" placeholder="Catatan singkat fokus bisnis...">
                </div>
                <div class="col-12 col-md-2">
                    <button type="submit" class="btn-nb btn-nb-primary w-100" data-loading-text="Menyimpan...">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i>
                        <span>Add Competitor</span>
                    </button>
                </div>
            </form>
        </x-nb.card>
    @endif

    {{-- Section 1: Managed Competitor Websites (Full Feature Parity) --}}
    <x-nb.card title="Website Kompetitor Terdaftar ({{ $managedCompetitors->count() }})" subtitle="Setiap kompetitor mendukung crawl publik, technical & on-page audit, analisis artikel, internal links, schema, content gap, dan monitoring mingguan." class="mb-4">
        @if ($managedCompetitors->isEmpty())
            <x-nb.state
                variant="empty"
                icon="bi-building-add"
                title="Belum ada website kompetitor terdaftar"
                description="Gunakan formulir di atas untuk menambahkan website kompetitor pertama Anda dan mulai analisis SEO menyeluruh secara gratis."
            />
        @else
            <div class="table-responsive">
                <table class="table nb-table mb-0">
                    <thead>
                        <tr>
                            <th>Kompetitor</th>
                            <th>Status Crawl</th>
                            <th class="text-end">Halaman</th>
                            <th class="text-end">Perubahan</th>
                            <th>Monitoring Mingguan</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($managedCompetitors as $comp)
                            <tr>
                                <td>
                                    <a href="{{ route('competitors.show', $comp) }}" class="fw-bold text-decoration-none">{{ $comp->name }}</a>
                                    <div class="small text-muted">{{ $comp->domain }}</div>
                                    @if ($comp->description)
                                        <div class="small text-muted">{{ \Illuminate\Support\Str::limit($comp->description, 80) }}</div>
                                    @endif
                                </td>
                                <td class="small">
                                    @if ($comp->last_crawled_at)
                                        <x-nb.badge variant="pass">Tercrawl</x-nb.badge>
                                        <div class="text-muted mt-1">{{ $comp->last_crawled_at->timezone(config('app.timezone'))->format('d M Y H:i') }}</div>
                                    @else
                                        <x-nb.badge variant="neutral">Belum Dicrawl</x-nb.badge>
                                    @endif
                                </td>
                                <td class="text-end fw-bold tabular-nums">{{ number_format((int) $comp->pages_count) }}</td>
                                <td class="text-end tabular-nums">{{ number_format((int) $comp->change_logs_count) }}</td>
                                <td>
                                    <x-nb.badge :variant="$comp->weekly_monitoring_enabled ? 'info' : 'neutral'">
                                        {{ $comp->weekly_monitoring_enabled ? 'Aktif (Mingguan)' : 'Nonaktif' }}
                                    </x-nb.badge>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                        <a href="{{ route('competitors.show', $comp) }}" class="btn-nb btn-nb-sm btn-nb-primary">Analyze</a>
                                        <a href="{{ route('competitors.compare', $comp) }}" class="btn-nb btn-nb-sm btn-nb-outline">Compare</a>
                                        @if ($canMutate)
                                            <form method="POST" action="{{ route('competitors.crawl', $comp) }}" data-submit-lock>
                                                @csrf
                                                <button type="submit" class="btn-nb btn-nb-sm btn-nb-outline" data-loading-text="Crawling...">Crawl</button>
                                            </form>
                                            <form method="POST" action="{{ route('competitors.destroy', $comp) }}" data-confirm="Hapus kompetitor {{ $comp->name }} dari daftar aktif?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn-nb btn-nb-sm btn-nb-ghost text-danger" aria-label="Hapus {{ $comp->name }}">
                                                    <i class="bi bi-trash" aria-hidden="true"></i>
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

    {{-- Section 2: SERP-Discovered Competitor Domains (from stored manual/SERP snapshots) --}}
    <x-nb.card title="Domain Kompetitor Terdeteksi dari SERP Snapshot ({{ $competitors->count() }})" subtitle="Domain kompetitor yang muncul pada observasi SERP tersimpan (Manual Import / SERP Snapshot).">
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
                <button type="submit" class="btn-nb btn-nb-outline w-100">Terapkan Filter</button>
            </div>
        </form>

        @if ($competitors->isEmpty())
            <x-nb.state
                variant="empty"
                icon="bi-binoculars"
                title="Belum ada domain kompetitor dari observasi SERP"
                description="Google ranking data is not available for this period. Anda tetap dapat menganalisis kompetitor secara penuh pada tabel Website Kompetitor Terdaftar di atas atau mengimpor observasi SERP manual di Keyword Inventory."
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
