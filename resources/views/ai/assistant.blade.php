@extends('layouts.app')

@section('title', 'AI SEO Assistant')
@section('breadcrumb', 'SEO TRACKER / SEO Tools / AI SEO Assistant')
@section('page_title', 'AI SEO Assistant')

@section('content')
    @php
        $isAdmin = auth()->user()?->isAdmin() ?? false;
        $progressClass = match ($dailySummary['status_variant']) {
            'fail' => 'nb-progress-bar-fail',
            'warning' => 'nb-progress-bar-warning',
            default => '',
        };
        $result = is_array($activeAnalysis?->result_json) ? $activeAnalysis->result_json : null;
    @endphp

    <x-nb.page-header
        title="AI SEO Assistant"
        description="Bantu analisis keyword, search intent, meta title/description, dan rekomendasi struktur konten. Seluruh output merupakan rekomendasi AI, bukan data faktual Google."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="primary" icon="bi-stars">Google Gemini ({{ $settings['model'] }})</x-nb.badge>
            <x-nb.badge variant="neutral" icon="bi-shield-lock">Tidak Mengubah SEO Score / WordPress</x-nb.badge>
            @if ($readiness === 'ready')
                <x-nb.badge variant="pass">Siap Digunakan</x-nb.badge>
            @elseif ($readiness === 'consent_required')
                <x-nb.badge variant="warning">Consent Required</x-nb.badge>
            @else
                <x-nb.badge variant="neutral">Not Configured / Disabled</x-nb.badge>
            @endif
        </x-slot:badges>

        <x-slot:actions>
            <a href="{{ route('ai.usage.index') }}" class="btn-nb btn-nb-sm">
                <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>
                AI Usage &amp; Credits
            </a>
            @if ($isAdmin)
                <a href="{{ route('ai.usage.admin') }}" class="btn-nb btn-nb-secondary btn-nb-sm">
                    <i class="bi bi-cpu-fill" aria-hidden="true"></i>
                    AI Admin &amp; Quotas
                </a>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    {{-- Readiness & Privacy Gates --}}
    @if ($readiness === 'disabled' || $readiness === 'not_configured')
        <x-nb.state
            variant="empty"
            icon="bi-sliders"
            :title="$readiness === 'disabled' ? 'AI SEO Assistant Sedang Nonaktif' : 'Google Gemini API Belum Dikonfigurasi'"
            :description="$readiness === 'disabled'
                ? 'Fitur AI SEO Assistant dinonaktifkan secara default (AI_FEATURE_ENABLED=false). SEO Checker dan GSC Performance tetap berjalan normal.'
                : 'GEMINI_API_KEY belum diisi pada file .env server. Tambahkan GEMINI_API_KEY di server dan aktifkan melalui panel AI Admin.'"
            class="mb-4"
        >
            @if ($isAdmin)
                <x-slot:actions>
                    <a href="{{ route('ai.usage.admin') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                        <i class="bi bi-cpu-fill" aria-hidden="true"></i>
                        Buka Pengaturan AI Admin
                    </a>
                </x-slot:actions>
            @endif
        </x-nb.state>
    @elseif ($readiness === 'consent_required')
        <x-nb.state
            variant="partial"
            icon="bi-shield-exclamation"
            title="Persetujuan Pengiriman Data Diperlukan (Consent Required)"
            description="AI_DATA_SHARING_APPROVED bernilai false secara default. Pada Gemini Free Tier, prompt dan respons dapat digunakan Google untuk meningkatkan produk. Tidak ada konten artikel perusahaan yang dikirim sebelum administrator menyetujui."
            class="mb-4"
        >
            @if ($isAdmin)
                <x-slot:actions>
                    <a href="{{ route('ai.usage.admin') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>
                        Kelola Persetujuan Data di AI Admin
                    </a>
                </x-slot:actions>
            @endif
        </x-nb.state>
    @endif

    <div class="row g-4 mb-4">
        {{-- Left: Article Selector & Analysis Form --}}
        <div class="col-12 col-lg-7">
            <x-nb.card title="Analisis Artikel dengan AI" :accent="true">
                @if (! $hasArticles)
                    <x-nb.state
                        variant="empty"
                        icon="bi-file-earmark-text"
                        title="Belum Ada Artikel Aktif"
                        description="Tambahkan atau impor artikel WordPress terlebih dahulu di menu Articles sebelum menjalankan AI SEO Assistant."
                    >
                        <x-slot:actions>
                            <a href="{{ route('articles.index') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                                Buka Articles
                            </a>
                        </x-slot:actions>
                    </x-nb.state>
                @else
                    <form method="POST" action="{{ route('ai.assistant.analyze') }}" data-submit-lock>
                        @csrf

                        <div class="mb-3">
                            <x-nb.article-search
                                id="ai_article_search"
                                name="article_id"
                                label="Cari & Pilih Artikel Published"
                                placeholder="Ketik minimal 2 karakter judul, slug, atau URL artikel..."
                                :selected-article="$selectedArticle"
                                :required="true"
                                helper="Hanya menampilkan artikel blog WordPress published (post_type=post)."
                            />
                        </div>

                        <div class="mb-3">
                            <label for="request_type" class="nb-label">
                                Jenis Analisis AI <span class="text-danger" aria-hidden="true">*</span>
                            </label>
                            <select id="request_type" name="request_type" class="form-select nb-input" required>
                                @foreach ($requestTypes as $typeOption)
                                    <option value="{{ $typeOption->value }}" @selected($selectedRequestType === $typeOption)>
                                        {{ $typeOption->label() }}
                                    </option>
                                @endforeach
                            </select>
                            <div class="nb-help-text">
                                Pilih <strong>Analisis Lengkap</strong> untuk memperoleh keempat rekomendasi dalam 1 kredit internal.
                                Input artikel dibatasi otomatis maksimal {{ number_format($settings['max_input_chars']) }} karakter (tanpa HTML mentah).
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="manual_excerpt" class="nb-label">
                                Ringkasan / Teks Konten Tambahan (Opsional)
                            </label>
                            <textarea
                                id="manual_excerpt"
                                name="manual_excerpt"
                                rows="3"
                                class="form-control nb-input"
                                placeholder="Kosongkan untuk mengekstrak konten utama artikel secara otomatis via crawler aman, atau tempel teks polos artikel jika ingin menganalisis draf tertentu..."
                            >{{ old('manual_excerpt') }}</textarea>
                        </div>

                        <div class="p-3 mb-3 border border-2 border-dark rounded bg-light">
                            <div class="form-check">
                                <input
                                    type="checkbox"
                                    class="form-check-input nb-checkbox"
                                    id="include_gsc_queries"
                                    name="include_gsc_queries"
                                    value="1"
                                    @checked(old('include_gsc_queries', false))
                                >
                                <label class="form-check-label fw-bold small" for="include_gsc_queries">
                                    Sertakan maksimal {{ $settings['max_gsc_queries'] }} query GSC terkait (opsional, OFF secara default)
                                </label>
                            </div>
                            <div class="small text-muted mt-1">
                                <i class="bi bi-info-circle-fill me-1" aria-hidden="true"></i>
                                Pemberitahuan privasi: bila dicentang, kata kunci pencarian dari data GSC tersimpan akan ikut dikirim ke Google Gemini API sebagai konteks analisis.
                            </div>
                        </div>

                        @if (! $canAnalyze)
                            <x-nb.alert variant="info" title="Mode Read-Only">
                                Role Anda hanya dapat melihat riwayat dan dashboard penggunaan AI. Analisis baru hanya dapat dijalankan oleh Admin atau SEO Staff.
                            </x-nb.alert>
                        @elseif ($dailySummary['remaining_credits'] <= 0)
                            <x-nb.alert variant="warning" title="Kuota Kredit Harian Habis">
                                Kredit internal harian Anda ({{ $dailySummary['used_credits'] }}/{{ $dailySummary['daily_limit'] }}) telah terpakai habis.
                                Reset otomatis pada {{ $dailySummary['reset_at']->format('d M Y 00:00') }} ({{ $dailySummary['timezone'] }}).
                                Permintaan yang cocok dengan cache valid tetap dapat ditampilkan tanpa mengurangi kredit.
                            </x-nb.alert>
                        @endif

                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
                            <span class="small text-muted">
                                Cache valid {{ $settings['cache_ttl_hours'] }} jam (cache hit = 0 kredit).
                            </span>
                            <button
                                type="submit"
                                class="btn-nb btn-nb-primary"
                                data-loading-text="Menganalisis dengan Gemini..."
                                @disabled(! $canAnalyze || $readiness !== 'ready')
                            >
                                <i class="bi bi-stars" aria-hidden="true"></i>
                                Jalankan Analisis AI
                            </button>
                        </div>
                    </form>
                @endif
            </x-nb.card>
        </div>

        {{-- Right: AI Usage & Credits Widget --}}
        <div class="col-12 col-lg-5">
            <x-nb.card title="AI Usage & Credits (Hari Ini)">
                <x-slot:headerActions>
                    <x-nb.badge :variant="$dailySummary['status_variant']">{{ $dailySummary['status'] }}</x-nb.badge>
                </x-slot:headerActions>

                <div class="d-flex align-items-baseline justify-content-between mb-2">
                    <span class="small fw-bold text-uppercase text-muted">Remaining Credits</span>
                    <span class="fs-4 fw-bold">
                        {{ $dailySummary['remaining_credits'] }} / {{ $dailySummary['daily_limit'] }}
                    </span>
                </div>

                <div class="nb-progress mb-1" role="progressbar" aria-valuenow="{{ $dailySummary['progress_pct'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Penggunaan kredit AI harian">
                    <div class="nb-progress-bar {{ $progressClass }}" style="width: {{ $dailySummary['progress_pct'] }}%;"></div>
                </div>
                <div class="d-flex justify-content-between small text-muted mb-3">
                    <span>{{ $dailySummary['progress_pct'] }}% terpakai ({{ $dailySummary['used_credits'] }} kredit)</span>
                    <span>Cache hit: {{ $dailySummary['cache_hits'] }}</span>
                </div>

                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Analisis Sukses (Uncached)</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($dailySummary['used_credits']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Failed / Rate-Limited</dt>
                        <dd class="fw-bold tabular-nums">
                            {{ number_format($dailySummary['failed_requests']) }}
                            @if ($dailySummary['rate_limited_requests'] > 0)
                                <span class="text-danger">({{ $dailySummary['rate_limited_requests'] }}x 429)</span>
                            @endif
                        </dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Input Tokens (Hari Ini)</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($dailySummary['input_tokens']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Output Tokens (Hari Ini)</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($dailySummary['output_tokens']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Total Tokens (Hari Ini)</dt>
                        <dd class="fw-bold tabular-nums">{{ number_format($dailySummary['total_tokens']) }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Reset Harian</dt>
                        <dd class="fw-semibold tabular-nums">
                            {{ $dailySummary['reset_at']->format('d M Y 00:00') }} ({{ $dailySummary['timezone'] }})
                        </dd>
                    </div>
                </dl>

                <div class="p-2 border border-2 border-dark rounded bg-light small">
                    <div class="fw-bold mb-1">Provider: Google Gemini ({{ $settings['model'] }})</div>
                    <div class="text-muted">
                        Kredit di atas adalah <strong>batas internal SEO TRACKER</strong>, bukan saldo/kuota resmi Google.
                        Pantau RPM/TPM/RPD aktual pada
                        <a href="https://aistudio.google.com/rate-limit" target="_blank" rel="noopener noreferrer" class="fw-semibold">Google AI Studio</a>.
                    </div>
                </div>
            </x-nb.card>
        </div>
    </div>

    {{-- Active Analysis Result / Explicit Error States --}}
    @if ($activeAnalysis !== null)
        @if ($activeAnalysis->status === \App\Enums\AiAnalysisStatus::RateLimited)
            <x-nb.state
                variant="partial"
                icon="bi-speedometer2"
                title="Google Gemini API Rate Limited (HTTP 429)"
                :description="$activeAnalysis->error_message ?: 'Batas RPM/TPM/RPD project Gemini tercapai. 0 kredit internal terpakai.'"
                class="mb-4"
            >
                <span class="nb-badge nb-badge-warning">0 Kredit Terpakai</span>
                <x-slot:actions>
                    <a href="https://aistudio.google.com/rate-limit" target="_blank" rel="noopener noreferrer" class="btn-nb btn-nb-sm">
                        Cek Rate Limit Google AI Studio
                    </a>
                </x-slot:actions>
            </x-nb.state>
        @elseif ($activeAnalysis->status === \App\Enums\AiAnalysisStatus::Failed)
            <x-nb.state
                variant="error"
                icon="bi-exclamation-octagon-fill"
                title="Permintaan Google Gemini API Gagal ({{ $activeAnalysis->error_code }})"
                :description="$activeAnalysis->error_message ?: 'Terjadi kendala saat menghubungi Google Gemini API. 0 kredit internal terpakai.'"
                class="mb-4"
            >
                <span class="nb-badge nb-badge-neutral">0 Kredit Terpakai</span>
            </x-nb.state>
        @elseif ($result !== null)
            <x-nb.alert variant="info" title="Rekomendasi AI — Bukan Data Faktual Google" class="mb-4">
                {{ $result['ai_disclaimer'] ?? 'Hasil berikut adalah rekomendasi AI berbasis konten artikel dan tidak mengandung estimasi volume pencarian, KD, CPC, atau ranking resmi.' }}
                <div class="mt-2 d-flex flex-wrap gap-2">
                    <span class="nb-badge nb-badge-neutral">Analisis #{{ $activeAnalysis->id }}</span>
                    <span class="nb-badge nb-badge-neutral">Model: {{ $activeAnalysis->model }}</span>
                    @if ($activeAnalysis->from_cache)
                        <span class="nb-badge nb-badge-info">Dari Cache (0 Kredit)</span>
                    @else
                        <span class="nb-badge nb-badge-pass">Live Gemini (1 Kredit)</span>
                    @endif
                    @if ($activeAnalysis->input_tokens !== null || $activeAnalysis->output_tokens !== null)
                        <span class="nb-badge nb-badge-neutral">
                            Tokens: {{ $activeAnalysis->input_tokens ?? '—' }} in / {{ $activeAnalysis->output_tokens ?? '—' }} out
                        </span>
                    @endif
                </div>
            </x-nb.alert>

            <div class="row g-4 mb-4">
                {{-- A. AI Keyword Suggestions --}}
                @if (isset($result['keyword_suggestions']))
                    @php $kw = $result['keyword_suggestions']; @endphp
                    <div class="col-12 col-xl-6">
                        <x-nb.card title="A. AI Keyword Suggestions" :accent="true" class="h-100">
                            <div class="mb-3">
                                <div class="small fw-bold text-uppercase text-muted mb-1">Suggested Primary Keyword</div>
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 border border-2 border-dark rounded bg-light">
                                    <span class="fw-bold">{{ $kw['primary_keyword'] ?: '—' }}</span>
                                    @if (! empty($kw['primary_keyword']))
                                        <button type="button" class="btn-nb btn-nb-sm" data-copy-text="{{ $kw['primary_keyword'] }}">
                                            <i class="bi bi-clipboard" aria-hidden="true"></i> Copy
                                        </button>
                                    @endif
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="small fw-bold text-uppercase text-muted mb-1">Secondary Keywords (5–8)</div>
                                <div class="d-flex flex-wrap gap-2">
                                    @forelse ($kw['secondary_keywords'] ?? [] as $item)
                                        <span class="nb-badge nb-badge-primary">{{ $item }}</span>
                                    @empty
                                        <span class="small text-muted">—</span>
                                    @endforelse
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="small fw-bold text-uppercase text-muted mb-1">Semantic Keyword Suggestions</div>
                                <div class="d-flex flex-wrap gap-2">
                                    @forelse ($kw['semantic_keywords'] ?? [] as $item)
                                        <span class="nb-badge nb-badge-info">{{ $item }}</span>
                                    @empty
                                        <span class="small text-muted">—</span>
                                    @endforelse
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="small fw-bold text-uppercase text-muted mb-1">Keyword Relevance Explanation</div>
                                <p class="small mb-0">{{ $kw['relevance_explanation'] ?: '—' }}</p>
                            </div>

                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <div class="small fw-bold text-uppercase text-muted mb-1">Suggested Placement</div>
                                    <ul class="small ps-3 mb-0">
                                        @forelse ($kw['suggested_placement'] ?? [] as $item)
                                            <li>{{ $item }}</li>
                                        @empty
                                            <li class="text-muted">—</li>
                                        @endforelse
                                    </ul>
                                </div>
                                <div class="col-12 col-md-6">
                                    <div class="small fw-bold text-uppercase text-muted mb-1">Supporting Topics</div>
                                    <ul class="small ps-3 mb-0">
                                        @forelse ($kw['supporting_topics'] ?? [] as $item)
                                            <li>{{ $item }}</li>
                                        @empty
                                            <li class="text-muted">—</li>
                                        @endforelse
                                    </ul>
                                </div>
                            </div>
                        </x-nb.card>
                    </div>
                @endif

                {{-- B. Search Intent Analysis --}}
                @if (isset($result['search_intent']))
                    @php $intent = $result['search_intent']; @endphp
                    <div class="col-12 col-xl-6">
                        <x-nb.card title="B. Search Intent Analysis" class="h-100">
                            <x-slot:headerActions>
                                <span class="nb-badge nb-badge-primary text-uppercase">
                                    {{ $intent['classification'] ?? 'informational' }}
                                </span>
                            </x-slot:headerActions>

                            <div class="mb-3">
                                <div class="small fw-bold text-uppercase text-muted mb-1">Explanation</div>
                                <p class="small mb-0">{{ $intent['explanation'] ?: '—' }}</p>
                            </div>

                            <div class="mb-3">
                                <div class="small fw-bold text-uppercase text-muted mb-1">Suggested Content Angle</div>
                                <p class="small mb-0">{{ $intent['suggested_content_angle'] ?: '—' }}</p>
                            </div>

                            <div>
                                <div class="small fw-bold text-uppercase text-muted mb-1">Related Recommendations</div>
                                <ul class="small ps-3 mb-0">
                                    @forelse ($intent['related_recommendations'] ?? [] as $item)
                                        <li>{{ $item }}</li>
                                    @empty
                                        <li class="text-muted">—</li>
                                    @endforelse
                                </ul>
                            </div>
                        </x-nb.card>
                    </div>
                @endif

                {{-- C. AI Meta Description & SEO Title Generator --}}
                @if (isset($result['meta_generator']))
                    @php $meta = $result['meta_generator']; @endphp
                    <div class="col-12 col-xl-6">
                        <x-nb.card title="C. AI Meta & SEO Title Generator" class="h-100">
                            <div class="mb-4">
                                <div class="small fw-bold text-uppercase text-muted mb-2">3 Alternatif SEO Title</div>
                                <div class="d-flex flex-column gap-2">
                                    @forelse ($meta['seo_titles'] ?? [] as $idx => $titleItem)
                                        <div class="p-2 border border-2 border-dark rounded bg-light">
                                            <div class="d-flex align-items-start justify-content-between gap-2">
                                                <div class="fw-semibold small text-break">{{ $idx + 1 }}. {{ $titleItem['text'] }}</div>
                                                <button type="button" class="btn-nb btn-nb-sm flex-shrink-0" data-copy-text="{{ $titleItem['text'] }}">
                                                    <i class="bi bi-clipboard" aria-hidden="true"></i> Copy
                                                </button>
                                            </div>
                                            <div class="mt-1">
                                                <span class="nb-badge nb-badge-neutral">{{ $titleItem['char_length'] }} karakter (Laravel)</span>
                                            </div>
                                        </div>
                                    @empty
                                        <p class="small text-muted mb-0">—</p>
                                    @endforelse
                                </div>
                            </div>

                            <div>
                                <div class="small fw-bold text-uppercase text-muted mb-2">3 Alternatif Meta Description</div>
                                <div class="d-flex flex-column gap-2">
                                    @forelse ($meta['meta_descriptions'] ?? [] as $idx => $descItem)
                                        <div class="p-2 border border-2 border-dark rounded bg-light">
                                            <div class="d-flex align-items-start justify-content-between gap-2">
                                                <div class="small text-break">{{ $idx + 1 }}. {{ $descItem['text'] }}</div>
                                                <button type="button" class="btn-nb btn-nb-sm flex-shrink-0" data-copy-text="{{ $descItem['text'] }}">
                                                    <i class="bi bi-clipboard" aria-hidden="true"></i> Copy
                                                </button>
                                            </div>
                                            <div class="mt-1">
                                                <span class="nb-badge nb-badge-neutral">{{ $descItem['char_length'] }} karakter (Laravel)</span>
                                            </div>
                                        </div>
                                    @empty
                                        <p class="small text-muted mb-0">—</p>
                                    @endforelse
                                </div>
                            </div>
                        </x-nb.card>
                    </div>
                @endif

                {{-- D. Content Optimization Suggestions --}}
                @if (isset($result['content_optimization']))
                    @php $content = $result['content_optimization']; @endphp
                    <div class="col-12 col-xl-6">
                        <x-nb.card title="D. Content Optimization Suggestions" class="h-100">
                            <div class="mb-3">
                                <div class="small fw-bold text-uppercase text-muted mb-1">Recommended Headings</div>
                                <ul class="small ps-3 mb-0">
                                    @forelse ($content['recommended_headings'] ?? [] as $item)
                                        <li>{{ $item }}</li>
                                    @empty
                                        <li class="text-muted">—</li>
                                    @endforelse
                                </ul>
                            </div>

                            <div class="mb-3">
                                <div class="small fw-bold text-uppercase text-muted mb-1">Topical Gaps</div>
                                <ul class="small ps-3 mb-0">
                                    @forelse ($content['topical_gaps'] ?? [] as $item)
                                        <li>{{ $item }}</li>
                                    @empty
                                        <li class="text-muted">—</li>
                                    @endforelse
                                </ul>
                            </div>

                            <div class="mb-3">
                                <div class="small fw-bold text-uppercase text-muted mb-1">Recommended Article Structure</div>
                                <ol class="small ps-3 mb-0">
                                    @forelse ($content['recommended_structure'] ?? [] as $item)
                                        <li>{{ $item }}</li>
                                    @empty
                                        <li class="text-muted">—</li>
                                    @endforelse
                                </ol>
                            </div>

                            <div class="mb-3">
                                <div class="small fw-bold text-uppercase text-muted mb-1">Supporting Topics</div>
                                <div class="d-flex flex-wrap gap-2">
                                    @forelse ($content['supporting_topics'] ?? [] as $item)
                                        <span class="nb-badge nb-badge-neutral">{{ $item }}</span>
                                    @empty
                                        <span class="small text-muted">—</span>
                                    @endforelse
                                </div>
                            </div>

                            <div>
                                <div class="small fw-bold text-uppercase text-muted mb-1">Content Improvement Suggestions</div>
                                <ul class="small ps-3 mb-0">
                                    @forelse ($content['improvements'] ?? [] as $item)
                                        <li>{{ $item }}</li>
                                    @empty
                                        <li class="text-muted">—</li>
                                    @endforelse
                                </ul>
                            </div>
                        </x-nb.card>
                    </div>
                @endif
            </div>
        @endif
    @elseif ($readiness === 'ready')
        <x-nb.state
            variant="empty"
            icon="bi-stars"
            title="Siap Menganalisis Artikel"
            description="Pilih artikel WordPress dan jenis analisis di atas, lalu klik Jalankan Analisis AI. AI hanya berjalan saat Anda memicunya secara manual."
            class="mb-4"
        />
    @endif

    {{-- Personal AI Analysis History --}}
    <x-nb.table caption="Riwayat analisis AI milik pengguna aktif">
        <x-slot:toolbar>
            <div class="fw-bold">Riwayat Analisis AI Saya (15 Terbaru)</div>
            <a href="{{ route('ai.usage.index') }}" class="btn-nb btn-nb-sm">Lihat Semua &amp; Statistik</a>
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
                        @if ($item->from_cache)
                            <span class="nb-badge nb-badge-info">Cache (0)</span>
                        @elseif ($item->credit_consumed)
                            <span class="nb-badge nb-badge-primary">1 Kredit</span>
                        @else
                            <span class="nb-badge nb-badge-neutral">0 Kredit</span>
                        @endif
                        <span>Tokens: <strong class="text-dark tabular-nums">{{ $item->total_tokens !== null ? number_format($item->total_tokens) : '—' }}</strong></span>
                    </div>
                    <div class="nb-mobile-card-meta">
                        <span>{{ $item->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</span>
                    </div>
                    <div class="nb-mobile-card-actions">
                        <a href="{{ route('ai.assistant.show', $item) }}" class="btn-nb btn-nb-primary btn-nb-sm">Buka Hasil</a>
                    </div>
                </div>
            @empty
                <x-nb.state variant="empty" title="Belum ada riwayat analisis AI milik Anda." />
            @endforelse
        </x-slot:mobileCards>

        <x-slot:head>
            <tr>
                <th scope="col">ID</th>
                <th scope="col">Artikel</th>
                <th scope="col">Jenis</th>
                <th scope="col">Status</th>
                <th scope="col">Kredit</th>
                <th scope="col">Tokens</th>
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
                <td class="small">{{ $item->request_type->shortLabel() }}</td>
                <td>
                    <x-nb.badge :variant="$item->status->badgeVariant()">{{ $item->status->label() }}</x-nb.badge>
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
                <td class="small text-nowrap">
                    @if ($item->total_tokens !== null)
                        {{ number_format($item->total_tokens) }}
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td class="small text-nowrap">
                    {{ $item->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}
                </td>
                <td class="text-end">
                    <a href="{{ route('ai.assistant.show', $item) }}" class="btn-nb btn-nb-sm">Buka</a>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="text-center text-muted py-4">
                    Belum ada riwayat analisis AI milik Anda.
                </td>
            </tr>
        @endforelse
    </x-nb.table>
@endsection
