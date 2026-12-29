@extends('layouts.app')

@section('title', $website->name.' — Website Connection')
@section('breadcrumb', 'SEO TRACKER / Website Connections / '.$website->name)
@section('page_title', $website->name)

@section('content')
    <x-nb.page-header
        :title="$website->name.' ('.$website->domain.')'"
        :description="$website->description ?: $website->platform->connectorLabel()"
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge :variant="$website->verification_status->badgeVariant()">
                {{ $website->verification_status->label() }}
            </x-nb.badge>
            <x-nb.badge variant="info">{{ $website->platform->label() }}</x-nb.badge>
        </x-slot:badges>

        <x-slot:actions>
            <x-nb.button :href="route('websites.index')" size="sm" icon="bi-arrow-left">Daftar Website</x-nb.button>
            @if ($canManage && Route::has('websites.sync'))
                <form method="POST" action="{{ route('websites.sync', $website) }}" data-submit-lock>
                    @csrf
                    <x-nb.button type="submit" size="sm" variant="primary" icon="bi-arrow-repeat" loading-text="Menyinkronkan...">
                        Sync Website
                    </x-nb.button>
                </form>
            @endif
        </x-slot:actions>
    </x-nb.page-header>

    @if ($website->platform->requiresJsRenderingNote())
        <x-nb.alert variant="info" title="Catatan Crawler untuk Platform JavaScript ({{ $website->platform->label() }})" class="mb-4">
            Generic Website Connector membaca HTML publik yang dikirim server (SSR/SSG). Jika sebagian konten hanya dirender di sisi browser (Client-Side Rendering), beberapa tag atau heading mungkin tidak terbaca oleh crawler HTML standar.
        </x-nb.alert>
    @endif

    <div class="row g-4">
        <div class="col-12 col-lg-7 d-flex flex-column gap-4">
            <x-nb.card title="Verifikasi Kepemilikan Website" subtitle="Tanpa password administrator website — gunakan salah satu metode resmi berikut" :accent="true">
                <div class="small mb-3">
                    Token verifikasi unik untuk <strong>{{ $website->domain }}</strong>:
                    <div class="p-2 mt-1 border border-2 border-dark rounded bg-light font-monospace text-break">{{ $verificationToken }}</div>
                </div>

                <ul class="small ps-3 mb-3 d-flex flex-column gap-1">
                    <li><strong>Google Search Console:</strong> Verifikasi otomatis melalui properti GSC yang sudah terhubung.</li>
                    <li><strong>HTML Meta Tag:</strong> Pasang <code>&lt;meta name="seo-tracker-verification" content="{{ $verificationToken }}"&gt;</code> di <code>&lt;head&gt;</code> halaman beranda.</li>
                    <li><strong>HTML File:</strong> Letakkan token pada <code>{{ rtrim($website->base_url, '/') }}/.well-known/seo-tracker-verification.txt</code>.</li>
                    <li><strong>DNS TXT:</strong> Tambahkan TXT record bernilai token di atas pada zona DNS <code>{{ $website->domain }}</code>.</li>
                </ul>

                @if ($canManage)
                    <form method="POST" action="{{ route('websites.verify', $website) }}" class="row g-2 align-items-end" data-submit-lock>
                        @csrf
                        <div class="col-12 col-sm-8">
                            <label for="verify_method" class="nb-label mb-1">Pilih Metode Verifikasi</label>
                            <select id="verify_method" name="method" class="form-select nb-input">
                                @foreach ($verificationMethods as $method)
                                    <option value="{{ $method->value }}" @selected($website->verification_method === $method)>
                                        {{ $method->label() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-sm-4">
                            <x-nb.button type="submit" variant="primary" class="w-100" icon="bi-patch-check-fill" loading-text="Memeriksa...">
                                Verifikasi Sekarang
                            </x-nb.button>
                        </div>
                    </form>
                @endif
            </x-nb.card>

            <x-nb.card title="Pemetaan Google Search Console">
                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row">
                        <dt>Properti GSC Website</dt>
                        <dd class="fw-bold">{{ $website->gsc_property_url ?: 'Belum dipetakan' }}</dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Koneksi OAuth Aktif</dt>
                        <dd>{{ $activeGscConnection?->property_url ?: 'Belum ada koneksi OAuth aktif' }}</dd>
                    </div>
                </dl>

                @if ($canManage)
                    <form method="POST" action="{{ route('websites.gsc-property', $website) }}" class="row g-2 align-items-end mb-3">
                        @csrf
                        <div class="col-12 col-sm-8">
                            <label for="gsc_property_url" class="nb-label mb-1">URL Properti GSC</label>
                            <input
                                id="gsc_property_url"
                                type="text"
                                name="gsc_property_url"
                                value="{{ old('gsc_property_url', $website->gsc_property_url ?: $activeGscConnection?->property_url) }}"
                                class="form-control nb-input"
                                placeholder="https://{{ $website->domain }}/ atau sc-domain:{{ $website->domain }}"
                                required
                            >
                        </div>
                        <div class="col-12 col-sm-4">
                            <x-nb.button type="submit" variant="secondary" class="w-100" icon="bi-link-45deg">
                                Petakan Properti
                            </x-nb.button>
                        </div>
                    </form>

                    <div class="d-flex flex-wrap gap-2">
                        <x-nb.button :href="route('google.connection.show')" size="sm" icon="bi-google">
                            Buka / Reconnect Google OAuth
                        </x-nb.button>
                        @if ($website->gsc_property_url)
                            <form method="POST" action="{{ route('websites.disconnect-gsc', $website) }}" data-confirm="Lepaskan pemetaan properti GSC untuk website ini?">
                                @csrf
                                <x-nb.button type="submit" size="sm" variant="danger" icon="bi-plug">
                                    Disconnect GSC
                                </x-nb.button>
                            </form>
                        @endif
                    </div>
                @endif
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-5 d-flex flex-column gap-4">
            @if ($canManage)
                <x-nb.card title="Edit Pengaturan Website">
                    <form method="POST" action="{{ route('websites.update', $website) }}" data-submit-lock>
                        @csrf
                        @method('PUT')

                        <x-nb.input name="name" label="Nama Website" :value="$website->name" :required="true" />
                        <x-nb.select
                            name="platform"
                            label="Platform"
                            :options="collect($platforms)->mapWithKeys(fn ($p) => [$p->value => $p->label()])->all()"
                            :selected="$website->platform->value"
                            :required="true"
                        />
                        <x-nb.select
                            name="seo_plugin"
                            label="Plugin SEO Opsional"
                            :options="['none' => 'Tanpa Plugin SEO / Standalone', 'yoast' => 'Yoast SEO (Opsional)', 'rank_math' => 'Rank Math (Opsional)', 'other' => 'Lainnya']"
                            :selected="$website->seo_plugin ?? 'none'"
                        />
                        <x-nb.input name="sitemap_url" type="url" label="URL Sitemap" :value="$website->sitemap_url" />
                        <x-nb.select
                            name="status"
                            label="Status"
                            :options="['active' => 'Aktif', 'inactive' => 'Nonaktif']"
                            :selected="$website->status"
                            :required="true"
                        />
                        <x-nb.textarea name="description" label="Deskripsi" :value="$website->description" :rows="2" />

                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">
                                Simpan Perubahan
                            </x-nb.button>
                        </div>
                    </form>
                </x-nb.card>

                <x-nb.card title="Hapus / Arsipkan Website">
                    <p class="small text-muted mb-3">
                        Menghapus website menggunakan arsip aman (soft delete) sehingga histori artikel dan audit tidak hilang secara permanen.
                    </p>
                    <form method="POST" action="{{ route('websites.destroy', $website) }}" data-confirm="Arsipkan website {{ $website->name }}?">
                        @csrf
                        @method('DELETE')
                        <x-nb.button type="submit" variant="danger" size="sm" icon="bi-trash3">
                            Hapus Website
                        </x-nb.button>
                    </form>
                </x-nb.card>
            @endif
        </div>
    </div>
@endsection
