<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Master Admin') — {{ config('app.name', 'SEO TRACKER') }} Master Admin</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a href="#main-content" class="nb-skip-link">Lewati ke konten utama</a>

    <div class="nb-shell">
        <aside class="nb-sidebar" aria-label="Navigasi Master Admin">
            <a href="{{ route('master-admin.dashboard') }}" class="nb-sidebar-brand">
                <x-nb.brand-logo size="md" />
                <div class="min-w-0">
                    <div class="nb-brand-title">SEO TRACKER</div>
                    <div class="nb-brand-subtitle">MASTER ADMIN PANEL</div>
                </div>
            </a>

            <div class="nb-sidebar-scroll" id="nbMasterSidebarScroll">
                <nav class="nb-nav" aria-label="Menu Platform">
                    <div class="nb-nav-section-label">Overview</div>
                    <a href="{{ route('master-admin.dashboard') }}"
                       class="nb-nav-link {{ request()->routeIs('master-admin.dashboard') ? 'is-active' : '' }}"
                       @if(request()->routeIs('master-admin.dashboard')) aria-current="page" @endif>
                        <i class="bi bi-speedometer2" aria-hidden="true"></i>
                        <span class="nb-sidebar-text">Platform Dashboard</span>
                    </a>

                    <div class="nb-nav-section-label">Companies</div>
                    <a href="{{ route('master-admin.companies.index') }}"
                       class="nb-nav-link {{ request()->routeIs('master-admin.companies.*') ? 'is-active' : '' }}"
                       @if(request()->routeIs('master-admin.companies.*')) aria-current="page" @endif>
                        <i class="bi bi-buildings" aria-hidden="true"></i>
                        <span class="nb-sidebar-text">Company Directory</span>
                    </a>

                    <div class="nb-nav-section-label">Subscriptions</div>
                    <a href="{{ route('master-admin.plans.index') }}"
                       class="nb-nav-link {{ request()->routeIs('master-admin.plans.*') ? 'is-active' : '' }}"
                       @if(request()->routeIs('master-admin.plans.*')) aria-current="page" @endif>
                        <i class="bi bi-layers" aria-hidden="true"></i>
                        <span class="nb-sidebar-text">Plans &amp; Add-ons</span>
                    </a>
                    <a href="{{ route('master-admin.billing.index') }}"
                       class="nb-nav-link {{ request()->routeIs('master-admin.billing.*') ? 'is-active' : '' }}"
                       @if(request()->routeIs('master-admin.billing.*')) aria-current="page" @endif>
                        <i class="bi bi-receipt-cutoff" aria-hidden="true"></i>
                        <span class="nb-sidebar-text">Billing &amp; Invoices</span>
                    </a>

                    <div class="nb-nav-section-label">Platform Configuration</div>
                    <a href="{{ route('master-admin.email-provider.index') }}"
                       class="nb-nav-link {{ request()->routeIs('master-admin.email-provider.*') ? 'is-active' : '' }}"
                       @if(request()->routeIs('master-admin.email-provider.*')) aria-current="page" @endif>
                        <i class="bi bi-envelope-at" aria-hidden="true"></i>
                        <span class="nb-sidebar-text">Email Provider</span>
                    </a>
                    <a href="{{ route('settings.edit') }}" class="nb-nav-link">
                        <i class="bi bi-sliders" aria-hidden="true"></i>
                        <span class="nb-sidebar-text">Global Settings</span>
                    </a>

                    <div class="nb-nav-section-label">System</div>
                    <a href="{{ route('master-admin.audit-logs.index') }}"
                       class="nb-nav-link {{ request()->routeIs('master-admin.audit-logs.*') ? 'is-active' : '' }}"
                       @if(request()->routeIs('master-admin.audit-logs.*')) aria-current="page" @endif>
                        <i class="bi bi-journal-text" aria-hidden="true"></i>
                        <span class="nb-sidebar-text">Platform Audit Logs</span>
                    </a>
                    <a href="{{ route('operations.index') }}" class="nb-nav-link">
                        <i class="bi bi-cpu" aria-hidden="true"></i>
                        <span class="nb-sidebar-text">Queue &amp; Operations</span>
                    </a>
                    <a href="{{ route('dashboard') }}" class="nb-nav-link mt-2">
                        <i class="bi bi-arrow-left-circle" aria-hidden="true"></i>
                        <span class="nb-sidebar-text">Ke Customer Workspace</span>
                    </a>
                </nav>
            </div>
        </aside>

        <div class="nb-main-wrapper">
            <header class="nb-topbar">
                <a href="{{ route('master-admin.dashboard') }}" class="nb-mobile-brand" aria-label="Master Admin SEO TRACKER">
                    <x-nb.brand-logo size="sm" />
                    <span class="nb-mobile-brand-name">SEO TRACKER</span>
                </a>

                <div class="nb-topbar-left">
                    <x-nb.badge variant="warning">Master Admin</x-nb.badge>
                    <span class="fw-bold small d-none d-md-inline">@yield('page_title', 'Platform Control')</span>
                </div>

                <div class="nb-topbar-right">
                    <a href="{{ route('dashboard') }}" class="btn-nb btn-nb-sm d-none d-md-inline-flex">
                        <i class="bi bi-window" aria-hidden="true"></i>
                        <span>Workspace</span>
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="m-0">
                        @csrf
                        <button type="submit" class="btn-nb btn-nb-sm">
                            <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                            <span class="d-none d-sm-inline">Keluar</span>
                        </button>
                    </form>
                </div>
            </header>

            <main id="main-content" class="nb-content" tabindex="-1">
                <div class="nb-content-inner">
                    @include('partials.alerts')
                    @yield('content')
                </div>
            </main>
        </div>
    </div>

    <nav class="nb-bottom-nav" aria-label="Navigasi Mobile Master Admin">
        <a href="{{ route('master-admin.dashboard') }}" class="nb-bottom-nav-item {{ request()->routeIs('master-admin.dashboard') ? 'is-active' : '' }}">
            <i class="bi bi-speedometer2" aria-hidden="true"></i>
            <span>Overview</span>
        </a>
        <a href="{{ route('master-admin.companies.index') }}" class="nb-bottom-nav-item {{ request()->routeIs('master-admin.companies.*') ? 'is-active' : '' }}">
            <i class="bi bi-buildings" aria-hidden="true"></i>
            <span>Companies</span>
        </a>
        <a href="{{ route('master-admin.plans.index') }}" class="nb-bottom-nav-item {{ request()->routeIs('master-admin.plans.*') ? 'is-active' : '' }}">
            <i class="bi bi-layers" aria-hidden="true"></i>
            <span>Plans</span>
        </a>
        <a href="{{ route('master-admin.email-provider.index') }}" class="nb-bottom-nav-item {{ request()->routeIs('master-admin.email-provider.*') ? 'is-active' : '' }}">
            <i class="bi bi-envelope-at" aria-hidden="true"></i>
            <span>Email</span>
        </a>
        <a href="{{ route('dashboard') }}" class="nb-bottom-nav-item">
            <i class="bi bi-window" aria-hidden="true"></i>
            <span>App</span>
        </a>
    </nav>

    @stack('scripts')
</body>
</html>
