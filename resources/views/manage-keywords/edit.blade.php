@extends('layouts.app')

@section('title', 'Edit Keyword — SERP Ranking')
@section('breadcrumb', 'SEO TRACKER / Search Performance / SERP Ranking / Edit Keyword')
@section('page_title', 'Edit Keyword: '.$managedKeyword->keyword)

@section('content')
    <div class="mb-3">
        <x-nb.button :href="route('serp-ranking.show', $managedKeyword)" size="sm" icon="bi-arrow-left">
            Kembali ke Detail Keyword
        </x-nb.button>
    </div>

    <x-nb.card :title="'Edit Keyword: '.$managedKeyword->keyword" :accent="true">
        <form method="POST" action="{{ route('serp-ranking.update', $managedKeyword) }}" data-submit-lock>
            @csrf
            @method('PUT')

            @include('manage-keywords._form', ['managedKeyword' => $managedKeyword])

            <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                <x-nb.button :href="route('serp-ranking.show', $managedKeyword)">Batal</x-nb.button>
                <x-nb.button type="submit" variant="primary" icon="bi-check-lg" loading-text="Menyimpan...">
                    Simpan Perubahan
                </x-nb.button>
            </div>
        </form>
    </x-nb.card>
@endsection
