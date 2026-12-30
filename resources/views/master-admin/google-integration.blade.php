@extends('layouts.master-admin')

@section('title', 'Google Integration')
@section('page_title', 'Google Integration')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div class="min-w-0">
            <h2 class="h4 fw-bold mb-1">Google Search Console Integration (Platform OAuth)</h2>
            <p class="small text-muted mb-0">
                Konfigurasi satu kali di level platform agar seluruh perusahaan dapat menghubungkan Google Search Console cukup dengan satu klik <strong>Connect Google</strong>.
            </p>
        </div>
        <x-nb.badge :variant="$summary['badge']">{{ $summary['label'] }}</x-nb.badge>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="OAuth Status" :value="$summary['label']" icon="bi-google" :source="'Sumber: '.$summary['source']" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Akun Terhubung" :value="(string) $stats['active_accounts']" icon="bi-person-check" source="Workspace aktif" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Website Terhubung" :value="(string) $stats['connected_websites']" icon="bi-globe2" source="Properti terverifikasi" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Perlu Perhatian" :value="(string) $stats['error_connections']" icon="bi-exclamation-triangle" source="Expired / Revoked / Error" />
        </div>
    </div>

    @if ($summary['status'] !== 'ready')
        <x-nb.alert variant="warning" title="Konfigurasi Google OAuth Belum Lengkap" class="mb-4">
            Pelanggan biasa <strong>tidak</strong> akan melihat detail teknis ini. Lengkapi <strong>Google Client ID</strong>, <strong>Google Client Secret</strong>, dan <strong>Authorized Redirect URI</strong> di bawah (atau via <code>.env</code> production) agar tombol <em>Connect Google</em> aktif untuk seluruh workspace.
        </x-nb.alert>
    @endif

    @if ($summary['last_error'])
        <x-nb.alert variant="danger" title="Error Konfigurasi Terakhir" class="mb-4">
            {{ $summary['last_error'] }}
        </x-nb.alert>
    @endif

    <div class="row g-4">
        <div class="col-12 col-lg-7">
            <x-nb.card title="Platform OAuth Credentials" subtitle="Client Secret disimpan terenkripsi dan tidak pernah ditampilkan kembali dalam plaintext.">
                @if ($summary['source'] === 'environment (.env)')
                    <x-nb.alert variant="info" title="Aktif dari Environment (.env)" class="mb-3">
                        Konfigurasi saat ini dibaca dari environment variable server (<code>GOOGLE_CLIENT_ID</code>, <code>GOOGLE_CLIENT_SECRET</code>, <code>GOOGLE_REDIRECT_URI</code>). Untuk mengubah nilai yang didefinisikan di <code>.env</code>, perbarui <code>.env</code> lalu jalankan <code>php artisan config:clear</code>.
                    </x-nb.alert>
                @endif

                <form method="POST" action="{{ route('master-admin.google-integration.update') }}" data-submit-lock>
                    @csrf
                    @method('PUT')
                    <div class="mb-3">
                        <label for="google_client_id" class="nb-label">
                            Google OAuth Client ID
                            @if ($summary['has_client_id'])
                                <x-nb.badge variant="pass" class="ms-1">Tersimpan</x-nb.badge>
                            @endif
                        </label>
                        <input
                            id="google_client_id"
                            type="text"
                            name="client_id"
                            value="{{ old('client_id') }}"
                            class="form-control nb-input font-monospace"
                            placeholder="{{ $summary['client_id_masked'] ?: '1234567890-xxxx.apps.googleusercontent.com' }}"
                            @if (! $summary['has_client_id']) required @endif
                        >
                        @if ($summary['has_client_id'])
                            <div class="form-text small">Client ID aktif: <code>{{ $summary['client_id_masked'] }}</code>. Kosongkan jika tidak diubah.</div>
                        @endif
                    </div>

                    <div class="mb-3">
                        <label for="google_client_secret" class="nb-label">
                            Google OAuth Client Secret
                            @if ($summary['has_client_secret'])
                                <x-nb.badge variant="pass" class="ms-1">Terenkripsi</x-nb.badge>
                            @endif
                        </label>
                        <input
                            id="google_client_secret"
                            type="password"
                            name="client_secret"
                            class="form-control nb-input"
                            autocomplete="new-password"
                            placeholder="{{ $summary['has_client_secret'] ? 'Biarkan kosong untuk mempertahankan secret saat ini' : 'Masukkan Client Secret dari Google Cloud Console' }}"
                        >
                    </div>

                    <div class="mb-3">
                        <label for="google_redirect_uri" class="nb-label">Authorized Redirect URI <span class="text-danger">*</span></label>
                        <input
                            id="google_redirect_uri"
                            type="url"
                            name="redirect_uri"
                            value="{{ old('redirect_uri', $summary['redirect_uri'] ?: $summary['expected_redirect_uri']) }}"
                            class="form-control nb-input font-monospace"
                            required
                        >
                        <div class="form-text small">
                            Harus cocok persis dengan Authorized Redirect URI di Google Cloud Console. Disarankan: <code>{{ $summary['expected_redirect_uri'] }}</code>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Menyimpan...">
                            Simpan Konfigurasi Platform
                        </button>
                    </div>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-5 d-flex flex-column gap-3">
            <x-nb.card title="Checklist Google Cloud Console (Master Admin)">
                <ol class="small ps-3 mb-3 d-flex flex-column gap-2">
                    <li>Aktifkan <strong>Google Search Console API</strong> pada Google Cloud Project platform.</li>
                    <li>Buat OAuth 2.0 Client ID bertipe <strong>Web application</strong>.</li>
                    <li>Daftarkan Authorized Redirect URI persis berikut:
                        <div class="mt-1 d-flex align-items-center gap-2">
                            <code class="p-1 px-2 bg-light border rounded text-break flex-grow-1">{{ $summary['expected_redirect_uri'] }}</code>
                            <button type="button" class="btn-nb btn-nb-outline btn-nb-sm" data-copy-text="{{ $summary['expected_redirect_uri'] }}">Salin</button>
                        </div>
                    </li>
                    <li>Gunakan hanya minimal read-only scope:
                        <div class="mt-1 d-flex flex-wrap gap-1">
                            @foreach ($summary['scopes'] as $sc)
                                <code class="small bg-light px-2 py-1 border rounded">{{ $sc }}</code>
                            @endforeach
                        </div>
                    </li>
                </ol>
                <div class="small text-muted">
                    Aplikasi tidak pernah meminta akses tulis Search Console, Gmail, Google Drive, atau Calendar.
                </div>
            </x-nb.card>
        </div>
    </div>
@endsection
