@extends('layouts.app')

@section('title', $item->keyword.' — Keyword Detail')
@section('breadcrumb', 'SEO TRACKER / Search Intelligence / Keyword Inventory / '.$item->keyword)
@section('page_title', $item->keyword)

@section('content')
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div class="min-w-0">
            <div class="mb-1">
                <a href="{{ route('keyword-inventory.index', ['website_id' => $item->website_id]) }}" class="small text-muted text-decoration-none">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Keyword Inventory
                </a>
            </div>
            <h2 class="h4 fw-bold mb-1">{{ $item->keyword }}</h2>
            <div class="d-flex flex-wrap align-items-center gap-2 small text-muted">
                <span>{{ $item->website->name }} ({{ $item->website->domain }})</span>
                <x-nb.badge :variant="$item->data_source->badgeVariant()">{{ $item->data_source->label() }}</x-nb.badge>
                @if ($item->search_intent)
                    <x-nb.badge variant="info">Intent: {{ ucfirst($item->search_intent) }}</x-nb.badge>
                @endif
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            @if ($canMutate && ($serpConfig['enabled'] ?? false))
                <form method="POST" action="{{ route('keyword-inventory.serp.refresh', $item) }}" data-submit-lock>
                    @csrf
                    <button type="submit" class="btn-nb btn-nb-outline btn-nb-sm" data-loading-text="Memeriksa SERP...">
                        <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                        <span>Refresh Ranking</span>
                    </button>
                </form>
            @endif
            <a href="{{ route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'compare']) }}" class="btn-nb btn-nb-primary btn-nb-sm">
                <i class="bi bi-columns-gap" aria-hidden="true"></i>
                <span>Compare Pages</span>
            </a>
        </div>
    </div>

    {{-- Top Separated Metrics (SERP Snapshot vs GSC Average Position — NEVER mixed!) --}}
    <div class="row g-3 mb-4 nb-kpi-row">
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Best Own Position (SERP)"
                :value="$item->best_own_position !== null ? '#'.$item->best_own_position : 'Belum tersedia'"
                icon="bi-trophy"
                :source="$latestSnapshot ? strtoupper($latestSnapshot->device).' · '.$latestSnapshot->country.' ('.$latestSnapshot->checked_at?->format('d M').')' : (($serpConfig['enabled'] ?? false) ? 'Belum dicek' : 'SERP belum dikonfigurasi')"
            />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card
                label="GSC Average Position"
                :value="$item->avg_position !== null ? number_format($item->avg_position, 2) : '—'"
                icon="bi-bar-chart-line"
                source="GSC Avg (bukan exact rank)"
            />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card
                label="Clicks / Impressions (GSC)"
                :value="($item->clicks !== null ? number_format($item->clicks) : '—').' / '.($item->impressions !== null ? number_format($item->impressions) : '—')"
                icon="bi-cursor"
                :source="$item->ctr !== null ? 'CTR '.number_format($item->ctr * 100, 2).'%' : 'Google Search Console'"
            />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card
                label="Own Pages / Competitors"
                :value="$ownPages->count().' / '.(int) $item->competitors_count"
                icon="bi-files"
                source="Halaman sendiri & kompetitor"
            />
        </div>
    </div>

    {{-- Clean 4-Tab Navigation --}}
    <div class="btn-group flex-wrap mb-4" role="tablist" aria-label="Detail keyword">
        <a href="{{ route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'overview']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'overview' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            Overview &amp; Trend
        </a>
        <a href="{{ route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'own-pages']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'own-pages' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            Own Pages ({{ $ownPages->count() }})
        </a>
        <a href="{{ route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'competitors']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'competitors' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            Competitors ({{ $competitorCandidates->count() }})
        </a>
        <a href="{{ route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'compare']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'compare' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            Compare Pages ({{ $item->pageComparisons->count() }})
        </a>
    </div>

    @if ($activeTab === 'overview')
        {{-- TAB 1: OVERVIEW & SEPARATE RANKING TRENDS --}}
        <div class="row g-4">
            <div class="col-12 col-lg-7 d-flex flex-column gap-4">
                <x-nb.card title="SERP Ranking History (Snapshot Organik)" subtitle="Berdasarkan snapshot tersimpan (bukan posisi universal — dipengaruhi lokasi, bahasa, perangkat, dan waktu pemeriksaan).">
                    <div class="d-flex flex-wrap gap-1 mb-3">
                        @foreach (['7d' => '7 Days', '30d' => '30 Days', '3m' => '3 Months', '6m' => '6 Months', '1y' => '1 Year'] as $rKey => $rLabel)
                            <a href="{{ route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'overview', 'history_range' => $rKey]) }}" class="btn-nb btn-nb-sm {{ $historyRange === $rKey ? 'btn-nb-primary' : 'btn-nb-outline' }}">
                                {{ $rLabel }}
                            </a>
                        @endforeach
                    </div>

                    @if (! empty($weeklyMovement) && ($weeklyMovement['status'] ?? '') !== 'no_snapshot')
                        <div class="p-3 mb-3 rounded border bg-light">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <span class="small fw-bold">Perbandingan Konteks Sama ({{ $weeklyMovement['context_label'] }})</span>
                                <x-nb.badge :variant="$weeklyMovement['movement_variant']">{{ $weeklyMovement['movement_label'] }}</x-nb.badge>
                            </div>
                            <div class="row g-2 small">
                                <div class="col-4">
                                    <div class="text-muted">Previous</div>
                                    <div class="fw-bold tabular-nums">
                                        {{ $weeklyMovement['previous_position'] !== null ? '#'.$weeklyMovement['previous_position'] : ($weeklyMovement['previous_checked_at'] ? 'Not Found in Top '.$weeklyMovement['results_limit'] : '—') }}
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="text-muted">Current</div>
                                    <div class="fw-bold tabular-nums">
                                        {{ $weeklyMovement['current_position'] !== null ? '#'.$weeklyMovement['current_position'] : 'Not Found in Top '.$weeklyMovement['results_limit'] }}
                                    </div>
                                </div>
                                <div class="col-4">
                                    <div class="text-muted">Movement</div>
                                    <div class="fw-bold">{{ $weeklyMovement['movement_label'] }}</div>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if ($serpHistory->isEmpty())
                        <x-nb.state
                            variant="empty"
                            icon="bi-graph-up"
                            title="Belum ada histori SERP snapshot pada periode ini"
                            :description="($serpConfig['enabled'] ?? false) ? 'Klik Refresh Ranking untuk mengambil snapshot posisi organik pertama.' : 'SERP provider belum dikonfigurasi. Anda dapat mengimpor snapshot manual pada tab Competitors.'"
                        />
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 small">
                                <thead>
                                    <tr>
                                        <th>Waktu Cek</th>
                                        <th>Konteks</th>
                                        <th>Provider</th>
                                        <th class="text-end">Best Own Pos</th>
                                        <th class="text-end">Own Pages</th>
                                        <th class="text-end">Competitors</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($serpHistory->reverse() as $snap)
                                        <tr>
                                            <td class="text-nowrap">{{ $snap->checked_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</td>
                                            <td>{{ $snap->country }} / {{ strtoupper($snap->language) }} · {{ ucfirst($snap->device) }}</td>
                                            <td class="font-monospace">{{ $snap->provider }}</td>
                                            <td class="text-end fw-bold">{{ $snap->best_own_position ? '#'.$snap->best_own_position : 'Tidak di Top '.$snap->results_limit }}</td>
                                            <td class="text-end">{{ $snap->own_pages_count }}</td>
                                            <td class="text-end">{{ $snap->competitors_count }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-nb.card>

                <x-nb.card title="GSC Average Position (Terpisah dari SERP Snapshot)" subtitle="Angka rata-rata dari Google Search Console — bukan posisi pasti pada satu pencarian tunggal.">
                    <dl class="saas-review-grid mb-0">
                        <div class="saas-review-item"><dt>GSC Average Position</dt><dd>{{ $item->avg_position !== null ? number_format($item->avg_position, 2) : 'Belum ada data' }}</dd></div>
                        <div class="saas-review-item"><dt>Periode Sebelumnya</dt><dd>{{ $item->previous_avg_position !== null ? number_format($item->previous_avg_position, 2) : '—' }}</dd></div>
                        <div class="saas-review-item"><dt>Rentang Tanggal GSC</dt><dd>{{ $item->period_start && $item->period_end ? $item->period_start->format('d M Y').' s.d. '.$item->period_end->format('d M Y') : 'Belum tersinkron' }}</dd></div>
                        <div class="saas-review-item"><dt>Last Synced</dt><dd>{{ $item->last_synced_at ? $item->last_synced_at->timezone(config('app.timezone'))->format('d M Y H:i') : 'Belum pernah' }}</dd></div>
                    </dl>
                </x-nb.card>
            </div>

            <div class="col-12 col-lg-5 d-flex flex-column gap-4">
                <x-nb.card title="Pengaturan Keyword">
                    @if ($canMutate)
                        <form method="POST" action="{{ route('keyword-inventory.update', $item) }}" class="d-flex flex-column gap-3" data-submit-lock>
                            @csrf
                            @method('PATCH')
                            <div>
                                <label for="kw_category" class="nb-label">Kategori</label>
                                <select id="kw_category" name="category" class="form-select nb-input">
                                    @foreach ($categories as $cat)
                                        <option value="{{ $cat->value }}" @selected($item->category === $cat)>{{ $cat->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="kw_status" class="nb-label">Status</label>
                                <select id="kw_status" name="status" class="form-select nb-input">
                                    <option value="active" @selected($item->status === 'active')>Aktif</option>
                                    <option value="monitoring" @selected($item->status === 'monitoring')>Monitoring</option>
                                    <option value="paused" @selected($item->status === 'paused')>Dijeda</option>
                                    <option value="archived" @selected($item->status === 'archived')>Arsip</option>
                                </select>
                            </div>
                            <div>
                                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm">Simpan Perubahan</button>
                            </div>
                        </form>
                    @endif
                </x-nb.card>

                <x-nb.card title="Status SERP Provider">
                    <div class="small">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span>Provider</span>
                            <x-nb.badge :variant="$serpConfig['status_badge']">{{ $serpConfig['status_label'] }}</x-nb.badge>
                        </div>
                        <p class="text-muted mb-0">
                            @if ($serpConfig['enabled'])
                                Menggunakan <strong>{{ $serpConfig['provider_label'] }}</strong> (Top {{ $serpConfig['results_limit'] }} organic results).
                            @else
                                {{ $competitorLookup['message'] ?? 'SERP provider belum dikonfigurasi oleh Master Admin. Data posisi organik snapshot dan kompetitor otomatis akan tersedia setelah provider diaktifkan.' }}
                            @endif
                        </p>
                    </div>
                </x-nb.card>

                @if (! empty($multiPropertyComparisons))
                    <x-nb.card title="Perbandingan Performa Antar-Properti GSC Terhubung" subtitle="Hanya membandingkan properti website internal yang Anda miliki aksesnya.">
                        <div class="table-responsive">
                            <table class="table table-sm mb-0 small">
                                <thead>
                                    <tr>
                                        <th>Website</th>
                                        <th class="text-end">Clicks</th>
                                        <th class="text-end">Impr</th>
                                        <th class="text-end">Avg Pos</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($multiPropertyComparisons as $peer)
                                        <tr>
                                            <td>
                                                <div class="fw-bold">{{ $peer['website_name'] }}</div>
                                                <div class="text-muted">{{ $peer['property_url'] ?: $peer['domain'] }}</div>
                                            </td>
                                            <td class="text-end tabular-nums">{{ $peer['clicks'] !== null ? number_format($peer['clicks']) : '—' }}</td>
                                            <td class="text-end tabular-nums">{{ $peer['impressions'] !== null ? number_format($peer['impressions']) : '—' }}</td>
                                            <td class="text-end tabular-nums">{{ $peer['avg_position'] !== null ? number_format($peer['avg_position'], 2) : '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-nb.card>
                @endif
            </div>
        </div>

    @elseif ($activeTab === 'own-pages')
        {{-- TAB 2: PAGES FROM MY WEBSITE (Independent of Yoast Focus Keyphrase!) --}}
        <x-nb.card title="Pages From My Website ({{ $ownPages->count() }})" subtitle="Seluruh halaman website Anda yang ditemukan muncul untuk keyword ini dari GSC maupun SERP Snapshot — tetap ditampilkan walaupun tidak menggunakan Yoast Focus Keyphrase.">
            @if ($ownPages->isEmpty())
                <x-nb.state
                    variant="empty"
                    icon="bi-file-earmark-text"
                    title="Belum ada halaman website yang terdeteksi untuk keyword ini"
                    description="Jalankan sinkronisasi Google Search Console (dimensi query + page) atau ambil SERP snapshot untuk mendeteksi semua halaman Anda yang muncul."
                />
            @else
                <x-nb.table>
                    <x-slot:head>
                        <tr>
                            <th>Halaman Website</th>
                            <th>Tipe &amp; Focus Keyphrase</th>
                            <th class="text-end">SERP Pos</th>
                            <th class="text-end">GSC Avg Pos</th>
                            <th class="text-end">Clicks</th>
                            <th class="text-end">Impressions</th>
                            <th class="text-end">CTR</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($ownPages as $page)
                        <tr>
                            <td class="nb-url-cell">
                                <div class="fw-bold small">{{ $page->page_title ?: $page->article?->title ?: 'Halaman Website' }}</div>
                                <a href="{{ $page->url }}" target="_blank" rel="noopener" class="small text-muted text-break">{{ $page->url }}</a>
                                <div class="mt-1">
                                    @if ($page->source === 'internal')
                                        <x-nb.badge variant="neutral">Artikel Internal Terkait</x-nb.badge>
                                    @else
                                        <x-nb.badge variant="info">Page found for this keyword</x-nb.badge>
                                    @endif
                                </div>
                            </td>
                            <td class="small">
                                <div class="fw-semibold">{{ ucfirst($page->page_type) }}</div>
                                @if ($page->focus_keyword)
                                    <div class="text-muted">Focus: {{ $page->focus_keyword }}</div>
                                    @if (! $page->has_matching_focus_keyword)
                                        <span class="small text-muted">(Berbeda dari keyword ini)</span>
                                    @endif
                                @else
                                    <span class="text-muted">Tanpa Focus Keyphrase</span>
                                @endif
                            </td>
                            <td class="text-end tabular-nums fw-bold">{{ $page->serp_position ? '#'.$page->serp_position : '—' }}</td>
                            <td class="text-end tabular-nums">{{ $page->gsc_avg_position !== null ? number_format($page->gsc_avg_position, 2) : '—' }}</td>
                            <td class="text-end tabular-nums">{{ $page->gsc_clicks !== null ? number_format($page->gsc_clicks) : '—' }}</td>
                            <td class="text-end tabular-nums">{{ $page->gsc_impressions !== null ? number_format($page->gsc_impressions) : '—' }}</td>
                            <td class="text-end tabular-nums">{{ $page->gsc_ctr !== null ? number_format($page->gsc_ctr * 100, 2).'%' : '—' }}</td>
                        </tr>
                    @endforeach
                </x-nb.table>
            @endif
        </x-nb.card>

    @elseif ($activeTab === 'competitors')
        {{-- TAB 3: COMPETITOR PAGES & SERP SNAPSHOT --}}
        @if (! ($serpConfig['enabled'] ?? false))
            <x-nb.alert variant="info" title="SERP Provider Belum Dikonfigurasi" class="mb-4">
                SERP provider belum dikonfigurasi. Data kompetitor dan posisi organik snapshot belum tersedia otomatis. Anda dapat memasukkan hasil SERP observasi secara manual di bawah ini untuk membandingkan artikel dengan kompetitor.
            </x-nb.alert>
        @endif

        <x-nb.card title="SERP Results & Competitor Pages" :subtitle="$latestSnapshot ? 'Snapshot terakhir: '.$latestSnapshot->checked_at?->timezone(config('app.timezone'))->format('d M Y H:i').' · '.$latestSnapshot->country.' · '.ucfirst($latestSnapshot->device).' · Provider: '.$latestSnapshot->provider : 'Belum ada snapshot tersimpan untuk keyword ini.'" class="mb-4">
            <x-slot:headerActions>
                @php
                    $counts = $serpGroupCounts ?? [];
                    $filterOptions = [
                        'all' => 'All',
                        'own' => 'Own Website',
                        'competitors' => 'Direct Competitors',
                        'marketplace' => 'Marketplace',
                        'directory' => 'Directory',
                        'social' => 'Social',
                        'news' => 'News',
                        'government' => 'Gov/Edu',
                        'sponsored' => 'Sponsored',
                    ];
                @endphp
                <div class="d-flex flex-wrap align-items-center gap-1">
                    @foreach ($filterOptions as $fKey => $fLabel)
                        @php $cnt = (int) ($counts[$fKey] ?? 0); @endphp
                        @if (in_array($fKey, ['all', 'own', 'competitors', 'marketplace'], true) || $cnt > 0 || $serpFilter === $fKey)
                            <a href="{{ route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'competitors', 'serp_filter' => $fKey, 'include_marketplaces' => ($includeMarketplaces ?? false) ? 1 : 0]) }}"
                               class="btn-nb btn-nb-sm {{ $serpFilter === $fKey ? 'btn-nb-primary' : 'btn-nb-outline' }}">
                                {{ $fLabel }} ({{ $cnt }})
                            </a>
                        @endif
                    @endforeach
                    @if ($serpFilter === 'competitors')
                        <a href="{{ route('keyword-inventory.show', ['keywordItem' => $item, 'tab' => 'competitors', 'serp_filter' => 'competitors', 'include_marketplaces' => ($includeMarketplaces ?? false) ? 0 : 1]) }}"
                           class="btn-nb btn-nb-sm {{ ($includeMarketplaces ?? false) ? 'btn-nb-secondary' : 'btn-nb-outline' }}">
                            <i class="bi {{ ($includeMarketplaces ?? false) ? 'bi-eye-slash' : 'bi-shop' }}" aria-hidden="true"></i>
                            <span>{{ ($includeMarketplaces ?? false) ? 'Hide Marketplaces' : 'Include Marketplaces' }}</span>
                        </a>
                    @endif
                </div>
            </x-slot:headerActions>

            @if ($serpResults->isEmpty())
                <x-nb.state variant="empty" icon="bi-binoculars" title="Belum ada hasil SERP untuk filter ini" description="Klik Refresh Ranking (jika SERP provider aktif) atau masukkan snapshot manual di bawah." />
            @else
                <x-nb.table>
                    <x-slot:head>
                        <tr>
                            <th>Pos</th>
                            <th>Halaman &amp; Snippet</th>
                            <th>Domain &amp; Kategori</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($serpResults as $res)
                        <tr>
                            <td class="fw-bold tabular-nums text-nowrap">#{{ $res->organic_position }}</td>
                            <td class="nb-url-cell">
                                <div class="fw-bold small">{{ $res->page_title ?: $res->domain }}</div>
                                <a href="{{ $res->result_url }}" target="_blank" rel="noopener" class="small text-muted text-break">{{ $res->result_url }}</a>
                                @if ($res->snippet)
                                    <div class="small text-muted mt-1">{{ \Illuminate\Support\Str::limit($res->snippet, 160) }}</div>
                                @endif
                            </td>
                            <td class="small">
                                <div class="fw-semibold">{{ $res->domain }}</div>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    @if ($res->is_sponsored)
                                        <x-nb.badge variant="fail">Sponsored</x-nb.badge>
                                    @elseif ($res->category === 'own_website')
                                        <x-nb.badge variant="pass">Own Website</x-nb.badge>
                                    @elseif ($res->is_tracked_competitor)
                                        <x-nb.badge variant="warning">Tracked Competitor</x-nb.badge>
                                    @elseif ($res->is_ignored)
                                        <x-nb.badge variant="neutral">Ignored</x-nb.badge>
                                    @else
                                        @php
                                            $group = (string) ($res->domain_group ?: 'competitor');
                                            [$groupLabel, $groupVariant] = match ($group) {
                                                'marketplace' => ['Marketplace', 'neutral'],
                                                'directory' => ['Directory', 'neutral'],
                                                'social' => ['Social Media', 'neutral'],
                                                'news' => ['News / Media', 'neutral'],
                                                'government' => ['Gov / Edu', 'neutral'],
                                                'other' => ['Other', 'neutral'],
                                                default => ['Direct Competitor', 'info'],
                                            };
                                        @endphp
                                        <x-nb.badge :variant="$groupVariant">{{ $groupLabel }}</x-nb.badge>
                                    @endif
                                    @if ($res->page_type)
                                        <x-nb.badge variant="neutral">{{ ucfirst($res->page_type) }}</x-nb.badge>
                                    @endif
                                </div>
                            </td>
                            <td class="text-end">
                                @if ($canMutate && $res->category !== 'own_website')
                                    <x-nb.action-menu label="Tindakan untuk {{ $res->domain }}">
                                        <form method="POST" action="{{ route('keyword-inventory.serp-results.update', [$item, $res]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="action" value="track">
                                            <button type="submit" class="dropdown-item"><i class="bi bi-star"></i> Tandai Tracked Competitor</button>
                                        </form>
                                        <form method="POST" action="{{ route('keyword-inventory.serp-results.update', [$item, $res]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="action" value="ignore">
                                            <button type="submit" class="dropdown-item"><i class="bi bi-eye-slash"></i> Ignore Domain</button>
                                        </form>
                                    </x-nb.action-menu>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-nb.table>
            @endif
        </x-nb.card>

        @if ($canMutate)
            <x-nb.card title="Import Snapshot SERP Manual (Alternatif Tanpa Provider Berbayar)">
                <p class="small text-muted mb-3">
                    Masukkan satu URL per baris sesuai urutan posisi organik (1, 2, 3, ...). Format: <code>https://domain.com/halaman | Judul Halaman Opsional</code>.
                </p>
                <form method="POST" action="{{ route('keyword-inventory.serp.import', $item) }}" data-submit-lock>
                    @csrf
                    <div class="mb-3">
                        <textarea name="entries" rows="5" class="form-control nb-input font-monospace small" required placeholder="https://kompetitor.com/jasa-website | Jasa Pembuatan Website&#10;https://{{ $item->website->domain }}/layanan-website | Layanan Website Kami"></textarea>
                    </div>
                    <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menyimpan Snapshot...">
                        Simpan Manual Snapshot
                    </button>
                </form>
            </x-nb.card>
        @endif

    @else
        {{-- TAB 4: COMPARE OWN ARTICLE VS COMPETITOR ARTICLE --}}
        <div class="row g-4">
            <div class="col-12 col-lg-7">
                <x-nb.card title="Compare Own Article vs Competitor Article" subtitle="Bandingkan struktur konten, metadata SEO, dan temukan Potential Content Gap berdasarkan data crawling aktual (tanpa kewajiban Focus Keyphrase sama)." :accent="true">
                    @if ($canMutate)
                        <form method="POST" action="{{ route('keyword-inventory.compare.store', $item) }}" data-submit-lock>
                            @csrf
                            <div class="mb-3">
                                <label for="compare_own_url" class="nb-label">1. Pilih / Masukkan Halaman Website Saya <span class="text-danger">*</span></label>
                                @if ($ownPages->isNotEmpty())
                                    <select id="compare_own_url" name="own_url" class="form-select nb-input mb-2" required>
                                        @foreach ($ownPages as $p)
                                            <option value="{{ $p->url }}">{{ $p->url }} {{ $p->serp_position ? '(SERP #'.$p->serp_position.')' : '' }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input id="compare_own_url" type="url" name="own_url" value="{{ old('own_url', $item->page_url ?: $item->website->base_url) }}" class="form-control nb-input" required placeholder="https://{{ $item->website->domain }}/halaman-anda">
                                @endif
                            </div>

                            <div class="mb-3">
                                <label class="nb-label">2. Pilih Halaman Kompetitor (1–3 URL) <span class="text-danger">*</span></label>
                                @if ($competitorCandidates->isNotEmpty() || $manualCompetitorUrls->isNotEmpty())
                                    <div class="d-flex flex-column gap-2 mb-2">
                                        @foreach ($competitorCandidates->take(8) as $cand)
                                            <label class="p-2 px-3 border rounded bg-light d-flex align-items-start gap-2 small" style="cursor: pointer;">
                                                <input type="checkbox" name="competitor_urls[]" value="{{ $cand->result_url }}" class="form-check-input mt-1" @checked($loop->first)>
                                                <span class="min-w-0">
                                                    <strong class="d-block">#{{ $cand->organic_position }} · {{ $cand->domain }}</strong>
                                                    <span class="text-muted text-break">{{ $cand->result_url }}</span>
                                                </span>
                                            </label>
                                        @endforeach
                                        @foreach ($manualCompetitorUrls as $mc)
                                            <label class="p-2 px-3 border rounded bg-light d-flex align-items-start gap-2 small" style="cursor: pointer;">
                                                <input type="checkbox" name="competitor_urls[]" value="{{ $mc->competitor_url }}" class="form-check-input mt-1">
                                                <span class="min-w-0">
                                                    <strong class="d-block">Manual · {{ $mc->competitor_domain }}</strong>
                                                    <span class="text-muted text-break">{{ $mc->competitor_url }}</span>
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                @else
                                    <input type="url" name="competitor_urls[]" class="form-control nb-input" required placeholder="https://kompetitor.com/artikel-ranking-tinggi">
                                    <div class="form-text small">Masukkan URL halaman publik kompetitor yang ingin dibandingkan.</div>
                                @endif
                            </div>

                            <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Meng-crawl & Menganalisis...">
                                <i class="bi bi-columns-gap" aria-hidden="true"></i>
                                <span>Compare Pages</span>
                            </button>
                        </form>
                    @endif
                </x-nb.card>
            </div>

            <div class="col-12 col-lg-5">
                <x-nb.card title="Riwayat Perbandingan ({{ $item->pageComparisons->count() }})">
                    @if ($item->pageComparisons->isEmpty())
                        <p class="small text-muted mb-0">Belum ada riwayat perbandingan halaman untuk keyword ini.</p>
                    @else
                        <div class="d-flex flex-column gap-2">
                            @foreach ($item->pageComparisons as $comp)
                                <a href="{{ route('keyword-inventory.compare.show', [$item, $comp]) }}" class="p-3 border rounded bg-white text-decoration-none text-dark d-flex justify-content-between align-items-center gap-2">
                                    <div class="min-w-0">
                                        <div class="fw-bold small text-truncate">{{ $comp->own_url }}</div>
                                        <div class="small text-muted">vs {{ count((array) $comp->competitor_urls) }} kompetitor · {{ $comp->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</div>
                                    </div>
                                    <x-nb.badge :variant="$comp->status === 'completed' ? 'pass' : 'warning'">{{ strtoupper($comp->status) }}</x-nb.badge>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </x-nb.card>
            </div>
        </div>
    @endif
@endsection
