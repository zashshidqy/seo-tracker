@extends('layouts.master-admin')

@php
    $activeTab = in_array(request()->string('tab')->toString(), ['overview', 'billing', 'support'], true)
        ? request()->string('tab')->toString()
        : 'overview';
@endphp

@section('title', 'Detail Perusahaan — '.$company->name)
@section('page_title', $company->name)

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div class="min-w-0">
            <div class="small text-muted mb-1">
                <a href="{{ route('master-admin.companies.index') }}" class="text-decoration-none">Companies</a> / {{ $company->slug }}
            </div>
            <h1 class="h4 fw-bold mb-0 d-flex align-items-center gap-2 flex-wrap">
                <span>{{ $company->name }}</span>
                <x-nb.badge :variant="$company->isSuspended() ? 'fail' : ($company->is_internal ? 'info' : 'pass')">
                    {{ $company->isSuspended() ? 'Suspended' : ($company->is_internal ? 'Internal Tenant' : ucfirst($company->status)) }}
                </x-nb.badge>
            </h1>
        </div>
        <a href="{{ route('master-admin.companies.index') }}" class="btn-nb btn-nb-outline btn-nb-sm">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali</span>
        </a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Paket Aktif" :value="$subscription?->plan?->name ?? 'Belum Dipilih'" icon="bi-layers" :source="$subscription?->status?->label() ?? 'Tidak ada'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Website" :value="$usage['websites']['current'].' / '.($usage['websites']['limit'] ?? '∞')" icon="bi-globe2" source="Effective Limit" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Anggota Tim" :value="$usage['users']['current'].' / '.($usage['users']['limit'] ?? '∞')" icon="bi-people" source="Effective Limit" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Audit Bulan Ini" :value="$usage['audits_monthly']['current'].' / '.($usage['audits_monthly']['limit'] ?? '∞')" icon="bi-search" source="Effective Limit" />
        </div>
    </div>

    {{-- Progressive Disclosure Tabs --}}
    <div class="btn-group mb-4" role="tablist" aria-label="Menu detail perusahaan">
        <a href="{{ route('master-admin.companies.show', ['company' => $company, 'tab' => 'overview']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'overview' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            Tim &amp; Website
        </a>
        <a href="{{ route('master-admin.companies.show', ['company' => $company, 'tab' => 'billing']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'billing' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            Langganan &amp; Add-on
        </a>
        <a href="{{ route('master-admin.companies.show', ['company' => $company, 'tab' => 'support']) }}" class="btn-nb btn-nb-sm {{ $activeTab === 'support' ? 'btn-nb-primary' : 'btn-nb-outline' }}">
            Support &amp; Status
        </a>
    </div>

    @if ($activeTab === 'overview')
        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <x-nb.card title="Anggota Tim ({{ $company->memberships->count() }})">
                    @if ($company->memberships->isEmpty())
                        <p class="small text-muted mb-0">Belum ada anggota terdaftar.</p>
                    @else
                        <x-nb.table>
                            <x-slot:head>
                                <tr><th>Nama &amp; Email</th><th>Role</th><th>Status</th></tr>
                            </x-slot:head>
                            @foreach ($company->memberships as $m)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $m->user?->name }}</div>
                                        <div class="small text-muted">{{ $m->user?->email }}</div>
                                    </td>
                                    <td><x-nb.badge variant="info">{{ $m->role->label() }}</x-nb.badge></td>
                                    <td><x-nb.badge :variant="$m->is_active ? 'pass' : 'fail'">{{ $m->is_active ? 'Aktif' : 'Nonaktif' }}</x-nb.badge></td>
                                </tr>
                            @endforeach
                        </x-nb.table>
                    @endif
                </x-nb.card>
            </div>

            <div class="col-12 col-lg-6">
                <x-nb.card title="Website Terhubung ({{ $company->websites->count() }})">
                    @if ($company->websites->isEmpty())
                        <p class="small text-muted mb-0">Perusahaan belum menambahkan website.</p>
                    @else
                        <x-nb.table>
                            <x-slot:head>
                                <tr><th>Website</th><th>Platform</th><th>Verifikasi</th></tr>
                            </x-slot:head>
                            @foreach ($company->websites as $web)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $web->name }}</div>
                                        <div class="small text-muted">{{ $web->domain }}</div>
                                    </td>
                                    <td class="small">{{ $web->platform?->label() }}</td>
                                    <td><x-nb.badge :variant="$web->isVerified() ? 'pass' : 'warning'">{{ $web->verification_status?->label() }}</x-nb.badge></td>
                                </tr>
                            @endforeach
                        </x-nb.table>
                    @endif
                </x-nb.card>
            </div>
        </div>

    @elseif ($activeTab === 'billing')
        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <x-nb.card title="Assign / Ubah Paket &amp; Trial">
                    <form method="POST" action="{{ route('master-admin.companies.plan', $company) }}" data-submit-lock>
                        @csrf
                        <div class="row g-2">
                            <div class="col-12">
                                <label class="nb-label">Pilih Paket</label>
                                <select name="subscription_plan_id" class="form-select nb-input" required>
                                    @foreach ($plans as $plan)
                                        <option value="{{ $plan->id }}" @selected($subscription?->subscription_plan_id === $plan->id)>
                                            {{ $plan->name }} ({{ $plan->is_internal_plan ? 'Internal' : 'Rp '.number_format($plan->price_amount) }} — {{ strtoupper($plan->status) }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="nb-label">Status Langganan</label>
                                <select name="status" class="form-select nb-input" required>
                                    @foreach ($statuses as $st)
                                        <option value="{{ $st->value }}" @selected($subscription?->status === $st)>{{ $st->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="nb-label">Siklus Tagihan</label>
                                <select name="billing_cycle" class="form-select nb-input">
                                    <option value="monthly">Bulanan</option>
                                    <option value="annual">Tahunan</option>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="nb-label">Durasi (Hari)</label>
                                <input type="number" name="duration_days" min="1" max="3650" value="30" class="form-control nb-input">
                            </div>
                            <div class="col-6">
                                <label class="nb-label">Catatan (Opsional)</label>
                                <input type="text" name="notes" class="form-control nb-input" placeholder="Perpanjangan / upgrade">
                            </div>
                            <div class="col-12 form-check ms-2 mt-2">
                                <input id="is_internal_exempt" type="checkbox" name="is_internal_exempt" value="1" class="form-check-input nb-checkbox" @checked($subscription?->is_internal_exempt)>
                                <label for="is_internal_exempt" class="form-check-label small fw-semibold">Internal Exempt (tanpa tagihan komersial)</label>
                            </div>
                        </div>
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm mt-3" data-loading-text="Menyimpan...">Simpan Langganan</button>
                    </form>
                </x-nb.card>
            </div>

            <div class="col-12 col-lg-6 d-flex flex-column gap-3">
                <x-nb.card title="Tambahkan Add-on">
                    <form method="POST" action="{{ route('master-admin.companies.add-ons', $company) }}" class="row g-2 align-items-end" data-submit-lock>
                        @csrf
                        <div class="col-7">
                            <label class="nb-label">Add-on</label>
                            <select name="add_on_id" class="form-select nb-input" required>
                                @foreach ($addOns as $addOn)
                                    <option value="{{ $addOn->id }}">{{ $addOn->name }} (+{{ $addOn->entitlement_increment ?? 1 }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-2">
                            <label class="nb-label">Qty</label>
                            <input type="number" name="quantity" min="1" max="100" value="1" class="form-control nb-input" required>
                        </div>
                        <div class="col-3">
                            <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm w-100" data-loading-text="...">Tambah</button>
                        </div>
                    </form>
                </x-nb.card>

                <x-nb.card title="Catat Pembayaran Manual">
                    <form method="POST" action="{{ route('master-admin.companies.payments', $company) }}" class="row g-2 align-items-end" data-submit-lock>
                        @csrf
                        <div class="col-5">
                            <label class="nb-label">Nominal (IDR)</label>
                            <input type="number" name="amount" min="1" class="form-control nb-input" placeholder="250000" required>
                        </div>
                        <div class="col-4">
                            <label class="nb-label">Ref Transfer</label>
                            <input type="text" name="provider_reference" class="form-control nb-input" placeholder="BCA-001">
                            <input type="hidden" name="billing_cycle" value="monthly">
                        </div>
                        <div class="col-3">
                            <button type="submit" class="btn-nb btn-nb-outline btn-nb-sm w-100" data-loading-text="...">Catat</button>
                        </div>
                    </form>
                </x-nb.card>
            </div>
        </div>

    @else
        <div class="row g-3">
            <div class="col-12 col-lg-6">
                <x-nb.card title="Controlled Support Access">
                    <p class="small text-muted mb-3">
                        Masuk ke workspace <strong>{{ $company->name }}</strong> dalam mode Read-Only berbatas waktu dan tercatat di Audit Log.
                    </p>
                    <form method="POST" action="{{ route('master-admin.companies.support-enter', $company) }}" class="row g-2 align-items-end" data-submit-lock>
                        @csrf
                        <div class="col-12 col-sm-8">
                            <label for="support_reason" class="nb-label">Alasan Akses Support</label>
                            <input id="support_reason" type="text" name="reason" class="form-control nb-input" required minlength="5" placeholder="Contoh: Tiket #104 cek verifikasi GSC">
                        </div>
                        <div class="col-12 col-sm-4">
                            <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm w-100" data-loading-text="Membuka...">Buka Support</button>
                        </div>
                    </form>
                </x-nb.card>
            </div>

            <div class="col-12 col-lg-6">
                <x-nb.card title="Status Tenant (Activate / Suspend)">
                    <form method="POST" action="{{ route('master-admin.companies.status', $company) }}" class="row g-2 align-items-end" data-submit-lock>
                        @csrf
                        <div class="col-12 col-sm-7">
                            <label class="nb-label">Alasan / Catatan</label>
                            <input type="text" name="reason" value="{{ $company->suspension_reason }}" class="form-control nb-input" placeholder="Alasan perubahan status">
                        </div>
                        <div class="col-12 col-sm-5">
                            @if ($company->isSuspended())
                                <input type="hidden" name="action" value="activate">
                                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm w-100">Aktifkan Kembali</button>
                            @else
                                <input type="hidden" name="action" value="suspend">
                                <button type="submit" class="btn-nb btn-nb-danger btn-nb-sm w-100">Suspend Perusahaan</button>
                            @endif
                        </div>
                    </form>
                </x-nb.card>
            </div>
        </div>
    @endif
@endsection
