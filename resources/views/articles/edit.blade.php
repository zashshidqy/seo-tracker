@extends('layouts.app')

@section('title', 'Edit Artikel')
@section('breadcrumb', 'SEO TRACKER / Articles / Edit')
@section('page_title', 'Edit Artikel')

@section('content')
    @php
        $kwSource = $article->effectiveFocusKeywordSource();
    @endphp

    <x-nb.page-header
        title="Edit Artikel"
        :description="$article->normalized_url"
        :accent="true"
    >
        <x-slot:actions>
            <x-nb.button :href="route('articles.show', $article)" size="sm" icon="bi-eye">
                Detail Artikel
            </x-nb.button>
            <x-nb.button :href="route('articles.index')" size="sm" icon="bi-arrow-left">
                Kembali
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    <div class="row">
        <div class="col-12 col-lg-8">
            <x-nb.card title="Perbarui Data Artikel" :accent="true">
                <x-slot:headerActions>
                    <x-nb.badge :variant="$kwSource->badgeVariant()" icon="bi-key-fill">
                        Keyword: {{ $kwSource->label() }}
                    </x-nb.badge>
                </x-slot:headerActions>

                @if (filled($article->yoast_focus_keyword))
                    <x-nb.alert variant="info" title="Focus Keyphrase Yoast SEO Aktif" class="mb-3">
                        Yoast SEO menyediakan Focus Keyphrase: <strong>{{ $article->yoast_focus_keyword }}</strong>.
                        Kolom Focus Keyword di bawah disimpan sebagai <strong>fallback manual</strong> jika suatu saat metadata Yoast tidak tersedia.
                    </x-nb.alert>
                @endif

                <form method="POST" action="{{ route('articles.update', $article) }}" data-submit-lock>
                    @csrf
                    @method('PUT')

                    <x-nb.input
                        name="url"
                        type="url"
                        label="URL Artikel"
                        :value="$article->url"
                        :required="true"
                        helper="Domain allowlist: {{ count($allowedHosts) > 0 ? implode(', ', $allowedHosts) : 'belum dikonfigurasi' }}."
                    />

                    <x-nb.input
                        name="title"
                        label="Judul Artikel (Opsional)"
                        :value="$article->title"
                    />

                    <x-nb.input
                        name="focus_keyword"
                        label="Focus Keyword Manual / Fallback (Opsional)"
                        :value="$article->manual_focus_keyword ?? ($kwSource->value === 'manual' ? $article->focus_keyword : '')"
                        helper="Sumber utama adalah Focus Keyphrase Yoast SEO. Nilai ini dipakai saat Yoast belum tersedia."
                    />

                    <div class="mb-4 form-check">
                        <input
                            id="is_active"
                            type="checkbox"
                            name="is_active"
                            value="1"
                            class="form-check-input nb-checkbox"
                            @checked(old('is_active', $article->is_active))
                        >
                        <label for="is_active" class="form-check-label small fw-semibold">
                            Artikel aktif dimonitor
                        </label>
                    </div>

                    <div class="d-flex gap-2">
                        <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">
                            Simpan Perubahan
                        </x-nb.button>
                        <x-nb.button :href="route('articles.index')">Kembali</x-nb.button>
                    </div>
                </form>
            </x-nb.card>
        </div>
    </div>
@endsection
