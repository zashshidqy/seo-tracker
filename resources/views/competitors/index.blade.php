@extends('layouts.app')

@section('title', 'Competitor Intelligence')
@section('breadcrumb', 'SEO TRACKER / Competitor Intelligence')
@section('page_title', 'Competitor Intelligence')

@php
    $classLabel = static fn (?string $c): array => match ($c) {
        'strong_competitor' => ['Strong Competitor', 'fail'],
        'relevant_competitor' => ['Relevant Competitor', 'warning'],
        'possible_competitor' => ['Possible Competitor', 'info'],
        'irrelevant' => ['Irrelevant / Excluded', 'neutral'],
        default => ['Terdaftar', 'neutral'],
    };

    $confLabel = static fn (?string $c): string => match ($c) {
        'high' => 'High',
        'medium' => 'Medium',
        'low' => 'Low',
        default => '—',
    };
@endphp

@section('content')
    <x-nb.page-header
        title="Competitor Intelligence"
        description="Temukan kompetitor secara otomatis dari topik website Anda, audit halaman publik mereka, dan pantau perubahan mingguan."
        :accent="true"
    >
        <x-slot:badges>
            @if ($activeWebsite)
                <x-nb.badge variant="neutral" icon="bi-globe2">{{ $activeWebsite->domain }}</x-nb.badge>
            @endif
            @if ($latestDiscoveryRun)
                <x-nb.badge :variant="$latestDiscoveryRun->statusBadgeVariant()">
                    Discovery: {{ $latestDiscoveryRun->statusLabel() }}
                </x-nb.badge>
            @endif
        </x-slot:badges>

        <x-slot:actions>
            @if ($canMutate && $activeWebsite)
                <form method="POST" action="{{ route('competitors.discover') }}" data-submit-lock>
                    @csrf
                    <input type="hidden" name="run_mode" value="sync">
                    <button type="submit" class="btn-nb btn-nb-sm btn-nb-primary" data-loading-text="Menemukan kompetitor...">
                        <i class="bi bi-compass" aria-hidden="true"></i>
                        <span>Discover Competitors</span>
                    </button>
                </form>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Single-Menu 6-Tab Navigation --}}
    <div class="d-flex flex-wrap gap-2 mb-4" role="tablist" aria-label="Tab Competitor Intelligence">
        @php
            $hubTabs = [
                'overview' => ['Overview', 'bi-grid'],
                'competitors' => ['Competitors ('.$managedCompetitors->count().')', 'bi-buildings'],
                'pages' => ['Pages ('.$competitorPages->count().')', 'bi-files'],
                'keywords' => ['Keywords ('.count($seedKeywords).')', 'bi-tags'],
                'changes' => ['Changes ('.$recentChanges->count().')', 'bi-clock-history'],
                'compare' => ['Compare', 'bi-columns-gap'],
            ];
        @endphp
        @foreach ($hubTabs as $tKey => [$tLabel, $tIcon])
            <a href="{{ route('competitors.index', ['tab' => $tKey]) }}" class="btn-nb btn-nb-sm {{ $activeTab === $tKey ? 'btn-nb-primary' : 'btn-nb-outline' }}">
                <i class="bi {{ $tIcon }}" aria-hidden="true"></i>
                <span>{{ $tLabel }}</span>
            </a>
        @endforeach
    </div>

    @if ($activeTab === 'overview')
        {{-- Max 3 Summary Metric Cards (Section 4 & 8.1) --}}
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-4">
                <x-nb.metric-card
                    label="Kompetitor Ditemukan"
                    :value="number_format($managedCompetitors->count())"
                    icon="bi-buildings"
                    :source="$latestDiscoveryRun?->completed_at ? 'Terakhir: '.$latestDiscoveryRun->completed_at->timezone(config('app.timezone'))->format('d M H:i') : 'Klik Discover Competitors'"
                />
            </div>
            <div class="col-12 col-md-4">
                <x-nb.metric-card
                    label="Halaman Kompetitor Dianalisis"
                    :value="number_format($competitorPages->count())"
                    icon="bi-files"
                    source="Unified SEO Engine (Publik)"
                />
            </div>
            <div class="col-12 col-md-4">
                <x-nb.metric-card
                    label="Perubahan Website Terbaru"
                    :value="number_format($recentChanges->count())"
                    icon="bi-clock-history"
                    source="Monitoring HTML Mingguan"
                />
            </div>
        </div>

        {{-- Top Discovered Competitors Table --}}
        <x-nb.card title="Kompetitor Relevan Teratas" subtitle="Ditemukan otomatis dari topik website dan query GSC Anda melalui sumber discovery gratis." class="mb-4">
            @if ($managedCompetitors->isEmpty())
                <x-nb.state
                    variant="empty"
                    icon="bi-compass"
                    title="Belum ada kompetitor ditemukan"
                    description="Klik tombol Discover Competitors di kanan atas agar sistem otomatis menemukan dan menganalisis kompetitor berdasarkan topik website Anda."
                />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Domain</th>
                                <th>Relevance &amp; Confidence</th>
                                <th class="text-end">Overlap</th>
                                <th class="text-end">Halaman</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($managedCompetitors->take(8) as $comp)
                                @php [$cLabel, $cVar] = $classLabel($comp->discovery_classification); @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('competitors.show', $comp) }}" class="fw-bold text-decoration-none">{{ $comp->domain }}</a>
                                        @if ($comp->discovery_reason)
                                            <div class="text-muted">{{ $comp->discovery_reason }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <x-nb.badge :variant="$cVar">{{ $cLabel }}</x-nb.badge>
                                        <span class="text-muted ms-1">Confidence: {{ $confLabel($comp->discovery_confidence) }}</span>
                                    </td>
                                    <td class="text-end fw-bold tabular-nums">{{ (int) $comp->discovery_overlap_count }}</td>
                                    <td class="text-end tabular-nums">{{ (int) $comp->pages_count }}</td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('competitors.show', $comp) }}" class="btn-nb btn-nb-sm btn-nb-outline">Analyze</a>
                                        <a href="{{ route('competitors.compare', $comp) }}" class="btn-nb btn-nb-sm btn-nb-primary">Compare</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>

        {{-- SERP-Discovered Domains (preserved when SERP snapshots exist) --}}
        @if ($competitors->isNotEmpty())
            <x-nb.card title="Domain dari Observasi SERP Tersimpan ({{ $competitors->count() }})" class="mb-4">
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Competitor Domain</th>
                                <th class="text-end">Shared Keywords</th>
                                <th class="text-end">Ranks Higher</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($competitors as $row)
                                <tr>
                                    <td>
                                        <span class="fw-bold">{{ $row['domain'] }}</span>
                                        @if ($row['is_tracked'])<x-nb.badge variant="pass" class="ms-1">Tracked</x-nb.badge>@endif
                                    </td>
                                    <td class="text-end tabular-nums">{{ number_format($row['shared_keywords']) }}</td>
                                    <td class="text-end tabular-nums">{{ number_format($row['ranks_higher_count']) }}</td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('keyword-inventory.show', ['keywordItem' => $row['sample_keyword_id'], 'tab' => 'compare']) }}" class="btn-nb btn-nb-sm btn-nb-outline">Compare Page</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-nb.card>
        @endif

    @elseif ($activeTab === 'competitors')
        <x-nb.card title="Daftar Kompetitor" subtitle="Ditemukan otomatis atau dikelola per workspace. Gunakan Exclude untuk menyaring domain yang tidak relevan.">
            <form method="GET" action="{{ route('competitors.index') }}" class="row g-2 align-items-end mb-3">
                <input type="hidden" name="tab" value="competitors">
                <div class="col-12 col-md-6">
                    <label for="comp_q" class="nb-label">Cari Domain</label>
                    <input id="comp_q" type="text" name="q" value="{{ $search }}" class="form-control nb-input" placeholder="Ketik domain kompetitor...">
                </div>
                <div class="col-12 col-md-3">
                    <div class="form-check mb-2">
                        <input id="show_ignored" type="checkbox" name="show_ignored" value="1" class="form-check-input nb-checkbox" @checked($showIgnored)>
                        <label for="show_ignored" class="form-check-label small fw-semibold">Tampilkan yang dikecualikan</label>
                    </div>
                </div>
                <div class="col-12 col-md-3">
                    <button type="submit" class="btn-nb btn-nb-outline w-100">Filter</button>
                </div>
            </form>

            @if ($managedCompetitors->isEmpty())
                <x-nb.state variant="empty" icon="bi-compass" title="Belum ada kompetitor" description="Klik Discover Competitors di bagian atas untuk menemukan kompetitor secara otomatis." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Domain</th>
                                <th>Relevance</th>
                                <th class="text-end">Overlap</th>
                                <th class="text-end">Pages</th>
                                <th>Last Crawled</th>
                                <th>Status</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($managedCompetitors as $comp)
                                @php [$cLabel, $cVar] = $classLabel($comp->discovery_classification); @endphp
                                <tr>
                                    <td>
                                        <a href="{{ route('competitors.show', $comp) }}" class="fw-bold text-decoration-none">{{ $comp->domain }}</a>
                                        @if ($comp->discovery_reason)
                                            <div class="text-muted">{{ $comp->discovery_reason }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <x-nb.badge :variant="$cVar">{{ $cLabel }}</x-nb.badge>
                                        <div class="text-muted mt-1">Confidence: {{ $confLabel($comp->discovery_confidence) }}</div>
                                    </td>
                                    <td class="text-end fw-bold tabular-nums">{{ (int) $comp->discovery_overlap_count }}</td>
                                    <td class="text-end tabular-nums">{{ (int) $comp->pages_count }}</td>
                                    <td class="text-nowrap text-muted">{{ $comp->last_crawled_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? 'Belum' }}</td>
                                    <td>
                                        <x-nb.badge :variant="$comp->is_excluded ? 'neutral' : ($comp->last_crawled_at ? 'pass' : 'info')">
                                            {{ $comp->is_excluded ? 'Excluded' : ucfirst((string) ($comp->discovery_status ?: 'active')) }}
                                        </x-nb.badge>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                            <a href="{{ route('competitors.show', $comp) }}" class="btn-nb btn-nb-sm btn-nb-primary">Analyze</a>
                                            @if ($canMutate)
                                                <form method="POST" action="{{ route('competitors.crawl', $comp) }}" data-submit-lock>
                                                    @csrf
                                                    <button type="submit" class="btn-nb btn-nb-sm btn-nb-outline" data-loading-text="Crawling...">Crawl</button>
                                                </form>
                                                <form method="POST" action="{{ route('competitors.toggle-exclusion', $comp) }}">
                                                    @csrf
                                                    <button type="submit" class="btn-nb btn-nb-sm btn-nb-ghost">
                                                        {{ $comp->is_excluded ? 'Include' : 'Exclude' }}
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

    @elseif ($activeTab === 'pages')
        <x-nb.card title="Halaman Publik Kompetitor ({{ $competitorPages->count() }})" subtitle="Klik halaman mana pun untuk melihat hasil audit teknis, konten, link, dan schema lengkap.">
            @if ($competitorPages->isEmpty())
                <x-nb.state variant="empty" icon="bi-files" title="Belum ada halaman kompetitor teranalisis" description="Jalankan Discover Competitors atau Crawl pada salah satu kompetitor." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Halaman</th>
                                <th>Domain</th>
                                <th class="text-end">HTTP</th>
                                <th class="text-end">SEO Score</th>
                                <th>Last Crawled</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($competitorPages as $pg)
                                <tr>
                                    <td>
                                        <a href="{{ route('articles.show', $pg) }}" class="fw-bold text-decoration-none">{{ $pg->title ?: 'Halaman #'.$pg->id }}</a>
                                        <div class="text-muted nb-url-break">{{ $pg->normalized_url }}</div>
                                    </td>
                                    <td class="text-nowrap">{{ $pg->website?->domain }}</td>
                                    <td class="text-end tabular-nums">{{ $pg->latestAudit?->http_status ?? '—' }}</td>
                                    <td class="text-end fw-bold tabular-nums">{{ $pg->latestAudit?->seo_score !== null ? number_format((float) $pg->latestAudit->seo_score, 1) : '—' }}</td>
                                    <td class="text-nowrap text-muted">{{ $pg->last_audited_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?? '—' }}</td>
                                    <td class="text-end"><a href="{{ route('articles.show', $pg) }}" class="btn-nb btn-nb-sm btn-nb-outline">Detail Audit</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>

    @elseif ($activeTab === 'keywords')
        <x-nb.card title="Keyword & Topik Otomatis ({{ count($seedKeywords) }})" subtitle="Diekstrak otomatis dari GSC dan konten website Anda. Belum tersedia data posisi organik Google tanpa sumber terverifikasi.">
            @if (empty($seedKeywords))
                <x-nb.state variant="empty" icon="bi-tags" title="Belum ada keyword kandidat" description="Hubungkan website Anda dan jalankan crawl atau sinkronisasi GSC." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Keyword / Topik</th>
                                <th>Intent</th>
                                <th>Sumber</th>
                                <th>Kompetitor Terdeteksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($seedKeywords as $sk)
                                @php
                                    $matchingComps = $managedCompetitors->filter(static fn ($c): bool => in_array($sk['keyword'], (array) ($c->discovered_keywords ?? []), true));
                                @endphp
                                <tr>
                                    <td class="fw-bold">{{ $sk['keyword'] }}</td>
                                    <td><x-nb.badge variant="info">{{ $sk['intent'] }}</x-nb.badge></td>
                                    <td><x-nb.badge variant="neutral">{{ $sk['source_label'] }}</x-nb.badge></td>
                                    <td>
                                        @if ($matchingComps->isEmpty())
                                            <span class="text-muted">Belum terdeteksi</span>
                                        @else
                                            <div class="d-flex flex-wrap gap-1">
                                                @foreach ($matchingComps->take(4) as $mc)
                                                    <a href="{{ route('competitors.show', $mc) }}" class="nb-badge nb-badge-neutral text-decoration-none">{{ $mc->domain }}</a>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>

    @elseif ($activeTab === 'changes')
        <x-nb.card title="Perubahan Website Kompetitor ({{ $recentChanges->count() }})" subtitle="Perbandingan snapshot HTML aktual antar crawl mingguan (bukan perubahan ranking).">
            @if ($recentChanges->isEmpty())
                <x-nb.state variant="empty" icon="bi-clock-history" title="Belum ada perubahan terdeteksi" description="Perubahan title, meta, heading, konten, schema, dan link akan tercatat otomatis saat crawl ulang mingguan." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Waktu</th>
                                <th>Kompetitor &amp; Halaman</th>
                                <th>Perubahan</th>
                                <th>Sebelum → Sesudah</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentChanges as $ch)
                                <tr>
                                    <td class="text-nowrap text-muted">{{ $ch->detected_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</td>
                                    <td>
                                        <div class="fw-bold">{{ $ch->website?->domain }}</div>
                                        <div class="text-muted nb-url-break">{{ $ch->page_url }}</div>
                                    </td>
                                    <td>
                                        <x-nb.badge variant="info">{{ $ch->changeLabel() }}</x-nb.badge>
                                        <div class="text-muted mt-1">{{ $ch->summary }}</div>
                                    </td>
                                    <td class="text-muted nb-url-break">{{ $ch->previous_value ?: '—' }} &rarr; {{ $ch->current_value ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>

    @elseif ($activeTab === 'compare')
        <x-nb.card title="Compare My Website dengan Kompetitor" subtitle="Pilih kompetitor di bawah untuk membandingkan pilar SEO, content gap, dan rekomendasi perbaikan.">
            @if ($managedCompetitors->isEmpty())
                <x-nb.state variant="empty" icon="bi-columns-gap" title="Belum ada kompetitor untuk dibandingkan" description="Klik Discover Competitors di kanan atas untuk menemukan kompetitor terlebih dahulu." />
            @else
                <div class="table-responsive">
                    <table class="table nb-table mb-0 small">
                        <thead>
                            <tr>
                                <th>Kompetitor</th>
                                <th>Relevance</th>
                                <th class="text-end">Halaman Tercrawl</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($managedCompetitors as $comp)
                                @php [$cLabel, $cVar] = $classLabel($comp->discovery_classification); @endphp
                                <tr>
                                    <td>
                                        <div class="fw-bold">{{ $comp->name }}</div>
                                        <div class="text-muted">{{ $comp->domain }}</div>
                                    </td>
                                    <td><x-nb.badge :variant="$cVar">{{ $cLabel }}</x-nb.badge></td>
                                    <td class="text-end tabular-nums">{{ (int) $comp->pages_count }}</td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('competitors.compare', $comp) }}" class="btn-nb btn-nb-sm btn-nb-primary">Buka Perbandingan</a>
                                        <a href="{{ route('competitors.export', $comp) }}" class="btn-nb btn-nb-sm btn-nb-outline">Export (.md)</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-nb.card>
    @endif
@endsection
