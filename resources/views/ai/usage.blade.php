@extends('layouts.app')

@section('title', 'AI Usage & Credits')
@section('breadcrumb', 'SEO TRACKER / SEO Tools / AI Usage & Credits')
@section('page_title', 'AI Usage & Credits')

@section('content')
    @php
        $daily = $dashboard['daily'];
        $provider = $dashboard['provider_usage'];
        $history = $dashboard['history'];
        $progressClass = match ($daily['status_variant']) {
            'fail' => 'nb-progress-bar-fail',
            'warning' => 'nb-progress-bar-warning',
            default => '',
        };
    @endphp

    <x-nb.page-header
        title="AI Usage & Credits"
        description="Menampilkan pemakaian kredit internal milik Anda dan ringkasan request Google Gemini API secara terpisah."
        :accent="true"
    >
        <x-slot:actions>
            <a href="{{ route('ai.assistant.index') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                <i class="bi bi-stars" aria-hidden="true"></i>
                Buka AI SEO Assistant
            </a>
            @if (auth()->user()?->isAdmin())
                <a href="{{ route('ai.usage.admin') }}" class="btn-nb btn-nb-secondary btn-nb-sm">
                    <i class="bi bi-cpu-fill" aria-hidden="true"></i>
                    Dashboard AI Admin
                </a>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Section A: Internal AI Credits --}}
    <h2 class="h5 fw-bold mb-3">1. Internal AI Credits (Batas Internal SEO TRACKER)</h2>
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Remaining Credits"
                :value="$daily['remaining_credits'] . ' / ' . $daily['daily_limit']"
                icon="bi-lightning-charge-fill"
                accent="primary"
                :meta="'Status: ' . $daily['status'] . ' • Reset ' . $daily['reset_at']->format('d M 00:00') . ' WIB'"
                source="Internal Quota"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Analyses Used (Hari Ini)"
                :value="number_format($daily['used_credits'])"
                icon="bi-check2-circle"
                accent="secondary"
                :meta="'Cache hit hari ini: ' . $daily['cache_hits'] . ' (0 kredit)'"
                source="Uncached Only"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Total Tokens (Hari Ini)"
                :value="number_format($daily['total_tokens'])"
                icon="bi-braces"
                accent="support"
                :meta="number_format($daily['input_tokens']) . ' in / ' . number_format($daily['output_tokens']) . ' out'"
                source="Usage Metadata"
            />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card
                label="Failed Requests (Hari Ini)"
                :value="number_format($daily['failed_requests'])"
                icon="bi-exclamation-triangle"
                :meta="'Rate limit (429): ' . $daily['rate_limited_requests'] . ' • Tidak mengurangi kredit'"
                source="Provider Errors"
            />
        </div>
    </div>

    <x-nb.card class="mb-4" title="Progress Penggunaan Kredit Harian">
        <x-slot:headerActions>
            <x-nb.badge :variant="$daily['status_variant']">{{ $daily['status'] }}</x-nb.badge>
        </x-slot:headerActions>

        <div class="nb-progress mb-2" role="progressbar" aria-valuenow="{{ $daily['progress_pct'] }}" aria-valuemin="0" aria-valuemax="100">
            <div class="nb-progress-bar {{ $progressClass }}" style="width: {{ $daily['progress_pct'] }}%;"></div>
        </div>
        <div class="d-flex flex-wrap justify-content-between small text-muted gap-2">
            <span>{{ $daily['progress_pct'] }}% terpakai ({{ $daily['used_credits'] }} dari {{ $daily['daily_limit'] }} kredit harian)</span>
            <span>Reset harian mengikuti zona waktu {{ $daily['timezone'] }}: {{ $daily['reset_at']->format('d M Y H:i') }}</span>
        </div>
    </x-nb.card>

    {{-- Section B: Gemini Provider Usage (Strictly Separate from Internal Credits) --}}
    <h2 class="h5 fw-bold mb-3">2. Gemini Provider Usage (Catatan API Eksternal)</h2>
    <x-nb.card class="mb-4" title="Google Gemini API — Ringkasan Request Tercatat">
        <x-slot:headerActions>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ $provider['ai_studio_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                    Google AI Studio
                </a>
                <a href="{{ $provider['rate_limit_url'] }}" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-primary btn-nb-sm">
                    <i class="bi bi-speedometer2" aria-hidden="true"></i>
                    Cek Rate Limits (RPM/TPM/RPD)
                </a>
            </div>
        </x-slot:headerActions>

        <div class="alert alert-light border border-2 border-dark small mb-3">
            <i class="bi bi-info-circle-fill me-1" aria-hidden="true"></i>
            <strong>Penting:</strong> Google Gemini Free Tier menggunakan <strong>rate limits</strong> per project
            (<strong>RPM</strong> Requests Per Minute, <strong>TPM</strong> Tokens Per Minute, <strong>RPD</strong> Requests Per Day)
            dan bukan dompet kredit. Batas resmi Gemini dapat berubah menurut model dan project, sehingga harus diperiksa langsung di
            <a href="{{ $provider['rate_limit_url'] }}" target="_blank" rel="noopener noreferrer" class="fw-semibold">Google AI Studio Rate Limits</a>.
        </div>

        <div class="row g-3">
            <div class="col-12 col-md-6">
                <dl class="nb-kv-list">
                    <div class="nb-kv-row">
                        <dt>Provider</dt>
                        <dd class="fw-bold">{{ $provider['provider'] }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Model Aktif</dt>
                        <dd class="fw-bold"><code>{{ $provider['model'] }}</code></dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>API Request Sukses</dt>
                        <dd class="fw-bold">{{ number_format($provider['api_success_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>API Request Gagal</dt>
                        <dd class="fw-bold">{{ number_format($provider['api_failed_count']) }}</dd>
                    </div>
                </dl>
            </div>
            <div class="col-12 col-md-6">
                <dl class="nb-kv-list">
                    <div class="nb-kv-row">
                        <dt>Rate Limit Error (429)</dt>
                        <dd class="fw-bold">{{ number_format($provider['rate_limited_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Cache Hits (0 API Call)</dt>
                        <dd class="fw-bold">{{ number_format($provider['cache_hit_count']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Akumulasi Tokens</dt>
                        <dd class="fw-bold">
                            {{ number_format($provider['total_tokens']) }}
                            <span class="text-muted fw-normal">({{ number_format($provider['input_tokens']) }} in / {{ number_format($provider['output_tokens']) }} out)</span>
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Last Request</dt>
                        <dd class="fw-semibold">
                            {{ $provider['last_request_at']?->timezone(config('app.timezone'))->format('d M Y H:i:s') ?? 'Belum pernah' }}
                        </dd>
                    </div>
                </dl>
            </div>
        </div>
    </x-nb.card>

    {{-- Section C: Personal History --}}
    <x-nb.table caption="Histori penggunaan dan analisis AI milik pengguna aktif">
        <x-slot:toolbar>
            <div class="fw-bold">Histori Analisis AI Saya</div>
            <span class="nb-badge nb-badge-neutral">{{ number_format($history->total()) }} total</span>
        </x-slot:toolbar>

        <x-slot:mobileCards>
            @forelse ($history as $item)
                <div class="nb-mobile-card-item">
                    <div class="d-flex align-items-start justify-content-between gap-2">
                        <div class="nb-mobile-card-title">#{{ $item->id }} — {{ $item->article?->title ?: '(Tanpa Judul)' }}</div>
                        <x-nb.badge :variant="$item->status->badgeVariant()">{{ $item->status->label() }}</x-nb.badge>
                    </div>
                    <div class="nb-mobile-card-url">{{ $item->article?->url }}</div>
                    <div class="nb-mobile-card-meta">
                        <span>{{ $item->request_type->shortLabel() }}</span>
                        <code>{{ $item->model }}</code>
                        @if ($item->from_cache)
                            <span class="nb-badge nb-badge-info">Cache (0)</span>
                        @elseif ($item->credit_consumed)
                            <span class="nb-badge nb-badge-primary">1 Kredit</span>
                        @else
                            <span class="nb-badge nb-badge-neutral">0 Kredit</span>
                        @endif
                    </div>
                    <div class="nb-mobile-card-meta">
                        <span>Tokens: <strong class="text-dark tabular-nums">{{ $item->input_tokens !== null ? number_format($item->input_tokens) : '—' }} / {{ $item->output_tokens !== null ? number_format($item->output_tokens) : '—' }}</strong></span>
                        <span>{{ $item->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</span>
                    </div>
                    @if ($item->error_code)
                        <div class="small text-danger fw-semibold">{{ $item->error_code }}</div>
                    @endif
                    <div class="nb-mobile-card-actions">
                        <a href="{{ route('ai.assistant.show', $item) }}" class="btn-nb btn-nb-primary btn-nb-sm">Detail</a>
                    </div>
                </div>
            @empty
                <x-nb.state variant="empty" title="Belum ada histori analisis AI." />
            @endforelse
        </x-slot:mobileCards>

        <x-slot:head>
            <tr>
                <th scope="col">ID</th>
                <th scope="col">Artikel</th>
                <th scope="col">Jenis &amp; Model</th>
                <th scope="col">Status</th>
                <th scope="col">Kredit</th>
                <th scope="col" class="text-end">In / Out Tokens</th>
                <th scope="col">Waktu ({{ config('app.timezone') }})</th>
                <th scope="col" class="text-end">Aksi</th>
            </tr>
        </x-slot:head>

        @forelse ($history as $item)
            <tr>
                <td class="fw-bold">#{{ $item->id }}</td>
                <td class="nb-url-cell">
                    <div class="fw-semibold">{{ $item->article?->title ?: '(Tanpa Judul)' }}</div>
                    <div class="small text-muted text-break">{{ $item->article?->url }}</div>
                </td>
                <td class="small">
                    <div class="fw-semibold">{{ $item->request_type->shortLabel() }}</div>
                    <div class="text-muted"><code>{{ $item->model }}</code></div>
                </td>
                <td>
                    <x-nb.badge :variant="$item->status->badgeVariant()">{{ $item->status->label() }}</x-nb.badge>
                    @if ($item->error_code)
                        <div class="small text-danger mt-1">{{ $item->error_code }}</div>
                    @endif
                </td>
                <td class="small text-nowrap">
                    @if ($item->from_cache)
                        <span class="nb-badge nb-badge-info">Cache (0)</span>
                    @elseif ($item->credit_consumed)
                        <span class="nb-badge nb-badge-primary">1 Kredit</span>
                    @else
                        <span class="nb-badge nb-badge-neutral">0 Kredit</span>
                    @endif
                </td>
                <td class="text-end small text-nowrap">
                    {{ $item->input_tokens !== null ? number_format($item->input_tokens) : '—' }} /
                    {{ $item->output_tokens !== null ? number_format($item->output_tokens) : '—' }}
                </td>
                <td class="small text-nowrap">
                    {{ $item->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}
                </td>
                <td class="text-end">
                    <a href="{{ route('ai.assistant.show', $item) }}" class="btn-nb btn-nb-sm">Detail</a>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="text-center text-muted py-4">Belum ada histori analisis AI.</td>
            </tr>
        @endforelse

        @if ($history->hasPages())
            <x-slot:pagination>
                {{ $history->links() }}
            </x-slot:pagination>
        @endif
    </x-nb.table>
@endsection
