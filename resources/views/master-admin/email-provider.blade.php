@extends('layouts.master-admin')

@php
    $activeTab = in_array(request()->string('tab')->toString(), ['setup', 'test', 'logs'], true)
        ? request()->string('tab')->toString()
        : 'setup';

    $wizardSteps = [
        ['key' => 'provider', 'title' => 'Provider & Sender'],
        ['key' => 'credentials', 'title' => 'Server / API'],
        ['key' => 'review', 'title' => 'Review & Save'],
    ];
@endphp

@section('title', 'Email Configuration')
@section('page_title', 'Email Configuration')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1">Email Configuration</h2>
            <p class="small text-muted mb-0">
                Atur pengiriman OTP Verifikasi Email, Reset Password, dan undangan tim dalam 3 langkah singkat.
            </p>
        </div>
        <x-nb.badge :variant="$externalReady ? 'pass' : 'warning'">
            {{ $externalReady ? 'Siap Kirim Eksternal ('.strtoupper($config['provider']).')' : 'Mode Lokal ('.strtoupper($config['provider']).')' }}
        </x-nb.badge>
    </div>

    @if (! $externalReady)
        <x-nb.alert variant="warning" title="Email ke Gmail / Inbox Eksternal Belum Aktif" class="mb-4">
            Provider saat ini masih <strong>{{ strtoupper($config['provider']) }}</strong> sehingga OTP registrasi belum terkirim ke Gmail eksternal. Selesaikan wizard konfigurasi di bawah menggunakan <strong>SMTP Domain</strong>, <strong>Resend</strong>, atau <strong>Brevo</strong>.
        </x-nb.alert>
    @endif

    {{-- Clean 3-Tab Switcher --}}
    <div class="btn-group mb-4" role="tablist" aria-label="Menu Email Configuration">
        <a href="{{ route('master-admin.email-provider.index', ['tab' => 'setup']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'setup' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            Konfigurasi Wizard
        </a>
        <a href="{{ route('master-admin.email-provider.index', ['tab' => 'test']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'test' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            Test &amp; DNS Status
        </a>
        <a href="{{ route('master-admin.email-provider.index', ['tab' => 'logs']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'logs' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            Riwayat Kirim ({{ $logs->total() }})
        </a>
    </div>

    @if ($activeTab === 'setup')
        <x-nb.wizard
            id="emailProviderWizard"
            title="Konfigurasi Transactional Email"
            subtitle="Password SMTP dan API Key disimpan terenkripsi dan tidak pernah ditampilkan kembali."
            :action="route('master-admin.email-provider.update')"
            method="PUT"
            :cancelUrl="route('master-admin.dashboard')"
            :steps="$wizardSteps"
            submitLabel="Simpan Konfigurasi"
        >
            {{-- STEP 1: PROVIDER & SENDER --}}
            <x-nb.wizard-step
                :step="1"
                title="Provider & Sender"
                description="Pilih layanan pengiriman email dan identitas pengirim resmi domain Anda."
                :active="true"
            >
                <div class="row g-3">
                    <div class="col-12 col-md-7">
                        <label for="provider" class="nb-label">Provider Transactional <span class="text-danger">*</span></label>
                        <select id="provider" name="provider" class="form-select nb-input" data-wizard-provider-select required>
                            <option value="smtp" @selected($config['provider'] === 'smtp')>SMTP (cPanel / Mailserver / Gmail App Password)</option>
                            <option value="resend" @selected($config['provider'] === 'resend')>Resend API (Direkomendasikan untuk SaaS)</option>
                            <option value="brevo" @selected($config['provider'] === 'brevo')>Brevo (Sendinblue) API</option>
                            <option value="log" @selected($config['provider'] === 'log')>Log Only (Lokal — Tidak Mengirim ke Gmail)</option>
                        </select>
                    </div>
                    <div class="col-12 col-md-5 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input id="is_enabled" type="checkbox" name="is_enabled" value="1" class="form-check-input nb-checkbox" @checked($config['is_enabled'])>
                            <label for="is_enabled" class="form-check-label small fw-semibold">Aktifkan pengiriman email</label>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="from_name" class="nb-label">From Name <span class="text-danger">*</span></label>
                        <input id="from_name" type="text" name="from_name" value="{{ old('from_name', $config['from_name']) }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="from_address" class="nb-label">From Address <span class="text-danger">*</span></label>
                        <input id="from_address" type="email" name="from_address" value="{{ old('from_address', $config['from_address']) }}" class="form-control nb-input" required placeholder="noreply@domainanda.id">
                        <div class="form-text small">Gunakan domain yang sudah memiliki SPF &amp; DKIM.</div>
                    </div>
                </div>
            </x-nb.wizard-step>

            {{-- STEP 2: CREDENTIALS (Progressive disclosure per provider) --}}
            <x-nb.wizard-step
                :step="2"
                title="Server / API Credentials"
                description="Masukkan detail koneksi untuk provider yang Anda pilih."
            >
                <div data-provider-only="smtp">
                    <div class="row g-3 mb-3">
                        <div class="col-12 col-md-6">
                            <label for="host" class="nb-label">SMTP Host</label>
                            <input id="host" type="text" name="host" value="{{ old('host', $config['host']) }}" class="form-control nb-input" placeholder="mail.securesystem.id">
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="port" class="nb-label">Port</label>
                            <input id="port" type="number" name="port" value="{{ old('port', $config['port']) }}" class="form-control nb-input" placeholder="465">
                        </div>
                        <div class="col-6 col-md-3">
                            <label for="encryption" class="nb-label">Enkripsi</label>
                            <select id="encryption" name="encryption" class="form-select nb-input">
                                <option value="ssl" @selected($config['encryption'] === 'ssl')>SSL (465)</option>
                                <option value="tls" @selected($config['encryption'] === 'tls')>TLS (587)</option>
                                <option value="none" @selected($config['encryption'] === 'none')>None</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="username" class="nb-label">SMTP Username</label>
                            <input id="username" type="text" name="username" value="{{ old('username', $config['username']) }}" class="form-control nb-input" autocomplete="off">
                        </div>
                    </div>
                </div>

                <div data-provider-only="smtp,resend,brevo">
                    <div class="mb-2">
                        <label for="secret" class="nb-label">
                            SMTP Password / API Key
                            @if ($config['has_secret'])
                                <x-nb.badge variant="pass" class="ms-1">Tersimpan Terenkripsi</x-nb.badge>
                            @endif
                        </label>
                        <input
                            id="secret"
                            type="password"
                            name="secret"
                            class="form-control nb-input"
                            autocomplete="new-password"
                            placeholder="{{ $config['has_secret'] ? 'Biarkan kosong untuk mempertahankan kredensial tersimpan' : 'Masukkan SMTP Password atau API Key' }}"
                        >
                    </div>
                </div>

                <div data-provider-only="log" class="d-none">
                    <x-nb.alert variant="info" title="Mode Log Only">
                        Mode ini hanya mencatat email ke log aplikasi lokal dan tidak membutuhkan kredensial server. Klik <strong>Continue</strong> untuk meninjau konfigurasi.
                    </x-nb.alert>
                </div>
            </x-nb.wizard-step>

            {{-- STEP 3: REVIEW --}}
            <x-nb.wizard-step
                :step="3"
                title="Review & Save"
                description="Periksa kembali pengaturan provider sebelum disimpan. Setelah tersimpan, lanjutkan uji kirim pada tab Test & DNS Status."
            >
                <div class="saas-review-section">
                    <div class="saas-review-section-header">
                        <span class="small fw-bold text-uppercase text-muted">1. Provider &amp; Sender</span>
                        <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="1">Ubah</button>
                    </div>
                    <dl class="saas-review-grid mb-0">
                        <div class="saas-review-item"><dt>Provider</dt><dd data-review-field="provider">—</dd></div>
                        <div class="saas-review-item"><dt>Status Pengiriman</dt><dd data-review-field="is_enabled">—</dd></div>
                        <div class="saas-review-item"><dt>From Name</dt><dd data-review-field="from_name">—</dd></div>
                        <div class="saas-review-item"><dt>From Address</dt><dd data-review-field="from_address">—</dd></div>
                    </dl>
                </div>

                <div class="saas-review-section mb-0">
                    <div class="saas-review-section-header">
                        <span class="small fw-bold text-uppercase text-muted">2. Server / API</span>
                        <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="2">Ubah</button>
                    </div>
                    <dl class="saas-review-grid mb-0">
                        <div class="saas-review-item"><dt>SMTP Host</dt><dd data-review-field="host" data-review-fallback="Tidak digunakan">—</dd></div>
                        <div class="saas-review-item"><dt>Port / Enkripsi</dt><dd><span data-review-field="port" data-review-fallback="—"></span> (<span data-review-field="encryption" data-review-fallback="—"></span>)</dd></div>
                        <div class="saas-review-item"><dt>Kredensial Rahasia</dt><dd>{{ $config['has_secret'] ? 'Tersimpan terenkripsi (akan diperbarui jika diisi)' : 'Akan disimpan terenkripsi' }}</dd></div>
                    </dl>
                </div>
            </x-nb.wizard-step>
        </x-nb.wizard>

    @elseif ($activeTab === 'test')
        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <x-nb.card title="Test Koneksi &amp; Kirim Email Uji">
                    <form method="POST" action="{{ route('master-admin.email-provider.test-connection') }}" class="mb-3 pb-3 border-bottom" data-submit-lock>
                        @csrf
                        <p class="small text-muted mb-2">Verifikasi koneksi ke server SMTP atau validitas API key provider aktif.</p>
                        <button type="submit" class="btn-nb btn-nb-outline btn-nb-sm" data-loading-text="Menguji...">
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
                    </form>
                </x-nb.card>
            </div>

            <div class="col-12 col-lg-6">
                <x-nb.card title="Autentikasi Domain ({{ $dnsStatus['domain'] ?: $config['sender_domain'] }})">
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

                        <div class="d-flex justify-content-between align-items-center mt-2">
                            <strong>DMARC Record</strong>
                            <x-nb.badge :variant="$dnsStatus['dmarc_found'] ? ($dnsStatus['dmarc_policy'] === 'none' ? 'warning' : 'pass') : 'fail'">
                                {{ $dnsStatus['dmarc_found'] ? 'Terdeteksi (p='.($dnsStatus['dmarc_policy'] ?: '?').')' : 'Belum Terdeteksi' }}
                            </x-nb.badge>
                        </div>
                        @if ($dnsStatus['dmarc_record'])
                            <code class="small text-break bg-light p-2 rounded border">{{ $dnsStatus['dmarc_record'] }}</code>
                        @endif
                    </div>
                </x-nb.card>
            </div>
        </div>

    @else
        <div class="row g-3 mb-4">
            <div class="col-6 col-md-4">
                <x-nb.metric-card label="Sent to Provider" :value="(string) ($stats['sent_to_provider'] ?? 0)" icon="bi-send-check" source="Diterima Provider" />
            </div>
            <div class="col-6 col-md-4">
                <x-nb.metric-card label="Log-Only" :value="(string) ($stats['log_only'] ?? 0)" icon="bi-journal-code" source="Mode Lokal" />
            </div>
            <div class="col-12 col-md-4">
                <x-nb.metric-card label="Gagal Kirim" :value="(string) ($stats['failed'] ?? 0)" icon="bi-exclamation-octagon" source="Failed / Rejected" />
            </div>
        </div>

        <x-nb.card title="Riwayat Pengiriman Email">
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
                            <th>Keterangan</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($logs as $log)
                        @php
                            $badgeVariant = match ($log->status) {
                                'sent_to_provider', 'sent', 'accepted', 'delivered' => 'pass',
                                'log_only', 'queued', 'sending' => 'warning',
                                default => 'fail',
                            };
                        @endphp
                        <tr>
                            <td class="small text-nowrap">{{ $log->created_at?->format('d M Y H:i') }}</td>
                            <td class="small">{{ $log->recipient_email }}</td>
                            <td class="small fw-semibold">{{ $log->template_key }}</td>
                            <td class="small">{{ strtoupper((string) $log->provider) }}</td>
                            <td><x-nb.badge :variant="$badgeVariant">{{ strtoupper(str_replace('_', ' ', (string) $log->status)) }}</x-nb.badge></td>
                            <td class="small text-muted text-break">{{ $log->provider_message_id ?: ($log->error_message ?: 'OK') }}</td>
                        </tr>
                    @endforeach
                </x-nb.table>
                <div class="mt-3">{{ $logs->links() }}</div>
            @endif
        </x-nb.card>
    @endif
@endsection
