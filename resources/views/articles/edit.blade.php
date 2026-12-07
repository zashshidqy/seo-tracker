@extends('layouts.app')

@section('title', 'Edit Artikel')
@section('breadcrumb', 'SEO TRACKER / Articles / Edit')
@section('page_title', 'Edit Artikel')

@section('content')
    <div class="row">
        <div class="col-12 col-lg-8">
            <x-nb.card title="Perbarui Data Artikel" :accent="true">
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
                        label="Focus Keyword (Opsional)"
                        :value="$article->focus_keyword"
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
