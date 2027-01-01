@php
    $currentUser = auth()->user();
    $gscBadge = $gscTopbarStatus ?? [
        'connected' => false,
        'label' => 'GSC: Belum Terhubung',
        'variant' => 'neutral',
        'icon' => 'bi-plug',
        'property_url' => null,
    ];
@endphp

<header class="nb-topbar">
    {{-- Mobile & Tablet Header (<= 1024px): Drawer Menu Button + Brand Logo --}}
    <div class="nb-topbar-mobile align-items-center justify-content-between w-100 gap-2">
        <button
            type="button"
            class="nb-drawer-trigger"
            data-drawer-open="nbSidebar"
            aria-controls="nbSidebar"
            aria-expanded="false"
            aria-label="Buka menu navigasi"
        >
            <i class="bi bi-list" aria-hidden="true"></i>
        </button>

        <a
            href="{{ route('dashboard') }}"
            class="nb-mobile-brand"
            aria-label="{{ config('app.name', 'SEO TRACKER') }} — Dashboard"
        >
            <x-nb.brand-logo size="sm" />
            <span class="nb-mobile-brand-title">{{ config('app.name', 'SEO TRACKER') }}</span>
        </a>

        <span class="nb-topbar-mobile-spacer" aria-hidden="true"></span>
    </div>

    {{-- Desktop Header (>= 1025px) --}}
    <div class="nb-topbar-desktop align-items-center justify-content-between gap-3 w-100 min-w-0">
        <div class="nb-topbar-left">
            <button
                type="button"
                id="nbSidebarCollapse"
                class="btn-nb btn-nb-sm"
                aria-controls="nbSidebar"
                aria-expanded="true"
                aria-label="Ringkas atau lebarkan sidebar"
                title="Ringkas / Lebarkan Sidebar"
            >
                <i class="bi bi-layout-sidebar-inset" aria-hidden="true"></i>
            </button>

            <div class="min-w-0">
                <nav aria-label="Breadcrumb">
                    <p class="nb-breadcrumb text-truncate">
                        @yield('breadcrumb', 'SEO TRACKER / Dashboard')
                    </p>
                </nav>
                <h1 class="nb-page-title text-truncate">@yield('page_title', 'Dashboard')</h1>
            </div>
        </div>

        <div class="nb-topbar-right">
            @if (isset($accessibleCompanies) && $accessibleCompanies->count() > 1)
                <form method="POST" action="{{ route('company.switch') }}" class="d-flex align-items-center mb-0">
                    @csrf
                    <label for="nbGlobalCompanySelect" class="visually-hidden">Pilih Workspace Perusahaan</label>
                    <select
                        id="nbGlobalCompanySelect"
                        name="company_id"
                        class="form-select form-select-sm nb-input"
                        style="max-width: 185px;"
                        data-auto-submit
                        aria-label="Pilih workspace perusahaan"
                    >
                        @foreach ($accessibleCompanies as $comp)
                            <option value="{{ $comp->id }}" @selected(isset($activeCompany) && $activeCompany?->id === $comp->id)>
                                {{ $comp->name }}
                            </option>
                        @endforeach
                    </select>
                </form>
            @elseif (isset($activeCompany) && $activeCompany)
                <x-nb.badge variant="info" icon="bi-building" title="Workspace perusahaan aktif">
                    {{ $activeCompany->name }}
                </x-nb.badge>
            @endif

            @if ($currentUser?->isMasterAdmin())
                <a href="{{ route('master-admin.dashboard') }}" class="btn-nb btn-nb-sm btn-nb-primary flex-shrink-0">
                    <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                    <span>Master Admin</span>
                </a>
            @endif

            @if (! request()->routeIs('dashboard') && isset($topbarWebsites) && $topbarWebsites->count() > 1)
                <form method="POST" action="{{ route('websites.switch') }}" class="d-flex align-items-center mb-0">
                    @csrf
                    <label for="nbGlobalWebsiteSelect" class="visually-hidden">Pilih Website Aktif</label>
                    <select
                        id="nbGlobalWebsiteSelect"
                        name="website_id"
                        class="form-select form-select-sm nb-input"
                        style="max-width: 190px;"
                        data-auto-submit
                        aria-label="Pilih website aktif"
                    >
                        @foreach ($topbarWebsites as $site)
                            <option value="{{ $site->id }}" @selected(isset($topbarActiveWebsite) && $topbarActiveWebsite?->id === $site->id)>
                                {{ $site->name }}
                            </option>
                        @endforeach
                    </select>
                </form>
            @endif

            @if (! empty($maintenanceStatus['enabled']))
                <a href="{{ route('settings.edit') }}" class="text-decoration-none flex-shrink-0">
                    <x-nb.badge variant="warning" icon="bi-tools" title="Maintenance Mode aktif — hanya Admin yang dapat mengakses">
                        Maintenance Aktif
                    </x-nb.badge>
                </a>
            @endif

            @unless (request()->routeIs('dashboard'))
                <x-nb.badge
                    :variant="$gscBadge['variant']"
                    :icon="$gscBadge['icon']"
                    :title="$gscBadge['property_url'] ? 'Properti aktif: '.$gscBadge['property_url'] : 'Status koneksi Google Search Console'"
                >
                    {{ $gscBadge['label'] }}
                </x-nb.badge>
            @endunless

            @if($currentUser)
                <div class="dropdown">
                    <button
                        class="btn-nb btn-nb-sm dropdown-toggle"
                        type="button"
                        id="nbUserMenu"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                    >
                        <i class="bi bi-person-circle" aria-hidden="true"></i>
                        <span class="nb-user-name-label">{{ $currentUser->name }}</span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end nb-dropdown" aria-labelledby="nbUserMenu">
                        <li class="px-2 py-2 border-bottom border-dark mb-1">
                            <div class="fw-bold small">{{ $currentUser->name }}</div>
                            <div class="text-muted small text-truncate">{{ $currentUser->email }}</div>
                            <div class="mt-1">
                                <x-nb.badge variant="primary" icon="bi-shield-check">
                                    {{ isset($activeCompanyRole) && $activeCompanyRole ? $activeCompanyRole->label() : ($currentUser->role?->label() ?? 'User') }}
                                </x-nb.badge>
                            </div>
                        </li>
                        @if ($currentUser->isMasterAdmin())
                            <li>
                                <a class="dropdown-item fw-bold" href="{{ route('master-admin.dashboard') }}">
                                    <i class="bi bi-shield-lock-fill me-2" aria-hidden="true"></i>
                                    Master Admin Panel
                                </a>
                            </li>
                        @endif
                        @if (! $currentUser->isAdmin() && ($isActiveCompanyAdmin ?? false))
                            <li>
                                <a class="dropdown-item" href="{{ route('company.team.index') }}">
                                    <i class="bi bi-people me-2" aria-hidden="true"></i>
                                    Team Members
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="{{ route('company.subscription.index') }}">
                                    <i class="bi bi-credit-card-2-front me-2" aria-hidden="true"></i>
                                    My Subscription
                                </a>
                            </li>
                        @endif
                        <li>
                            <a class="dropdown-item" href="{{ route('profile.show') }}">
                                <i class="bi bi-person-badge me-2" aria-hidden="true"></i>
                                Profil &amp; Keamanan
                            </a>
                        </li>
                        <li><hr class="dropdown-divider border-dark"></li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item text-danger fw-bold">
                                    <i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>
                                    Keluar
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            @endif
        </div>
    </div>
</header>
