@extends('layouts.app')

@section('title', 'Edit Pengguna')
@section('breadcrumb', 'SEO TRACKER / Users / Edit')
@section('page_title', 'Edit Pengguna Internal')

@section('content')
    <x-nb.page-header
        title="Edit Pengguna Internal"
        :description="$managedUser->name.' ('.$managedUser->email.')'"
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
            <x-nb.card title="Perbarui Data Pengguna" :accent="true">
                <form method="POST" action="{{ route('users.update', $managedUser) }}" data-submit-lock>
                    @csrf
                    @method('PUT')

                    <x-nb.input name="name" label="Nama Lengkap" :value="$managedUser->name" :required="true" />
                    <x-nb.input name="email" type="email" label="Email Login" :value="$managedUser->email" :required="true" />

                    <x-nb.select
                        name="role"
                        label="Role Akses"
                        :options="collect($roles)->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all()"
                        :selected="$managedUser->role?->value"
                        :required="true"
                    />

                    <x-nb.input name="password" type="password" label="Password Baru (Opsional)" helper="Kosongkan jika tidak ingin mengubah password." />
                    <x-nb.input name="password_confirmation" type="password" label="Konfirmasi Password Baru" />

                    @if (! auth()->user()->is($managedUser))
                        <div class="mb-4 form-check">
                            <input id="is_active" type="checkbox" name="is_active" value="1" class="form-check-input nb-checkbox" @checked(old('is_active', $managedUser->is_active))>
                            <label for="is_active" class="form-check-label small fw-semibold">Akun aktif</label>
                        </div>
                    @endif

                    <div class="d-flex gap-2">
                        <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">
                            Simpan Perubahan
                        </x-nb.button>
                        <x-nb.button :href="route('users.index')">Kembali</x-nb.button>
                    </div>
                </form>
            </x-nb.card>
        </div>
    </div>
@endsection
