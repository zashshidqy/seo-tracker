@extends('layouts.app')

@section('title', 'Ranking Monitor (Beta)')
@section('breadcrumb', 'SEO TRACKER / Search Performance / Ranking Monitor')
@section('page_title', 'Ranking Monitor (Beta)')

@section('content')
    @php
        $isAdmin = auth()->user()?->isAdmin() ?? false;
    @endphp

    <x-nb.page-header
        title="Ranking Monitor"
        description="Pantau posisi organik Google secara terpisah antara Desktop dan Mobile untuk lokasi Indonesia (Nationwide). Data ranking organik SERP dipisahkan tegas dari Average Position Google Search Console."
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
            @if ($canManage)
                <button
                    type="button"
                    class="btn-nb btn-nb-primary btn-nb-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#addKeywordModal"
                >
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    Tambah Keyword
                </button>
            @endif
            @if ($isAdmin)
                <a href="{{ route('settings.edit') }}#ranking-beta-control" class="btn-nb btn-nb-sm">
                    <i class="bi bi-sliders" aria-hidden="true"></i>
                    Kontrol Beta
                </a>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Honest Beta & Provider Disclaimer --}}
    @if (! $provider->isConfigured())
        <x-nb.alert variant="warning" title="Status Fitur Beta — Provider SERP API Belum Dikonfigurasi" class="mb-4">
            <p class="mb-2">{{ $provider->costNotice() }}</p>
            <div class="small text-muted">
                Anda tetap dapat mengelola daftar keyword, menghubungkan artikel published, melihat histori snapshot yang sudah ada, serta membandingkan referensi <strong>GSC Average Position</strong> secara terpisah (tanpa dibulatkan menjadi ranking organik).
            </div>
        </x-nb.alert>
    @else
        <x-nb.alert variant="info" title="Catatan Metodologi Ranking Monitor (Beta)" class="mb-4">
            Posisi organik dihitung hanya dari hasil pencarian organik (kedalaman 30 hasil, mengabaikan iklan/Sponsored).
            <strong>GSC Average Position</strong> ditampilkan pada kolom terpisah sebagai metrik referensi Google Search Console, bukan posisi organik pasti.
        </x-nb.alert>
    @endif

    {{-- Device Switcher (Strictly Separated Desktop vs Mobile) --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div class="d-flex flex-wrap align-items-center gap-2" role="tablist" aria-label="Pilih perangkat tracking">
            @foreach ($devices as $device)
                <a
                    href="{{ route('ranking-monitor.index', array_filter(['device' => $device->value, 'q' => $search])) }}"
                    class="btn-nb btn-nb-sm {{ $activeDevice === $device ? 'btn-nb-primary' : '' }}"
                    role="tab"
                    aria-selected="{{ $activeDevice === $device ? 'true' : 'false' }}"
                >
                    <i class="bi {{ $device->icon() }}" aria-hidden="true"></i>
                    {{ $device->label() }}
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('ranking-monitor.index') }}" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="hidden" name="device" value="{{ $activeDevice->value }}">
            <label for="rankingSearch" class="visually-hidden">Cari keyword</label>
            <input
                type="search"
                id="rankingSearch"
                name="q"
                value="{{ $search }}"
                class="form-control nb-input"
                style="min-width: 220px;"
                placeholder="Cari keyword atau URL..."
            >
            <button type="submit" class="btn-nb btn-nb-sm">
                <i class="bi bi-search" aria-hidden="true"></i>
                Cari
            </button>
            @if ($search !== '')
                <a href="{{ route('ranking-monitor.index', ['device' => $activeDevice->value]) }}" class="btn-nb btn-nb-sm">
                    Reset
                </a>
            @endif
        </form>
    </div>

    {{-- Summary Cards for Selected Device --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                label="Keyword Dipantau"
                :value="number_format($summary['total'])"
                icon="bi-key-fill"
                accent="primary"
                meta="Daftar keyword manual aktif"
                source="Ranking Beta"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                :label="'Masuk Top 30 ('.$activeDevice->label().')'"
                :value="number_format($summary['found'])"
                icon="bi-trophy-fill"
                accent="support"
                meta="Posisi organik #1–#30"
                :source="$activeDevice->label()"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                :label="'Di Luar 30 Hasil ('.$activeDevice->label().')'"
                :value="number_format($summary['not_found'])"
                icon="bi-three-dots"
                meta="Terverifikasi tidak muncul di 30 hasil organik"
                :source="$activeDevice->label()"
            />
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <x-nb.metric-card
                :label="'Belum Diperiksa / Gagal ('.$activeDevice->label().')'"
                :value="number_format($summary['unchecked_or_failed'])"
                icon="bi-clock-history"
                accent="secondary"
                meta="Tidak pernah dianggap 30+"
                :source="$activeDevice->label()"
            />
        </div>
    </div>

    {{-- Main Keywords Table --}}
    @if ($rows->isEmpty())
        <x-nb.state
            variant="empty"
            icon="bi-bar-chart-steps"
            :title="$search !== '' ? 'Keyword Tidak Ditemukan' : 'Belum Ada Keyword di Ranking Monitor'"
            :description="$search !== ''
                ? 'Tidak ada keyword yang cocok dengan kata kunci pencarian Anda.'
                : 'Tambahkan keyword target secara manual dan hubungkan ke artikel WordPress published yang ingin dipantau posisinya untuk Desktop dan Mobile.'"
            class="mb-4"
        >
            @if ($canManage && $search === '')
                <x-slot:actions>
                    <button
                        type="button"
                        class="btn-nb btn-nb-primary btn-nb-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#addKeywordModal"
                    >
                        <i class="bi bi-plus-lg" aria-hidden="true"></i>
                        Tambah Keyword Pertama
                    </button>
                </x-slot:actions>
            @endif
        </x-nb.state>
    @else
        {{-- Mobile Card List --}}
        <div class="d-md-none d-flex flex-column gap-3 mb-4">
            @foreach ($rows as $row)
                @php
                    $kw = $row['keyword'];
                    $display = $row['display'];
                    $gsc = $row['gsc'];
                @endphp
                <div class="nb-mobile-card-item">
                    <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                        <a href="{{ route('ranking-monitor.show', $kw) }}" class="nb-mobile-card-title text-decoration-underline">
                            {{ $kw->keyword }}
                        </a>
                        <x-nb.badge :variant="$display['variant']">{{ $display['rank_label'] }}</x-nb.badge>
                    </div>
                    <div class="small text-muted mb-2">
                        Perangkat: <strong class="text-dark">{{ $activeDevice->label() }}</strong> &middot;
                        Halaman: <strong class="text-dark">{{ $display['page_label'] }}</strong>
                    </div>
                    @if ($kw->article)
                        <div class="small mb-2">
                            <span class="text-muted">Artikel target:</span>
                            <a href="{{ route('articles.show', $kw->article) }}" class="fw-semibold text-decoration-underline text-dark">
                                {{ $kw->article->title ?: '(Tanpa Judul)' }}
                            </a>
                        </div>
                    @endif
                    <div class="small text-muted mb-3">
                        Referensi GSC Avg Position:
                        @if ($gsc)
                            <strong class="text-dark">{{ number_format($gsc['avg_position'], 2) }}</strong>
                            ({{ number_format($gsc['clicks']) }} klik / {{ number_format($gsc['impressions']) }} impresi)
                        @else
                            <span>—</span>
                        @endif
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('ranking-monitor.show', $kw) }}" class="btn-nb btn-nb-sm">Detail &amp; Histori</a>
                        @if ($canManage)
                            <form method="POST" action="{{ route('ranking-monitor.keywords.check', $kw) }}" data-submit-lock>
                                @csrf
                                <input type="hidden" name="device" value="{{ $activeDevice->value }}">
                                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Memeriksa...">
                                    Cek {{ $activeDevice->label() }}
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Desktop Table --}}
        <div class="d-none d-md-block">
            <x-nb.table caption="Daftar keyword yang dipantau pada Ranking Monitor Beta">
                <x-slot:toolbar>
                    <div class="fw-bold">
                        Daftar Keyword ({{ $activeDevice->label() }} — Indonesia Nationwide)
                    </div>
                    <span class="nb-badge nb-badge-neutral">Kedalaman: 30 Hasil Organik</span>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th scope="col">Keyword</th>
                        <th scope="col">Ranking Organik ({{ $activeDevice->label() }})</th>
                        <th scope="col">Artikel / URL Muncul</th>
                        <th scope="col">Referensi GSC (Terpisah)</th>
                        <th scope="col">Terakhir Diperiksa</th>
                        <th scope="col" class="text-end">Aksi</th>
                    </tr>
                </x-slot:head>

                @foreach ($rows as $row)
                    @php
                        $kw = $row['keyword'];
                        $display = $row['display'];
                        $gsc = $row['gsc'];
                    @endphp
                    <tr>
                        <td>
                            <a href="{{ route('ranking-monitor.show', $kw) }}" class="fw-bold text-dark text-decoration-underline">
                                {{ $kw->keyword }}
                            </a>
                            <div class="small text-muted">
                                {{ $kw->location_name }} &middot; {{ strtoupper($kw->language_code) }}
                            </div>
                        </td>
                        <td>
                            <div class="d-flex flex-column align-items-start gap-1">
                                <x-nb.badge :variant="$display['variant']">{{ $display['rank_label'] }}</x-nb.badge>
                                <span class="small text-muted">{{ $display['page_label'] }}</span>
                            </div>
                        </td>
                        <td class="nb-url-cell small">
                            @if ($display['found_url'])
                                <div class="fw-semibold text-break">{{ $display['found_url'] }}</div>
                                <div class="text-muted">Sumber: {{ $display['source_label'] }}</div>
                            @elseif ($kw->article)
                                <a href="{{ route('articles.show', $kw->article) }}" class="fw-semibold text-dark text-decoration-underline">
                                    {{ $kw->article->title ?: '(Tanpa Judul)' }}
                                </a>
                                <div class="text-muted text-break">Target: {{ $kw->article->normalized_url }}</div>
                            @elseif ($kw->target_url)
                                <div class="text-muted text-break">Target: {{ $kw->target_url }}</div>
                            @else
                                <span class="text-muted">Belum ditautkan</span>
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
                                <a href="{{ route('ranking-monitor.show', $kw) }}" class="btn-nb btn-nb-sm">Detail</a>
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

    {{-- Add Keyword Modal --}}
    @if ($canManage)
        <x-nb.modal id="addKeywordModal" title="Tambah Keyword ke Ranking Monitor (Beta)">
            <form id="addKeywordForm" method="POST" action="{{ route('ranking-monitor.keywords.store') }}" data-submit-lock>
                @csrf
                <input type="hidden" name="device" value="{{ $activeDevice->value }}">

                <x-nb.input
                    name="keyword"
                    label="Keyword Target"
                    :value="old('keyword')"
                    :required="true"
                    placeholder="Contoh: jasa pemasangan cctv bandung"
                    helper="Sistem otomatis membuat konfigurasi Desktop dan Mobile terpisah (Indonesia Nationwide, kedalaman 30 hasil organik)."
                />

                <div class="mb-3">
                    <label for="article_id" class="nb-label">Hubungkan Artikel Published (Opsional)</label>
                    <select id="article_id" name="article_id" class="form-select nb-input">
                        <option value="">— Tidak dihubungkan ke artikel tertentu —</option>
                        @foreach ($articles as $article)
                            <option value="{{ $article->id }}" @selected((int) old('article_id') === (int) $article->id)>
                                {{ $article->title ?: '(Tanpa Judul)' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <x-nb.input
                    name="target_url"
                    type="url"
                    label="URL Target Khusus (Opsional)"
                    :value="old('target_url')"
                    placeholder="https://asatechid.com/contoh-artikel"
                    helper="Kosongkan jika sudah memilih artikel di atas."
                />

                <x-nb.textarea
                    name="notes"
                    label="Catatan Editorial (Opsional)"
                    :value="old('notes')"
                    :rows="2"
                    placeholder="Catatan prioritas atau target kampanye SEO..."
                />
            </form>

            <x-slot:footer>
                <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" form="addKeywordForm" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menyimpan...">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    Simpan Keyword
                </button>
            </x-slot:footer>
        </x-nb.modal>
    @endif
@endsection
