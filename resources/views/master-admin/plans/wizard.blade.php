@extends('layouts.master-admin')

@php
    $isEdit = $mode === 'edit' && $plan !== null;
    $pageTitle = $isEdit ? 'Edit Plan — '.$plan->name : 'Create New Plan';
    $draftPayload = is_array($draft?->payload) ? $draft->payload : [];
    $val = function (string $key, mixed $default = null) use ($draftPayload, $plan) {
        $oldVal = old($key);
        if ($oldVal !== null) {
            return $oldVal;
        }
        if (array_key_exists($key, $draftPayload)) {
            return $draftPayload[$key];
        }
        if ($plan !== null && isset($plan->{$key})) {
            return $plan->{$key};
        }

        return $default;
    };

    $selectedFeatures = old('features');
    if ($selectedFeatures === null) {
        if (isset($draftPayload['features']) && is_array($draftPayload['features'])) {
            $selectedFeatures = $draftPayload['features'];
        } elseif ($plan !== null && is_array($plan->features)) {
            $selectedFeatures = array_keys(array_filter($plan->features));
        } else {
            $selectedFeatures = array_keys($featureCatalog);
        }
    }

    $steps = [
        ['key' => 'basic', 'title' => 'Basic Information'],
        ['key' => 'pricing', 'title' => 'Pricing'],
        ['key' => 'limits', 'title' => 'Usage Limits'],
        ['key' => 'features', 'title' => 'Features'],
        ['key' => 'review', 'title' => 'Review'],
    ];
@endphp

@section('title', $pageTitle)
@section('page_title', $pageTitle)

