@php
    $currentUser = auth()->user();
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
        <span class="nb-badge nb-badge-neutral d-none d-md-inline-flex" title="Integrasi Google Search Console dikonfigurasi pada PHASE 8">
            <i class="bi bi-plug" aria-hidden="true"></i>
            <span>GSC: Belum Terhubung</span>
        </span>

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
                            <span class="nb-badge nb-badge-primary">
                                {{ $currentUser->role?->label() ?? 'User' }}
                            </span>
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
