@extends('layouts.master-admin')

@section('title', 'Master Account & Security')
@section('page_title', 'Master Account & Security')

@section('content')
    <div class="mb-4">
        <h2 class="h4 fw-bold mb-1">Akun Master Admin &amp; Keamanan</h2>
        <p class="small text-muted mb-0">Kelola profil platform, autentikasi dua faktor (TOTP MFA), sesi perangkat aktif, dan audit aktivitas.</p>
    </div>

    @if (session('mfa_recovery_codes_once'))
        <x-nb.alert variant="warning" title="Simpan Recovery Codes Anda Sekarang (Hanya Ditampilkan Sekali)" class="mb-4">
            <p class="small mb-2">Gunakan salah satu kode berikut jika Anda kehilangan akses ke aplikasi authenticator:</p>
            <div class="row g-2 font-monospace small">
                @foreach (session('mfa_recovery_codes_once') as $recCode)
                    <div class="col-6 col-md-3">
                        <div class="p-2 border rounded bg-white text-center fw-bold">{{ $recCode }}</div>
                    </div>
                @endforeach
            </div>
        </x-nb.alert>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-5">
            <x-nb.card title="Profil &amp; Otorisasi Platform">
                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row"><dt>Nama</dt><dd class="fw-semibold">{{ $user->name }}</dd></div>
                    <div class="nb-kv-row"><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                    <div class="nb-kv-row">
                        <dt>Platform Role</dt>
                        <dd><x-nb.badge variant="warning">{{ \App\Models\User::PLATFORM_ROLES[$user->platformRole()] ?? 'Platform Administrator' }}</x-nb.badge></dd>
                    </div>
                    <div class="nb-kv-row">
                        <dt>Status MFA</dt>
                        <dd>
                            @if ($user->hasMfaEnabled())
                                <x-nb.badge variant="pass" icon="bi-shield-check">Aktif ({{ $remainingRecoveryCodes }} recovery codes tersisa)</x-nb.badge>
                            @else
                                <x-nb.badge variant="warning" icon="bi-shield-exclamation">Belum Aktif</x-nb.badge>
                            @endif
                        </dd>
                    </div>
                </dl>
                <a href="{{ route('profile.show') }}" class="btn-nb btn-nb-sm">Ubah Password Akun</a>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-7">
            <x-nb.card title="Multi-Factor Authentication (TOTP RFC 6238)">
                @if ($user->hasMfaEnabled())
                    <p class="small text-muted mb-3">
                        MFA aktif sejak {{ $user->mfa_enabled_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}. Setiap login Master Admin wajib melewati verifikasi kode 6 digit.
                    </p>
                    <form method="POST" action="{{ route('master-admin.account.mfa.disable') }}" class="row g-2 align-items-end" data-submit-lock>
                        @csrf
                        <div class="col-12 col-md-5">
                            <label for="disable_password" class="nb-label">Password Saat Ini</label>
                            <input id="disable_password" type="password" name="current_password" class="form-control nb-input" required>
                            @error('current_password')<div class="nb-error-text">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="disable_code" class="nb-label">Kode TOTP / Recovery</label>
                            <input id="disable_code" type="text" name="verification_code" class="form-control nb-input font-monospace" required placeholder="123456">
                            @error('verification_code')<div class="nb-error-text">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-md-3">
                            <button type="submit" class="btn-nb btn-nb-danger btn-nb-sm w-100">Nonaktifkan MFA</button>
                        </div>
                    </form>
                @elseif ($pendingMfaSecret)
                    <div class="p-3 border rounded bg-light mb-3 small">
                        <div class="fw-bold mb-1">1. Tambahkan ke Google Authenticator / Authy / 1Password</div>
                        <div class="mb-2">Secret Key (Base32): <code class="user-select-all fw-bold">{{ $pendingMfaSecret }}</code></div>
                        <div class="text-muted text-break">URI: <code>{{ $provisioningUri }}</code></div>
                    </div>
                    <form method="POST" action="{{ route('master-admin.account.mfa.enable') }}" class="row g-2 align-items-end" data-submit-lock>
                        @csrf
                        <div class="col-12 col-md-5">
                            <label for="enable_password" class="nb-label">Password Saat Ini</label>
                            <input id="enable_password" type="password" name="current_password" class="form-control nb-input" required>
                            @error('current_password')<div class="nb-error-text">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-md-4">
                            <label for="totp_code" class="nb-label">Kode 6 Digit Authenticator</label>
                            <input id="totp_code" type="text" name="totp_code" class="form-control nb-input font-monospace" required placeholder="123456">
                            @error('totp_code')<div class="nb-error-text">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12 col-md-3">
                            <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm w-100">Aktifkan MFA</button>
                        </div>
                    </form>
                @else
                    <p class="small text-muted mb-3">
                        Lindungi akses Master Admin dengan aplikasi TOTP Authenticator (Google Authenticator, Authy, 1Password) dan 8 recovery codes sekali pakai.
                    </p>
                    <form method="POST" action="{{ route('master-admin.account.mfa.setup') }}" data-submit-lock>
                        @csrf
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm">
                            <i class="bi bi-shield-plus" aria-hidden="true"></i>
                            <span>Mulai Setup MFA</span>
                        </button>
                    </form>
                @endif
            </x-nb.card>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <x-nb.card title="Sesi Aktif ({{ $activeSessions->count() }})">
                @if ($activeSessions->isEmpty())
                    <p class="small text-muted mb-0">Tidak ada sesi database tersimpan.</p>
                @else
                    <div class="d-flex flex-column gap-2">
                        @foreach ($activeSessions as $sess)
                            <div class="p-2 border rounded d-flex align-items-center justify-content-between gap-2 small">
                                <div class="min-w-0">
                                    <div class="fw-semibold text-truncate">
                                        {{ $sess->ip_address ?: 'IP tidak tercatat' }}
                                        @if ($sess->id === $currentSessionId)
                                            <x-nb.badge variant="pass" class="ms-1">Sesi Ini</x-nb.badge>
                                        @endif
                                    </div>
                                    <div class="text-muted text-truncate">{{ \Illuminate\Support\Str::limit((string) $sess->user_agent, 60) }}</div>
                                </div>
                                @if ($sess->id !== $currentSessionId)
                                    <form method="POST" action="{{ route('master-admin.account.sessions.revoke', $sess->id) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-nb btn-nb-danger btn-nb-sm">Cabut</button>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-7">
            <x-nb.card title="Aktivitas Platform Terbaru Anda">
                @if ($recentMasterLogs->isEmpty())
                    <p class="small text-muted mb-0">Belum ada catatan aktivitas platform.</p>
                @else
                    <x-nb.table>
                        <x-slot:head>
                            <tr><th>Waktu</th><th>Aksi</th><th>IP</th></tr>
                        </x-slot:head>
                        @foreach ($recentMasterLogs as $log)
                            <tr>
                                <td class="small text-nowrap">{{ $log->created_at?->format('d M Y H:i') }}</td>
                                <td class="small fw-semibold">{{ $log->action }}</td>
                                <td class="small text-muted">{{ $log->ip_address ?: '-' }}</td>
                            </tr>
                        @endforeach
                    </x-nb.table>
                @endif
            </x-nb.card>
        </div>
    </div>
@endsection