@section('content')
    <div class="mb-3">
        <a href="{{ route('master-admin.plans.index', ['tab' => 'plans']) }}" class="small text-muted text-decoration-none d-inline-flex align-items-center gap-1">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Kembali ke Plans &amp; Add-ons</span>
        </a>
    </div>

    <x-nb.wizard
        id="planConfigWizard"
        :title="$pageTitle"
        :subtitle="$isEdit ? 'Perbarui konfigurasi paket secara bertahap. Langganan perusahaan yang sedang berjalan tetap terlindungi oleh snapshot.' : 'Ikuti 5 tahap singkat untuk menyiapkan paket berlangganan baru.'"
        :action="$isEdit ? route('master-admin.plans.update', $plan) : route('master-admin.plans.store')"
        :method="$isEdit ? 'PUT' : 'POST'"
        :cancelUrl="route('master-admin.plans.index', ['tab' => 'plans'])"
        :draftKey="$draftKey"
        :steps="$steps"
        :submitLabel="$isEdit ? 'Save Changes' : 'Create Plan'"
        :initialStep="$draft?->current_step ?? 1"
        :hasDraft="$draft !== null"
        :draftUpdatedAt="$draft?->updated_at?->timezone(config('app.timezone'))->format('d M Y H:i')"
    >
        <input type="hidden" name="features_submitted" value="1">

        {{-- STEP 1: BASIC INFORMATION --}}
        <x-nb.wizard-step
            :step="1"
            title="Basic Information"
            description="Masukkan nama, kode internal, deskripsi singkat, dan status publikasi paket."
            :active="true"
        >
            <div class="row g-3">
                <div class="col-12 col-md-7">
                    <label for="plan_name" class="nb-label">Nama Paket <span class="text-danger">*</span></label>
                    <input
                        id="plan_name"
                        type="text"
                        name="name"
                        value="{{ $val('name', '') }}"
                        class="form-control nb-input @error('name') is-invalid @enderror"
                        required
                        maxlength="120"
                        placeholder="Misal: Growth Pro"
                        data-error-required="Nama paket wajib diisi."
                    >
                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-5">
                    <label for="plan_code" class="nb-label">Kode Paket (Opsional)</label>
                    <input
                        id="plan_code"
                        type="text"
                        name="code"
                        value="{{ $val('code', '') }}"
                        class="form-control nb-input font-monospace @error('code') is-invalid @enderror"
                        maxlength="60"
                        pattern="[A-Za-z0-9_\-]+"
                        placeholder="growth_pro"
                        @if ($isEdit) readonly @endif
                    >
                    <div class="form-text small">{{ $isEdit ? 'Kode paket bersifat tetap setelah dibuat.' : 'Kosongkan untuk dibuat otomatis dari nama paket.' }}</div>
                    @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12">
                    <label for="plan_description" class="nb-label">Deskripsi Singkat</label>
                    <textarea
                        id="plan_description"
                        name="description"
                        rows="3"
                        maxlength="500"
                        class="form-control nb-input @error('description') is-invalid @enderror"
                        placeholder="Jelaskan untuk siapa paket ini cocok (1–2 kalimat singkat)."
                    >{{ $val('description', '') }}</textarea>
                    @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-6">
                    <label for="plan_status" class="nb-label">Status Katalog <span class="text-danger">*</span></label>
                    @php $statusVal = (string) $val('status', 'draft'); @endphp
                    <select id="plan_status" name="status" class="form-select nb-input @error('status') is-invalid @enderror" required>
                        <option value="draft" @selected($statusVal === 'draft')>Draft — Belum tampil ke pelanggan baru</option>
                        <option value="active" @selected($statusVal === 'active')>Active — Tersedia untuk pendaftaran</option>
                        @if ($isEdit)
                            <option value="archived" @selected($statusVal === 'archived')>Archived — Disembunyikan (pelanggan lama aman)</option>
                        @endif
                    </select>
                    @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </x-nb.wizard-step>

        {{-- STEP 2: PRICING --}}
        <x-nb.wizard-step
            :step="2"
            title="Pricing"
            description="Atur siklus penagihan, harga paket dalam IDR, dan durasi masa percobaan."
        >
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label for="plan_billing_cycle" class="nb-label">Siklus Penagihan <span class="text-danger">*</span></label>
                    @php $cycleVal = (string) $val('billing_cycle', 'monthly'); @endphp
                    <select id="plan_billing_cycle" name="billing_cycle" class="form-select nb-input @error('billing_cycle') is-invalid @enderror" required>
                        <option value="monthly" @selected($cycleVal === 'monthly')>Bulanan (Monthly)</option>
                        <option value="annual" @selected($cycleVal === 'annual')>Tahunan (Annual)</option>
                    </select>
                    @error('billing_cycle')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-6">
                    <label for="plan_price_amount" class="nb-label">Harga Utama (IDR) <span class="text-danger">*</span></label>
                    <input
                        id="plan_price_amount"
                        type="number"
                        name="price_amount"
                        min="0"
                        value="{{ $val('price_amount', 0) }}"
                        class="form-control nb-input @error('price_amount') is-invalid @enderror"
                        required
                        @if (! ($plan?->is_internal_plan || $plan?->is_trial_plan))
                            data-wizard-rule="commercial-price"
                        @endif
                    >
                    <div class="form-text small">Paket komersial berstatus Active wajib memiliki harga lebih dari Rp 0.</div>
                    @error('price_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-md-6">
                    <label for="plan_annual_price" class="nb-label">Harga Tahunan (Opsional, IDR)</label>
                    <input
                        id="plan_annual_price"
                        type="number"
                        name="annual_price_amount"
                        min="0"
                        value="{{ $val('annual_price_amount', 0) }}"
                        class="form-control nb-input @error('annual_price_amount') is-invalid @enderror"
                    >
                    <div class="form-text small">Isi 0 jika belum menyediakan tarif tahunan khusus.</div>
                </div>

                <div class="col-12 col-md-6">
                    <label for="plan_trial_days" class="nb-label">Durasi Trial (Hari) <span class="text-danger">*</span></label>
                    <input
                        id="plan_trial_days"
                        type="number"
                        name="trial_days"
                        min="0"
                        max="365"
                        value="{{ $val('trial_days', 14) }}"
                        class="form-control nb-input @error('trial_days') is-invalid @enderror"
                        required
                    >
                    <div class="form-text small">Isi 0 jika paket tidak menyediakan masa percobaan.</div>
                    @error('trial_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </x-nb.wizard-step>

        {{-- STEP 3: USAGE LIMITS --}}
        <x-nb.wizard-step
            :step="3"
            title="Usage Limits"
            description="Tentukan batas kuota bulanan untuk setiap perusahaan. Kosongkan field jika ingin tanpa batas (Unlimited)."
        >
            <div class="row g-3">
                <div class="col-12 col-sm-6">
                    <label for="limit_websites" class="nb-label">Maksimal Website</label>
                    <input
                        id="limit_websites"
                        type="number"
                        name="max_websites"
                        min="1"
                        value="{{ $val('max_websites', $isEdit ? '' : 5) }}"
                        class="form-control nb-input @error('max_websites') is-invalid @enderror"
                        placeholder="Kosong = Unlimited"
                    >
                    @error('max_websites')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-sm-6">
                    <label for="limit_users" class="nb-label">Maksimal Anggota Tim (Seats)</label>
                    <input
                        id="limit_users"
                        type="number"
                        name="max_users"
                        min="1"
                        value="{{ $val('max_users', $isEdit ? '' : 10) }}"
                        class="form-control nb-input @error('max_users') is-invalid @enderror"
                        placeholder="Kosong = Unlimited"
                    >
                    @error('max_users')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-sm-6">
                    <label for="limit_crawls" class="nb-label">Crawl / Audit per Bulan</label>
                    <input
                        id="limit_crawls"
                        type="number"
                        name="max_crawls_per_month"
                        min="1"
                        value="{{ $val('max_crawls_per_month', $isEdit ? '' : 300) }}"
                        class="form-control nb-input @error('max_crawls_per_month') is-invalid @enderror"
                        placeholder="Kosong = Unlimited"
                    >
                    @error('max_crawls_per_month')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-sm-6">
                    <label for="limit_ai" class="nb-label">AI Credits per Bulan</label>
                    <input
                        id="limit_ai"
                        type="number"
                        name="ai_credits_monthly"
                        min="0"
                        value="{{ $val('ai_credits_monthly', $isEdit ? '' : 200) }}"
                        class="form-control nb-input @error('ai_credits_monthly') is-invalid @enderror"
                        placeholder="Kosong = Unlimited"
                    >
                    @error('ai_credits_monthly')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="col-12 col-sm-6">
                    <label for="limit_retention" class="nb-label">Retensi Data Historis (Hari)</label>
                    <input
                        id="limit_retention"
                        type="number"
                        name="history_retention_days"
                        min="7"
                        value="{{ $val('history_retention_days', 180) }}"
                        class="form-control nb-input @error('history_retention_days') is-invalid @enderror"
                        placeholder="180"
                    >
                    @error('history_retention_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </x-nb.wizard-step>

        {{-- STEP 4: FEATURES (Grouped by Category) --}}
        <x-nb.wizard-step
            :step="4"
            title="Features"
            description="Pilih modul yang dapat diakses oleh perusahaan pada paket ini."
        >
            <div class="row g-3">
                @foreach ($featureGroups as $groupKey => $group)
                    <div class="col-12 col-md-6">
                        <div class="saas-feature-group h-100">
                            <div class="saas-feature-group-title">{{ $group['label'] }}</div>
                            <p class="small text-muted mb-3">{{ $group['description'] }}</p>
                            <div class="d-flex flex-column gap-2">
                                @foreach ($group['items'] as $fKey => $fLabel)
                                    <div class="form-check">
                                        <input
                                            id="wiz_feat_{{ $fKey }}"
                                            type="checkbox"
                                            name="features[]"
                                            value="{{ $fKey }}"
                                            class="form-check-input nb-checkbox"
                                            @checked(in_array($fKey, (array) $selectedFeatures, true))
                                        >
                                        <label for="wiz_feat_{{ $fKey }}" class="form-check-label small fw-medium">
                                            {{ $fLabel }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </x-nb.wizard-step>

        {{-- STEP 5: REVIEW & CREATE / SAVE --}}
        <x-nb.wizard-step
            :step="5"
            title="Review"
            description="Periksa ringkasan konfigurasi paket sebelum disimpan. Klik Ubah pada bagian mana pun untuk memperbaiki."
        >
            <div class="saas-review-section">
                <div class="saas-review-section-header">
                    <span class="small fw-bold text-uppercase text-muted">1. Basic Information</span>
                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="1">Ubah</button>
                </div>
                <dl class="saas-review-grid mb-0">
                    <div class="saas-review-item"><dt>Nama Paket</dt><dd data-review-field="name">—</dd></div>
                    <div class="saas-review-item"><dt>Status</dt><dd data-review-field="status">—</dd></div>
                    <div class="saas-review-item"><dt>Kode Internal</dt><dd data-review-field="code" data-review-fallback="Otomatis">—</dd></div>
                    <div class="saas-review-item"><dt>Deskripsi</dt><dd data-review-field="description" data-review-fallback="Tidak diisi">—</dd></div>
                </dl>
            </div>

            <div class="saas-review-section">
                <div class="saas-review-section-header">
                    <span class="small fw-bold text-uppercase text-muted">2. Pricing</span>
                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="2">Ubah</button>
                </div>
                <dl class="saas-review-grid mb-0">
                    <div class="saas-review-item"><dt>Siklus Tagihan</dt><dd data-review-field="billing_cycle">—</dd></div>
                    <div class="saas-review-item"><dt>Harga Utama</dt><dd data-review-field="price_amount" data-review-format="idr">Rp 0</dd></div>
                    <div class="saas-review-item"><dt>Harga Tahunan</dt><dd data-review-field="annual_price_amount" data-review-format="idr">Rp 0</dd></div>
                    <div class="saas-review-item"><dt>Masa Trial</dt><dd data-review-field="trial_days" data-review-format="days">0 hari</dd></div>
                </dl>
            </div>

            <div class="saas-review-section">
                <div class="saas-review-section-header">
                    <span class="small fw-bold text-uppercase text-muted">3. Usage Limits</span>
                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="3">Ubah</button>
                </div>
                <dl class="saas-review-grid mb-0">
                    <div class="saas-review-item"><dt>Maksimal Website</dt><dd data-review-field="max_websites" data-review-format="limit" data-review-fallback="Unlimited">Unlimited</dd></div>
                    <div class="saas-review-item"><dt>Maksimal User</dt><dd data-review-field="max_users" data-review-format="limit" data-review-fallback="Unlimited">Unlimited</dd></div>
                    <div class="saas-review-item"><dt>Crawl / Bulan</dt><dd data-review-field="max_crawls_per_month" data-review-format="limit" data-review-fallback="Unlimited">Unlimited</dd></div>
                    <div class="saas-review-item"><dt>AI Credits / Bulan</dt><dd data-review-field="ai_credits_monthly" data-review-format="limit" data-review-fallback="Unlimited">Unlimited</dd></div>
                    <div class="saas-review-item"><dt>Retensi Data</dt><dd data-review-field="history_retention_days" data-review-format="days" data-review-fallback="90 hari">90 hari</dd></div>
                </dl>
            </div>

            <div class="saas-review-section mb-0">
                <div class="saas-review-section-header">
                    <span class="small fw-bold text-uppercase text-muted">4. Features</span>
                    <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-jump="4">Ubah</button>
                </div>
                <dl class="mb-0">
                    <div class="saas-review-item">
                        <dt>Fitur Aktif</dt>
                        <dd data-review-field="features" data-review-fallback="Tidak ada fitur dipilih">—</dd>
                    </div>
                </dl>
            </div>
        </x-nb.wizard-step>
    </x-nb.wizard>
@endsection
