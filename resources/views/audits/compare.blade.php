@extends('layouts.app')

@section('title', 'Audit History')
@section('breadcrumb', 'SEO TRACKER / SEO Tools / Audit History')
@section('page_title', 'Audit History & Perbandingan Snapshot')

@section('content')
    <x-nb.page-header
        title="Audit History — Perbandingan Progres Snapshot"
        description="Bandingkan dua snapshot audit SEO dari artikel yang sama untuk memverifikasi perbaikan isu dan perubahan skor tanpa menghapus riwayat lama."
        :accent="true"
    >
        <x-slot:actions>
            <x-nb.button :href="route('audits.index')" size="sm" icon="bi-search">
                Daftar SEO Checker
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>
    <x-nb.card title="Pilih Artikel & Dua Snapshot Audit" :accent="true" class="mb-4">
        <form method="GET" action="{{ route('audits.compare') }}" class="row g-3 align-items-end">
            <div class="col-12 col-lg-4">
                <x-nb.article-search
                    id="audit_compare_article_search"
                    name="article_id"
                    label="Artikel (Pernah Diaudit)"
                    placeholder="Cari judul atau URL artikel..."
                    :selected-article="$selectedArticle"
                    :has-audits-only="true"
                    :auto-submit="true"
                />
            </div>

            <div class="col-12 col-md-5 col-lg-3">
                <label for="base_audit_id" class="nb-label">Snapshot Awal (Base)</label>
                <select id="base_audit_id" name="base_audit_id" class="form-select nb-input">
                    @foreach ($snapshots as $snap)
                        <option value="{{ $snap->id }}" @selected($baseAuditId === $snap->id)>
                            #{{ $snap->id }} — {{ $snap->created_at?->format('d M Y H:i') }} ({{ $snap->seo_score ?? '—' }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-5 col-lg-3">
                <label for="target_audit_id" class="nb-label">Snapshot Pembanding (Target)</label>
                <select id="target_audit_id" name="target_audit_id" class="form-select nb-input">
                    @foreach ($snapshots as $snap)
                        <option value="{{ $snap->id }}" @selected($targetAuditId === $snap->id)>
                            #{{ $snap->id }} — {{ $snap->created_at?->format('d M Y H:i') }} ({{ $snap->seo_score ?? '—' }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-2">
                <x-nb.button type="submit" variant="primary" class="w-100" icon="bi-arrow-left-right">
                    Bandingkan
                </x-nb.button>
            </div>
        </form>
    </x-nb.card>

    @if ($comparison === null)
        <x-nb.state
            variant="empty"
            icon="bi-arrow-left-right"
            title="Pilih dua snapshot berbeda untuk dibandingkan"
            description="Minimal diperlukan 2 snapshot audit pada artikel yang sama untuk melihat perubahan skor, coverage, dan hasil tiap rule."
        />
    @else
        @if ($comparison['scoring_version_changed'])
            <x-nb.alert variant="warning" title="Perbedaan Versi Scoring Terdeteksi" class="mb-4">
                Snapshot #{{ $comparison['base']->id }} menggunakan <strong>v{{ $comparison['base']->scoring_version }}</strong>, sedangkan Snapshot #{{ $comparison['target']->id }} menggunakan <strong>v{{ $comparison['target']->scoring_version }}</strong>. Perbedaan skor dapat dipengaruhi perubahan bobot/rule selain perubahan halaman.
            </x-nb.alert>
        @endif

        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Delta SEO Score"
                    :value="$comparison['score_delta'] !== null ? ($comparison['score_delta'] >= 0 ? '+'.number_format($comparison['score_delta'], 1) : number_format($comparison['score_delta'], 1)) : '—'"
                    icon="bi-graph-up"
                    accent="primary"
                    :meta="'#'.$comparison['base']->id.' ('.($comparison['base']->seo_score ?? '—').') → #'.$comparison['target']->id.' ('.($comparison['target']->seo_score ?? '—').')'"
                />
            </div>
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Delta Coverage"
                    :value="($comparison['coverage_delta'] >= 0 ? '+' : '').number_format($comparison['coverage_delta'], 1).'%'"
                    icon="bi-pie-chart"
                    accent="support"
                    :meta="number_format((float) $comparison['base']->coverage_pct, 0).'% → '.number_format((float) $comparison['target']->coverage_pct, 0).'%'"
                />
            </div>
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Rule Membaik"
                    :value="number_format($comparison['summary']['improved'])"
                    icon="bi-arrow-up-circle-fill"
                    accent="secondary"
                    meta="Jumlah rule dengan skor/status meningkat"
                />
            </div>
            <div class="col-6 col-xl-3">
                <x-nb.metric-card
                    label="Rule Menurun"
                    :value="number_format($comparison['summary']['regressed'])"
                    icon="bi-arrow-down-circle-fill"
                    meta="Jumlah rule dengan skor/status menurun"
                />
            </div>
        </div>

        <x-nb.table caption="Perbandingan hasil per rule antara dua snapshot audit">
            <x-slot:toolbar>
                <div class="fw-bold">Perbandingan per Rule (#{{ $comparison['base']->id }} → #{{ $comparison['target']->id }})</div>
                <span class="nb-badge nb-badge-neutral">{{ count($comparison['rule_diffs']) }} rule</span>
            </x-slot:toolbar>

            <x-slot:mobileCards>
                @foreach ($comparison['rule_diffs'] as $diff)
                    @php
                        $changeBadge = match ($diff['change_type']) {
                            'improved' => ['variant' => 'pass', 'label' => 'Membaik'],
                            'regressed' => ['variant' => 'fail', 'label' => 'Menurun'],
                            'changed' => ['variant' => 'warning', 'label' => 'Berubah'],
                            default => ['variant' => 'neutral', 'label' => 'Tetap'],
                        };
                    @endphp
                    <div class="nb-mobile-card-item">
                        <div class="d-flex align-items-start justify-content-between gap-2">
                            <div class="min-w-0">
                                <div class="nb-mobile-card-title">{{ $diff['check_key'] }}</div>
                                <div class="small text-muted">{{ $diff['category_label'] }}</div>
                            </div>
                            <x-nb.badge :variant="$changeBadge['variant']">{{ $changeBadge['label'] }}</x-nb.badge>
                        </div>
                        <div class="nb-mobile-metric-grid">
                            <div class="nb-mobile-metric-cell">
                                <div class="nb-mobile-metric-label">Base (#{{ $comparison['base']->id }})</div>
                                <div class="small fw-bold">{{ $diff['base_status']?->label() ?? '—' }} ({{ $diff['base_score'] !== null ? number_format($diff['base_score'], 1) : '—' }})</div>
                            </div>
                            <div class="nb-mobile-metric-cell">
                                <div class="nb-mobile-metric-label">Target (#{{ $comparison['target']->id }})</div>
                                <div class="small fw-bold">{{ $diff['target_status']?->label() ?? '—' }} ({{ $diff['target_score'] !== null ? number_format($diff['target_score'], 1) : '—' }})</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </x-slot:mobileCards>
            <x-slot:head>
                <tr>
                    <th>Rule &amp; Kategori</th>
                    <th>Base (#{{ $comparison['base']->id }})</th>
                    <th>Target (#{{ $comparison['target']->id }})</th>
                    <th>Perubahan</th>
                </tr>
            </x-slot:head>

            @foreach ($comparison['rule_diffs'] as $diff)
                @php
                    $changeBadge = match ($diff['change_type']) {
                        'improved' => ['variant' => 'pass', 'label' => 'Membaik'],
                        'regressed' => ['variant' => 'fail', 'label' => 'Menurun'],
                        'changed' => ['variant' => 'warning', 'label' => 'Berubah'],
                        default => ['variant' => 'neutral', 'label' => 'Tetap'],
                    };
                @endphp
                <tr>
                    <td>
                        <div class="fw-bold">{{ $diff['check_key'] }}</div>
                        <div class="small text-muted">{{ $diff['category_label'] }}</div>
                    </td>
                    <td class="small">
                        <span class="fw-semibold">{{ $diff['base_status']?->label() ?? '—' }}</span>
                        <span class="text-muted">({{ $diff['base_score'] !== null ? number_format($diff['base_score'], 1) : '—' }})</span>
                    </td>
                    <td class="small">
                        <span class="fw-semibold">{{ $diff['target_status']?->label() ?? '—' }}</span>
                        <span class="text-muted">({{ $diff['target_score'] !== null ? number_format($diff['target_score'], 1) : '—' }})</span>
                    </td>
                    <td>
                        <x-nb.badge :variant="$changeBadge['variant']">{{ $changeBadge['label'] }}</x-nb.badge>
                    </td>
                </tr>
            @endforeach
        </x-nb.table>
    @endif
@endsection
