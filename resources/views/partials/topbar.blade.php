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
    <div class="nb-topbar-left">
        <button
            type="button"
            id="nbSidebarToggle"
            class="btn-nb btn-nb-sm d-lg-none"
            aria-controls="nbSidebar"
            aria-expanded="false"
            aria-label="Buka menu navigasi"
        >
            <i class="bi bi-list fs-6" aria-hidden="true"></i>
        </button>

        <button
            type="button"
            id="nbSidebarCollapse"
            class="btn-nb btn-nb-sm d-none d-lg-inline-flex"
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
        @if (! empty($maintenanceStatus['enabled']))
            <a href="{{ route('settings.edit') }}" class="text-decoration-none flex-shrink-0">
                <x-nb.badge variant="warning" icon="bi-tools" title="Maintenance Mode aktif — hanya Admin yang dapat mengakses">
                    <span class="d-none d-sm-inline">Maintenance Aktif</span>
                    <span class="d-sm-none">503</span>
                </x-nb.badge>
            </a>
        @endif

        <x-nb.badge
            :variant="$gscBadge['variant']"
            :icon="$gscBadge['icon']"
            class="d-none d-md-inline-flex"
            :title="$gscBadge['property_url'] ? 'Properti aktif: '.$gscBadge['property_url'] : 'Status koneksi Google Search Console'"
        >
            {{ $gscBadge['label'] }}
        </x-nb.badge>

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
                    <span class="d-none d-sm-inline">{{ $currentUser->name }}</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end nb-dropdown" aria-labelledby="nbUserMenu">
                    <li class="px-2 py-2 border-bottom border-dark mb-1">
                        <div class="fw-bold small">{{ $currentUser->name }}</div>
                        <div class="text-muted small text-truncate">{{ $currentUser->email }}</div>
                        <div class="mt-1">
                            <x-nb.badge variant="primary" icon="bi-shield-check">
                                {{ $currentUser->role?->label() ?? 'User' }}
                            </x-nb.badge>
                        </div>
                    </li>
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
</header>
