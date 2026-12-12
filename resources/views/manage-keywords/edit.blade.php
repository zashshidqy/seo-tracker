@extends('layouts.app')

@section('title', 'Edit Keyword')
@section('breadcrumb', 'SEO TRACKER / Search Performance / Keyword Monitor / Edit Keyword')
@section('page_title', 'Edit Keyword: '.$managedKeyword->keyword)

@section('content')
    <div class="mb-3">
        <x-nb.button :href="route('manage-keywords.show', $managedKeyword)" size="sm" icon="bi-arrow-left">
            Kembali ke Detail Keyword
        </x-nb.button>
    </div>

    <x-nb.card :title="'Edit Keyword: '.$managedKeyword->keyword" :accent="true">
        <form method="POST" action="{{ route('manage-keywords.update', $managedKeyword) }}" data-submit-lock>
            @csrf
            @method('PUT')

            @include('manage-keywords._form', ['managedKeyword' => $managedKeyword])

            <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                <x-nb.button :href="route('manage-keywords.show', $managedKeyword)">Batal</x-nb.button>
                <x-nb.button type="submit" variant="primary" icon="bi-check-lg" loading-text="Menyimpan...">
                    Simpan Perubahan
                </x-nb.button>
            </div>
        </form>
    </x-nb.card>
@endsection
