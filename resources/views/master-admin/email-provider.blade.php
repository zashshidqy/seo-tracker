@extends('layouts.master-admin')

@section('title', 'Transactional Email Configuration')
@section('page_title', 'Email Provider & Deliverability')

@section('content')
    <div class="mb-4">
        <h2 class="h4 fw-bold mb-1">Konfigurasi Transactional Email (OTP &amp; Notifikasi)</h2>
        <p class="small text-muted mb-0">
            Mengatur pengiriman OTP Verifikasi Email, OTP Lupa Password, Undangan Tim, dan Notifikasi Langganan. Password SMTP / API Key disimpan terenkripsi dan tidak pernah ditampilkan kembali.
        </p>
    </div>

    @if (! $externalReady)
        <x-nb.alert variant="warning" title="Email ke Gmail / Inbox Eksternal Belum Aktif" class="mb-4">
            Provider saat ini masih <strong>{{ strtoupper($config['provider']) }}</strong>
            @if ($config['provider'] === 'smtp' && in_array($config['host'], ['', '127.0.0.1', 'localhost'], true))
                (host lokal <code>{{ $config['host'] ?: 'kosong' }}</code>)
            @endif
            sehingga email registrasi/OTP <strong>tidak akan sampai ke Gmail penerima</strong>. Pilih <strong>SMTP Domain</strong>, <strong>Resend API</strong>, atau <strong>Brevo API</strong> lalu masukkan kredensial resmi di bawah.
        </x-nb.alert>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Provider Aktif" :value="strtoupper($config['provider'])" icon="bi-envelope-at" :source="$externalReady ? 'Eksternal Siap' : 'Belum Siap Publik'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Diterima Provider" :value="(string) ($stats['sent_to_provider'] ?? 0)" icon="bi-send-check" source="Sent to Provider" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Log-Only (Tidak Terkirim)" :value="(string) ($stats['log_only'] ?? 0)" icon="bi-journal-code" source="Mode Lokal" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Gagal Kirim" :value="(string) ($stats['failed'] ?? 0)" icon="bi-exclamation-octagon" source="Failed / Rejected" />
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-7">
            <x-nb.card title="Pengaturan Provider Email">
                <form method="POST" action="{{ route('master-admin.email-provider.update') }}" data-submit-lock>
                    @csrf
                    @method('PUT')
                    <div class="row g-3">
                        <div class="col-12 col-sm-6">
                            <label for="provider" class="nb-label">Provider Transactional</label>
                            <select id="provider" name="provider" class="form-select nb-input" required>
                                <option value="smtp" @selected($config['provider'] === 'smtp')>SMTP (cPanel / Mailserver / Gmail App Password)</option>
                                <option value="resend" @selected($config['provider'] === 'resend')>Resend API (Direkomendasikan untuk SaaS)</option>
                                <option value="brevo" @selected($config['provider'] === 'brevo')>Brevo (Sendinblue) API</option>
                                <option value="log" @selected($config['provider'] === 'log')>Log Only (Lokal — Tidak Mengirim ke Gmail)</option>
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
                            <label for="from_name" class="nb-label">From Name</label>
                            <input id="from_name" type="text" name="from_name" value="{{ $config['from_name'] }}" class="form-control nb-input" required>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="from_address" class="nb-label">From Address (Harus Satu Domain dengan SPF/DKIM)</label>
                            <input id="from_address" type="email" name="from_address" value="{{ $config['from_address'] }}" class="form-control nb-input" required placeholder="noreply@domainanda.id">
                        </div>

                        <div class="col-12 col-sm-6">
                            <label for="host" class="nb-label">SMTP Host (untuk SMTP)</label>
                            <input id="host" type="text" name="host" value="{{ $config['host'] }}" class="form-control nb-input" placeholder="mail.securesystem.id / smtp.gmail.com">
                        </div>
                        <div class="col-6 col-sm-3">
                            <label for="port" class="nb-label">SMTP Port</label>
                            <input id="port" type="number" name="port" value="{{ $config['port'] }}" class="form-control nb-input" placeholder="465 / 587">
                        </div>
                        <div class="col-6 col-sm-3">
                            <label for="encryption" class="nb-label">Enkripsi</label>
                            <select id="encryption" name="encryption" class="form-select nb-input">
                                <option value="tls" @selected($config['encryption'] === 'tls')>TLS (587)</option>
                                <option value="ssl" @selected($config['encryption'] === 'ssl')>SSL / SMTPS (465)</option>
                                <option value="none" @selected($config['encryption'] === 'none')>None</option>
                            </select>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label for="username" class="nb-label">SMTP Username (untuk SMTP)</label>
                            <input id="username" type="text" name="username" value="{{ $config['username'] }}" class="form-control nb-input" autocomplete="off">
                        </div>
                        <div class="col-12 col-sm-6">
                            <label for="secret" class="nb-label">
                                SMTP Password / API Key
                                @if ($config['has_secret'])
                                    <x-nb.badge variant="pass">Tersimpan Terenkripsi</x-nb.badge>
                                @endif
                            </label>
                            <input id="secret" type="password" name="secret" class="form-control nb-input" autocomplete="new-password" placeholder="{{ $config['has_secret'] ? 'Biarkan kosong untuk mempertahankan kredensial saat ini' : 'Masukkan SMTP Password atau API Key' }}">
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mt-4">
                        <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Menyimpan...">Simpan Konfigurasi</button>
                    </div>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-5 d-flex flex-column gap-3">
            <x-nb.card title="Test Email Configuration">
                <form method="POST" action="{{ route('master-admin.email-provider.test-connection') }}" class="mb-3 pb-3 border-bottom" data-submit-lock>
                    @csrf
                    <p class="small text-muted mb-2">Verifikasi koneksi ke server SMTP atau validitas API key provider.</p>
                    <button type="submit" class="btn-nb btn-nb-sm" data-loading-text="Menguji koneksi...">
                        <i class="bi bi-plug" aria-hidden="true"></i> Test Koneksi Provider
                    </button>
                </form>

                <form method="POST" action="{{ route('master-admin.email-provider.test-send') }}" data-submit-lock>
                    @csrf
                    <label for="test_email" class="nb-label">Kirim Email Uji ke Alamat Gmail Tujuan</label>
                    <div class="d-flex gap-2">
                        <input id="test_email" type="email" name="test_email" class="form-control nb-input" placeholder="nama@gmail.com" required>
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm text-nowrap" data-loading-text="Mengirim...">Kirim Test</button>
                    </div>
                    <div class="small text-muted mt-2">
                        Status <em>Sent to Provider</em> berarti provider menerima email untuk diproses, bukan jaminan otomatis masuk tab Inbox Gmail jika SPF/DKIM/DMARC belum lengkap.
                    </div>
                </form>
            </x-nb.card>

            <x-nb.card title="Status Autentikasi Domain ({{ $dnsStatus['domain'] ?: $config['sender_domain'] }})">
                <div class="d-flex flex-column gap-2 small">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong>SPF Record</strong>
                        <x-nb.badge :variant="$dnsStatus['spf_found'] ? 'pass' : 'warning'">
                            {{ $dnsStatus['spf_found'] ? 'Terdeteksi' : 'Belum Terdeteksi' }}
                        </x-nb.badge>
                    </div>
                    @if ($dnsStatus['spf_record'])
                        <code class="small text-break bg-light p-2 rounded border">{{ $dnsStatus['spf_record'] }}</code>
                    @endif

                    <div class="d-flex justify-content-between align-items-center mt-1">
                        <strong>DMARC Record</strong>
                        <x-nb.badge :variant="$dnsStatus['dmarc_found'] ? ($dnsStatus['dmarc_policy'] === 'none' ? 'warning' : 'pass') : 'fail'">
                            {{ $dnsStatus['dmarc_found'] ? 'Terdeteksi (p='.($dnsStatus['dmarc_policy'] ?: '?').')' : 'Belum Terdeteksi' }}
                        </x-nb.badge>
                    </div>
                    @if ($dnsStatus['dmarc_record'])
                        <code class="small text-break bg-light p-2 rounded border">{{ $dnsStatus['dmarc_record'] }}</code>
                    @endif

                    @if ($dnsStatus['dmarc_policy'] === 'none')
                        <div class="text-muted mt-1">
                            Tip Gmail Deliverability: DMARC saat ini masih <code>p=none</code>. Setelah DKIM diverifikasi di provider email (SMTP/Resend/Brevo), tingkatkan ke <code>p=quarantine</code> agar reputasi pengirim lebih dipercaya Gmail.
                        </div>
                    @endif
                </div>
            </x-nb.card>
        </div>
    </div>

    <x-nb.card title="Riwayat Pengiriman Email (Tanpa Isi OTP &amp; Kredensial)">
        @if ($logs->isEmpty())
            <x-nb.state variant="empty" title="Belum ada log pengiriman email" description="Pengiriman OTP dan notifikasi email akan dicatat secara jujur di sini." />
        @else
            <x-nb.table>
                <x-slot:head>
                    <tr>
                        <th>Waktu</th>
                        <th>Penerima</th>
                        <th>Template</th>
                        <th>Provider</th>
                        <th>Status</th>
                        <th>Message ID / Keterangan</th>
                    </tr>
                </x-slot:head>
                @foreach ($logs as $log)
                    @php
                        $badgeVariant = match ($log->status) {
                            'sent_to_provider', 'sent', 'accepted', 'delivered' => 'pass',
                            'log_only', 'queued', 'sending' => 'warning',
                            default => 'fail',
                        };
                        $statusLabel = match ($log->status) {
                            'sent_to_provider' => 'Sent to Provider',
                            'log_only' => 'Log Only (Not Sent)',
                            default => strtoupper((string) $log->status),
                        };
                    @endphp
                    <tr>
                        <td class="small text-nowrap">{{ $log->created_at?->format('d M Y H:i') }}</td>
                        <td class="small">{{ $log->recipient_email }}</td>
                        <td class="small fw-semibold">{{ $log->template_key }}</td>
                        <td class="small">{{ strtoupper((string) $log->provider) }}</td>
                        <td><x-nb.badge :variant="$badgeVariant">{{ $statusLabel }}</x-nb.badge></td>
                        <td class="small text-muted text-break">
                            @if ($log->provider_message_id)
                                <span class="font-monospace">{{ $log->provider_message_id }}</span>
                            @else
                                {{ $log->error_message ?: 'OK' }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-nb.table>
            <div class="mt-3">{{ $logs->links() }}</div>
        @endif
    </x-nb.card>
@endsection
