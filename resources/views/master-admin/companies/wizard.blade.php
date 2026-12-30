@extends('layouts.master-admin')

@php
    $draftPayload = is_array($draft?->payload) ? $draft->payload : [];
    $val = function (string $key, mixed $default = null) use ($draftPayload) {
        $oldVal = old($key);
        if ($oldVal !== null) {
            return $oldVal;
        }
        if (array_key_exists($key, $draftPayload)) {
            return $draftPayload[$key];
        }

        return $default;
    };

    $steps = [
        ['key' => 'company', 'title' => 'Company Info'],
        ['key' => 'subscription', 'title' => 'Plan & Billing'],
        ['key' => 'review', 'title' => 'Review'],
    ];
@endphp

@section('title', 'Add New Company')
@section('page_title', 'Add New Company')

@section('content')
    <div class="mb-3">
        <a href="{{ route('master-admin.companies.index') }}" class="small text-muted text-decoration-none d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali ke Daftar Perusahaan</span>
        </a>
    </div>

    <x-nb.wizard
        id="createCompanyWizard"
        title="Add New Company"
        subtitle="Buat workspace perusahaan baru dan tetapkan paket awal dalam 3 langkah terpandu."
        :action="route('master-admin.companies.store')"
        method="POST"
        :cancelUrl="route('master-admin.companies.index')"
        :draftKey="$draftKey"
        :steps="$steps"
        submitLabel="Create Company"
        :initialStep="$draft?->current_step ?? 1"
        :hasDraft="$draft !== null"
        :draftUpdatedAt="$draft?->updated_at?->timezone(config('app.timezone'))->format('d M Y H:i')"
    >
        {{-- STEP 1: COMPANY INFO --}}
        <x-nb.wizard-step
            :step="1"
            title="Company Info"
            description="Masukkan identitas dasar perusahaan dan tipe workspace."
            :active="true"
        >
            <div class="row g-3">
                <div class="col-12">
                    <label for="company_name" class="nb-label">Nama Perusahaan <span class="text-danger">*</span></label>
                    <input
                        id="company_name"
                        type="text"
                        name="name"
                        value="{{ $val('name', '') }}"
                        class="form-control nb-input @error('name') is-invalid @enderror"
                        required
                        maxlength="140"
                        placeholder="Misal: PT Teknologi Nusantara"
                        data-error-required="Nama perusahaan wajib diisi."
                    >
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-7">
                    <label for="company_billing_email" class="nb-label">Email Billing / Kontak Utama (Opsional)</label>
                    <input
                        id="company_billing_email"
                        type="email"
                        name="billing_email"
                        value="{{ $val('billing_email', '') }}"
                        class="form-control nb-input @error('billing_email') is-invalid @enderror"
                        placeholder="billing@perusahaan.co.id"
                    >
                    @error('billing_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-5">
                    <label for="workspace_type" class="nb-label">Tipe Workspace <span class="text-danger">*</span></label>
                    @php $wType = (string) $val('workspace_type', 'commercial'); @endphp
                    <select id="workspace_type" name="workspace_type" class="form-select nb-input @error('workspace_type') is-invalid @enderror" required>
                        <option value="commercial" @selected($wType === 'commercial')>Commercial Tenant (Pelanggan)</option>
                        <option value="internal" @selected($wType === 'internal')>Internal Workspace</option>
                    </select>
                    @error('workspace_type')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </x-nb.wizard-step>

        {{-- STEP 2: INITIAL PLAN & BILLING --}}
        <x-nb.wizard-step
            :step="2"
            title="Plan & Billing"
            description="Pilih paket langganan awal, status, dan durasi aktif untuk perusahaan ini."
        >
            <div class="row g-3">
                <div class="col-12">
                    <label for="company_plan_id" class="nb-label">Paket Langganan <span class="text-danger">*</span></label>
                    @php $planId = (string) $val('subscription_plan_id', $plans->first()?->id); @endphp
                    <select id="company_plan_id" name="subscription_plan_id" class="form-select nb-input @error('subscription_plan_id') is-invalid @enderror" required>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected($planId === (string) $plan->id)>
                                {{ $plan->name }} — {{ $plan->is_internal_plan ? 'Internal Exempt' : 'Rp '.number_format((int) $plan->price_amount).'/bln' }} ({{ strtoupper($plan->status) }})
                            </option>
                        @endforeach
                    </select>
                    @error('subscription_plan_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-sm-4">
                    <label for="company_sub_status" class="nb-label">Status Awal <span class="text-danger">*</span></label>
                    @php $subStatus = (string) $val('subscription_status', 'trial'); @endphp
                    <select id="company_sub_status" name="subscription_status" class="form-select nb-input" required>
                        @foreach ($statuses as $st)
                            <option value="{{ $st->value }}" @selected($subStatus === $st->value)>{{ $st->label() }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-4">
                    <label for="company_cycle" class="nb-label">Siklus Tagihan <span class="text-danger">*</span></label>
                    @php $cycle = (string) $val('billing_cycle', 'monthly'); @endphp
                    <select id="company_cycle" name="billing_cycle" class="form-select nb-input" required>
                        <option value="monthly" @selected($cycle === 'monthly')>Bulanan</option>
                        <option value="annual" @selected($cycle === 'annual')>Tahunan</option>
                    </select>
                </div>

                <div class="col-12 col-sm-4">
                    <label for="company_duration" class="nb-label">Durasi (Hari)</label>
                    <input
                        id="company_duration"
                        type="number"
                        name="duration_days"
                        min="1"
                        max="3650"
                        value="{{ $val('duration_days', 30) }}"
                        class="form-control nb-input"
                    >
                </div>

                <div class="col-12">
                    <label for="company_notes" class="nb-label">Catatan Internal (Opsional)</label>
                    <input
                        id="company_notes"
                        type="text"
                        name="notes"
                        value="{{ $val('notes', '') }}"
                        class="form-control nb-input"
                        placeholder="Misal: Klien enterprise kontrak Q1"
                    >
                </div>
            </div>
        </x-nb.wizard-step>

        {{-- STEP 3: REVIEW --}}
        <x-nb.wizard-step
            :step="3"
            title="Review"
            description="Pastikan informasi perusahaan dan paket awal sudah tepat sebelum workspace dibuat."
        >
            <div class="saas-review-section">
                <div class="saas-review-section-header">
                    <span class="small fw-bold text-uppercase text-muted">1. Company Info</span>
                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="1">Ubah</button>
                </div>
                <dl class="saas-review-grid mb-0">
                    <div class="saas-review-item"><dt>Nama Perusahaan</dt><dd data-review-field="name">—</dd></div>
                    <div class="saas-review-item"><dt>Email Billing</dt><dd data-review-field="billing_email" data-review-fallback="Belum diisi">—</dd></div>
                    <div class="saas-review-item"><dt>Tipe Workspace</dt><dd data-review-field="workspace_type">—</dd></div>
                </dl>
            </div>

            <div class="saas-review-section mb-0">
                <div class="saas-review-section-header">
                    <span class="small fw-bold text-uppercase text-muted">2. Plan &amp; Billing</span>
                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="2">Ubah</button>
                </div>
                <dl class="saas-review-grid mb-0">
                    <div class="saas-review-item"><dt>Paket Awal</dt><dd data-review-field="subscription_plan_id">—</dd></div>
                    <div class="saas-review-item"><dt>Status Langganan</dt><dd data-review-field="subscription_status">—</dd></div>
                    <div class="saas-review-item"><dt>Siklus</dt><dd data-review-field="billing_cycle">—</dd></div>
                    <div class="saas-review-item"><dt>Durasi</dt><dd data-review-field="duration_days" data-review-format="days" data-review-fallback="30 hari">30 hari</dd></div>
                </dl>
            </div>
        </x-nb.wizard-step>
    </x-nb.wizard>
@endsection
