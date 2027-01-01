@extends('layouts.master-admin')

@section('title', 'Plans & Add-ons')
@section('page_title', 'Plans & Add-ons')

@section('content')
    {{-- Page Header: Single Primary Action depending on active tab --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div class="min-w-0">
            <h2 class="h4 fw-bold mb-1">Plans &amp; Add-ons</h2>
            <p class="small text-muted mb-0">
                Kelola paket berlangganan dan kapasitas tambahan. Perubahan paket tidak mengganggu langganan aktif yang sudah berjalan.
            </p>
        </div>

        <div class="flex-shrink-0">
            @if ($activeTab === 'add-ons')
                <a href="{{ route('master-admin.add-ons.create') }}" class="btn-nb btn-nb-primary">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    <span>Create Add-on</span>
                </a>
            @else
                <a href="{{ route('master-admin.plans.create') }}" class="btn-nb btn-nb-primary">
                    <i class="bi bi-plus-lg" aria-hidden="true"></i>
                    <span>Create Plan</span>
                </a>
            @endif
        </div>
    </div>

    {{-- Concise KPI Row --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Active Plans" :value="(string) $stats['active_plans']" icon="bi-layers-fill" :source="$allPlansCount.' total paket'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Subscribed" :value="(string) $stats['subscribed_companies']" icon="bi-buildings" source="Active & Internal" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Active Trials" :value="(string) $stats['trial_companies']" icon="bi-hourglass-split" :source="'Default '.$defaultTrialDays.' hari'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Top Plan" :value="(string) $stats['most_popular_plan']" icon="bi-award-fill" :source="$paymentGateway->isEnabled() ? $paymentGateway->providerName() : 'Manual Billing'" />
        </div>
    </div>

    {{-- Tab Switcher + Search & Filter Bar --}}
    <div class="nb-card p-3 mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="btn-group" role="tablist" aria-label="Pilih katalog">
                <a
                    href="{{ route('master-admin.plans.index', ['tab' => 'plans']) }}"
                    class="btn-nb btn-nb-sm {{ $activeTab === 'plans' ? 'btn-nb-primary' : 'btn-nb-outline' }}"
                    role="tab"
                    aria-selected="{{ $activeTab === 'plans' ? 'true' : 'false' }}"
                >
                    <span>Plans ({{ $allPlansCount }})</span>
                </a>
                <a
                    href="{{ route('master-admin.plans.index', ['tab' => 'add-ons']) }}"
                    class="btn-nb btn-nb-sm {{ $activeTab === 'add-ons' ? 'btn-nb-primary' : 'btn-nb-outline' }}"
                    role="tab"
                    aria-selected="{{ $activeTab === 'add-ons' ? 'true' : 'false' }}"
                >
                    <span>Add-ons ({{ $allAddOnsCount }})</span>
                </a>
            </div>

            <form method="GET" action="{{ route('master-admin.plans.index') }}" class="d-flex flex-wrap align-items-center gap-2 flex-grow-1 justify-content-md-end">
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                <input
                    type="search"
                    name="q"
                    value="{{ $filters['q'] }}"
                    class="form-control nb-input"
                    style="max-width: 240px;"
                    placeholder="Cari nama atau kode..."
                    aria-label="Cari katalog"
                >
                <select name="status" class="form-select nb-input" style="max-width: 155px;" aria-label="Filter status">
                    <option value="">Semua Status</option>
                    <option value="active" @selected($filters['status'] === 'active')>Active</option>
                    <option value="draft" @selected($filters['status'] === 'draft')>Draft</option>
                    <option value="archived" @selected($filters['status'] === 'archived')>Archived</option>
                </select>
                <button type="submit" class="btn-nb btn-nb-outline btn-nb-sm">Filter</button>
                @if ($filters['q'] !== '' || $filters['status'] !== '')
                    <a href="{{ route('master-admin.plans.index', ['tab' => $activeTab]) }}" class="btn-nb btn-nb-ghost btn-nb-sm">Reset</a>
                @endif
            </form>
        </div>
    </div>

    {{-- TAB 1: SUBSCRIPTION PLANS --}}
    @if ($activeTab === 'plans')
        @if ($plans->isEmpty())
            <x-nb.state
                variant="empty"
                icon="bi-layers"
                title="Tidak ada paket ditemukan"
                description="Buat paket baru dengan wizard langkah demi langkah atau ubah filter pencarian Anda."
            >
                <x-slot:actions>
                    <a href="{{ route('master-admin.plans.create') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i>
                        <span>Create Plan</span>
                    </a>
                </x-slot:actions>
            </x-nb.state>
        @else
            <div class="saas-grid-cards">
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
                    <article class="saas-entity-card">
                        {{-- Card Header: Title + Status Badge --}}
                        <div class="saas-entity-card-header">
                            <div class="saas-entity-card-title-group">
                                <h3 class="saas-entity-card-title">{{ $plan->name }}</h3>
                                <div class="saas-entity-card-meta font-monospace">{{ $plan->code }}</div>
                            </div>
                            <div class="saas-entity-card-badge">
                                <x-nb.badge :variant="$statusVariant">{{ strtoupper($plan->status) }}</x-nb.badge>
                            </div>
                        </div>

                        {{-- Card Content: Price, concise description, 4 key limits --}}
                        <div class="saas-entity-card-body">
                            <div>
                                @if ($plan->is_internal_plan)
                                    <div class="saas-entity-card-price">Internal <small>· Exempt</small></div>
                                @elseif ($plan->is_trial_plan)
                                    <div class="saas-entity-card-price">Gratis <small>/ {{ $plan->trial_days ?: 7 }} hari</small></div>
                                @elseif ($plan->status === 'draft' && (int) $plan->price_amount === 0)
                                    <div class="saas-entity-card-price text-muted fs-5">Harga Belum Diatur</div>
                                @else
                                    <div class="saas-entity-card-price">
                                        Rp {{ number_format((int) $plan->price_amount) }}
                                        <small>/{{ $plan->billing_cycle === 'annual' ? 'tahun' : 'bulan' }}</small>
                                    </div>
                                @endif
                            </div>

                            <p class="saas-entity-card-desc">
                                {{ $plan->description ?: ($plan->is_internal_plan ? 'Paket khusus Internal Workspace tanpa tagihan.' : 'Paket komersial dengan batas kuota dan fitur terkelola.') }}
                            </p>

                            <div class="saas-entity-card-specs">
                                <div class="saas-limit-pill">
                                    <span class="text-muted">Websites</span>
                                    <strong>{{ $plan->max_websites ?? 'Unlimited' }}</strong>
                                </div>
                                <div class="saas-limit-pill">
                                    <span class="text-muted">Users</span>
                                    <strong>{{ $plan->max_users ?? 'Unlimited' }}</strong>
                                </div>
                                <div class="saas-limit-pill">
                                    <span class="text-muted">Crawl / Bln</span>
                                    <strong>{{ $plan->max_crawls_per_month ?? 'Unlimited' }}</strong>
                                </div>
                                <div class="saas-limit-pill">
                                    <span class="text-muted">AI Credits</span>
                                    <strong>{{ $plan->ai_credits_monthly ?? 'Unlimited' }}</strong>
                                </div>
                            </div>
                        </div>

                        {{-- Card Footer: Subscriber count + Primary Edit + Overflow Menu --}}
                        <div class="saas-entity-card-footer">
                            <div class="saas-entity-card-footer-info text-truncate">
                                <strong>{{ $plan->active_subscriptions_count }}</strong> pelanggan · {{ count($enabledFeatures) }} fitur
                            </div>

                            <div class="saas-entity-card-actions">
                                <a href="{{ route('master-admin.plans.edit', $plan) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                                    <i class="bi bi-pencil-square" aria-hidden="true"></i>
                                    <span>Edit</span>
                                </a>

                                <x-nb.action-menu label="Aksi lainnya untuk {{ $plan->name }}">
                                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#planDetailModal{{ $plan->id }}">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                        <span>Lihat Detail Fitur</span>
                                    </button>

                                    <form method="POST" action="{{ route('master-admin.plans.duplicate', $plan) }}">
                                        @csrf
                                        <button type="submit" class="dropdown-item">
                                            <i class="bi bi-copy" aria-hidden="true"></i>
                                            <span>Duplikat Paket</span>
                                        </button>
                                    </form>

                                    @if (! $plan->is_internal_plan)
                                        <form method="POST" action="{{ route('master-admin.plans.toggle', $plan) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="dropdown-item">
                                                <i class="bi {{ $plan->status === 'active' ? 'bi-pause-circle' : 'bi-check-circle' }}" aria-hidden="true"></i>
                                                <span>{{ $plan->status === 'active' ? 'Nonaktifkan' : 'Aktifkan Paket' }}</span>
                                            </button>
                                        </form>

                                        @if ($plan->status !== 'archived')
                                            <div class="dropdown-divider my-1"></div>
                                            <form method="POST" action="{{ route('master-admin.plans.archive', $plan) }}" data-confirm="Arsipkan paket {{ $plan->name }}? Langganan perusahaan yang sedang berjalan tetap aman.">
                                                @csrf
                                                <button type="submit" class="dropdown-item text-danger">
                                                    <i class="bi bi-archive" aria-hidden="true"></i>
                                                    <span>Arsipkan</span>
                                                </button>
                                            </form>
                                        @endif
                                    @endif
                                </x-nb.action-menu>
                            </div>
                        </div>
                    </article>

                    {{-- Read-only Plan Detail Modal --}}
                    <x-nb.modal :id="'planDetailModal'.$plan->id" :title="'Detail Paket — '.$plan->name">
                        <dl class="saas-review-grid mb-3">
                            <div class="saas-review-item"><dt>Kode</dt><dd class="font-monospace">{{ $plan->code }}</dd></div>
                            <div class="saas-review-item"><dt>Status</dt><dd>{{ strtoupper($plan->status) }}</dd></div>
                            <div class="saas-review-item"><dt>Harga</dt><dd>{{ $plan->is_internal_plan ? 'Internal Exempt' : 'Rp '.number_format((int) $plan->price_amount).' / '.$plan->billing_cycle }}</dd></div>
                            <div class="saas-review-item"><dt>Trial</dt><dd>{{ (int) $plan->trial_days }} hari</dd></div>
                            <div class="saas-review-item"><dt>Retensi Data</dt><dd>{{ $plan->history_retention_days ? $plan->history_retention_days.' hari' : 'Default' }}</dd></div>
                            <div class="saas-review-item"><dt>Pelanggan Aktif</dt><dd>{{ $plan->active_subscriptions_count }} perusahaan</dd></div>
                        </dl>

                        <div class="border-top pt-3">
                            <div class="small fw-bold text-uppercase text-muted mb-2">Fitur yang Termasuk ({{ count($enabledFeatures) }})</div>
                            @if ($enabledFeatures === [])
                                <p class="small text-muted mb-0">Belum ada fitur khusus yang diaktifkan.</p>
                            @else
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach ($enabledFeatures as $fKey)
                                        <span class="nb-badge nb-badge-neutral">{{ $featureCatalog[$fKey] ?? ucfirst(str_replace('_', ' ', $fKey)) }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                            <button type="button" class="btn-nb btn-nb-outline btn-nb-sm" data-bs-dismiss="modal">Tutup</button>
                            <a href="{{ route('master-admin.plans.edit', $plan) }}" class="btn-nb btn-nb-primary btn-nb-sm">Edit dengan Wizard</a>
                        </div>
                    </x-nb.modal>
                @endforeach
            </div>
        @endif
    @else
        {{-- TAB 2: ADD-ONS CATALOG --}}
        @if ($addOns->isEmpty())
            <x-nb.state
                variant="empty"
                icon="bi-puzzle"
                title="Tidak ada add-on ditemukan"
                description="Buat add-on baru secara bertahap untuk menambah kapasitas website, user, crawl, atau AI credits."
            >
                <x-slot:actions>
                    <a href="{{ route('master-admin.add-ons.create') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i>
                        <span>Create Add-on</span>
                    </a>
                </x-slot:actions>
            </x-nb.state>
        @else
            <div class="saas-grid-cards">
                @foreach ($addOns as $addOn)
                    @php
                        $addOnVariant = match ($addOn->status) {
                            'active' => 'pass',
                            'draft' => 'warning',
                            default => 'neutral',
                        };
                    @endphp
                    <article class="saas-entity-card">
                        <div class="saas-entity-card-header">
                            <div class="saas-entity-card-title-group">
                                <h3 class="saas-entity-card-title">{{ $addOn->name }}</h3>
                                <div class="saas-entity-card-meta">{{ ucfirst($addOn->category) }} · <span class="font-monospace">{{ $addOn->entitlement_key ?: 'layanan' }}</span></div>
                            </div>
                            <div class="saas-entity-card-badge">
                                <x-nb.badge :variant="$addOnVariant">{{ strtoupper($addOn->status) }}</x-nb.badge>
                            </div>
                        </div>

                        <div class="saas-entity-card-body">
                            <div class="saas-entity-card-price">
                                Rp {{ number_format((int) $addOn->price_amount) }}
                                <small>/{{ $addOn->billing_cycle === 'annual' ? 'tahun' : ($addOn->billing_cycle === 'one_time' ? 'sekali' : 'bulan') }}</small>
                            </div>

                            <p class="saas-entity-card-desc">
                                {{ $addOn->description ?: 'Penambahan kapasitas dinamis untuk workspace perusahaan.' }}
                            </p>

                            <div class="saas-limit-pill">
                                <span class="text-muted">Nilai Tambahan per Unit</span>
                                <strong>+{{ $addOn->entitlement_increment ?? 1 }} {{ $addOn->entitlement_key ?: 'unit' }}</strong>
                            </div>
                        </div>

                        <div class="saas-entity-card-footer">
                            <div class="saas-entity-card-footer-info text-truncate">
                                <strong>{{ $addOn->active_tenants_count }}</strong> tenant menggunakan
                            </div>

                            <div class="saas-entity-card-actions">
                                <a href="{{ route('master-admin.add-ons.edit', $addOn) }}" class="btn-nb btn-nb-outline btn-nb-sm">
                                    <i class="bi bi-pencil-square" aria-hidden="true"></i>
                                    <span>Edit</span>
                                </a>

                                <x-nb.action-menu label="Aksi lainnya untuk {{ $addOn->name }}">
                                    <form method="POST" action="{{ route('master-admin.add-ons.duplicate', $addOn) }}">
                                        @csrf
                                        <button type="submit" class="dropdown-item">
                                            <i class="bi bi-copy" aria-hidden="true"></i>
                                            <span>Duplikat Add-on</span>
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('master-admin.add-ons.toggle', $addOn) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="dropdown-item">
                                            <i class="bi {{ $addOn->status === 'active' ? 'bi-pause-circle' : 'bi-check-circle' }}" aria-hidden="true"></i>
                                            <span>{{ $addOn->status === 'active' ? 'Nonaktifkan' : 'Aktifkan Add-on' }}</span>
                                        </button>
                                    </form>
                                    @if ($addOn->status !== 'archived')
                                        <div class="dropdown-divider my-1"></div>
                                        <form method="POST" action="{{ route('master-admin.add-ons.archive', $addOn) }}" data-confirm="Arsipkan add-on {{ $addOn->name }}?">
                                            @csrf
                                            <button type="submit" class="dropdown-item text-danger">
                                                <i class="bi bi-archive" aria-hidden="true"></i>
                                                <span>Arsipkan</span>
                                            </button>
                                        </form>
                                    @endif
                                </x-nb.action-menu>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    @endif
@endsection
