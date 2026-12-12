@extends('layouts.app')

@section('title', 'Settings')
@section('breadcrumb', 'SEO TRACKER / Configuration / Settings')
@section('page_title', 'Settings')

@section('content')
    <x-nb.page-header
        title="Pengaturan Aplikasi &amp; Crawler"
        description="Atur domain allowlist perusahaan, URL sitemap WordPress terverifikasi, dan parameter batas crawler aman."
        :accent="true"
    />
    <div class="row g-4">
        <div class="col-12 col-lg-8">
            <x-nb.card title="Konfigurasi Allowlist, Sitemap & Batas Crawler" :accent="true">
                <form method="POST" action="{{ route('settings.update') }}" data-submit-lock>
                    @csrf
                    @method('PUT')

                    <x-nb.textarea
                        name="allowed_hosts"
                        label="Domain Allowlist (Satu host per baris atau pisahkan koma)"
                        :value="$allowedHostsText"
                        :rows="4"
                        placeholder="example.com&#10;www.example.com"
                        helper="Hanya host exact (atau *.domain.tld eksplisit) yang diizinkan. Alamat IP dan localhost otomatis ditolak."
                    />

                    <x-nb.input
                        name="sitemap_url"
                        type="url"
                        label="URL Sitemap WordPress Terverifikasi"
                        :value="$settings['sitemap_url']"
                        placeholder="https://example.com/wp-sitemap.xml"
                        helper="Harus berada pada salah satu domain allowlist di atas."
                    />

                    <div class="row g-3">
                        <div class="col-12 col-md-4">
                            <x-nb.input
                                name="crawl_timeout"
                                type="number"
                                label="Timeout (detik)"
                                :value="$settings['crawl_timeout']"
                                min="3"
                                max="60"
                                :required="true"
                            />
                        </div>
                        <div class="col-12 col-md-4">
                            <x-nb.input
                                name="crawl_max_redirects"
                                type="number"
                                label="Maks. Redirect"
                                :value="$settings['crawl_max_redirects']"
                                min="0"
                                max="10"
                                :required="true"
                            />
                        </div>
                        <div class="col-12 col-md-4">
                            <x-nb.input
                                name="crawl_concurrency"
                                type="number"
                                label="Concurrency / Host"
                                :value="$settings['crawl_concurrency']"
                                min="1"
                                max="5"
                                :required="true"
                            />
                        </div>
                        <div class="col-12 col-md-6">
                            <x-nb.input
                                name="crawl_max_bytes"
                                type="number"
                                label="Maks. Ukuran Respons (bytes)"
                                :value="$settings['crawl_max_bytes']"
                                min="102400"
                                max="20971520"
                                :required="true"
                                helper="Default 5.242.880 bytes (5 MB)."
                            />
                        </div>
                        <div class="col-12 col-md-6">
                            <x-nb.input
                                name="crawl_delay_ms"
                                type="number"
                                label="Crawl Delay (ms)"
                                :value="$settings['crawl_delay_ms']"
                                min="100"
                                max="10000"
                                :required="true"
                                helper="Jeda minimum antar permintaan crawler."
                            />
                        </div>
                    </div>

                    <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">
                        Simpan Pengaturan
                    </x-nb.button>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-4">
            <x-nb.alert variant="info" title="Catatan Keamanan Konfigurasi">
                Tabel <code>application_settings</code> hanya menyimpan konfigurasi non-secret. Kredensial sensitif seperti <code>GOOGLE_CLIENT_SECRET</code> dan <code>APP_KEY</code> wajib dikelola melalui <code>.env</code> atau secret manager server.
            </x-nb.alert>
        </div>
    </div>
@endsection
