@props([
    'name' => 'article_id',
    'id' => 'article_search',
    'label' => null,
    'placeholder' => 'Cari judul, slug, atau URL artikel...',
    'selectedArticle' => null,
    'required' => false,
    'clearable' => true,
    'autoSubmit' => false,
    'hasAuditsOnly' => false,
    'minChars' => 2,
    'helper' => null,
    'endpoint' => null,
])

@php
    $searchEndpoint = $endpoint ?: route('articles.search');
    $selectedPayload = null;

    if ($selectedArticle instanceof \App\Models\Article) {
        $resolvedUrl = (string) ($selectedArticle->normalized_url ?: $selectedArticle->url);
        $path = trim((string) parse_url($resolvedUrl, PHP_URL_PATH), '/');
        $selectedPayload = [
            'id' => $selectedArticle->id,
            'title' => $selectedArticle->title ?: '(Tanpa Judul)',
            'url' => $resolvedUrl,
            'slug' => $path !== '' ? basename($path) : '/',
            'focus_keyword' => $selectedArticle->focus_keyword ? trim((string) $selectedArticle->focus_keyword) : null,
            'focus_keyword_source' => $selectedArticle->focus_keyword_source?->value,
            'focus_keyword_source_label' => $selectedArticle->focus_keyword_source?->label(),
        ];
    }

    $hasError = $errors->has($name);
    $listboxId = $id.'-listbox';
    $inputId = $id.'-input';
@endphp

<div
    id="{{ $id }}"
    class="nb-article-search"
    data-article-search
    data-endpoint="{{ $searchEndpoint }}"
    data-min-chars="{{ (int) $minChars }}"
    data-has-audits="{{ $hasAuditsOnly ? '1' : '0' }}"
    data-auto-submit="{{ $autoSubmit ? '1' : '0' }}"
    data-clearable="{{ $clearable ? '1' : '0' }}"
    data-required="{{ $required ? '1' : '0' }}"
    @if ($selectedPayload)
        data-initial-selected="{{ json_encode($selectedPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"
    @endif
>
    @if ($label)
        <label for="{{ $inputId }}" class="nb-label">
            {{ $label }}
            @if ($required)
                <span class="text-danger" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <input
        type="hidden"
        name="{{ $name }}"
        value="{{ $selectedPayload['id'] ?? '' }}"
        data-article-search-value
        @if ($required) required @endif
    >

    {{-- Selected Article Preview Card --}}
    <div class="nb-article-search-selected {{ $selectedPayload ? '' : 'd-none' }}" data-article-search-selected>
        <div class="min-w-0 flex-grow-1">
            <div class="fw-bold small nb-clamp-2" data-article-search-selected-title>
                {{ $selectedPayload['title'] ?? '' }}
            </div>
            <div class="small text-muted text-break" data-article-search-selected-url>
                {{ $selectedPayload['url'] ?? '' }}
            </div>
            <div class="mt-1 {{ empty($selectedPayload['focus_keyword']) ? 'd-none' : '' }}" data-article-search-selected-kw-wrap>
                <span class="nb-badge nb-badge-info" data-article-search-selected-kw>
                    Focus Keyword: {{ $selectedPayload['focus_keyword'] ?? '' }}
                </span>
            </div>
        </div>
        @if ($clearable)
            <button
                type="button"
                class="btn-nb btn-nb-sm flex-shrink-0"
                data-article-search-clear
                aria-label="Ganti atau hapus artikel terpilih"
            >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
                <span>Ganti</span>
            </button>
        @endif
    </div>

    {{-- Search Input Box --}}
    <div class="nb-article-search-input-wrap {{ $selectedPayload ? 'd-none' : '' }}" data-article-search-input-wrap>
        <span class="nb-article-search-icon" aria-hidden="true">
            <i class="bi bi-search"></i>
        </span>
        <input
            type="search"
            id="{{ $inputId }}"
            class="form-control nb-input nb-article-search-input {{ $hasError ? 'is-invalid' : '' }}"
            placeholder="{{ $placeholder }}"
            autocomplete="off"
            role="combobox"
            aria-autocomplete="list"
            aria-expanded="false"
            aria-controls="{{ $listboxId }}"
            aria-haspopup="listbox"
            @if ($hasError) aria-invalid="true" @endif
            data-article-search-input
        >
        <span class="nb-article-search-spinner d-none" data-article-search-loading aria-hidden="true">
            <span class="spinner-border spinner-border-sm text-dark" role="status"></span>
        </span>
    </div>

    {{-- Dropdown Results Panel --}}
    <div
        id="{{ $listboxId }}"
        class="nb-article-search-dropdown d-none"
        role="listbox"
        aria-label="Hasil pencarian artikel"
        data-article-search-dropdown
    >
        <div class="nb-article-search-status d-none" data-article-search-status role="status" aria-live="polite"></div>
        <div class="nb-article-search-results" data-article-search-results></div>
        <div class="nb-article-search-more d-none" data-article-search-more-wrap>
            <button type="button" class="btn-nb btn-nb-sm w-100" data-article-search-more>
                Muat hasil berikutnya
            </button>
        </div>
    </div>

    @if ($helper)
        <div class="nb-help-text">{{ $helper }}</div>
    @endif

    @error($name)
        <div class="nb-error-text" role="alert">{{ $message }}</div>
    @enderror
</div>
