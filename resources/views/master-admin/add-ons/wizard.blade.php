@extends('layouts.master-admin')

@php
    $isEdit = $mode === 'edit' && $addOn !== null;
    $pageTitle = $isEdit ? 'Edit Add-on — '.$addOn->name : 'Create New Add-on';
    $draftPayload = is_array($draft?->payload) ? $draft->payload : [];
    $val = function (string $key, mixed $default = null) use ($draftPayload, $addOn) {
        $oldVal = old($key);
        if ($oldVal !== null) {
            return $oldVal;
        }
        if (array_key_exists($key, $draftPayload)) {
            return $draftPayload[$key];
        }
        if ($addOn !== null && isset($addOn->{$key})) {
            return $addOn->{$key};
        }

        return $default;
    };

    $steps = [
        ['key' => 'basic', 'title' => 'Basic Information'],
        ['key' => 'pricing', 'title' => 'Pricing & Quantity'],
        ['key' => 'entitlements', 'title' => 'Availability & Entitlements'],
        ['key' => 'review', 'title' => 'Review'],
    ];
@endphp

@section('title', $pageTitle)
@section('page_title', $pageTitle)

@section('content')
    <div class="mb-3">
        <a href="{{ route('master-admin.plans.index', ['tab' => 'add-ons']) }}" class="small text-muted text-decoration-none d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali ke Add-ons Catalog</span>
        </a>
    </div>

    <x-nb.wizard
        id="addOnConfigWizard"
        :title="$pageTitle"
        :subtitle="$isEdit ? 'Perbarui konfigurasi add-on secara bertahap.' : 'Tambahkan kapasitas atau layanan opsional baru untuk tenant.'"
        :action="$isEdit ? route('master-admin.add-ons.update', $addOn) : route('master-admin.add-ons.store')"
        :method="$isEdit ? 'PUT' : 'POST'"
        :cancelUrl="route('master-admin.plans.index', ['tab' => 'add-ons'])"
        :draftKey="$draftKey"
        :steps="$steps"
        :submitLabel="$isEdit ? 'Save Changes' : 'Create Add-on'"
        :initialStep="$draft?->current_step ?? 1"
        :hasDraft="$draft !== null"
        :draftUpdatedAt="$draft?->updated_at?->timezone(config('app.timezone'))->format('d M Y H:i')"
    >
        {{-- STEP 1: BASIC INFORMATION --}}
        <x-nb.wizard-step
            :step="1"
            title="Basic Information"
            description="Tentukan nama, kategori, dan penjelasan singkat mengenai fungsi add-on."
            :active="true"
        >
            <div class="row g-3">
                <div class="col-12 col-md-7">
                    <label for="addon_name" class="nb-label">Nama Add-on <span class="text-danger">*</span></label>
                    <input
                        id="addon_name"
                        type="text"
                        name="name"
                        value="{{ $val('name', '') }}"
                        class="form-control nb-input @error('name') is-invalid @enderror"
                        required
                        maxlength="120"
                        placeholder="Misal: Extra 5 Websites"
                        data-error-required="Nama add-on wajib diisi."
                    >
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-5">
                    <label for="addon_category" class="nb-label">Kategori <span class="text-danger">*</span></label>
                    @php $catVal = (string) $val('category', 'capacity'); @endphp
                    <select id="addon_category" name="category" class="form-select nb-input @error('category') is-invalid @enderror" required>
                        <option value="capacity" @selected($catVal === 'capacity')>Capacity (Website / User / Crawl)</option>
                        <option value="ai" @selected($catVal === 'ai')>AI Credits</option>
                        <option value="reporting" @selected($catVal === 'reporting')>Reporting &amp; Retention</option>
                        <option value="support" @selected($catVal === 'support')>Dedicated Support</option>
                    </select>
                </div>

                @if (! $isEdit)
                    <div class="col-12 col-md-6">
                        <label for="addon_code" class="nb-label">Kode Internal (Opsional)</label>
                        <input
                            id="addon_code"
                            type="text"
                            name="code"
                            value="{{ $val('code', '') }}"
                            class="form-control nb-input font-monospace @error('code') is-invalid @enderror"
                            pattern="[A-Za-z0-9_\-]+"
                            placeholder="extra_5_websites"
                        >
                    </div>
                @endif

                <div class="col-12">
                    <label for="addon_description" class="nb-label">Deskripsi Singkat</label>
                    <textarea
                        id="addon_description"
                        name="description"
                        rows="3"
                        maxlength="500"
                        class="form-control nb-input @error('description') is-invalid @enderror"
                        placeholder="Jelaskan manfaat add-on ini untuk perusahaan."
                    >{{ $val('description', '') }}</textarea>
                </div>
            </div>
        </x-nb.wizard-step>

        {{-- STEP 2: PRICING & QUANTITY --}}
        <x-nb.wizard-step
            :step="2"
            title="Pricing & Quantity"
            description="Atur harga satuan add-on, siklus penagihan, dan besaran tambahan per unit."
        >
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label for="addon_price" class="nb-label">Harga per Unit (IDR) <span class="text-danger">*</span></label>
                    <input
                        id="addon_price"
                        type="number"
                        name="price_amount"
                        min="0"
                        value="{{ $val('price_amount', 0) }}"
                        class="form-control nb-input @error('price_amount') is-invalid @enderror"
                        required
                    >
                    <div class="form-text small">Untuk mengaktifkan langsung, harga wajib lebih dari Rp 0.</div>
                    @error('price_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-6">
                    <label for="addon_cycle" class="nb-label">Siklus Penagihan <span class="text-danger">*</span></label>
                    @php $cycleVal = (string) $val('billing_cycle', 'monthly'); @endphp
                    <select id="addon_cycle" name="billing_cycle" class="form-select nb-input" required>
                        <option value="monthly" @selected($cycleVal === 'monthly')>Bulanan (Monthly)</option>
                        <option value="annual" @selected($cycleVal === 'annual')>Tahunan (Annual)</option>
                        <option value="one_time" @selected($cycleVal === 'one_time')>Sekali Bayar (One-Time)</option>
                    </select>
                </div>

                <div class="col-12 col-md-6">
                    <label for="addon_increment" class="nb-label">Tambahan Kuota per Unit</label>
                    <input
                        id="addon_increment"
                        type="number"
                        name="entitlement_increment"
                        min="1"
                        value="{{ $val('entitlement_increment', 1) }}"
                        class="form-control nb-input @error('entitlement_increment') is-invalid @enderror"
                    >
                    <div class="form-text small">Contoh: isi 5 jika 1 unit add-on menambah 5 website atau 500 AI credits.</div>
                </div>
            </div>
        </x-nb.wizard-step>

        {{-- STEP 3: AVAILABILITY & ENTITLEMENTS (OPTIONAL / SKIPPABLE) --}}
        <x-nb.wizard-step
            :step="3"
            title="Availability & Entitlements"
            description="Hubungkan add-on ini ke kuota otomatis dan atur status ketersediaan. Anda dapat melewati tahap ini jika add-on bersifat layanan khusus."
            :optional="true"
        >
            <div class="row g-3">
                <div class="col-12">
                    <label for="addon_entitlement_key" class="nb-label">Target Kuota (Entitlement)</label>
                    @php $entKey = (string) $val('entitlement_key', ''); @endphp
                    <select id="addon_entitlement_key" name="entitlement_key" class="form-select nb-input">
                        @foreach ($entitlementOptions as $key => $label)
                            <option value="{{ $key }}" @selected($entKey === (string) $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-6">
                    <label for="addon_status" class="nb-label">Status Katalog</label>
                    @php $stVal = (string) $val('status', 'draft'); @endphp
                    <select id="addon_status" name="status" class="form-select nb-input">
                        <option value="draft" @selected($stVal === 'draft')>Draft (Direkomendasikan sebelum publikasi)</option>
                        <option value="active" @selected($stVal === 'active')>Active (Wajib harga &gt; Rp 0)</option>
                        @if ($isEdit)
                            <option value="archived" @selected($stVal === 'archived')>Archived</option>
                        @endif
                    </select>
                </div>
            </div>
        </x-nb.wizard-step>

        {{-- STEP 4: REVIEW --}}
        <x-nb.wizard-step
            :step="4"
            title="Review"
            description="Periksa ringkasan add-on sebelum disimpan."
        >
            <div class="saas-review-section">
                <div class="saas-review-section-header">
                    <span class="small fw-bold text-uppercase text-muted">1. Basic Information</span>
                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="1">Ubah</button>
                </div>
                <dl class="saas-review-grid mb-0">
                    <div class="saas-review-item"><dt>Nama Add-on</dt><dd data-review-field="name">—</dd></div>
                    <div class="saas-review-item"><dt>Kategori</dt><dd data-review-field="category">—</dd></div>
                    <div class="saas-review-item"><dt>Deskripsi</dt><dd data-review-field="description" data-review-fallback="Tidak diisi">—</dd></div>
                </dl>
            </div>

            <div class="saas-review-section">
                <div class="saas-review-section-header">
                    <span class="small fw-bold text-uppercase text-muted">2. Pricing &amp; Quantity</span>
                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="2">Ubah</button>
                </div>
                <dl class="saas-review-grid mb-0">
                    <div class="saas-review-item"><dt>Harga / Unit</dt><dd data-review-field="price_amount" data-review-format="idr">Rp 0</dd></div>
                    <div class="saas-review-item"><dt>Siklus Tagihan</dt><dd data-review-field="billing_cycle">—</dd></div>
                    <div class="saas-review-item"><dt>Tambahan / Unit</dt><dd data-review-field="entitlement_increment" data-review-fallback="1">1</dd></div>
                </dl>
            </div>

            <div class="saas-review-section mb-0">
                <div class="saas-review-section-header">
                    <span class="small fw-bold text-uppercase text-muted">3. Availability &amp; Entitlements</span>
                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="3">Ubah</button>
                </div>
                <dl class="saas-review-grid mb-0">
                    <div class="saas-review-item"><dt>Target Kuota</dt><dd data-review-field="entitlement_key" data-review-fallback="Tanpa perubahan kuota">—</dd></div>
                    <div class="saas-review-item"><dt>Status</dt><dd data-review-field="status">—</dd></div>
                </dl>
            </div>
        </x-nb.wizard-step>
    </x-nb.wizard>
@endsection
