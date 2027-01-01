@extends('layouts.app')

@section('title', 'SEO Checker')
@section('breadcrumb', 'SEO TRACKER / SEO Tools / SEO Checker')
@section('page_title', 'SEO Checker')

@section('content')
    <x-nb.page-header
        title="SEO Checker & Audit Snapshots"
        description="Tinjau hasil pemeriksaan 21 aturan SEO on-page per artikel, cek persentase coverage, dan telusuri isu teknis maupun konten."
        :accent="true"
    >
        <x-slot:actions>
            <x-nb.button :href="route('articles.index')" size="sm" variant="primary" icon="bi-play-circle">
                Jalankan Audit Artikel
            </x-nb.button>
            <x-nb.button :href="route('audits.compare')" size="sm" variant="support" icon="bi-clock-history">
                Buka Audit History
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    <x-nb.alert variant="info" title="Prinsip Interpretasi SEO Score" class="mb-4">
        SEO Score adalah <strong>skor internal berbasis aturan aplikasi (v{{ config('seo.scoring.version') }})</strong>, bukan skor resmi Google dan bukan prediksi ranking. Setiap audit tersimpan sebagai snapshot permanen bersama persentase coverage.
    </x-nb.alert>

    @php
        $auditActiveFilters = collect([$filters['q'], $filters['status']])->filter(fn ($v) => $v !== '' && $v !== null)->count();
    @endphp
    <x-nb.filter-panel
        title="Filter Snapshot Audit"
        :active-count="$auditActiveFilters"
        :reset-url="route('audits.index')"
    >
        <form method="GET" action="{{ route('audits.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-6">
                <label for="q" class="nb-label mb-1">Cari Artikel / URL</label>
                <input id="q" type="search" name="q" value="{{ $filters['q'] }}" class="form-control nb-input" placeholder="Cari artikel...">
            </div>
            <div class="col-12 col-md-4">
                <label for="status" class="nb-label mb-1">Status Audit</label>
                <select id="status" name="status" class="form-select nb-input">
                    <option value="">Semua Status</option>
                    @foreach ($statuses as $statusOption)
                        <option value="{{ $statusOption->value }}" @selected($filters['status'] === $statusOption->value)>
                            {{ $statusOption->label() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <x-nb.button type="submit" variant="primary" class="flex-grow-1" icon="bi-funnel-fill">Filter</x-nb.button>
                @if ($auditActiveFilters > 0)
                    <x-nb.button :href="route('audits.index')" size="sm">Reset</x-nb.button>
                @endif
            </div>
        </form>
    </x-nb.filter-panel>

    <x-nb.table caption="Riwayat snapshot audit SEO artikel">

        <x-slot:mobileCards>
            @forelse ($audits as $audit)
                @php
                    $badgeVariant = match ($audit->status?->value) {
                        'completed' => 'pass',
                        'partial' => 'warning',
                        'failed', 'blocked' => 'fail',
                        default => 'info',
                    };
                @endphp
                <div class="nb-mobile-card-item">
                    <div class="nb-card-item-head">
                        <a href="{{ route('audits.show', $audit) }}" class="nb-mobile-card-title text-decoration-none">
                            #{{ $audit->id }} — {{ $audit->article?->title ?: 'Tanpa Judul' }}
                        </a>
                        <x-nb.badge :variant="$badgeVariant">{{ $audit->status?->label() }}</x-nb.badge>
                    </div>

                    @if ($audit->article?->normalized_url)
                        <div class="nb-mobile-card-url">
                            <a
                                href="{{ $audit->article->normalized_url }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="nb-url-link"
                            >
                                <i class="bi bi-link-45deg me-1" aria-hidden="true"></i>{{ $audit->article->normalized_url }}
                            </a>
                        </div>
                    @endif

                    <div class="nb-mobile-metric-grid nb-mobile-metric-grid-3">
                        <div class="nb-mobile-metric-cell">
                            <div class="nb-mobile-metric-label">SEO Score</div>
                            <div class="nb-mobile-metric-value">{{ $audit->seo_score !== null ? number_format($audit->seo_score, 1) : '—' }}</div>
                            @if ($audit->isProvisional())
                                <div class="nb-mobile-metric-sub">Provisional</div>
                            @endif
                        </div>
                        <div class="nb-mobile-metric-cell">
                            <div class="nb-mobile-metric-label">Coverage</div>
                            <div class="nb-mobile-metric-value">{{ number_format((float) $audit->coverage_pct, 0) }}%</div>
                        </div>
                        <div class="nb-mobile-metric-cell">
                            <div class="nb-mobile-metric-label">Issues</div>
                            <div class="nb-mobile-metric-value">{{ number_format((int) $audit->issues_count) }}</div>
                        </div>
                    </div>

                    <div class="nb-mobile-card-meta">
                        <span>{{ $audit->created_at?->format('d M Y H:i') }} (v{{ $audit->scoring_version }})</span>
                    </div>
                    <div class="nb-mobile-card-actions">
                        <x-nb.button :href="route('audits.show', $audit)" size="sm" variant="primary" icon="bi-eye">
                            Lihat Detail Audit
                        </x-nb.button>
                    </div>
                </div>
            @empty
                <x-nb.state
                    variant="empty"
                    icon="bi-search"
                    title="Belum ada snapshot audit"
                    description="Buka menu Articles lalu klik Jalankan Audit pada artikel aktif untuk membuat snapshot audit pertama."
                />
            @endforelse
        </x-slot:mobileCards>

        <x-slot:head>
            <tr>
                <th>Snapshot &amp; Artikel</th>
                <th>Status</th>
                <th class="text-end">SEO Score</th>
                <th class="text-end">Coverage</th>
                <th class="text-end">Issues</th>
                <th>Waktu</th>
                <th class="text-end">Aksi</th>
            </tr>
        </x-slot:head>

        @forelse ($audits as $audit)
            @php
                $badgeVariant = match ($audit->status?->value) {
                    'completed' => 'pass',
                    'partial' => 'warning',
                    'failed', 'blocked' => 'fail',
                    default => 'info',
                };
            @endphp
            <tr>
                <td>
                    <div class="fw-bold">#{{ $audit->id }} — {{ $audit->article?->title ?: 'Tanpa Judul' }}</div>
                    <div class="small text-muted text-break">{{ $audit->article?->normalized_url }}</div>
                </td>
                <td>
                    <x-nb.badge :variant="$badgeVariant">{{ $audit->status?->label() }}</x-nb.badge>
                </td>
                <td class="text-end fw-bold">
                    @if ($audit->seo_score !== null)
                        {{ number_format($audit->seo_score, 1) }}
                        @if ($audit->isProvisional())
                            <div class="small text-muted fw-semibold">Provisional</div>
                        @endif
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td class="text-end">{{ number_format((float) $audit->coverage_pct, 0) }}%</td>
                <td class="text-end">{{ $audit->issues_count }}</td>
                <td class="small text-muted">
                    {{ $audit->created_at?->format('d M Y H:i') }}
                    <div>v{{ $audit->scoring_version }}</div>
                </td>
                <td class="text-end">
                    <x-nb.button :href="route('audits.show', $audit)" size="sm" variant="primary" icon="bi-eye">
                        Detail
                    </x-nb.button>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7" class="p-4">
                    <x-nb.state
                        variant="empty"
                        icon="bi-search"
                        title="Belum ada snapshot audit"
                        description="Buka menu Articles lalu klik Jalankan Audit pada artikel aktif untuk membuat snapshot audit pertama."
                    />
                </td>
            </tr>
        @endforelse

        @if ($audits->hasPages())
            <x-slot:pagination>
                {{ $audits->links('pagination::bootstrap-5') }}
            </x-slot:pagination>
        @endif
    </x-nb.table>
@endsection
