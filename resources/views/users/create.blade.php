@extends('layouts.app')

@section('title', 'Tambah Pengguna')
@section('breadcrumb', 'SEO TRACKER / Users / Tambah')
@section('page_title', 'Tambah Pengguna Internal')

@section('content')
    <x-nb.page-header
        title="Tambah Pengguna Internal"
        description="Buat akun baru untuk tim SEO atau Management beserta role akses yang sesuai."
        :accent="true"
    >
        <x-slot:actions>
            <x-nb.button :href="route('users.index')" size="sm" icon="bi-arrow-left">
                Kembali ke Daftar
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    <div class="row">
        <div class="col-12 col-lg-7">
            <x-nb.card title="Buat Akun Pengguna Baru" :accent="true">
                <form method="POST" action="{{ route('users.store') }}" data-submit-lock>
                    @csrf

                    <x-nb.input name="name" label="Nama Lengkap" :required="true" />
                    <x-nb.input name="email" type="email" label="Email Login" :required="true" />

                    <x-nb.select
                        name="role"
                        label="Role Akses"
                        :options="collect($roles)->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all()"
                        selected="seo_staff"
                        :required="true"
                    />

                    <x-nb.input name="password" type="password" label="Password" :required="true" helper="Minimal 8 karakter." />
                    <x-nb.input name="password_confirmation" type="password" label="Konfirmasi Password" :required="true" />

                    <div class="mb-4 form-check">
                        <input id="is_active" type="checkbox" name="is_active" value="1" class="form-check-input nb-checkbox" @checked(old('is_active', true))>
                        <label for="is_active" class="form-check-label small fw-semibold">Akun aktif</label>
                    </div>

                    <div class="d-flex gap-2">
                        <x-nb.button type="submit" variant="primary" icon="bi-check-lg" loading-text="Menyimpan...">
                            Simpan Pengguna
                        </x-nb.button>
                        <x-nb.button :href="route('users.index')">Batal</x-nb.button>
                    </div>
                </form>
            </x-nb.card>
        </div>
    </div>
@endsection
