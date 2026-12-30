@extends('layouts.master-admin')

@section('title', 'Plans & Add-ons Management')
@section('page_title', 'Plans & Add-ons Management')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1">Plans &amp; Add-ons Management</h2>
            <p class="small text-muted mb-0">
                Kelola paket berlangganan komersial, kuota penggunaan, akses fitur, masa trial, dan add-on dinamis. Perubahan harga/limit tidak merusak langganan aktif yang dilindungi snapshot.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn-nb btn-nb-sm" data-bs-toggle="modal" data-bs-target="#createAddOnModal">
                <i class="bi bi-puzzle" aria-hidden="true"></i>
                <span>Create Add-on</span>
            </button>
            <button type="button" class="btn-nb btn-nb-primary btn-nb-sm" data-bs-toggle="modal" data-bs-target="#createPlanModal">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>
                <span>Create Plan</span>
            </button>
        </div>
    </div>

    {{-- Top Concise KPI Summary --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Active Plans" :value="(string) $stats['active_plans']" icon="bi-layers-fill" :source="$plans->count().' total katalog'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Subscribed Companies" :value="(string) $stats['subscribed_companies']" icon="bi-buildings" source="Active & Internal" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Trial Companies" :value="(string) $stats['trial_companies']" icon="bi-hourglass-split" :source="'Default '.$defaultTrialDays.' hari'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Most Popular Plan" :value="(string) $stats['most_popular_plan']" icon="bi-award-fill" :source="$paymentGateway->isEnabled() ? $paymentGateway->providerName() : 'Manual Billing'" />
        </div>
    </div>

    {{-- PLANS GRID --}}
    <div class="d-flex align-items-center justify-content-between mb-3">
        <div>
            <h3 class="h5 fw-bold mb-0">Subscription Plans</h3>
            <p class="small text-muted mb-0">Paket komersial berstatus Draft memerlukan harga IDR &gt; 0 sebelum dapat diaktifkan untuk publik.</p>
        </div>
    </div>

    <div class="row g-3 mb-5">
        @foreach ($plans as $plan)
            @php
                $planFeatures = is_array($plan->features) ? $plan->features : [];
                $enabledFeatures = array_keys(array_filter($planFeatures));
                $statusVariant = match ($plan->status) {
                    'active' => 'pass',
                    'draft' => 'warning',
                    default => 'neutral',
                };
            @endphp
            <div class="col-12 col-md-6 col-xl-4">
                <div class="nb-card saas-plan-card h-100 d-flex flex-column justify-content-between">
                    <div class="p-4">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div class="min-w-0">
                                <h4 class="h6 fw-bold mb-0 text-truncate">{{ $plan->name }}</h4>
                                <div class="small text-muted font-monospace">{{ $plan->code }}</div>
                            </div>
                            <x-nb.badge :variant="$statusVariant">{{ strtoupper($plan->status) }}</x-nb.badge>
                        </div>

                        <p class="small text-muted mb-3" style="min-height: 2.5rem;">
                            {{ $plan->description ?: ($plan->is_internal_plan ? 'Paket khusus Internal Workspace tanpa tagihan komersial.' : 'Paket komersial SEO TRACKER dengan kuota & fitur terkontrol.') }}
                        </p>

                        <div class="pb-3 mb-3 border-bottom">
                            @if ($plan->is_internal_plan)
                                <div class="fs-4 fw-bold">Internal</div>
                                <div class="small text-muted">Khusus Master Admin · Exempt</div>
                            @elseif ($plan->is_trial_plan)
                                <div class="fs-4 fw-bold">Gratis <span class="fs-6 fw-normal text-muted">/ {{ $plan->trial_days ?: 14 }} hari</span></div>
                                <div class="small text-muted">Masa percobaan perusahaan baru</div>
                            @else
                                <div class="fs-4 fw-bold">
                                    Rp {{ number_format((int) $plan->price_amount) }}
                                    <span class="fs-6 fw-normal text-muted">/{{ $plan->billing_cycle === 'annual' ? 'tahun' : 'bulan' }}</span>
                                </div>
                                <div class="small text-muted">
                                    {{ $plan->trial_days > 0 ? "Trial {$plan->trial_days} hari" : 'Tanpa trial' }} ·
                                    <strong>{{ $plan->active_subscriptions_count }}</strong> perusahaan aktif
                                </div>
                            @endif
                        </div>

                        {{-- Clean 2x2 Limits Summary --}}
                        <div class="row g-2 small mb-3">
                            <div class="col-6">
                                <div class="saas-limit-pill">
                                    <span class="text-muted">Websites</span>
                                    <strong>{{ $plan->max_websites ?? 'Unlimited' }}</strong>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="saas-limit-pill">
                                    <span class="text-muted">Team Seats</span>
                                    <strong>{{ $plan->max_users ?? 'Unlimited' }}</strong>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="saas-limit-pill">
                                    <span class="text-muted">Crawl / Bln</span>
                                    <strong>{{ $plan->max_crawls_per_month ?? 'Unlimited' }}</strong>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="saas-limit-pill">
                                    <span class="text-muted">AI Credits</span>
                                    <strong>{{ $plan->ai_credits_monthly ?? 'Unlimited' }}</strong>
                                </div>
                            </div>
                        </div>

                        @if ($enabledFeatures !== [])
                            <div class="d-flex flex-wrap gap-1">
                                @foreach (array_slice($enabledFeatures, 0, 4) as $fKey)
                                    <span class="nb-badge nb-badge-neutral">{{ $featureCatalog[$fKey] ?? ucfirst(str_replace('_', ' ', $fKey)) }}</span>
                                @endforeach
                                @if (count($enabledFeatures) > 4)
                                    <span class="nb-badge nb-badge-info">+{{ count($enabledFeatures) - 4 }} fitur</span>
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="px-4 py-3 bg-light border-top d-flex flex-wrap align-items-center justify-content-between gap-2 rounded-bottom">
                        <button type="button" class="btn-nb btn-nb-primary btn-nb-sm" data-bs-toggle="modal" data-bs-target="#editPlanModal{{ $plan->id }}">
                            <i class="bi bi-pencil-square" aria-hidden="true"></i>
                            <span>Edit Plan</span>
                        </button>

                        <div class="d-flex flex-wrap gap-1">
                            <form method="POST" action="{{ route('master-admin.plans.duplicate', $plan) }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn-nb btn-nb-sm" title="Duplicate Plan">
                                    <i class="bi bi-copy" aria-hidden="true"></i>
                                </button>
                            </form>

                            @if (! $plan->is_internal_plan)
                                <form method="POST" action="{{ route('master-admin.plans.toggle', $plan) }}" class="d-inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn-nb btn-nb-sm">
                                        {{ $plan->status === 'active' ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>

                                @if ($plan->status !== 'archived')
                                    <form method="POST" action="{{ route('master-admin.plans.archive', $plan) }}" class="d-inline" data-confirm="Arsipkan paket {{ $plan->name }}? Langganan perusahaan yang sedang berjalan tetap aman.">
                                        @csrf
                                        <button type="submit" class="btn-nb btn-nb-sm" title="Archive Plan">
                                            <i class="bi bi-archive" aria-hidden="true"></i>
                                        </button>
                                    </form>
                                @endif
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- ADD-ONS CATALOG --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h3 class="h5 fw-bold mb-0">Add-ons Catalog ({{ $addOns->count() }})</h3>
            <p class="small text-muted mb-0">Setiap add-on terhubung langsung dengan <code>CompanyEntitlementService</code> untuk menambah kuota website, user, crawl, retensi, atau AI credits.</p>
        </div>
        <button type="button" class="btn-nb btn-nb-sm" data-bs-toggle="modal" data-bs-target="#createAddOnModal">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Tambah Add-on</span>
        </button>
    </div>

    <div class="row g-3">
        @foreach ($addOns as $addOn)
            <div class="col-12 col-md-6 col-xl-4">
                <div class="nb-card saas-addon-card h-100 d-flex flex-column justify-content-between">
                    <div class="p-3">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div class="min-w-0">
                                <div class="fw-bold small text-truncate">{{ $addOn->name }}</div>
                                <div class="small text-muted">{{ ucfirst($addOn->category) }} · <code>{{ $addOn->entitlement_key ?: 'feature' }}</code></div>
                            </div>
                            <x-nb.badge :variant="$addOn->status === 'active' ? 'pass' : ($addOn->status === 'draft' ? 'warning' : 'neutral')">
                                {{ strtoupper($addOn->status) }}
                            </x-nb.badge>
                        </div>

                        <p class="small text-muted mb-3">{{ $addOn->description ?: 'Penambahan kapasitas dinamis untuk workspace perusahaan.' }}</p>

                        <div class="d-flex justify-content-between align-items-baseline small">
                            <span class="fw-bold fs-6">Rp {{ number_format((int) $addOn->price_amount) }}<span class="fw-normal text-muted">/bln</span></span>
                            <span class="text-muted">+{{ $addOn->entitlement_increment ?? 1 }} unit · <strong>{{ $addOn->active_tenants_count }}</strong> tenant</span>
                        </div>
                    </div>

                    <div class="px-3 py-2 bg-light border-top d-flex flex-wrap justify-content-between gap-1 rounded-bottom">
                        <button type="button" class="btn-nb btn-nb-sm" data-bs-toggle="modal" data-bs-target="#editAddOnModal{{ $addOn->id }}">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                            <span>Edit</span>
                        </button>
                        <div class="d-flex gap-1">
                            <form method="POST" action="{{ route('master-admin.add-ons.duplicate', $addOn) }}" class="d-inline">
                                @csrf
                                <button type="submit" class="btn-nb btn-nb-sm" title="Duplicate Add-on"><i class="bi bi-copy" aria-hidden="true"></i></button>
                            </form>
                            <form method="POST" action="{{ route('master-admin.add-ons.toggle', $addOn) }}" class="d-inline">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-nb btn-nb-sm">{{ $addOn->status === 'active' ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                            @if ($addOn->status !== 'archived')
                                <form method="POST" action="{{ route('master-admin.add-ons.archive', $addOn) }}" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn-nb btn-nb-sm" title="Archive Add-on"><i class="bi bi-archive" aria-hidden="true"></i></button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- MODAL: CREATE PLAN (4-Section Structured Form) --}}
    <x-nb.modal id="createPlanModal" title="Create Subscription Plan" size="lg">
        <form method="POST" action="{{ route('master-admin.plans.store') }}" data-submit-lock>
            @csrf
            <div class="mb-3 pb-3 border-bottom">
                <div class="small fw-bold text-uppercase text-muted mb-2">1. Basic Information</div>
                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <label class="nb-label">Plan Name</label>
                        <input type="text" name="name" class="form-control nb-input" required placeholder="Agency Pro">
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="nb-label">Internal Plan Code (Opsional)</label>
                        <input type="text" name="code" class="form-control nb-input" placeholder="agency_pro">
                    </div>
                    <div class="col-12">
                        <label class="nb-label">Description</label>
                        <input type="text" name="description" class="form-control nb-input" placeholder="Cocok untuk agensi SEO yang mengelola banyak website klien.">
                    </div>
                    <div class="col-6 col-sm-4">
                        <label class="nb-label">Billing Cycle</label>
                        <select name="billing_cycle" class="form-select nb-input">
                            <option value="monthly">Monthly</option>
                            <option value="annual">Annual</option>
                        </select>
                    </div>
                    <div class="col-6 col-sm-4">
                        <label class="nb-label">Harga (IDR)</label>
                        <input type="number" name="price_amount" min="0" value="0" class="form-control nb-input" required>
                    </div>
                    <div class="col-12 col-sm-4">
                        <label class="nb-label">Status</label>
                        <select name="status" class="form-select nb-input">
                            <option value="draft">Draft (Aman)</option>
                            <option value="active">Active (Wajib IDR &gt; 0)</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="mb-3 pb-3 border-bottom">
                <div class="small fw-bold text-uppercase text-muted mb-2">2. Usage Limits &amp; Trial</div>
                <div class="row g-2">
                    <div class="col-6 col-sm-4">
                        <label class="nb-label">Max Websites</label>
                        <input type="number" name="max_websites" min="1" value="5" class="form-control nb-input" placeholder="Kosong = ∞">
                    </div>
                    <div class="col-6 col-sm-4">
                        <label class="nb-label">Max Users</label>
                        <input type="number" name="max_users" min="1" value="10" class="form-control nb-input" placeholder="Kosong = ∞">
                    </div>
                    <div class="col-6 col-sm-4">
                        <label class="nb-label">Crawl URL / Bln</label>
                        <input type="number" name="max_crawls_per_month" min="1" value="300" class="form-control nb-input">
                    </div>
                    <div class="col-6 col-sm-4">
                        <label class="nb-label">AI Credits / Bln</label>
                        <input type="number" name="ai_credits_monthly" min="0" value="200" class="form-control nb-input">
                    </div>
                    <div class="col-6 col-sm-4">
                        <label class="nb-label">Retensi Data (Hari)</label>
                        <input type="number" name="history_retention_days" min="7" value="180" class="form-control nb-input">
                    </div>
                    <div class="col-6 col-sm-4">
                        <label class="nb-label">Trial Duration (Hari)</label>
                        <input type="number" name="trial_days" min="0" max="365" value="14" class="form-control nb-input" required>
                    </div>
                </div>
            </div>

            <div class="mb-3">
                <div class="small fw-bold text-uppercase text-muted mb-2">3. Feature Access</div>
                <div class="row g-2">
                    @foreach ($featureCatalog as $fKey => $fLabel)
                        <div class="col-12 col-sm-6">
                            <div class="form-check">
                                <input id="create_feat_{{ $fKey }}" type="checkbox" name="features[]" value="{{ $fKey }}" class="form-check-input nb-checkbox" checked>
                                <label for="create_feat_{{ $fKey }}" class="form-check-label small">{{ $fLabel }}</label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menyimpan...">Simpan Plan Baru</button>
            </div>
        </form>
    </x-nb.modal>

    {{-- MODALS: EDIT EXISTING PLANS --}}
    @foreach ($plans as $plan)
        @php $planFeatures = is_array($plan->features) ? $plan->features : []; @endphp
        <x-nb.modal :id="'editPlanModal'.$plan->id" :title="'Edit Plan — '.$plan->name" size="lg">
            <form method="POST" action="{{ route('master-admin.plans.update', $plan) }}" data-submit-lock>
                @csrf
                @method('PUT')
                <input type="hidden" name="features_submitted" value="1">
                <div class="row g-2 mb-3">
                    <div class="col-12 col-sm-6">
                        <label class="nb-label">Nama Paket</label>
                        <input type="text" name="name" value="{{ $plan->name }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-6 col-sm-3">
                        <label class="nb-label">Harga (IDR)</label>
                        <input type="number" name="price_amount" min="0" value="{{ $plan->price_amount }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-6 col-sm-3">
                        <label class="nb-label">Trial (Hari)</label>
                        <input type="number" name="trial_days" min="0" max="365" value="{{ $plan->trial_days }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-12">
                        <label class="nb-label">Deskripsi</label>
                        <input type="text" name="description" value="{{ $plan->description }}" class="form-control nb-input">
                    </div>
                    <div class="col-6 col-sm-3">
                        <label class="nb-label">Max Website</label>
                        <input type="number" name="max_websites" min="1" value="{{ $plan->max_websites }}" class="form-control nb-input" placeholder="∞">
                    </div>
                    <div class="col-6 col-sm-3">
                        <label class="nb-label">Max User</label>
                        <input type="number" name="max_users" min="1" value="{{ $plan->max_users }}" class="form-control nb-input" placeholder="∞">
                    </div>
                    <div class="col-6 col-sm-3">
                        <label class="nb-label">Crawl/Bln</label>
                        <input type="number" name="max_crawls_per_month" min="1" value="{{ $plan->max_crawls_per_month }}" class="form-control nb-input" placeholder="∞">
                    </div>
                    <div class="col-6 col-sm-3">
                        <label class="nb-label">AI Credits/Bln</label>
                        <input type="number" name="ai_credits_monthly" min="0" value="{{ $plan->ai_credits_monthly }}" class="form-control nb-input" placeholder="∞">
                    </div>
                    <div class="col-6">
                        <label class="nb-label">Retensi Data (Hari)</label>
                        <input type="number" name="history_retention_days" min="7" value="{{ $plan->history_retention_days }}" class="form-control nb-input">
                    </div>
                    <div class="col-6">
                        <label class="nb-label">Status Katalog</label>
                        <select name="status" class="form-select nb-input">
                            <option value="draft" @selected($plan->status === 'draft')>Draft</option>
                            <option value="active" @selected($plan->status === 'active')>Active</option>
                            <option value="archived" @selected($plan->status === 'archived')>Archived</option>
                        </select>
                    </div>
                </div>

                <div class="mb-3 pt-2 border-top">
                    <div class="small fw-bold text-uppercase text-muted mb-2">Feature Access</div>
                    <div class="row g-2">
                        @foreach ($featureCatalog as $fKey => $fLabel)
                            <div class="col-12 col-sm-6">
                                <div class="form-check">
                                    <input id="edit_feat_{{ $plan->id }}_{{ $fKey }}" type="checkbox" name="features[]" value="{{ $fKey }}" class="form-check-input nb-checkbox" @checked(! empty($planFeatures[$fKey]))>
                                    <label for="edit_feat_{{ $plan->id }}_{{ $fKey }}" class="form-check-label small">{{ $fLabel }}</label>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menyimpan...">Simpan Perubahan</button>
                </div>
            </form>
        </x-nb.modal>
    @endforeach

    {{-- MODAL: CREATE ADD-ON --}}
    <x-nb.modal id="createAddOnModal" title="Create Add-on">
        <form method="POST" action="{{ route('master-admin.add-ons.store') }}" data-submit-lock>
            @csrf
            <div class="row g-2 mb-3">
                <div class="col-12">
                    <label class="nb-label">Nama Add-on</label>
                    <input type="text" name="name" class="form-control nb-input" required placeholder="Extra 5 Websites">
                </div>
                <div class="col-6">
                    <label class="nb-label">Kategori</label>
                    <select name="category" class="form-select nb-input">
                        <option value="capacity">Capacity</option>
                        <option value="ai">AI Credits</option>
                        <option value="reporting">Reporting</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="nb-label">Entitlement Key</label>
                    <select name="entitlement_key" class="form-select nb-input">
                        <option value="max_websites">max_websites</option>
                        <option value="max_users">max_users</option>
                        <option value="max_crawls_per_month">max_crawls_per_month</option>
                        <option value="ai_credits_monthly">ai_credits_monthly</option>
                        <option value="history_retention_days">history_retention_days</option>
                    </select>
                </div>
                <div class="col-6">
                    <label class="nb-label">Tambahan Kuota / Unit</label>
                    <input type="number" name="entitlement_increment" min="1" value="1" class="form-control nb-input">
                </div>
                <div class="col-6">
                    <label class="nb-label">Harga Bulanan (IDR)</label>
                    <input type="number" name="price_amount" min="0" value="0" class="form-control nb-input">
                </div>
                <div class="col-12">
                    <label class="nb-label">Deskripsi</label>
                    <input type="text" name="description" class="form-control nb-input" placeholder="Menambah batas website aktif pada workspace perusahaan.">
                </div>
            </div>
            <div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menyimpan...">Buat Add-on (Draft)</button>
            </div>
        </form>
    </x-nb.modal>

    {{-- MODALS: EDIT ADD-ONS --}}
    @foreach ($addOns as $addOn)
        <x-nb.modal :id="'editAddOnModal'.$addOn->id" :title="'Edit Add-on — '.$addOn->name">
            <form method="POST" action="{{ route('master-admin.add-ons.update', $addOn) }}" data-submit-lock>
                @csrf
                @method('PUT')
                <div class="row g-2 mb-3">
                    <div class="col-12">
                        <label class="nb-label">Nama Add-on</label>
                        <input type="text" name="name" value="{{ $addOn->name }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-6">
                        <label class="nb-label">Harga (IDR)</label>
                        <input type="number" name="price_amount" min="0" value="{{ $addOn->price_amount }}" class="form-control nb-input" required>
                    </div>
                    <div class="col-6">
                        <label class="nb-label">Increment ({{ $addOn->entitlement_key ?: 'unit' }})</label>
                        <input type="number" name="entitlement_increment" min="1" value="{{ $addOn->entitlement_increment }}" class="form-control nb-input">
                    </div>
                    <div class="col-12">
                        <label class="nb-label">Status</label>
                        <select name="status" class="form-select nb-input">
                            <option value="draft" @selected($addOn->status === 'draft')>Draft</option>
                            <option value="active" @selected($addOn->status === 'active')>Active</option>
                            <option value="archived" @selected($addOn->status === 'archived')>Archived</option>
                        </select>
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn-nb btn-nb-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm" data-loading-text="Menyimpan...">Update Add-on</button>
                </div>
            </form>
        </x-nb.modal>
    @endforeach
@endsection
