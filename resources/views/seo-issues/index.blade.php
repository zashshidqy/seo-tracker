@extends('layouts.app')

@section('title', 'SEO Issues')
@section('breadcrumb', 'SEO TRACKER / SEO Tools / SEO Issues')
@section('page_title', 'SEO Issues')

@section('content')
    <x-nb.page-header
        title="SEO Issues Management"
        description="Kelola temuan audit SEO berdasarkan tingkat keparahan (Critical, High, Medium, Low) dan pantau progres perbaikannya."
        :accent="true"
    />
    @php
        $issueActiveFilters = collect([$filters['q'], $filters['severity'], $filters['status']])->filter(fn ($v) => $v !== '' && $v !== null)->count();
    @endphp
    <x-nb.filter-panel
        title="Filter SEO Issues"
        :active-count="$issueActiveFilters"
        :reset-url="route('seo-issues.index')"
    >
        <form method="GET" action="{{ route('seo-issues.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-lg-4">
                <label for="q" class="nb-label mb-1">Cari Issue / Rule / Artikel</label>
                <input id="q" type="search" name="q" value="{{ $filters['q'] }}" class="form-control nb-input" placeholder="Cari issue...">
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label for="severity" class="nb-label mb-1">Severity</label>
                <select id="severity" name="severity" class="form-select nb-input">
                    <option value="">Semua Severity</option>
                    @foreach ($severities as $sev)
                        <option value="{{ $sev->value }}" @selected($filters['severity'] === $sev->value)>
                            {{ $sev->label() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-6 col-lg-3">
                <label for="status" class="nb-label mb-1">Status</label>
                <select id="status" name="status" class="form-select nb-input">
                    <option value="">Semua Status</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st->value }}" @selected($filters['status'] === $st->value)>
                            {{ $st->label() }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-lg-2 d-flex gap-2">
                <x-nb.button type="submit" variant="primary" class="flex-grow-1" icon="bi-funnel-fill">Filter</x-nb.button>
                @if ($issueActiveFilters > 0)
                    <x-nb.button :href="route('seo-issues.index')" size="sm">Reset</x-nb.button>
                @endif
            </div>
        </form>
    </x-nb.filter-panel>

    <x-nb.table caption="Daftar SEO Issues dari seluruh snapshot audit">

        <x-slot:mobileCards>
            @forelse ($issues as $issue)
                @php
                    $sevVariant = match ($issue->severity?->value) {
                        'critical', 'high' => 'fail',
                        'medium' => 'warning',
                        default => 'info',
                    };
                    $statusVariant = match ($issue->status?->value) {
                        'resolved' => 'pass',
                        'in_progress' => 'info',
                        'ignored' => 'neutral',
                        default => 'warning',
                    };
                @endphp
                <div class="nb-mobile-card-item">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <x-nb.badge :variant="$sevVariant">{{ $issue->severity?->label() }}</x-nb.badge>
                        <x-nb.badge :variant="$statusVariant">{{ $issue->status?->label() }}</x-nb.badge>
                    </div>
                    <div class="nb-mobile-card-title">{{ $issue->title }}</div>
                    <div class="nb-mobile-card-url">
                        <code>{{ $issue->issue_key }}</code> — {{ $issue->audit?->article?->title ?: $issue->audit?->article?->normalized_url }}
                    </div>
                    <div class="nb-mobile-card-actions">
                        <x-nb.button :href="route('seo-issues.show', $issue)" size="sm" variant="primary" icon="bi-eye">
                            Detail Issue
                        </x-nb.button>
                        <x-nb.button :href="route('audits.show', $issue->audit_id)" size="sm" icon="bi-search">
                            Audit #{{ $issue->audit_id }}
                        </x-nb.button>
                    </div>
                </div>
            @empty
                <x-nb.state
                    variant="empty"
                    icon="bi-check2-circle"
                    title="Tidak ada SEO issue ditemukan"
                    description="Jalankan SEO audit pada artikel aktif atau ubah filter pencarian untuk melihat daftar temuan."
                />
            @endforelse
        </x-slot:mobileCards>

        <x-slot:head>
            <tr>
                <th>Severity</th>
                <th>Issue &amp; Artikel</th>
                <th>Status</th>
                <th>Snapshot</th>
                <th class="text-end">Aksi</th>
            </tr>
        </x-slot:head>

        @forelse ($issues as $issue)
            @php
                $sevVariant = match ($issue->severity?->value) {
                    'critical', 'high' => 'fail',
                    'medium' => 'warning',
                    default => 'info',
                };
                $statusVariant = match ($issue->status?->value) {
                    'resolved' => 'pass',
                    'in_progress' => 'info',
                    'ignored' => 'neutral',
                    default => 'warning',
                };
            @endphp
            <tr>
                <td><x-nb.badge :variant="$sevVariant">{{ $issue->severity?->label() }}</x-nb.badge></td>
                <td>
                    <div class="fw-bold">{{ $issue->title }}</div>
                    <div class="small text-muted d-flex flex-wrap align-items-center gap-1 mt-1">
                        <span class="v2-rule-tag">{{ $issue->rule_code ?: $issue->issue_key }}</span>
                        <span>{{ $issue->audit?->article?->title ?: $issue->audit?->article?->normalized_url }}</span>
                    </div>
                </td>
                <td><x-nb.badge :variant="$statusVariant">{{ $issue->status?->label() }}</x-nb.badge></td>
                <td class="small">
                    <a href="{{ route('audits.show', $issue->audit_id) }}" class="fw-bold text-decoration-underline">
                        Audit #{{ $issue->audit_id }}
                    </a>
                </td>
                <td class="text-end">
                    <x-nb.button :href="route('seo-issues.show', $issue)" size="sm" variant="primary" icon="bi-eye">
                        Detail
                    </x-nb.button>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="p-4">
                    <x-nb.state
                        variant="empty"
                        icon="bi-check2-circle"
                        title="Tidak ada SEO issue ditemukan"
                        description="Jalankan SEO audit pada artikel aktif atau ubah filter pencarian untuk melihat daftar temuan."
                    />
                </td>
            </tr>
        @endforelse

        @if ($issues->hasPages())
            <x-slot:pagination>
                {{ $issues->links('pagination::bootstrap-5') }}
            </x-slot:pagination>
        @endif
    </x-nb.table>
@endsection
