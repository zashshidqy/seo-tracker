@extends('layouts.app')

@section('title', 'Website Connections')
@section('breadcrumb', 'SEO TRACKER / Configuration / Website Connections')
@section('page_title', 'Website Connections')

@section('content')
    <x-nb.page-header
        title="Website Connections — Multi-Website Hub"
        description="Kelola beberapa website WordPress maupun non-WordPress, verifikasi kepemilikan secara aman, dan petakan properti Google Search Console per website."
        :accent="true"
    >
        <x-slot:actions>
            @if ($canManage)
                <x-nb.button
                    variant="primary"
                    size="sm"
                    icon="bi-plus-lg"
                    data-bs-toggle="modal"
                    data-bs-target="#addWebsiteModal"
                >
                    Tambah Website
                </x-nb.button>
            @endif
            @if (auth()->user()?->isAdmin())
                <x-nb.button :href="route('google.connection.show')" size="sm" icon="bi-google">
                    Google Connection
                </x-nb.button>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    @if ($websites->isEmpty())
        <x-nb.state
            variant="empty"
            icon="bi-globe2"
            title="Belum ada website terdaftar"
            description="Tambahkan website WordPress, Laravel, Custom PHP, Next.js, React, atau HTML statis untuk mulai mengelola data SEO secara terisolasi per website."
        >
            @if ($canManage)
                <x-slot:actions>
                    <x-nb.button
                        variant="primary"
                        size="sm"
                        icon="bi-plus-lg"
                        data-bs-toggle="modal"
                        data-bs-target="#addWebsiteModal"
                    >
                        Tambah Website Pertama
                    </x-nb.button>
                </x-slot:actions>
            @endif
        </x-nb.state>
    @else
        <div class="row g-3">
            @foreach ($websites as $website)
                <div class="col-12 col-lg-6">
                    <x-nb.card :title="$website->name" :subtitle="$website->domain" class="h-100">
                        <x-slot:headerActions>
                            <x-nb.badge :variant="$website->verification_status->badgeVariant()">
                                {{ $website->verification_status->label() }}
                            </x-nb.badge>
                            <x-nb.badge :variant="$website->isActive() ? 'pass' : 'neutral'">
                                {{ $website->isActive() ? 'Aktif' : 'Nonaktif' }}
                            </x-nb.badge>
                        </x-slot:headerActions>

                        <dl class="nb-kv-list mb-3">
                            <div class="nb-kv-row">
                                <dt>Platform</dt>
                                <dd class="fw-semibold">{{ $website->platform->label() }} <span class="small text-muted">({{ $website->platform->connectorLabel() }})</span></dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>GSC Property</dt>
                                <dd>
                                    @if ($website->gsc_property_url)
                                        <x-nb.badge variant="pass">{{ $website->gsc_property_url }}</x-nb.badge>
                                    @else
                                        <span class="text-muted">Belum dipetakan</span>
                                    @endif
                                </dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>Sync Terakhir</dt>
                                <dd>
                                    @if ($website->last_synced_at)
                                        {{ $website->last_synced_at->timezone(config('app.timezone'))->format('d M Y H:i') }}
                                        @if ($website->last_sync_status)
                                            <span class="text-muted">({{ $website->last_sync_status }})</span>
                                        @endif
                                    @else
                                        <span class="text-muted">Belum pernah disinkronkan</span>
                                    @endif
                                </dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>Konten Terdata</dt>
                                <dd>
                                    <strong>{{ number_format((int) $website->active_articles_count) }}</strong> artikel aktif &middot;
                                    <strong>{{ number_format((int) $website->pages_count) }}</strong> halaman teridentifikasi
                                </dd>
                            </div>
                        </dl>

                        @if ($website->last_sync_error)
                            <x-nb.alert variant="warning" title="Catatan Sinkronisasi Terakhir" class="mb-3">
                                {{ $website->last_sync_error }}
                            </x-nb.alert>
                        @endif

                        <div class="d-flex flex-wrap gap-2 mt-auto pt-2 border-top border-dark">
                            <x-nb.button :href="route('websites.show', $website)" size="sm" variant="primary" icon="bi-sliders">
                                Kelola Website
                            </x-nb.button>
                            <form method="POST" action="{{ route('websites.switch') }}">
                                @csrf
                                <input type="hidden" name="website_id" value="{{ $website->id }}">
                                <x-nb.button type="submit" size="sm" icon="bi-check2-circle">
                                    {{ $activeWebsite?->id === $website->id ? 'Website Aktif' : 'Pilih Aktif' }}
                                </x-nb.button>
                            </form>
                        </div>
                    </x-nb.card>
                </div>
            @endforeach
        </div>
    @endif

    @if ($canManage)
        <x-nb.modal id="addWebsiteModal" title="Tambah Website Baru">
            <form method="POST" action="{{ route('websites.store') }}" data-submit-lock>
                @csrf
                <x-nb.input name="name" label="Nama Website" placeholder="Misal: Website Utama Perusahaan" :required="true" />
                <x-nb.input name="base_url" type="url" label="URL atau Domain Utama" placeholder="https://example.com" :required="true" helper="Localhost dan alamat IP internal otomatis ditolak demi keamanan SSRF." />
                <x-nb.select
                    name="platform"
                    label="Platform Website"
                    :options="collect($platforms)->mapWithKeys(fn ($p) => [$p->value => $p->label()])->all()"
                    selected="wordpress"
                    :required="true"
                />
                <x-nb.select
                    name="seo_plugin"
                    label="Plugin SEO Opsional (Tidak Wajib)"
                    :options="['none' => 'Tanpa Plugin SEO / Standalone', 'yoast' => 'Yoast SEO (Opsional)', 'rank_math' => 'Rank Math (Opsional)', 'other' => 'Plugin SEO Lainnya (Opsional)']"
                    selected="none"
                    helper="SEO TRACKER tetap berjalan penuh tanpa plugin SEO apa pun."
                />
                <x-nb.input name="sitemap_url" type="url" label="URL Sitemap (Opsional)" placeholder="https://example.com/sitemap.xml" />
                <x-nb.textarea name="description" label="Deskripsi (Opsional)" :rows="2" />

                <div class="d-flex justify-content-end gap-2">
                    <x-nb.button data-bs-dismiss="modal">Batal</x-nb.button>
                    <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">
                        Simpan Website
                    </x-nb.button>
                </div>
            </form>
        </x-nb.modal>
    @endif
@endsection
