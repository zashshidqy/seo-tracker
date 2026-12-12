@extends('layouts.app')

@section('title', 'Tambah Keyword')
@section('breadcrumb', 'SEO TRACKER / Search Performance / Keyword Monitor / Tambah Keyword')
@section('page_title', 'Tambah Keyword Manual')

@section('content')
    <div class="mb-3">
        <x-nb.button :href="route('keywords.index', ['tab' => 'manage'])" size="sm" icon="bi-arrow-left">
            Kembali ke Manage Keywords
        </x-nb.button>
    </div>

    <x-nb.card title="+ Tambah Keyword Manual (Indonesia Umum — Gratis)" :accent="true">
        <form method="POST" action="{{ route('manage-keywords.store') }}" data-submit-lock>
            @csrf

            @include('manage-keywords._form')

            <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                <x-nb.button :href="route('keywords.index', ['tab' => 'manage'])">Batal</x-nb.button>
                <x-nb.button type="submit" variant="primary" icon="bi-check-lg" loading-text="Menyimpan...">
                    Simpan Keyword
                </x-nb.button>
            </div>
        </form>
    </x-nb.card>
@endsection
