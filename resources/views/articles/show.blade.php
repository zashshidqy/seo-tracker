@extends('layouts.app')

@section('title', 'Detail Artikel')
@section('breadcrumb', 'SEO TRACKER / Articles / Detail #'.$article->id)
@section('page_title', $article->title ?: 'Detail Artikel #'.$article->id)

@php
    $kwSource = $article->effectiveFocusKeywordSource();
    $availabilityLabel = match ($kwSource->value) {
        'yoast' => 'Tersedia (Sinkron dari Yoast SEO)',
        'manual' => 'Tersedia (Fallback Manual)',
        default => 'Belum Ditentukan',
    };
@endphp

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <div class="small text-muted text-break">{{ $article->normalized_url }}</div>
            <div class="d-flex flex-wrap gap-2 mt-1">
                <x-nb.badge :variant="$article->is_active ? 'pass' : 'neutral'">
                    {{ $article->is_active ? 'Aktif' : 'Nonaktif' }}
                </x-nb.badge>
                <x-nb.badge variant="neutral" icon="bi-tag">
                    Sumber Artikel: {{ $article->source?->label() }}
                </x-nb.badge>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <x-nb.button :href="route('articles.index')" icon="bi-arrow-left">Kembali</x-nb.button>
            @if (config('seo.features.ai_assistant'))
                <x-nb.button :href="route('ai.assistant.index', ['article_id' => $article->id])" variant="support" icon="bi-stars">
                    AI SEO Assistant
                </x-nb.button>
            @endif
            @can('audit', $article)
                <form method="POST" action="{{ route('articles.audits.store', $article) }}">
                    @csrf
                    <input type="hidden" name="run_mode" value="queue">
                    <x-nb.button type="submit" variant="primary" icon="bi-search">
                        Jalankan Audit (Queue)
                    </x-nb.button>
                </form>
            @endcan
            @can('update', $article)
                <x-nb.button :href="route('articles.edit', $article)" variant="secondary" icon="bi-pencil-square">
                    Edit Artikel
                </x-nb.button>
            @endcan
        </div>
    </div>

    @if (! $article->hasFocusKeyword())
        <x-nb.alert variant="warning" title="Focus Keyword Belum Ditentukan" class="mb-4">
            Penilaian kategori <strong>Keyword Optimization</strong> pada SEO Checker akan berstatus <strong>Not Applicable</strong> sampai Focus Keyword tersedia.
            Isi <strong>Focus Keyphrase</strong> pada plugin <strong>Yoast SEO</strong> di WordPress lalu klik <strong>Sinkronkan dari Yoast SEO</strong>, atau tetapkan fallback keyword manual menggunakan form di bawah.
        </x-nb.alert>
    @elseif ($article->hasKeywordConflict())
        <x-nb.alert variant="info" title="Prioritas Sumber Keyword: Yoast SEO Aktif di Atas Fallback Manual" class="mb-4">
            Artikel ini memiliki Focus Keyphrase dari <strong>Yoast SEO</strong> (<code>{{ $article->yoast_focus_keyword }}</code>) sekaligus fallback keyword manual (<code>{{ $article->manual_focus_keyword }}</code>).
            Sesuai aturan prioritas, <strong>Yoast SEO</strong> digunakan sebagai sumber utama SEO Checker, sedangkan keyword manual tetap disimpan sebagai cadangan apabila metadata Yoast kosong.
        </x-nb.alert>
    @endif

    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-7">
            <x-nb.card title="Focus Keyword &amp; Integrasi Yoast SEO" :accent="true">
                <x-slot:headerActions>
                    <x-nb.badge :variant="$kwSource->badgeVariant()" icon="bi-key-fill">
                        {{ $kwSource->label() }}
                    </x-nb.badge>
                </x-slot:headerActions>

                <dl class="row g-3 small mb-4">
                    <dt class="col-sm-4 text-muted">Focus Keyword Aktif</dt>
                    <dd class="col-sm-8 mb-0">
                        @if ($article->hasFocusKeyword())
                            <span class="fw-bold fs-6">{{ $article->focus_keyword }}</span>
                        @else
                            <span class="text-muted fw-semibold">Belum ditentukan</span>
                        @endif
                    </dd>

                    <dt class="col-sm-4 text-muted">Sumber Keyword</dt>
                    <dd class="col-sm-8 mb-0">
                        <x-nb.badge :variant="$kwSource->badgeVariant()">{{ $kwSource->label() }}</x-nb.badge>
                        <span class="text-muted ms-1">(kode: <code>{{ $kwSource->value }}</code>)</span>
                    </dd>

                    <dt class="col-sm-4 text-muted">Status Ketersediaan</dt>
                    <dd class="col-sm-8 fw-semibold mb-0">{{ $availabilityLabel }}</dd>

                    <dt class="col-sm-4 text-muted">Yoast Focus Keyphrase</dt>
                    <dd class="col-sm-8 mb-0">
                        @if (filled($article->yoast_focus_keyword))
                            <span class="fw-semibold">{{ $article->yoast_focus_keyword }}</span>
                        @else
                            <span class="text-muted">Belum tersedia dari WordPress REST API</span>
                        @endif
                    </dd>

                    <dt class="col-sm-4 text-muted">Fallback Manual</dt>
                    <dd class="col-sm-8 mb-0">
                        @if (filled($article->manual_focus_keyword))
                            <span class="fw-semibold">{{ $article->manual_focus_keyword }}</span>
                        @else
                            <span class="text-muted">Tidak diatur</span>
                        @endif
                    </dd>

                    <dt class="col-sm-4 text-muted">Sinkronisasi Yoast Terakhir</dt>
                    <dd class="col-sm-8 mb-0">
                        {{ $article->focus_keyword_synced_at?->format('d M Y H:i') ?? 'Belum pernah disinkronkan' }}
                    </dd>
                </dl>

                @can('update', $article)
                    <form method="POST" action="{{ route('articles.sync-yoast-keyword', $article) }}" data-submit-lock>
                        @csrf
                        <x-nb.button type="submit" variant="support" icon="bi-arrow-repeat" loading-text="Menyinkronkan Yoast...">
                            Sinkronkan dari Yoast SEO
                        </x-nb.button>
                    </form>
                @endcan
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-5">
            <x-nb.card title="Ubah Focus Keyword Manual" subtitle="Digunakan sebagai fallback saat Yoast SEO belum tersedia">
                @can('update', $article)
                    <form method="POST" action="{{ route('articles.focus-keyword.update', $article) }}" data-submit-lock>
                        @csrf
                        @method('PATCH')

                        <x-nb.input
                            name="focus_keyword"
                            label="Focus Keyword Manual"
                            :value="$article->manual_focus_keyword ?? ($kwSource->value === 'manual' ? $article->focus_keyword : '')"
                            placeholder="Contoh: jasa pasang cctv cikarang"
                            helper="Kosongkan untuk menghapus fallback manual. Tidak akan menimpa Focus Keyphrase Yoast jika tersedia."
                        />

                        <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">
                            Simpan Keyword Manual
                        </x-nb.button>
                    </form>
                @else
                    <p class="small text-muted mb-0">
                        Hanya Admin atau SEO Staff yang dapat mengubah Focus Keyword manual atau menjalankan sinkronisasi Yoast.
                    </p>
                @endcan
            </x-nb.card>
        </div>
    </div>

    <x-nb.table caption="Riwayat audit SEO terbaru untuk artikel ini">
        <x-slot:toolbar>
            <div class="fw-bold">Riwayat Audit Terakhir ({{ $recentAudits->count() }})</div>
        </x-slot:toolbar>

        <x-slot:head>
            <tr>
                <th>Snapshot</th>
                <th>Status</th>
                <th class="text-end">SEO Score</th>
                <th class="text-end">Coverage</th>
                <th>Waktu Selesai</th>
                <th class="text-end">Aksi</th>
            </tr>
        </x-slot:head>

        @forelse ($recentAudits as $audit)
            @php
                $auditVariant = match ($audit->status?->value) {
                    'completed' => 'pass',
                    'partial' => 'warning',
                    'failed', 'blocked' => 'fail',
                    default => 'info',
                };
            @endphp
            <tr>
                <td class="fw-bold">#{{ $audit->id }}</td>
                <td><x-nb.badge :variant="$auditVariant">{{ $audit->status?->label() }}</x-nb.badge></td>
                <td class="text-end fw-bold">
                    {{ $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—' }}
                </td>
                <td class="text-end">{{ number_format((float) $audit->coverage_pct, 1) }}%</td>
                <td class="small text-muted">{{ $audit->completed_at?->format('d M Y H:i') ?? 'Menunggu' }}</td>
                <td class="text-end">
                    <x-nb.button :href="route('audits.show', $audit)" size="sm" icon="bi-eye">
                        Detail Audit
                    </x-nb.button>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="p-4">
                    <x-nb.state
                        variant="empty"
                        icon="bi-clipboard-data"
                        title="Belum ada riwayat audit untuk artikel ini"
                        description="Klik tombol Jalankan Audit (Queue) di kanan atas untuk memulai pemeriksaan SEO."
                    />
                </td>
            </tr>
        @endforelse
    </x-nb.table>
@endsection
