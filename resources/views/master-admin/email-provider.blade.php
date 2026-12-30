@extends('layouts.master-admin')

@section('title', 'Transactional Email Provider')
@section('page_title', 'Master Admin — Transactional Email Provider')

@section('content')
    <div class="mb-4">
        <h1 class="h4 fw-bold mb-1">Konfigurasi Email Provider (OTP &amp; Notifikasi)</h1>
        <p class="small text-muted mb-0">
            Digunakan untuk pengiriman OTP Verifikasi Email, OTP Lupa Password, Undangan Tim, dan Notifikasi Langganan. Password/API Key disimpan terenkripsi dan tidak pernah ditampilkan ulang dalam plaintext.
        </p>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-7">
            <x-nb.card title="Pengaturan Provider">
                <form method="POST" action="{{ route('master-admin.email-provider.update') }}">
                    @csrf
                    @method('PUT')
                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <label class="nb-label">Provider</label>
                            <select name="provider" class="form-select nb-input" required>
                                <option value="smtp" @selected($config['provider'] === 'smtp')>SMTP (Domain / Mailserver)</option>
                                <option value="resend" @selected($config['provider'] === 'resend')>Resend API</option>
                                <option value="brevo" @selected($config['provider'] === 'brevo')>Brevo (Sendinblue) API</option>
                                <option value="log" @selected($config['provider'] === 'log')>Log Only (Development / Testing)</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="nb-label">Status Pengiriman</label>
                            <div class="form-check mt-2">
                                <input id="is_enabled" type="checkbox" name="is_enabled" value="1" class="form-check-input nb-checkbox" @checked($config['is_enabled'])>
                                <label for="is_enabled" class="form-check-label small fw-semibold">Aktifkan pengiriman email transactional</label>
                            </div>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label class="nb-label">From Name</label>
                            <input type="text" name="from_name" value="{{ $config['from_name'] }}" class="form-control nb-input" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="nb-label">From Address</label>
                            <input type="email" name="from_address" value="{{ $config['from_address'] }}" class="form-control nb-input" required>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label class="nb-label">SMTP Host (jika SMTP)</label>
                            <input type="text" name="host" value="{{ $config['host'] }}" class="form-control nb-input" placeholder="mail.domainanda.com">
                        </div>
                        <div class="col-6 col-sm-3">
                            <label class="nb-label">SMTP Port</label>
                            <input type="number" name="port" value="{{ $config['port'] }}" class="form-control nb-input">
                        </div>
                        <div class="col-6 col-sm-3">
                            <label class="nb-label">Enkripsi</label>
                            <select name="encryption" class="form-select nb-input">
                                <option value="tls" @selected($config['encryption'] === 'tls')>TLS</option>
                                <option value="ssl" @selected($config['encryption'] === 'ssl')>SSL</option>
                                <option value="none" @selected($config['encryption'] === 'none')>None</option>
                            </select>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label class="nb-label">SMTP Username (jika SMTP)</label>
                            <input type="text" name="username" value="{{ $config['username'] }}" class="form-control nb-input" autocomplete="off">
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="nb-label">
                                SMTP Password / API Key
                                @if ($config['has_secret'])
                                    <x-nb.badge variant="pass">Tersimpan Terenkripsi</x-nb.badge>
                                @endif
                            </label>
                            <input type="password" name="secret" class="form-control nb-input" autocomplete="new-password" placeholder="{{ $config['has_secret'] ? 'Biarkan kosong untuk mempertahankan kredensial saat ini' : 'Masukkan SMTP Password atau API Key' }}">
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mt-4">
                        <button type="submit" class="btn-nb btn-nb-primary">Simpan Konfigurasi</button>
                    </div>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-5">
            <x-nb.card title="Uji Koneksi &amp; Kirim Test Email" class="mb-3">
                <form method="POST" action="{{ route('master-admin.email-provider.test-connection') }}" class="mb-3 pb-3 border-bottom">
                    @csrf
                    <p class="small text-muted mb-2">Periksa apakah host, port, atau API key telah lengkap.</p>
                    <button type="submit" class="btn-nb btn-nb-sm">
                        <i class="bi bi-plug" aria-hidden="true"></i> Test Koneksi Provider
                    </button>
                </form>

                <form method="POST" action="{{ route('master-admin.email-provider.test-send') }}">
                    @csrf
                    <label class="nb-label">Kirim Email Percobaan ke:</label>
                    <div class="d-flex gap-2">
                        <input type="email" name="test_email" class="form-control nb-input" placeholder="admin@perusahaan.com" required>
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm text-nowrap">Kirim Test</button>
                    </div>
                </form>
            </x-nb.card>

            <x-nb.card title="Panduan Deliverability Domain (SPF / DKIM / DMARC)">
                <ul class="small mb-0 ps-3">
                    <li class="mb-1"><strong>SPF:</strong> Tambahkan TXT record DNS yang mengizinkan server SMTP / Resend / Brevo mengirim email atas nama domain Anda.</li>
                    <li class="mb-1"><strong>DKIM:</strong> Aktifkan penandatanganan DKIM pada dashboard provider email agar OTP tidak masuk folder Spam.</li>
                    <li><strong>DMARC:</strong> Pasang record <code>_dmarc.domainanda.com</code> minimal <code>v=DMARC1; p=quarantine;</code>.</li>
                </ul>
            </x-nb.card>
        </div>
    </div>

    <x-nb.card title="Riwayat Pengiriman Email (Tanpa Isi OTP)">
        @if ($logs->isEmpty())
            <x-nb.state variant="empty" title="Belum ada log pengiriman email" description="Pengiriman OTP dan notifikasi email akan dicatat secara jujur di sini." />
        @else
            <x-nb.table>
                <x-slot:head>
                    <tr>
                        <th>Waktu</th>
                        <th>Penerima</th>
                        <th>Template / Subjek</th>
                        <th>Provider</th>
                        <th>Status</th>
                        <th>Keterangan</th>
                    </tr>
                </x-slot:head>
                @foreach ($logs as $log)
                    <tr>
                        <td class="small text-nowrap">{{ $log->created_at?->format('d M Y H:i') }}</td>
                        <td class="small">{{ $log->recipient_email }}</td>
                        <td class="small">
                            <div class="fw-semibold">{{ $log->template_key }}</div>
                            <div class="text-muted">{{ $log->subject }}</div>
                        </td>
                        <td class="small">{{ strtoupper($log->provider) }}</td>
                        <td>
                            <x-nb.badge :variant="$log->status === 'sent' ? 'pass' : 'fail'">{{ strtoupper($log->status) }}</x-nb.badge>
                        </td>
                        <td class="small text-muted">{{ $log->error_message ?: 'OK' }}</td>
                    </tr>
                @endforeach
            </x-nb.table>
            <div class="mt-3">{{ $logs->links() }}</div>
        @endif
    </x-nb.card>
@endsection
