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
    <x-nb.page-header
        :title="$article->title ?: 'Detail Artikel #'.$article->id"
        :description="$article->normalized_url"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$article->is_active ? 'pass' : 'neutral'">
                {{ $article->is_active ? 'Aktif' : 'Nonaktif' }}
            </x-nb.badge>
            <x-nb.badge variant="neutral" icon="bi-tag">
                Sumber Artikel: {{ $article->source?->label() }}
            </x-nb.badge>
        </x-slot:badges>

        <x-slot:actions>
            <x-nb.button :href="route('articles.index')" size="sm" icon="bi-arrow-left">Kembali</x-nb.button>
            @if (config('seo.features.ai_assistant'))
                <x-nb.button :href="route('ai.assistant.index', ['article_id' => $article->id])" size="sm" variant="support" icon="bi-stars">
                    AI SEO Assistant
                </x-nb.button>
            @endif
            @can('audit', $article)
                <form method="POST" action="{{ route('articles.audits.store', $article) }}">
                    @csrf
                    <input type="hidden" name="run_mode" value="queue">
                    <x-nb.button type="submit" size="sm" variant="primary" icon="bi-search">
                        Jalankan Audit (Queue)
                    </x-nb.button>
                </form>
            @endcan
            @can('update', $article)
                <x-nb.button :href="route('articles.edit', $article)" size="sm" variant="secondary" icon="bi-pencil-square">
                    Edit Artikel
                </x-nb.button>
            @endcan
        </x-slot:actions>
    </x-nb.page-header>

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
            <x-nb.card title="Focus Keyword & Integrasi Yoast SEO" :accent="true">
                <x-slot:headerActions>
                    <x-nb.badge :variant="$kwSource->badgeVariant()" icon="bi-key-fill">
                        {{ $kwSource->label() }}
                    </x-nb.badge>
                </x-slot:headerActions>

                <dl class="nb-kv-list mb-4">
                    <div class="nb-kv-row">
                        <dt>Focus Keyword Aktif</dt>
                        <dd>
                            @if ($article->hasFocusKeyword())
                                <span class="fw-bold">{{ $article->focus_keyword }}</span>
                            @else
                                <span class="text-muted fw-semibold">Belum ditentukan</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Sumber Keyword</dt>
                        <dd>
                            <x-nb.badge :variant="$kwSource->badgeVariant()">{{ $kwSource->label() }}</x-nb.badge>
                            <span class="text-muted ms-1">(kode: <code>{{ $kwSource->value }}</code>)</span>
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Status Ketersediaan</dt>
                        <dd class="fw-semibold">{{ $availabilityLabel }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Yoast Focus Keyphrase</dt>
                        <dd>
                            @if (filled($article->yoast_focus_keyword))
                                <span class="fw-semibold">{{ $article->yoast_focus_keyword }}</span>
                            @else
                                <span class="text-muted">Belum tersedia dari WordPress REST API</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Fallback Manual</dt>
                        <dd>
                            @if (filled($article->manual_focus_keyword))
                                <span class="fw-semibold">{{ $article->manual_focus_keyword }}</span>
                            @else
                                <span class="text-muted">Tidak diatur</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Sinkronisasi Yoast Terakhir</dt>
                        <dd>{{ $article->focus_keyword_synced_at?->format('d M Y H:i') ?? 'Belum pernah disinkronkan' }}</dd>
                    </div>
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

        <x-slot:mobileCards>
            @forelse ($recentAudits as $audit)
                @php
                    $auditVariant = match ($audit->status?->value) {
                        'completed' => 'pass',
                        'partial' => 'warning',
                        'failed', 'blocked' => 'fail',
                        default => 'info',
                    };
                @endphp
                <div class="nb-mobile-card-item">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <span class="nb-mobile-card-title">Snapshot #{{ $audit->id }}</span>
                        <x-nb.badge :variant="$auditVariant">{{ $audit->status?->label() }}</x-nb.badge>
                    </div>
                    <div class="nb-mobile-metric-grid">
                        <div class="nb-mobile-metric-cell">
                            <div class="nb-mobile-metric-label">SEO Score</div>
                            <div class="nb-mobile-metric-value">{{ $audit->seo_score !== null ? number_format((float) $audit->seo_score, 1) : '—' }}</div>
                        </div>
                        <div class="nb-mobile-metric-cell">
                            <div class="nb-mobile-metric-label">Coverage</div>
                            <div class="nb-mobile-metric-value">{{ number_format((float) $audit->coverage_pct, 1) }}%</div>
                        </div>
                    </div>
                    <div class="nb-mobile-card-meta">
                        <span>Selesai: {{ $audit->completed_at?->format('d M Y H:i') ?? 'Menunggu' }}</span>
                    </div>
                    <div class="nb-mobile-card-actions">
                        <x-nb.button :href="route('audits.show', $audit)" size="sm" variant="primary" icon="bi-eye">
                            Detail Audit
                        </x-nb.button>
                    </div>
                </div>
            @empty
                <x-nb.state
                    variant="empty"
                    icon="bi-clipboard-data"
                    title="Belum ada riwayat audit untuk artikel ini"
                    description="Klik tombol Jalankan Audit (Queue) untuk memulai pemeriksaan SEO."
                />
            @endforelse
        </x-slot:mobileCards>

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
