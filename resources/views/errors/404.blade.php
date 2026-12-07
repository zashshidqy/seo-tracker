@extends('layouts.guest')

@section('title', '404 — Halaman Tidak Ditemukan')

@section('content')
    <div class="nb-auth-card">
        <x-nb.card title="404 — Halaman Tidak Ditemukan" :accent="true">
            <p class="mb-4">
                Halaman atau resource yang Anda cari tidak tersedia atau telah dipindahkan.
            </p>
            <x-nb.button
                :href="auth()->check() ? route('dashboard') : route('login')"
                variant="primary"
                icon="bi-arrow-left"
            >
                Kembali ke {{ auth()->check() ? 'Dashboard' : 'Halaman Masuk' }}
            </x-nb.button>
        </x-nb.card>
    </div>
@endsection
