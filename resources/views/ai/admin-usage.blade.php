@extends('layouts.app')

@section('title', 'AI Admin & Quotas')
@section('breadcrumb', 'SEO TRACKER / Configuration / AI Admin & Quotas')
@section('page_title', 'AI Admin & Quotas')

@section('content')
    @php
        $settings = $dashboard['settings'];
        $totals = $dashboard['totals'];
        $usersBreakdown = $dashboard['users_breakdown'];
        $dailyChart = $dashboard['daily_chart'];
        $recentAnalyses = $dashboard['recent_analyses'];
    @endphp

    <x-nb.page-header
        title="Gemini AI Configuration & Quotas"
        description="Kelola aktivasi AI SEO Assistant, persetujuan pengiriman data, model Google Gemini aktif, batas kredit harian per pengguna, dan histori global."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$settings['api_key_configured'] ? 'pass' : 'warning'" class="nb-badge-wrap">
                GEMINI_API_KEY: {{ $settings['api_key_configured'] ? 'Terkonfigurasi (Server-Only)' : 'Belum Diisi di .env' }}
            </x-nb.badge>
            <x-nb.badge :variant="$settings['enabled'] ? 'pass' : 'neutral'">
                AI Feature: {{ $settings['enabled'] ? 'Aktif' : 'Nonaktif' }}
            </x-nb.badge>
            <x-nb.badge :variant="$settings['data_sharing_approved'] ? 'pass' : 'warning'" class="nb-badge-wrap">
                Data Sharing Consent: {{ $settings['data_sharing_approved'] ? 'Disetujui' : 'Belum Disetujui' }}
            </x-nb.badge>
        </x-slot:badges>

        <x-slot:actions>
            <a href="https://aistudio.google.com/rate-limit" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                Google AI Studio Rate Limits
            </a>
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Global KPI Cards --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Total Analisis Sukses"
                :value="number_format($totals['success_analyses'])"
                icon="bi-check-circle-fill"
                accent="primary"
                :meta="'Cache hits: ' . number_format($totals['cache_hits'])"
                source="Uncached Calls"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Failed / Rate-Limited"
                :value="number_format($totals['failed_requests'])"
                icon="bi-exclamation-octagon-fill"
                accent="secondary"
                :meta="'HTTP 429: ' . number_format($totals['rate_limited_requests'])"
                source="Provider Errors"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Total Input Tokens"
                :value="number_format($totals['input_tokens'])"
                icon="bi-arrow-up-right-square"
                accent="support"
                :meta="'Output tokens: ' . number_format($totals['output_tokens'])"
                source="Gemini Metadata"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Model Aktif"
                :value="$settings['model']"
                icon="bi-cpu-fill"
                :meta="'Total tokens: ' . number_format($totals['total_tokens'])"
                source="Configurable"
            />
        </div>
    </div>

    <div class="row g-4 mb-4">
        {{-- Admin Settings & Privacy Controls --}}
        <div class="col-12 col-lg-5">
            <x-nb.card title="Pengaturan AI & Privacy Gate" :accent="true">
                <form method="POST" action="{{ route('ai.usage.admin.settings') }}" data-submit-lock>
                    @csrf
                    @method('PUT')

                    <div class="mb-3 p-3 border border-2 border-dark rounded bg-light">
                        <div class="form-check mb-2">
                            <input
                                type="checkbox"
                                class="form-check-input nb-checkbox"
                                id="ai_feature_enabled"
                                name="ai_feature_enabled"
                                value="1"
                                @checked(old('ai_feature_enabled', $settings['enabled']))
                            >
                            <label class="form-check-label fw-bold small" for="ai_feature_enabled">
                                Aktifkan Modul AI SEO Assistant
                            </label>
                        </div>

                        <div class="form-check">
                            <input
                                type="checkbox"
                                class="form-check-input nb-checkbox"
                                id="ai_data_sharing_approved"
                                name="ai_data_sharing_approved"
                                value="1"
                                @checked(old('ai_data_sharing_approved', $settings['data_sharing_approved']))
                            >
                            <label class="form-check-label fw-bold small" for="ai_data_sharing_approved">
                                Persetujuan Perusahaan Pengiriman Konten ke Google Gemini API
                            </label>
                        </div>
                        <div class="small text-muted mt-2">
                            Centang hanya bila perusahaan menyetujui pengiriman ringkasan artikel (dan kebijakan data Gemini Free/Paid Tier).
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="ai_default_daily_credits" class="nb-label">
                            Default Daily Credits per User <span class="text-danger">*</span>
                        </label>
                        <input
                            type="number"
                            id="ai_default_daily_credits"
                            name="ai_default_daily_credits"
                            min="1"
                            max="500"
                            class="form-control nb-input"
                            value="{{ old('ai_default_daily_credits', $settings['default_daily_credits']) }}"
                            required
                        >
                        @error('ai_default_daily_credits')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="ai_gemini_model" class="nb-label">Model Gemini Aktif</label>
                        <input
                            type="text"
                            id="ai_gemini_model"
                            name="ai_gemini_model"
                            class="form-control nb-input"
                            value="{{ old('ai_gemini_model', $settings['model']) }}"
                            placeholder="gemini-3.5-flash-lite"
                        >
                        <div class="nb-help-text">
                            Gunakan model Gemini Flash aktif yang tersedia di Google AI Studio (rekomendasi: <code>gemini-3.5-flash-lite</code>). API key hanya dikonfigurasi melalui <code>GEMINI_API_KEY</code> di <code>.env</code> server.
                        </div>
                        @error('ai_gemini_model')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn-nb btn-nb-primary w-100" data-loading-text="Menyimpan...">
                        <i class="bi bi-save" aria-hidden="true"></i>
                        Simpan Pengaturan AI
                    </button>
                </form>
            </x-nb.card>
        </div>

        {{-- Daily Usage Chart (Last 14 Days) --}}
        <div class="col-12 col-lg-7">
            <x-nb.card title="Penggunaan AI Harian (14 Hari Terakhir)" class="h-100">
                <x-slot:headerActions>
                    <span class="nb-badge nb-badge-neutral">{{ $settings['timezone'] }}</span>
                </x-slot:headerActions>

                @if (count($dailyChart['labels']) > 0)
                    <div class="nb-chart-box">
                        <canvas
                            aria-label="Grafik penggunaan kredit AI harian"
                            role="img"
                            data-ai-usage-chart="{{ json_encode($dailyChart, JSON_UNESCAPED_SLASHES) }}"
                        ></canvas>
                    </div>
                @else
                    <x-nb.state
                        variant="empty"
                        icon="bi-bar-chart"
                        title="Belum Ada Data Penggunaan Harian"
                        description="Grafik akan menampilkan jumlah analisis sukses, cache hit, dan kegagalan API secara otomatis setelah ada aktivitas AI."
                    />
                @endif
            </x-nb.card>
        </div>
    </div>

    {{-- Per-User Usage & Custom Daily Quota Override --}}
    <x-nb.table caption="Pemakaian AI dan pengaturan batas kredit harian per pengguna" class="mb-4">
        <x-slot:toolbar>
            <div class="fw-bold">Penggunaan &amp; Batas Kredit per Pengguna</div>
            <span class="nb-badge nb-badge-neutral">Default: {{ $settings['default_daily_credits'] }} kredit/hari</span>
        </x-slot:toolbar>

        <x-slot:mobileCards>
            @foreach ($usersBreakdown as $row)
                <div class="nb-mobile-card-item">
                    <div class="d-flex align-items-start justify-content-between gap-2">
                        <div class="min-w-0">
                            <div class="nb-mobile-card-title">{{ $row['user']->name }}</div>
                            <div class="nb-mobile-card-url">{{ $row['user']->email }} &middot; {{ $row['user']->role->label() }}</div>
                        </div>
                        @if ($row['has_override'])
                            <span class="nb-badge nb-badge-info">Custom</span>
                        @endif
                    </div>
                    <div class="nb-mobile-metric-grid">
                        <div class="nb-mobile-metric-cell">
                            <div class="nb-mobile-metric-label">Hari Ini</div>
                            <div class="nb-mobile-metric-value">{{ $row['used_today'] }} / {{ $row['daily_limit'] }}</div>
                        </div>
                        <div class="nb-mobile-metric-cell">
                            <div class="nb-mobile-metric-label">Sukses / Cache / Gagal</div>
                            <div class="small fw-bold tabular-nums">{{ $row['lifetime_success'] }} / {{ $row['lifetime_cache_hits'] }} / {{ $row['lifetime_failed'] }}</div>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('ai.usage.admin.user-quota', $row['user']) }}" class="d-flex gap-2 align-items-center pt-1">
                        @csrf
                        @method('PUT')
                        <input
                            type="number"
                            name="daily_credit_limit"
                            min="0"
                            max="500"
                            class="form-control nb-input"
                            placeholder="Kuota default ({{ $settings['default_daily_credits'] }})"
                            value="{{ $row['has_override'] ? $row['daily_limit'] : '' }}"
                            aria-label="Kuota harian untuk {{ $row['user']->name }}"
                        >
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm flex-shrink-0">Simpan</button>
                    </form>
                </div>
            @endforeach
        </x-slot:mobileCards>

        <x-slot:head>
            <tr>
                <th scope="col">Pengguna</th>
                <th scope="col" class="text-end">Hari Ini</th>
                <th scope="col" class="text-end">Sukses / Cache / Gagal</th>
                <th scope="col" class="text-end">Total Tokens (In / Out)</th>
                <th scope="col">Atur Kuota Harian</th>
            </tr>
        </x-slot:head>

        @foreach ($usersBreakdown as $row)
            <tr>
                <td>
                    <div class="fw-semibold">{{ $row['user']->name }}</div>
                    <div class="small text-muted">{{ $row['user']->email }} • {{ $row['user']->role->label() }}</div>
                </td>
                <td class="text-end text-nowrap">
                    <span class="fw-bold">{{ $row['used_today'] }} / {{ $row['daily_limit'] }}</span>
                    @if ($row['has_override'])
                        <span class="nb-badge nb-badge-info ms-1">Custom</span>
                    @endif
                </td>
                <td class="text-end small text-nowrap">
                    {{ $row['lifetime_success'] }} / {{ $row['lifetime_cache_hits'] }} / {{ $row['lifetime_failed'] }}
                </td>
                <td class="text-end small text-nowrap">
                    {{ number_format($row['input_tokens']) }} / {{ number_format($row['output_tokens']) }}
                </td>
                <td>
                    <form method="POST" action="{{ route('ai.usage.admin.user-quota', $row['user']) }}" class="d-flex gap-2 align-items-center">
                        @csrf
                        @method('PUT')
                        <input
                            type="number"
                            name="daily_credit_limit"
                            min="0"
                            max="500"
                            class="form-control nb-input"
                            style="max-width: 110px;"
                            placeholder="Default"
                            value="{{ $row['has_override'] ? $row['daily_limit'] : '' }}"
                            aria-label="Kuota harian untuk {{ $row['user']->name }}"
                        >
                        <button type="submit" class="btn-nb btn-nb-sm">Simpan</button>
                    </form>
                </td>
            </tr>
        @endforeach
    </x-nb.table>

    {{-- Global Recent AI Analyses --}}
    <x-nb.table caption="Histori global analisis AI terbaru">
        <x-slot:toolbar>
            <div class="fw-bold">Histori Analisis AI Global</div>
            <span class="nb-badge nb-badge-neutral">{{ number_format($recentAnalyses->total()) }} total</span>
        </x-slot:toolbar>

        <x-slot:mobileCards>
            @forelse ($recentAnalyses as $item)
                <div class="nb-mobile-card-item">
                    <div class="d-flex align-items-start justify-content-between gap-2">
                        <div class="nb-mobile-card-title">#{{ $item->id }} — {{ $item->article?->title ?: '(Tanpa Judul)' }}</div>
                        <x-nb.badge :variant="$item->status->badgeVariant()">{{ $item->status->label() }}</x-nb.badge>
                    </div>
                    <div class="nb-mobile-card-meta">
                        <span>Pengguna: <strong class="text-dark">{{ $item->user?->name ?? '—' }}</strong></span>
                        <span>{{ $item->request_type->shortLabel() }}</span>
                        @if ($item->from_cache)
                            <span class="nb-badge nb-badge-info">Cache</span>
                        @endif
                    </div>
                    <div class="nb-mobile-card-meta">
                        <code>{{ $item->model }}</code>
                        <span>Tokens: <strong class="text-dark tabular-nums">{{ $item->total_tokens !== null ? number_format($item->total_tokens) : '—' }}</strong></span>
                        <span>{{ $item->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</span>
                    </div>
                </div>
            @empty
                <x-nb.state variant="empty" title="Belum ada histori analisis AI." />
            @endforelse
        </x-slot:mobileCards>

        <x-slot:head>
            <tr>
                <th scope="col">ID</th>
                <th scope="col">Pengguna</th>
                <th scope="col">Artikel &amp; Jenis</th>
                <th scope="col">Model</th>
                <th scope="col">Status</th>
                <th scope="col" class="text-end">Tokens</th>
                <th scope="col">Waktu</th>
            </tr>
        </x-slot:head>

        @forelse ($recentAnalyses as $item)
            <tr>
                <td class="fw-bold">#{{ $item->id }}</td>
                <td class="small">{{ $item->user?->name ?? '—' }}</td>
                <td class="nb-url-cell small">
                    <div class="fw-semibold">{{ $item->article?->title ?: '(Tanpa Judul)' }}</div>
                    <div class="text-muted">{{ $item->request_type->shortLabel() }}</div>
                </td>
                <td class="small"><code>{{ $item->model }}</code></td>
                <td>
                    <x-nb.badge :variant="$item->status->badgeVariant()">{{ $item->status->label() }}</x-nb.badge>
                    @if ($item->from_cache)
                        <span class="nb-badge nb-badge-info ms-1">Cache</span>
                    @endif
                </td>
                <td class="text-end small text-nowrap">
                    {{ $item->total_tokens !== null ? number_format($item->total_tokens) : '—' }}
                </td>
                <td class="small text-nowrap">
                    {{ $item->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7" class="text-center text-muted py-4">Belum ada histori analisis AI.</td>
            </tr>
        @endforelse

        @if ($recentAnalyses->hasPages())
            <x-slot:pagination>
                {{ $recentAnalyses->links() }}
            </x-slot:pagination>
        @endif
    </x-nb.table>
@endsection
