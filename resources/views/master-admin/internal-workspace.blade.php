@extends('layouts.master-admin')

@php
    $activeTab = in_array(request()->string('tab')->toString(), ['access', 'users', 'history'], true)
        ? request()->string('tab')->toString()
        : 'access';
    $pendingRecoveriesCount = $recoveryRequests->where('status', \App\Models\AccountRecoveryRequest::STATUS_PENDING_REVIEW)->count();
@endphp

@section('title', 'Internal Workspace')
@section('page_title', 'Internal Workspace')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div class="min-w-0">
            <h2 class="h4 fw-bold mb-1">Internal Workspace</h2>
            <p class="small text-muted mb-0">
                Kelola workspace internal perusahaan (seperti <code>asatechid.com</code>), buka Secure Support Session, dan pulihkan akun admin/staf secara aman.
            </p>
        </div>
        @if ($company)
            <a href="{{ route('master-admin.companies.show', $company) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                <i class="bi bi-building" aria-hidden="true"></i>
                <span>Detail Tenant</span>
            </a>
        @endif
    </div>

    @if ($company === null)
        <x-nb.card title="Internal Workspace Belum Di-provision">
            <p class="small text-muted mb-3">
                Belum ditemukan workspace dengan identitas <code>is_internal = true</code>. Provision satu Internal Workspace utama secara aman di bawah ini.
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
                        <span>Provision Workspace</span>
                    </button>
                </div>
            </form>
        </x-nb.card>
    @else
        {{-- Concise KPI Row --}}
        <div class="row g-3 mb-4">
            <div class="col-6 col-lg-3">
                <x-nb.metric-card label="Workspace" :value="$company->name" icon="bi-building-check" :source="ucfirst($company->status).' · Internal'" />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card label="Pengguna / Website" :value="$memberships->count().' / '.$websites->count()" icon="bi-globe2" :source="$owner ? 'Owner: '.$owner->name : 'Internal Tenant'" />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card label="Paket" :value="$subscription?->plan?->name ?? 'Internal Plan'" icon="bi-layers" :source="$subscription?->status?->label() ?? 'Internal Exempt'" />
            </div>
            <div class="col-6 col-lg-3">
                <x-nb.metric-card label="Recovery Pending" :value="(string) $pendingRecoveriesCount" icon="bi-life-preserver" :source="$lastUsedAt ? 'Aktif '.$lastUsedAt->diffForHumans() : 'Belum ada log'" />
            </div>
        </div>

        {{-- Progressive Disclosure Tabs --}}
        <div class="btn-group mb-4" role="tablist" aria-label="Menu Internal Workspace">
            <a href="{{ route('master-admin.internal-workspace.index', ['tab' => 'access']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'access' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
                Akses Workspace
            </a>
            <a href="{{ route('master-admin.internal-workspace.index', ['tab' => 'users']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'users' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
                Pengguna &amp; Pemulihan ({{ $memberships->count() }})
            </a>
            <a href="{{ route('master-admin.internal-workspace.index', ['tab' => 'history']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'history' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
                Riwayat Sesi &amp; Log
            </a>
        </div>

        @if ($activeTab === 'access')
            <div class="row g-3">
                <div class="col-12 col-lg-7">
                    <x-nb.card title="Open Workspace — Secure Support Session" subtitle="Masuk tanpa password admin/staf. Default READ-ONLY, berbatas waktu, dan tercatat di audit log." :accent="true">
                        <form method="POST" action="{{ route('master-admin.internal-workspace.open') }}" data-submit-lock>
                            @csrf
                            <div class="row g-3">
                                <div class="col-12 col-sm-6">
                                    <label for="access_mode" class="nb-label">Mode Akses Support</label>
                                    <select id="access_mode" name="access_mode" class="form-select nb-input" required>
                                        <option value="read_only" selected>Read-Only (Aman — Default)</option>
                                        <option value="read_write">Read-Write (Wajib Password Master Admin)</option>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label for="duration_minutes" class="nb-label">Durasi Sesi</label>
                                    <select id="duration_minutes" name="duration_minutes" class="form-select nb-input" required>
                                        <option value="15">15 Menit</option>
                                        <option value="30" selected>30 Menit</option>
                                        <option value="60">60 Menit</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <label for="support_reason" class="nb-label">Alasan Akses <span class="text-danger">*</span></label>
                                    <input id="support_reason" type="text" name="reason" value="{{ old('reason') }}" class="form-control nb-input" required minlength="5" placeholder="Contoh: Pemulihan akses & pengecekan SEO asatechid.com">
                                </div>
                                <div class="col-12">
                                    <label for="support_confirm_password" class="nb-label">Konfirmasi Password Master Admin (Khusus Mode Read-Write)</label>
                                    <input id="support_confirm_password" type="password" name="confirm_password" class="form-control nb-input" autocomplete="current-password" placeholder="Masukkan password Master Admin jika memilih Read-Write">
                                </div>
                            </div>
                            <div class="d-flex justify-content-end mt-3">
                                <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Membuka sesi...">
                                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                    <span>Open Workspace</span>
                                </button>
                            </div>
                        </form>
                    </x-nb.card>
                </div>

                <div class="col-12 col-lg-5">
                    <x-nb.card title="Website Internal ({{ $websites->count() }})">
                        @if ($websites->isEmpty())
                            <x-nb.state variant="empty" title="Belum ada website" description="Buka workspace untuk menambahkan website internal Anda." />
                        @else
                            <div class="d-flex flex-column gap-2">
                                @foreach ($websites as $site)
                                    <div class="p-3 border rounded bg-white d-flex align-items-start justify-content-between gap-2">
                                        <div class="min-w-0">
                                            <div class="fw-bold small text-truncate">{{ $site->name }}</div>
                                            <div class="small text-muted text-truncate">{{ $site->domain }}</div>
                                        </div>
                                        <x-nb.badge :variant="$site->isGscConnected() ? 'pass' : 'neutral'" class="flex-shrink-0">
                                            {{ $site->isGscConnected() ? 'GSC Connected' : 'GSC Belum' }}
                                        </x-nb.badge>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </x-nb.card>
                </div>
            </div>

        @elseif ($activeTab === 'users')
            {{-- Users Table with Clean Overflow Actions --}}
            <x-nb.card title="Pengguna Internal Workspace ({{ $memberships->count() }})" subtitle="Gunakan OTP reset resmi atau Recovery Review untuk mengganti email .local yang tidak bisa menerima email." class="mb-4">
                <x-nb.table>
                    <x-slot:head>
                        <tr>
                            <th>Pengguna</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Terakhir Login</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($memberships as $m)
                        @php $u = $m->user; @endphp
                        @if ($u)
                            <tr>
                                <td>
                                    <div class="fw-bold">{{ $u->name }}</div>
                                    <div class="small text-muted">{{ $u->email }}</div>
                                </td>
                                <td>
                                    <x-nb.badge variant="info">{{ $m->role->label() }}</x-nb.badge>
                                </td>
                                <td>
                                    <x-nb.badge :variant="$u->isActive() && $m->is_active ? 'pass' : 'fail'">
                                        {{ $u->isActive() && $m->is_active ? 'Aktif' : 'Terkunci' }}
                                    </x-nb.badge>
                                </td>
                                <td class="small text-muted text-nowrap">
                                    {{ $u->last_login_at ? $u->last_login_at->timezone(config('app.timezone'))->format('d M Y H:i') : 'Belum tercatat' }}
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <button type="button" class="btn-nb btn-nb-outline btn-nb-sm" data-bs-toggle="modal" data-bs-target="#recoveryModal{{ $u->id }}">
                                            Recovery
                                        </button>

                                        <x-nb.action-menu label="Aksi untuk {{ $u->name }}">
                                            <form method="POST" action="{{ route('master-admin.internal-workspace.users.password-reset', $u) }}">
                                                @csrf
                                                <input type="hidden" name="reason" value="Inisiasi reset password OTP oleh Master Admin">
                                                <button type="submit" class="dropdown-item">
                                                    <i class="bi bi-key" aria-hidden="true"></i>
                                                    <span>Kirim Reset OTP</span>
                                                </button>
                                            </form>
                                            @if (! $u->hasVerifiedEmail())
                                                <form method="POST" action="{{ route('master-admin.internal-workspace.users.resend-verification', $u) }}">
                                                    @csrf
                                                    <button type="submit" class="dropdown-item">
                                                        <i class="bi bi-envelope-check" aria-hidden="true"></i>
                                                        <span>Kirim Ulang Verifikasi</span>
                                                    </button>
                                                </form>
                                            @endif
                                        </x-nb.action-menu>
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </x-nb.table>
            </x-nb.card>

            {{-- Account Recovery Review Queue --}}
            <x-nb.card title="Antrean Account Recovery Review ({{ $recoveryRequests->count() }})">
                @if ($recoveryRequests->isEmpty())
                    <x-nb.state variant="empty" title="Belum ada permintaan pemulihan" description="Klik tombol Recovery pada pengguna di atas bila alamat email tidak dapat diakses atau akun terkunci." />
                @else
                    <div class="d-flex flex-column gap-3">
                        @foreach ($recoveryRequests as $rec)
                            <div class="p-3 border rounded bg-white">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                    <div>
                                        <span class="fw-bold small">#{{ $rec->id }} · {{ $rec->typeLabel() }}</span>
                                        <span class="small text-muted ms-1">({{ $rec->targetUser?->email }})</span>
                                    </div>
                                    <x-nb.badge :variant="$rec->statusBadgeVariant()">{{ strtoupper(str_replace('_', ' ', $rec->status)) }}</x-nb.badge>
                                </div>
                                <div class="small mb-1"><strong>Alasan:</strong> {{ $rec->reason }}</div>
                                @if ($rec->proposed_email)
                                    <div class="small mb-2"><strong>Email Pemulihan Baru:</strong> <code>{{ $rec->proposed_email }}</code></div>
                                @endif

                                @if ($rec->status === \App\Models\AccountRecoveryRequest::STATUS_PENDING_REVIEW)
                                    <form method="POST" action="{{ route('master-admin.internal-workspace.recoveries.resolve', $rec) }}" class="row g-2 align-items-end mt-2 pt-2 border-top" data-submit-lock>
                                        @csrf
                                        <div class="col-12 col-md-4">
                                            <label class="nb-label">Catatan Keputusan</label>
                                            <input type="text" name="decision_notes" class="form-control nb-input" required minlength="5" placeholder="Identitas terverifikasi...">
                                        </div>
                                        <div class="col-12 col-md-4">
                                            <label class="nb-label">Password Master Admin (Step-Up)</label>
                                            <input type="password" name="confirm_password" class="form-control nb-input" required placeholder="Konfirmasi password Anda">
                                        </div>
                                        <div class="col-12 col-md-4 d-flex gap-2">
                                            <button type="submit" name="decision" value="approve" class="btn-nb btn-nb-primary btn-nb-sm flex-grow-1">Setujui</button>
                                            <button type="submit" name="decision" value="reject" class="btn-nb btn-nb-danger btn-nb-sm">Tolak</button>
                                        </div>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-nb.card>

            @foreach ($memberships as $m)
                @if ($m->user)
                    <x-nb.modal :id="'recoveryModal'.$m->user->id" :title="'Account Recovery — '.$m->user->name">
                        <form method="POST" action="{{ route('master-admin.internal-workspace.users.recovery', $m->user) }}" data-submit-lock>
                            @csrf
                            <p class="small text-muted mb-3">
                                Target: <strong>{{ $m->user->name }}</strong> (<code>{{ $m->user->email }}</code>). Permintaan akan diproses setelah persetujuan step-up Master Admin.
                            </p>
                            <div class="mb-3">
                                <label class="nb-label">Jenis Pemulihan</label>
                                <select name="recovery_type" class="form-select nb-input" required>
                                    <option value="inaccessible_email_recovery">Ganti ke Email Valid &amp; Kirim Reset OTP</option>
                                    <option value="emergency_admin_unlock">Buka Kunci Darurat Admin</option>
                                    <option value="account_reactivation">Reaktivasi Akun Nonaktif</option>
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="nb-label">Email Pemulihan Baru (Khusus Ganti Email)</label>
                                <input type="email" name="proposed_email" class="form-control nb-input" placeholder="nama.asli@gmail.com">
                            </div>
                            <div class="mb-3">
                                <label class="nb-label">Alasan Pemulihan</label>
                                <textarea name="reason" rows="2" class="form-control nb-input" required minlength="10"></textarea>
                            </div>
                            <div class="mb-3">
                                <label class="nb-label">Bukti Verifikasi Identitas</label>
                                <textarea name="verification_evidence" rows="2" class="form-control nb-input" required minlength="10"></textarea>
                            </div>
                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" class="btn-nb btn-nb-outline btn-nb-sm" data-bs-dismiss="modal">Batal</button>
                                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menyimpan...">Buat Permintaan</button>
                            </div>
                        </form>
                    </x-nb.modal>
                @endif
            @endforeach

        @else
            <div class="row g-3">
                <div class="col-12 col-lg-6">
                    <x-nb.card title="Riwayat Support Session ({{ $supportSessions->count() }})">
                        @if ($supportSessions->isEmpty())
                            <p class="small text-muted mb-0">Belum ada sesi support tercatat.</p>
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
                                        <td><x-nb.badge :variant="$sess->isReadOnly() ? 'info' : 'warning'">{{ $sess->isReadOnly() ? 'READ-ONLY' : 'READ-WRITE' }}</x-nb.badge></td>
                                        <td class="small">{{ $sess->reason }}</td>
                                        <td><x-nb.badge :variant="$sess->isActive() ? 'pass' : 'neutral'">{{ $sess->isActive() ? 'Aktif' : ($sess->ended_reason ?: 'Selesai') }}</x-nb.badge></td>
                                    </tr>
                                @endforeach
                            </x-nb.table>
                        @endif
                    </x-nb.card>
                </div>

                <div class="col-12 col-lg-6">
                    <x-nb.card title="Aktivitas Terbaru">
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
        @endif
    @endif
@endsection
