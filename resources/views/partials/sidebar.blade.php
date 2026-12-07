@php
    $currentUser = auth()->user();
    $isAdmin = $currentUser?->isAdmin() ?? false;
@endphp

<aside id="nbSidebar" class="nb-sidebar" aria-label="Navigasi utama">
    <div class="d-flex align-items-center justify-content-between pe-2">
        <a href="{{ route('dashboard') }}" class="nb-sidebar-brand flex-grow-1">
            <span class="nb-brand-mark" aria-hidden="true">ST</span>
            <span>
                <span class="d-block nb-brand-title">{{ config('app.name', 'SEO TRACKER') }}</span>
                <span class="d-block nb-brand-subtitle">GSC &amp; Article SEO Audit</span>
            </span>
        </a>
        <button
            type="button"
            id="nbSidebarClose"
            class="btn-nb btn-nb-sm d-lg-none me-1"
            aria-label="Tutup menu navigasi"
        >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>

    <nav class="nb-nav-section" aria-label="Menu Monitoring">
        <p class="nb-nav-heading">Monitoring</p>
        <ul class="nb-nav-list">
            <li>
                <a
                    href="{{ route('dashboard') }}"
                    class="nb-nav-link {{ request()->routeIs('dashboard') ? 'is-active' : '' }}"
                    @if(request()->routeIs('dashboard')) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-grid-1x2-fill" aria-hidden="true"></i>
                        <span>Dashboard</span>
                    </span>
                </a>
            </li>
            <li>
                <a
                    href="{{ route('articles.index') }}"
                    class="nb-nav-link {{ request()->routeIs('articles.*') ? 'is-active' : '' }}"
                    @if(request()->routeIs('articles.*')) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                        <span>Articles</span>
                    </span>
                </a>
            </li>
            <li>
                <a
                    href="{{ route('audits.index') }}"
                    class="nb-nav-link {{ request()->routeIs('audits.*') ? 'is-active' : '' }}"
                    @if(request()->routeIs('audits.*')) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span>SEO Checker</span>
                    </span>
                </a>
            </li>
            <li>
                <a
                    href="{{ route('performance.index') }}"
                    class="nb-nav-link {{ request()->routeIs('performance.*') || request()->routeIs('google.sync-runs.*') ? 'is-active' : '' }}"
                    @if(request()->routeIs('performance.*') || request()->routeIs('google.sync-runs.*')) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>
                        <span>GSC Performance</span>
                    </span>
                </a>
            </li>
            <li>
                <a
                    href="{{ route('seo-issues.index') }}"
                    class="nb-nav-link {{ request()->routeIs('seo-issues.*') ? 'is-active' : '' }}"
                    @if(request()->routeIs('seo-issues.*')) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                        <span>SEO Issues</span>
                    </span>
                </a>
            </li>
            <li>
                <a
                    href="{{ route('audits.compare') }}"
                    class="nb-nav-link {{ request()->routeIs('audits.compare') ? 'is-active' : '' }}"
                    @if(request()->routeIs('audits.compare')) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-clock-history" aria-hidden="true"></i>
                        <span>Audit History</span>
                    </span>
                </a>
            </li>
            <li>
                <a
                    href="{{ route('reports.index') }}"
                    class="nb-nav-link {{ request()->routeIs('reports.*') ? 'is-active' : '' }}"
                    @if(request()->routeIs('reports.*')) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i>
                        <span>Reports</span>
                    </span>
                </a>
            </li>
        </ul>
    </nav>

    <nav class="nb-nav-section" aria-label="Menu Management">
        <p class="nb-nav-heading">Management</p>
        <ul class="nb-nav-list">
            @if($isAdmin)
                <li>
                    <a
                        href="{{ route('google.connection.show') }}"
                        class="nb-nav-link {{ request()->routeIs('google.connection.*') || request()->routeIs('google.oauth.*') || request()->routeIs('google.properties.*') ? 'is-active' : '' }}"
                        @if(request()->routeIs('google.connection.*') || request()->routeIs('google.oauth.*') || request()->routeIs('google.properties.*')) aria-current="page" @endif
                    >
                        <span class="nb-nav-link-left">
                            <i class="bi bi-google" aria-hidden="true"></i>
                            <span>Google Connection</span>
                        </span>
                    </a>
                </li>
                <li>
                    <a
                        href="{{ route('users.index') }}"
                        class="nb-nav-link {{ request()->routeIs('users.*') ? 'is-active' : '' }}"
                        @if(request()->routeIs('users.*')) aria-current="page" @endif
                    >
                        <span class="nb-nav-link-left">
                            <i class="bi bi-people" aria-hidden="true"></i>
                            <span>User Management</span>
                        </span>
                    </a>
                </li>
                <li>
                    <a
                        href="{{ route('settings.edit') }}"
                        class="nb-nav-link {{ request()->routeIs('settings.*') ? 'is-active' : '' }}"
                        @if(request()->routeIs('settings.*')) aria-current="page" @endif
                    >
                        <span class="nb-nav-link-left">
                            <i class="bi bi-sliders" aria-hidden="true"></i>
                            <span>Settings</span>
                        </span>
                    </a>
                </li>
                <li>
                    <a
                        href="{{ route('operations.index') }}"
                        class="nb-nav-link {{ request()->routeIs('operations.*') ? 'is-active' : '' }}"
                        @if(request()->routeIs('operations.*')) aria-current="page" @endif
                    >
                        <span class="nb-nav-link-left">
                            <i class="bi bi-activity" aria-hidden="true"></i>
                            <span>Operations</span>
                        </span>
                    </a>
                </li>
            @endif
            <li>
                <a
                    href="{{ route('profile.show') }}"
                    class="nb-nav-link {{ request()->routeIs('profile.*') ? 'is-active' : '' }}"
                    @if(request()->routeIs('profile.*')) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-person-badge" aria-hidden="true"></i>
                        <span>Profil Saya</span>
                    </span>
                </a>
            </li>
        </ul>
    </nav>

    <div class="nb-sidebar-footer">
        <div class="fw-bold mb-1">Sistem Internal</div>
        <div class="text-muted">
            Zona waktu UI: <span class="fw-semibold text-dark">{{ config('app.timezone') }}</span>
        </div>
        @if(config('seo.demo_mode'))
            <div class="mt-2">
                <span class="nb-badge nb-badge-warning">
                    <i class="bi bi-cone-striped" aria-hidden="true"></i>
                    DEMO MODE
                </span>
            </div>
        @endif
    </div>
</aside>
