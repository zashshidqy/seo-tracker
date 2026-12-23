@extends('layouts.app')

@section('title', $keyword->keyword.' — Ranking Monitor (Beta)')
@section('breadcrumb', 'SEO TRACKER / Search Performance / Ranking Monitor / Detail')
@section('page_title', 'Detail Keyword Ranking')

@section('content')
    <x-nb.page-header
        :title="$keyword->keyword"
        description="Perbandingan posisi organik Desktop vs Mobile secara terpisah beserta histori pemeriksaan dan referensi metrik Google Search Console."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="warning" icon="bi-flask-fill">BETA</x-nb.badge>
            <x-nb.badge variant="neutral" icon="bi-geo-alt-fill">{{ $keyword->location_name }}</x-nb.badge>
            <x-nb.badge variant="neutral">Kedalaman: {{ $keyword->search_depth }} hasil organik</x-nb.badge>
        </x-slot:badges>

        <x-slot:actions>
            <a href="{{ route('ranking-monitor.index') }}" class="btn-nb btn-nb-sm">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                Kembali ke Daftar
            </a>
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Separate Desktop vs Mobile Cards (NEVER Averaged or Merged) --}}
    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-4">
            <x-nb.card title="SERP Organik — Desktop" :accent="true" class="h-100">
                <x-slot:headerActions>
                    <x-nb.badge :variant="$desktopLatest['variant']">{{ $desktopLatest['rank_label'] }}</x-nb.badge>
                </x-slot:headerActions>

                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Halaman Google</dt>
                        <dd class="fw-bold">{{ $desktopLatest['page_label'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Sumber Data</dt>
                        <dd>{{ $desktopLatest['source_label'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Diperiksa</dt>
                        <dd>{{ $desktopLatest['checked_at_label'] ?? 'Belum pernah' }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>URL Ditemukan</dt>
                        <dd class="text-break">{{ $desktopLatest['found_url'] ?? '—' }}</dd>
                    </div>
                </dl>

                @if ($desktopLatest['error_message'])
                    <div class="small text-danger mb-3">{{ $desktopLatest['error_message'] }}</div>
                @endif

                @if ($canManage)
                    <form method="POST" action="{{ route('ranking-monitor.keywords.check', $keyword) }}" data-submit-lock>
                        @csrf
                        <input type="hidden" name="device" value="desktop">
                        <input type="hidden" name="redirect" value="show">
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm w-100" data-loading-text="Memeriksa Desktop...">
                            <i class="bi bi-laptop" aria-hidden="true"></i>
                            Cek Ranking Desktop
                        </button>
                    </form>
                @endif
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-4">
            <x-nb.card title="SERP Organik — Mobile" :accent="true" class="h-100">
                <x-slot:headerActions>
                    <x-nb.badge :variant="$mobileLatest['variant']">{{ $mobileLatest['rank_label'] }}</x-nb.badge>
                </x-slot:headerActions>

                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Halaman Google</dt>
                        <dd class="fw-bold">{{ $mobileLatest['page_label'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Sumber Data</dt>
                        <dd>{{ $mobileLatest['source_label'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Diperiksa</dt>
                        <dd>{{ $mobileLatest['checked_at_label'] ?? 'Belum pernah' }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>URL Ditemukan</dt>
                        <dd class="text-break">{{ $mobileLatest['found_url'] ?? '—' }}</dd>
                    </div>
                </dl>

                @if ($mobileLatest['error_message'])
                    <div class="small text-danger mb-3">{{ $mobileLatest['error_message'] }}</div>
                @endif

                @if ($canManage)
                    <form method="POST" action="{{ route('ranking-monitor.keywords.check', $keyword) }}" data-submit-lock>
                        @csrf
                        <input type="hidden" name="device" value="mobile">
                        <input type="hidden" name="redirect" value="show">
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm w-100" data-loading-text="Memeriksa Mobile...">
                            <i class="bi bi-phone" aria-hidden="true"></i>
                            Cek Ranking Mobile
                        </button>
                    </form>
                @endif
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-4">
            <x-nb.card title="Referensi GSC (Terpisah)" class="h-100">
                <x-slot:headerActions>
                    <x-nb.badge variant="info">GSC API</x-nb.badge>
                </x-slot:headerActions>

                @if ($gscReference)
                    <dl class="nb-kv-list mb-3">
                        <div class="nb-kv-row">
                            <dt>Average Position</dt>
                            <dd class="fw-bold">{{ number_format($gscReference['avg_position'], 2) }}</dd>
                        </div>
                        <div class="nb-kv-row">
                            <dt>Clicks</dt>
                            <dd class="fw-bold">{{ number_format($gscReference['clicks']) }}</dd>
                        </div>
                        <div class="nb-kv-row">
                            <dt>Impressions</dt>
                            <dd class="fw-bold">{{ number_format($gscReference['impressions']) }}</dd>
                        </div>
                        <div class="nb-kv-row">
                            <dt>Periode GSC</dt>
                            <dd>{{ $gscReference['period_label'] }}</dd>
                        </div>
                    </dl>
                @else
                    <p class="small text-muted mb-3">
                        Belum ditemukan baris query Google Search Console yang cocok persis dengan keyword ini pada periode terbaru.
                    </p>
                @endif

                <div class="p-2 border border-2 border-dark rounded bg-light small text-muted">
                    <strong>Penting:</strong> Average Position GSC adalah nilai rata-rata dari Google Search Console (desimal) dan tidak pernah dibulatkan menjadi ranking organik SERP.
                </div>
            </x-nb.card>
        </div>
    </div>

    {{-- Edit Keyword & Link Article --}}
    @if ($canManage)
        <div class="row g-4 mb-4">
            <div class="col-12 col-lg-8">
                <x-nb.card title="Edit Keyword &amp; Tautan Artikel">
                    <form method="POST" action="{{ route('ranking-monitor.keywords.update', $keyword) }}" data-submit-lock>
                        @csrf
                        @method('PUT')

                        <x-nb.input
                            name="keyword"
                            label="Keyword Target"
                            :value="old('keyword', $keyword->keyword)"
                            :required="true"
                        />

                        <div class="mb-3">
                            <label for="edit_article_id" class="nb-label">Artikel WordPress Published</label>
                            <select id="edit_article_id" name="article_id" class="form-select nb-input">
                                <option value="">— Tidak dihubungkan ke artikel tertentu —</option>
                                @foreach ($articles as $article)
                                    <option value="{{ $article->id }}" @selected((int) old('article_id', $keyword->article_id) === (int) $article->id)>
                                        {{ $article->title ?: '(Tanpa Judul)' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <x-nb.input
                            name="target_url"
                            type="url"
                            label="URL Target (Opsional)"
                            :value="old('target_url', $keyword->target_url)"
                        />

                        <x-nb.textarea
                            name="notes"
                            label="Catatan"
                            :value="old('notes', $keyword->notes)"
                            :rows="2"
                        />

                        <div class="d-flex flex-wrap justify-content-between gap-2">
                            <x-nb.button type="submit" variant="primary" size="sm" icon="bi-save" loading-text="Menyimpan...">
                                Simpan Perubahan
                            </x-nb.button>
                            <button
                                type="button"
                                class="btn-nb btn-nb-danger btn-nb-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#deleteKeywordModal"
                            >
                                <i class="bi bi-trash" aria-hidden="true"></i>
                                Hapus dari Pantauan
                            </button>
                        </div>
                    </form>
                </x-nb.card>
            </div>

            <div class="col-12 col-lg-4">
                <x-nb.card title="Status Provider SERP" class="h-100">
                    <p class="small fw-semibold mb-2">{{ $provider->providerLabel() }}</p>
                    <p class="small text-muted mb-0">{{ $provider->costNotice() }}</p>
                </x-nb.card>
            </div>
        </div>
    @endif

    {{-- Separate History Tables: Desktop & Mobile --}}
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <x-nb.table caption="Histori pemeriksaan ranking Desktop">
                <x-slot:toolbar>
                    <div class="fw-bold">
                        <i class="bi bi-laptop me-1" aria-hidden="true"></i>
                        Histori Desktop (Terbaru)
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Ranking</th>
                        <th scope="col">Sumber / Keterangan</th>
                    </tr>
                </x-slot:head>

                @forelse ($desktopSnapshots as $snap)
                    @php $fmt = $rankingService->formatSnapshot($snap); @endphp
                    <tr>
                        <td class="small text-nowrap">{{ $fmt['checked_at_label'] ?? '—' }}</td>
                        <td>
                            <x-nb.badge :variant="$fmt['variant']">{{ $fmt['rank_label'] }}</x-nb.badge>
                        </td>
                        <td class="small">
                            <div class="fw-semibold">{{ $fmt['source_label'] }}</div>
                            @if ($fmt['found_url'])
                                <div class="text-muted text-break">{{ $fmt['found_url'] }}</div>
                            @elseif ($fmt['error_message'])
                                <div class="text-danger">{{ $fmt['error_message'] }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="text-center text-muted py-4 small">
                            Belum ada histori pemeriksaan Desktop.
                        </td>
                    </tr>
                @endforelse
            </x-nb.table>
        </div>

        <div class="col-12 col-xl-6">
            <x-nb.table caption="Histori pemeriksaan ranking Mobile">
                <x-slot:toolbar>
                    <div class="fw-bold">
                        <i class="bi bi-phone me-1" aria-hidden="true"></i>
                        Histori Mobile (Terbaru)
                    </div>
                </x-slot:toolbar>

                <x-slot:head>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Ranking</th>
                        <th scope="col">Sumber / Keterangan</th>
                    </tr>
                </x-slot:head>

                @forelse ($mobileSnapshots as $snap)
                    @php $fmt = $rankingService->formatSnapshot($snap); @endphp
                    <tr>
                        <td class="small text-nowrap">{{ $fmt['checked_at_label'] ?? '—' }}</td>
                        <td>
                            <x-nb.badge :variant="$fmt['variant']">{{ $fmt['rank_label'] }}</x-nb.badge>
                        </td>
                        <td class="small">
                            <div class="fw-semibold">{{ $fmt['source_label'] }}</div>
                            @if ($fmt['found_url'])
                                <div class="text-muted text-break">{{ $fmt['found_url'] }}</div>
                            @elseif ($fmt['error_message'])
                                <div class="text-danger">{{ $fmt['error_message'] }}</div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="text-center text-muted py-4 small">
                            Belum ada histori pemeriksaan Mobile.
                        </td>
                    </tr>
                @endforelse
            </x-nb.table>
        </div>
    </div>

    @if ($canManage)
        <x-nb.modal id="deleteKeywordModal" title="Hapus Keyword dari Daftar Pantauan" variant="danger">
            <p class="small mb-0">
                Keyword <strong>{{ $keyword->keyword }}</strong> akan dinonaktifkan dari daftar pantauan Ranking Monitor. Seluruh histori snapshot sebelumnya tetap tersimpan secara aman di basis data.
            </p>
            <x-slot:footer>
                <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
                <form method="POST" action="{{ route('ranking-monitor.keywords.destroy', $keyword) }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-nb btn-nb-danger btn-nb-sm">Hapus Keyword</button>
                </form>
            </x-slot:footer>
        </x-nb.modal>
    @endif
@endsection
