@extends('layouts.master-admin')

@section('title', 'Internal Workspace')
@section('page_title', 'Internal Workspace & Account Recovery')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1">Internal Workspace Management</h2>
            <p class="small text-muted mb-0">
                Akses teraudit ke workspace internal perusahaan sendiri (termasuk website internal seperti <code>asatechid.com</code>), Secure Support Session, dan pemulihan akun admin/staf tanpa backdoor atau password plaintext.
            </p>
        </div>
        @if ($company)
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('master-admin.companies.show', $company) }}" class="btn-nb btn-nb-sm">
                    <i class="bi bi-building" aria-hidden="true"></i>
                    <span>Detail Perusahaan</span>
                </a>
                <a href="{{ route('master-admin.audit-logs.index') }}" class="btn-nb btn-nb-sm">
                    <i class="bi bi-journal-text" aria-hidden="true"></i>
                    <span>Audit Logs</span>
                </a>
            </div>
        @endif
    </div>

    @if ($company === null)
        <x-nb.card title="Internal Workspace Belum Di-provision">
            <p class="small text-muted mb-3">
                Belum ditemukan workspace dengan identitas <code>is_internal = true</code>. Anda dapat melakukan provisioning satu Internal Workspace utama secara aman dan idempoten di bawah ini (atau jalankan <code>php artisan app:backfill-company-tenancy</code> bila memiliki data legacy).
            </p>
            <form method="POST" action="{{ route('master-admin.internal-workspace.provision') }}" class="row g-2 align-items-end" data-submit-lock>
                @csrf
                <div class="col-12 col-md-6">
                    <label for="provision_name" class="nb-label">Nama Internal Workspace</label>
                    <input id="provision_name" type="text" name="name" value="{{ old('name', config('seo.company_name', 'Asatech Internal')) }}" class="form-control nb-input" required>
                </div>
                <div class="col-12 col-md-4">
                    <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Membuat workspace...">
                        <i class="bi bi-building-add" aria-hidden="true"></i>
                        <span>Provision Internal Workspace</span>
                    </button>
                </div>
            </form>
        </x-nb.card>
    @else
        {{-- Top Workspace Summary KPIs --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <x-nb.metric-card
                    label="Internal Workspace"
                    :value="$company->name"
                    icon="bi-building-check"
                    :source="$company->isSuspended() ? 'Suspended' : ucfirst($company->status).' · Internal'"
                />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card
                    label="Pengguna / Website"
                    :value="$memberships->count().' / '.$websites->count()"
                    icon="bi-globe2"
                    :source="$owner ? 'Owner: '.$owner->name : 'Internal Tenant'"
                />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card
                    label="Paket Langganan"
                    :value="$subscription?->plan?->name ?? 'Internal Plan'"
                    icon="bi-layers"
                    :source="$subscription?->status?->label() ?? 'Internal Exempt'"
                />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card
                    label="Aktivitas / Terakhir Aktif"
                    :value="$recentActivities->count().' log'"
                    icon="bi-clock-history"
                    :source="$lastUsedAt ? $lastUsedAt->timezone(config('app.timezone'))->format('d M Y H:i') : 'Belum ada'"
                />
            </div>
        </div>

        {{-- Secure Support Session Launcher + Connected Websites --}}
        <div class="row g-3 mb-4">
            <div class="col-12 col-lg-7">
                <x-nb.card title="Open Workspace — Secure Support Session" subtitle="Buka Internal Workspace tanpa mengetahui password admin/staf. Default READ-ONLY, berbatas waktu, dan seluruh aktivitas tercatat." :accent="true">
                    <form method="POST" action="{{ route('master-admin.internal-workspace.open') }}" data-submit-lock>
                        @csrf
                        <div class="row g-3">
                            <div class="col-12 col-sm-6">
                                <label for="access_mode" class="nb-label">Mode Akses Support</label>
                                <select id="access_mode" name="access_mode" class="form-select nb-input" required>
                                    <option value="read_only" selected>Read-Only (Direkomendasikan — Aman)</option>
                                    <option value="read_write">Read-Write (Wajib Konfirmasi Password Master Admin)</option>
                                </select>
                            </div>
                            <div class="col-12 col-sm-6">
                                <label for="duration_minutes" class="nb-label">Durasi Sesi Maksimal</label>
                                <select id="duration_minutes" name="duration_minutes" class="form-select nb-input" required>
                                    <option value="15">15 Menit</option>
                                    <option value="30" selected>30 Menit (Default)</option>
                                    <option value="60">60 Menit</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label for="support_reason" class="nb-label">Alasan Akses (Wajib untuk Audit Trail)</label>
                                <input id="support_reason" type="text" name="reason" value="{{ old('reason') }}" class="form-control nb-input" required minlength="5" placeholder="Contoh: Pemulihan akses & pengecekan SEO asatechid.com">
                            </div>
                            <div class="col-12">
                                <label for="support_confirm_password" class="nb-label">Konfirmasi Password Master Admin (Wajib jika memilih mode Read-Write)</label>
                                <input id="support_confirm_password" type="password" name="confirm_password" class="form-control nb-input" autocomplete="current-password" placeholder="Masukkan password akun Master Admin Anda untuk step-up auth">
                            </div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
                            <span class="small text-muted">
                                <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>
                                Banner permanen &amp; tombol Exit Support Session aktif otomatis.
                            </span>
                            <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Membuka Support Session...">
                                <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                <span>Open Workspace</span>
                            </button>
                        </div>
                    </form>
                </x-nb.card>
            </div>

            <div class="col-12 col-lg-5">
                <x-nb.card title="Website di Internal Workspace ({{ $websites->count() }})">
                    @if ($websites->isEmpty())
                        <x-nb.state variant="empty" title="Belum ada website" description="Buka workspace untuk menambahkan website internal Anda." />
                    @else
                        <div class="d-flex flex-column gap-2">
                            @foreach ($websites as $site)
                                <div class="p-3 border rounded bg-white d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <div class="min-w-0">
                                        <div class="fw-bold small">{{ $site->name }}</div>
                                        <div class="small text-muted text-break">{{ $site->domain }} · {{ $site->platform?->label() }}</div>
                                    </div>
                                    <div class="d-flex flex-wrap gap-1">
                                        <x-nb.badge :variant="$site->verification_status?->badgeVariant() ?? 'neutral'">
                                            {{ $site->verification_status?->label() ?? 'Unverified' }}
                                        </x-nb.badge>
                                        <x-nb.badge :variant="$site->isGscConnected() ? 'pass' : 'neutral'">
                                            {{ $site->isGscConnected() ? 'GSC Connected' : 'GSC Belum' }}
                                        </x-nb.badge>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </x-nb.card>
            </div>
        </div>

        {{-- Internal Users & Safe Password / Account Recovery --}}
        <x-nb.card title="Pengguna Internal Workspace &amp; Pemulihan Akun ({{ $memberships->count() }})" subtitle="Password lama tidak pernah ditampilkan dan tidak ada password default. Gunakan OTP resmi atau Account Recovery Review apabila alamat email tidak dapat diakses (misal domain .local)." class="mb-4">
            <x-nb.table>
                <x-slot:head>
                    <tr>
                        <th>Pengguna</th>
                        <th>Role</th>
                        <th>Status Akun &amp; Email</th>
                        <th>Terakhir Login</th>
                        <th class="text-end">Tindakan Pemulihan</th>
                    </tr>
                </x-slot:head>
                @foreach ($memberships as $m)
                    @php
                        $u = $m->user;
                        $latestRec = $u ? $recoveryRequests->firstWhere('target_user_id', $u->id) : null;
                    @endphp
                    @if ($u)
                        <tr>
                            <td>
                                <div class="fw-bold">{{ $u->name }}</div>
                                <div class="small text-muted">{{ $u->email }}</div>
                                @if ($latestRec)
                                    <div class="mt-1">
                                        <x-nb.badge :variant="$latestRec->statusBadgeVariant()">
                                            Recovery: {{ strtoupper(str_replace('_', ' ', $latestRec->status)) }}
                                        </x-nb.badge>
                                    </div>
                                @endif
                            </td>
                            <td>
                                <x-nb.badge variant="info">{{ $m->role->label() }}</x-nb.badge>
                                @if ($u->isMasterAdmin())
                                    <div class="mt-1"><x-nb.badge variant="warning">Master Admin</x-nb.badge></div>
                                @endif
                            </td>
                            <td class="small">
                                <div class="d-flex flex-wrap gap-1">
                                    <x-nb.badge :variant="$u->isActive() && $m->is_active ? 'pass' : 'fail'">
                                        {{ $u->isActive() && $m->is_active ? 'Aktif' : 'Nonaktif / Terkunci' }}
                                    </x-nb.badge>
                                    <x-nb.badge :variant="$u->hasVerifiedEmail() ? 'pass' : 'warning'">
                                        {{ $u->hasVerifiedEmail() ? 'Email Verified' : 'Belum Verified' }}
                                    </x-nb.badge>
                                </div>
                            </td>
                            <td class="small text-muted text-nowrap">
                                {{ $u->last_login_at ? $u->last_login_at->timezone(config('app.timezone'))->format('d M Y H:i') : 'Belum tercatat' }}
                            </td>
                            <td class="text-end">
                                <div class="d-flex flex-wrap justify-content-end gap-1">
                                    <form method="POST" action="{{ route('master-admin.internal-workspace.users.password-reset', $u) }}" class="d-inline" data-submit-lock>
                                        @csrf
                                        <input type="hidden" name="reason" value="Inisiasi reset password OTP oleh Master Admin dari Internal Workspace">
                                        <button type="submit" class="btn-nb btn-nb-sm" data-loading-text="Mengirim...">
                                            <i class="bi bi-key" aria-hidden="true"></i>
                                            <span>Kirim Reset OTP</span>
                                        </button>
                                    </form>
                                    @if (! $u->hasVerifiedEmail())
                                        <form method="POST" action="{{ route('master-admin.internal-workspace.users.resend-verification', $u) }}" class="d-inline" data-submit-lock>
                                            @csrf
                                            <button type="submit" class="btn-nb btn-nb-sm" data-loading-text="Mengirim...">
                                                <i class="bi bi-envelope-check" aria-hidden="true"></i>
                                                <span>Verifikasi</span>
                                            </button>
                                        </form>
                                    @endif
                                    <button
                                        type="button"
                                        class="btn-nb btn-nb-sm btn-nb-primary"
                                        data-bs-toggle="modal"
                                        data-bs-target="#recoveryModal{{ $u->id }}"
                                    >
                                        <i class="bi bi-life-preserver" aria-hidden="true"></i>
                                        <span>Recovery Review</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @endif
                @endforeach
            </x-nb.table>
        </x-nb.card>

        {{-- Account Recovery Review Queue (Step-up Approval Required) --}}
        <x-nb.card title="Antrean &amp; Riwayat Account Recovery Review ({{ $recoveryRequests->count() }})" subtitle="Penggantian email yang tidak dapat diakses (seperti email .local) atau pembukaan kunci darurat memerlukan persetujuan step-up dengan konfirmasi password Master Admin." class="mb-4">
            @if ($recoveryRequests->isEmpty())
                <x-nb.state variant="empty" title="Belum ada permintaan pemulihan akun" description="Klik tombol Recovery Review pada salah satu akun admin/staf di atas bila email lama tidak dapat diakses atau akun terkunci." />
            @else
                <div class="d-flex flex-column gap-3">
                    @foreach ($recoveryRequests as $rec)
                        <div class="p-3 border rounded bg-white">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <span class="fw-bold small">#{{ $rec->id }} · {{ $rec->typeLabel() }}</span>
                                    <span class="small text-muted ms-1">untuk <strong>{{ $rec->targetUser?->name }}</strong> ({{ $rec->targetUser?->email }})</span>
                                </div>
                                <x-nb.badge :variant="$rec->statusBadgeVariant()">{{ strtoupper(str_replace('_', ' ', $rec->status)) }}</x-nb.badge>
                            </div>
                            <div class="small mb-1"><strong>Alasan:</strong> {{ $rec->reason }}</div>
                            @if ($rec->verification_evidence)
                                <div class="small mb-1"><strong>Bukti Verifikasi Identitas:</strong> {{ $rec->verification_evidence }}</div>
                            @endif
                            @if ($rec->proposed_email)
                                <div class="small mb-2"><strong>Email Pemulihan Baru Diajukan:</strong> <code>{{ $rec->proposed_email }}</code></div>
                            @endif
                            @if ($rec->decision_notes)
                                <div class="small text-muted"><strong>Hasil / Catatan:</strong> {{ $rec->decision_notes }}</div>
                            @endif

                            @if ($rec->status === \App\Models\AccountRecoveryRequest::STATUS_PENDING_REVIEW)
                                <form method="POST" action="{{ route('master-admin.internal-workspace.recoveries.resolve', $rec) }}" class="row g-2 align-items-end mt-2 pt-2 border-top" data-submit-lock>
                                    @csrf
                                    <div class="col-12 col-md-4">
                                        <label class="nb-label">Catatan Keputusan</label>
                                        <input type="text" name="decision_notes" class="form-control nb-input" required minlength="5" placeholder="Identitas pemilik terverifikasi...">
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="nb-label">Password Master Admin (Step-Up)</label>
                                        <input type="password" name="confirm_password" class="form-control nb-input" required placeholder="Konfirmasi password Anda">
                                    </div>
                                    <div class="col-12 col-md-4 d-flex gap-2">
                                        <button type="submit" name="decision" value="approve" class="btn-nb btn-nb-primary btn-nb-sm flex-grow-1">Setujui &amp; Jalankan</button>
                                        <button type="submit" name="decision" value="reject" class="btn-nb btn-nb-danger btn-nb-sm">Tolak</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </x-nb.card>

        {{-- Support Sessions & Activity History --}}
        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <x-nb.card title="Riwayat Secure Support Sessions ({{ $supportSessions->count() }})">
                    @if ($supportSessions->isEmpty())
                        <p class="small text-muted mb-0">Belum ada sesi support untuk Internal Workspace.</p>
                    @else
                        <x-nb.table>
                            <x-slot:head>
                                <tr><th>Master Admin</th><th>Mode</th><th>Alasan</th><th>Status</th></tr>
                            </x-slot:head>
                            @foreach ($supportSessions as $sess)
                                <tr>
                                    <td class="small">
                                        <div class="fw-semibold">{{ $sess->masterAdmin?->name }}</div>
                                        <div class="text-muted">{{ $sess->started_at?->timezone(config('app.timezone'))->format('d M H:i') }}</div>
                                    </td>
                                    <td>
                                        <x-nb.badge :variant="$sess->isReadOnly() ? 'info' : 'warning'">
                                            {{ $sess->isReadOnly() ? 'READ-ONLY' : 'READ-WRITE' }}
                                        </x-nb.badge>
                                    </td>
                                    <td class="small">{{ $sess->reason }}</td>
                                    <td class="small">
                                        <x-nb.badge :variant="$sess->isActive() ? 'pass' : 'neutral'">
                                            {{ $sess->isActive() ? 'Aktif' : ($sess->ended_reason ?: 'Selesai') }}
                                        </x-nb.badge>
                                    </td>
                                </tr>
                            @endforeach
                        </x-nb.table>
                    @endif
                </x-nb.card>
            </div>

            <div class="col-12 col-lg-6">
                <x-nb.card title="Aktivitas Internal Workspace Terbaru">
                    @if ($recentActivities->isEmpty())
                        <p class="small text-muted mb-0">Belum ada aktivitas tercatat.</p>
                    @else
                        <ul class="list-unstyled mb-0 small">
                            @foreach ($recentActivities as $act)
                                <li class="py-2 border-bottom d-flex justify-content-between gap-2">
                                    <div class="min-w-0">
                                        <div class="fw-semibold text-break">{{ $act->action }}</div>
                                        <div class="text-muted">{{ $act->user?->name ?? 'System' }}</div>
                                    </div>
                                    <span class="text-muted text-nowrap">{{ $act->created_at?->diffForHumans() }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-nb.card>
            </div>
        </div>

        {{-- Modals for Initiating Account Recovery Review per Internal User --}}
        @foreach ($memberships as $m)
            @if ($m->user)
                <x-nb.modal :id="'recoveryModal'.$m->user->id" :title="'Account Recovery Review — '.$m->user->name">
                    <form method="POST" action="{{ route('master-admin.internal-workspace.users.recovery', $m->user) }}" data-submit-lock>
                        @csrf
                        <p class="small text-muted mb-3">
                            Akun target: <strong>{{ $m->user->name }}</strong> (<code>{{ $m->user->email }}</code>). Permintaan akan masuk status <strong>Pending Review</strong> dan baru dijalankan setelah konfirmasi step-up Master Admin.
                        </p>
                        <div class="mb-3">
                            <label class="nb-label">Jenis Pemulihan Darurat</label>
                            <select name="recovery_type" class="form-select nb-input" required>
                                <option value="inaccessible_email_recovery">Ganti ke Email Pemulihan Valid &amp; Kirim OTP Reset Password</option>
                                <option value="emergency_admin_unlock">Buka Kunci Darurat &amp; Pastikan Akses Company Admin</option>
                                <option value="account_reactivation">Reaktivasi Akun Internal yang Nonaktif</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="nb-label">Email Pemulihan Baru (Wajib jika ganti email yang tidak bisa diakses)</label>
                            <input type="email" name="proposed_email" class="form-control nb-input" placeholder="nama.asli@gmail.com">
                        </div>
                        <div class="mb-3">
                            <label class="nb-label">Alasan Pemulihan</label>
                            <textarea name="reason" rows="2" class="form-control nb-input" required minlength="10" placeholder="Jelaskan kronologi lupa password / email tidak aktif..."></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="nb-label">Bukti Verifikasi Identitas Pemohon</label>
                            <textarea name="verification_evidence" rows="2" class="form-control nb-input" required minlength="10" placeholder="Contoh: Diverifikasi langsung oleh pemilik platform / direktur internal Asatech..."></textarea>
                        </div>
                        <div class="d-flex justify-content-end gap-2">
                            <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menyimpan...">Buat Recovery Review</button>
                        </div>
                    </form>
                </x-nb.modal>
            @endif
        @endforeach
    @endif
@endsection
