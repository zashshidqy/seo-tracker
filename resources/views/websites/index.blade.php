@extends('layouts.app')

@section('title', 'Website Connections')
@section('breadcrumb', 'SEO TRACKER / Configuration / Website Connections')
@section('page_title', 'Website Connections')

@section('content')
    <x-nb.page-header
        title="Website Connections"
        description="Tambahkan website dalam 4 langkah sederhana: masukkan domain, pilih metode verifikasi (HTML Meta Tag direkomendasikan), hubungkan Google Search Console, lalu mulai analisis."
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
                    Pengaturan GSC
                </x-nb.button>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    @if ($websites->isEmpty())
        <x-nb.state
            variant="empty"
            icon="bi-globe2"
            title="Belum ada website terdaftar"
            description="Mulai dengan menambahkan domain website Anda (WordPress, Laravel, Next.js, React, Custom Website, atau HTML Statis) — tanpa perlu login OAuth berulang."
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
                            @if ($website->isGscConnected())
                                <x-nb.badge variant="pass">GSC Connected</x-nb.badge>
                            @elseif ($website->gsc_connection_status === 'manual_csv')
                                <x-nb.badge variant="warning">Manual CSV</x-nb.badge>
                            @else
                                <x-nb.badge variant="neutral">GSC Belum Terhubung</x-nb.badge>
                            @endif
                        </x-slot:headerActions>

                        <dl class="nb-kv-list mb-3">
                            <div class="nb-kv-row">
                                <dt>Platform</dt>
                                <dd class="fw-semibold">{{ $website->platform->label() }}</dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>Tipe Property</dt>
                                <dd>{{ $website->isDomainProperty() ? 'Domain Property (sc-domain:)' : 'URL-Prefix Property' }}</dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>GSC Property</dt>
                                <dd>
                                    @if ($website->gsc_property_url)
                                        <span class="fw-semibold text-break">{{ $website->gsc_property_url }}</span>
                                    @else
                                        <span class="text-muted">Belum terhubung</span>
                                    @endif
                                </dd>
                            </div>
                            <div class="nb-kv-row">
                                <dt>Konten Terdata</dt>
                                <dd>
                                    <strong>{{ number_format((int) $website->active_articles_count) }}</strong> artikel &middot;
                                    <strong>{{ number_format((int) $website->pages_count) }}</strong> halaman
                                </dd>
                            </div>
                        </dl>

                        @if ($website->last_sync_error)
                            <x-nb.alert variant="warning" title="Catatan Terakhir" class="mb-3">
                                {{ $website->last_sync_error }}
                            </x-nb.alert>
                        @endif

                        <div class="d-flex flex-wrap gap-2 mt-auto pt-2 border-top border-dark">
                            <x-nb.button :href="route('websites.show', $website)" size="sm" variant="primary" icon="bi-sliders">
                                Buka Wizard Koneksi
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
        <x-nb.modal id="addWebsiteModal" title="Tambah Website — Langkah 1 dari 4">
            <form method="POST" action="{{ route('websites.store') }}" data-submit-lock>
                @csrf
                <p class="small text-muted mb-3">
                    Masukkan informasi dasar website. Setelah disimpan, Anda akan dipandu memilih metode verifikasi (HTML Meta Tag direkomendasikan) dan menghubungkan Google Search Console.
                </p>

                <x-nb.input name="name" label="Nama Website" placeholder="Misal: Blog Resmi Perusahaan" :required="true" />
                <x-nb.input name="base_url" type="text" label="Domain atau URL Website" placeholder="example.com atau https://example.com" :required="true" helper="HTTPS digunakan otomatis jika skema tidak ditulis. Localhost dan IP internal ditolak." />
                <x-nb.select
                    name="platform"
                    label="Platform Website"
                    :options="collect($platforms)->mapWithKeys(fn ($p) => [$p->value => $p->label()])->all()"
                    selected="wordpress"
                    :required="true"
                />
                <x-nb.select
                    name="gsc_property_type"
                    label="Jenis Properti Google Search Console"
                    :options="[
                        'url_prefix' => 'URL-Prefix Property (Direkomendasikan — mendukung HTML Meta Tag)',
                        'domain' => 'Domain Property (sc-domain: — wajib verifikasi DNS TXT)',
                    ]"
                    selected="url_prefix"
                />

                <div class="d-flex justify-content-end gap-2 pt-2">
                    <x-nb.button data-bs-dismiss="modal">Batal</x-nb.button>
                    <x-nb.button type="submit" variant="primary" icon="bi-arrow-right" loading-text="Menyimpan...">
                        Lanjut ke Verifikasi
                    </x-nb.button>
                </div>
            </form>
        </x-nb.modal>
    @endif
@endsection
