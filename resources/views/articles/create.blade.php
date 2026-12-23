@extends('layouts.app')

@section('title', 'Tambah Artikel')
@section('breadcrumb', 'SEO TRACKER / Articles / Tambah')
@section('page_title', 'Tambah Artikel')

@section('content')
    <x-nb.page-header
        title="Tambah Artikel WordPress"
        description="Daftarkan URL artikel baru pada domain allowlist perusahaan untuk dipantau dan diaudit SEO secara berkala."
        :accent="true"
    >
        <x-slot:actions>
            <x-nb.button :href="route('articles.index')" size="sm" icon="bi-arrow-left">
                Kembali ke Daftar
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    <div class="row">
        <div class="col-12 col-lg-8">
            <x-nb.card title="Data Artikel WordPress" :accent="true">
                <form method="POST" action="{{ route('articles.store') }}" data-submit-lock>
                    @csrf

                    <x-nb.input
                        name="url"
                        type="url"
                        label="URL Artikel"
                        :required="true"
                        placeholder="https://domain-perusahaan.com/artikel-contoh"
                        helper="Wajib HTTP/HTTPS dan host berada dalam domain allowlist: {{ count($allowedHosts) > 0 ? implode(', ', $allowedHosts) : 'belum dikonfigurasi' }}."
                    />

                    <x-nb.input
                        name="title"
                        label="Judul Artikel (Opsional)"
                        placeholder="Judul artikel untuk identifikasi internal"
                        helper="Boleh dikosongkan; dapat dilengkapi manual atau saat audit HTML."
                    />

                    <x-nb.input
                        name="focus_keyword"
                        label="Focus Keyword (Opsional)"
                        placeholder="Contoh: panduan seo wordpress"
                        helper="Diisi manual oleh staf SEO. Jika kosong, rule kategori Keyword akan berstatus Not Applicable."
                    />

                    <div class="mb-4 form-check">
                        <input
                            id="is_active"
                            type="checkbox"
                            name="is_active"
                            value="1"
                            class="form-check-input nb-checkbox"
                            @checked(old('is_active', true))
                        >
                        <label for="is_active" class="form-check-label small fw-semibold">
                            Aktifkan monitoring &amp; audit untuk artikel ini
                        </label>
                    </div>

                    <div class="d-flex gap-2">
                        <x-nb.button type="submit" variant="primary" icon="bi-check-lg" loading-text="Menyimpan...">
                            Simpan Artikel
                        </x-nb.button>
                        <x-nb.button :href="route('articles.index')">Batal</x-nb.button>
                    </div>
                </form>
            </x-nb.card>
        </div>
    </div>
@endsection
