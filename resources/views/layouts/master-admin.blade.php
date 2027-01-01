<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Master Admin Console') — {{ config('app.name', 'SEO TRACKER') }} Platform</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ma-body">
    <a href="#main-content" class="nb-skip-link">Lewati ke konten utama</a>

    <div class="nb-shell ma-shell">
        <aside id="nbMasterSidebar" class="nb-sidebar ma-sidebar" data-drawer-panel aria-label="Navigasi Master Admin Console">
            <div class="nb-sidebar-header ma-sidebar-header">
                <a href="{{ route('master-admin.dashboard') }}" class="nb-sidebar-brand flex-grow-1">
                    <x-nb.brand-logo size="md" />
                    <span class="min-w-0">
                        <span class="d-block nb-brand-title text-truncate">{{ config('app.name', 'SEO TRACKER') }}</span>
                        <span class="d-block ma-console-tag text-truncate">MASTER ADMIN CONSOLE</span>
                    </span>
                </a>
                <button
                    type="button"
                    class="nb-drawer-close ma-drawer-close"
                    data-drawer-close
                    aria-label="Tutup menu Master Admin"
                >
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>

            @php $maUser = auth()->user(); @endphp
            <div id="nbMasterSidebarScroll" class="nb-sidebar-scroll" data-sidebar-scroll>
                <nav class="nb-nav-section" aria-label="Platform Overview">
                    <p class="nb-nav-heading">Platform Overview</p>
                    <ul class="nb-nav-list">
                        <li>
                            <a href="{{ route('master-admin.dashboard') }}"
                               class="nb-nav-link {{ request()->routeIs('master-admin.dashboard') ? 'is-active' : '' }}"
                               @if(request()->routeIs('master-admin.dashboard')) aria-current="page" @endif>
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-speedometer2" aria-hidden="true"></i>
                                    <span>Dashboard</span>
                                </span>
                            </a>
                        </li>
                    </ul>
                </nav>

                @if ($maUser?->hasPlatformCapability('manage_companies') || $maUser?->hasPlatformCapability('manage_users'))
                <nav class="nb-nav-section" aria-label="Customers">
                    <p class="nb-nav-heading">Customers</p>
                    <ul class="nb-nav-list">
                        @if ($maUser->hasPlatformCapability('manage_companies'))
                            <li>
                                <a href="{{ route('master-admin.companies.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.companies.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.companies.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-buildings" aria-hidden="true"></i>
                                        <span>Companies</span>
                                    </span>
                                </a>
                            </li>
                            <li>
                                <a href="{{ route('master-admin.disputes.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.disputes.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.disputes.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
                                        <span>Verification &amp; Disputes</span>
                                    </span>
                                </a>
                            </li>
                        @endif
                        @if ($maUser->hasPlatformCapability('manage_users'))
                            <li>
                                <a href="{{ route('master-admin.directory.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.directory.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.directory.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-people" aria-hidden="true"></i>
                                        <span>Users &amp; Domains</span>
                                    </span>
                                </a>
                            </li>
                            <li>
                                <a href="{{ route('master-admin.internal-workspace.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.internal-workspace.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.internal-workspace.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-building-lock" aria-hidden="true"></i>
                                        <span>Internal Workspace</span>
                                    </span>
                                </a>
                            </li>
                        @endif
                    </ul>
                </nav>
                @endif

                @if ($maUser?->hasPlatformCapability('manage_pricing') || $maUser?->hasPlatformCapability('manage_billing'))
                <nav class="nb-nav-section" aria-label="Commercial">
                    <p class="nb-nav-heading">Commercial</p>
                    <ul class="nb-nav-list">
                        @if ($maUser->hasPlatformCapability('manage_pricing'))
                            <li>
                                <a href="{{ route('master-admin.plans.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.plans.*', 'master-admin.add-ons.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.plans.*', 'master-admin.add-ons.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-layers" aria-hidden="true"></i>
                                        <span>Plans &amp; Add-ons</span>
                                    </span>
                                </a>
                            </li>
                        @endif
                        @if ($maUser->hasPlatformCapability('manage_billing'))
                            <li>
                                <a href="{{ route('master-admin.billing.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.billing.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.billing.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-receipt-cutoff" aria-hidden="true"></i>
                                        <span>Billing &amp; Invoices</span>
                                    </span>
                                </a>
                            </li>
                        @endif
                    </ul>
                </nav>
                @endif

                @if ($maUser?->hasPlatformCapability('manage_support') || $maUser?->hasPlatformCapability('leads'))
                <nav class="nb-nav-section" aria-label="Customer Operations">
                    <p class="nb-nav-heading">Customer Operations</p>
                    <ul class="nb-nav-list">
                        @if ($maUser->hasPlatformCapability('leads'))
                            <li>
                                <a href="{{ route('master-admin.leads.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.leads.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.leads.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-person-lines-fill" aria-hidden="true"></i>
                                        <span>Customer Leads</span>
                                    </span>
                                </a>
                            </li>
                        @endif
                        @if ($maUser->hasPlatformCapability('manage_support'))
                            <li>
                                <a href="{{ route('master-admin.tickets.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.tickets.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.tickets.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-life-preserver" aria-hidden="true"></i>
                                        <span>Support Tickets</span>
                                    </span>
                                </a>
                            </li>
                        @endif
                    </ul>
                </nav>
                @endif

                @if ($maUser?->hasPlatformCapability('manage_integrations'))
                <nav class="nb-nav-section" aria-label="Integrations">
                    <p class="nb-nav-heading">Integrations</p>
                    <ul class="nb-nav-list">
                        <li>
                            <a href="{{ route('master-admin.google-integration.index') }}"
                               class="nb-nav-link {{ request()->routeIs('master-admin.google-integration.*') ? 'is-active' : '' }}"
                               @if(request()->routeIs('master-admin.google-integration.*')) aria-current="page" @endif>
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-google" aria-hidden="true"></i>
                                    <span>Google Integration</span>
                                </span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('master-admin.serp-provider.index') }}"
                               class="nb-nav-link {{ request()->routeIs('master-admin.serp-provider.*') ? 'is-active' : '' }}"
                               @if(request()->routeIs('master-admin.serp-provider.*')) aria-current="page" @endif>
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-binoculars" aria-hidden="true"></i>
                                    <span>SERP &amp; Free Discovery</span>
                                </span>
                            </a>
                        </li>
                        <li>
                            <a href="{{ route('master-admin.email-provider.index') }}"
                               class="nb-nav-link {{ request()->routeIs('master-admin.email-provider.*') ? 'is-active' : '' }}"
                               @if(request()->routeIs('master-admin.email-provider.*')) aria-current="page" @endif>
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-envelope-at" aria-hidden="true"></i>
                                    <span>Email Configuration</span>
                                </span>
                            </a>
                        </li>
                    </ul>
                </nav>
                @endif

                <nav class="nb-nav-section" aria-label="Platform Operations">
                    <p class="nb-nav-heading">Platform Operations</p>
                    <ul class="nb-nav-list">
                        @if ($maUser?->hasPlatformCapability('view_system_health'))
                            <li>
                                <a href="{{ route('master-admin.system.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.system.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.system.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-heart-pulse" aria-hidden="true"></i>
                                        <span>System Health</span>
                                    </span>
                                </a>
                            </li>
                        @endif
                        @if ($maUser?->hasPlatformCapability('manage_security'))
                            <li>
                                <a href="{{ route('master-admin.abuse.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.abuse.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.abuse.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-shield-fill-exclamation" aria-hidden="true"></i>
                                        <span>Trial &amp; IP Anti-Abuse</span>
                                    </span>
                                </a>
                            </li>
                            <li>
                                <a href="{{ route('master-admin.audit-logs.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.audit-logs.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.audit-logs.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-journal-text" aria-hidden="true"></i>
                                        <span>Audit Logs</span>
                                    </span>
                                </a>
                            </li>
                        @endif
                        @if ($maUser?->hasPlatformCapability('manage_platform_settings'))
                            <li>
                                <a href="{{ route('master-admin.platform.index') }}"
                                   class="nb-nav-link {{ request()->routeIs('master-admin.platform.*') ? 'is-active' : '' }}"
                                   @if(request()->routeIs('master-admin.platform.*')) aria-current="page" @endif>
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-sliders" aria-hidden="true"></i>
                                        <span>Platform Settings</span>
                                    </span>
                                </a>
                            </li>
                        @endif
                        <li>
                            <a href="{{ route('master-admin.account.index') }}"
                               class="nb-nav-link {{ request()->routeIs('master-admin.account.*') ? 'is-active' : '' }}"
                               @if(request()->routeIs('master-admin.account.*')) aria-current="page" @endif>
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-shield-lock" aria-hidden="true"></i>
                                    <span>Account &amp; MFA</span>
                                </span>
                            </a>
                        </li>
                    </ul>
                </nav>
            </div>

            <div class="nb-sidebar-footer ma-sidebar-footer">
                <div class="small fw-semibold text-truncate">{{ auth()->user()?->name }}</div>
                <div class="small ma-muted text-truncate">Platform Owner · {{ config('app.timezone') }}</div>
            </div>
        </aside>

        <div id="nbMasterSidebarBackdrop" class="nb-drawer-backdrop" data-drawer-backdrop aria-hidden="true"></div>

        <div class="nb-main-wrapper">
            <header class="nb-topbar ma-topbar">
                {{-- Mobile & Tablet Header (<= 1024px): Drawer Menu + Brand --}}
                <div class="nb-topbar-mobile align-items-center justify-content-between w-100 gap-2">
                    <button
                        type="button"
                        class="nb-drawer-trigger"
                        data-drawer-open="nbMasterSidebar"
                        aria-controls="nbMasterSidebar"
                        aria-expanded="false"
                        aria-label="Buka menu Master Admin"
                    >
                        <i class="bi bi-list" aria-hidden="true"></i>
                    </button>

                    <a href="{{ route('master-admin.dashboard') }}" class="nb-mobile-brand" aria-label="Master Admin Console">
                        <x-nb.brand-logo size="sm" />
                        <span class="nb-mobile-brand-title">{{ config('app.name', 'SEO TRACKER') }}</span>
                    </a>

                    <span class="nb-topbar-mobile-spacer" aria-hidden="true"></span>
                </div>

                {{-- Desktop Header (>= 1025px) --}}
                <div class="nb-topbar-desktop align-items-center justify-content-between gap-3 w-100 min-w-0">
                    <div class="nb-topbar-left">
                        <span class="ma-pill-badge">
                            <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                            Platform Console
                        </span>
                        <div class="min-w-0">
                            <h1 class="nb-page-title text-truncate mb-0">@yield('page_title', 'Master Admin Console')</h1>
                        </div>
                    </div>

                    <div class="nb-topbar-right">
                        <a href="{{ route('master-admin.account.index') }}" class="btn-nb btn-nb-sm">
                            <i class="bi bi-person-circle" aria-hidden="true"></i>
                            <span>{{ auth()->user()?->name }}</span>
                        </a>
                        <form method="POST" action="{{ route('logout') }}" class="m-0">
                            @csrf
                            <button type="submit" class="btn-nb btn-nb-sm">
                                <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                                <span>Keluar</span>
                            </button>
                        </form>
                    </div>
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

    {{-- Dedicated Master Admin Mobile Bottom Navigation --}}
    <nav class="nb-mobile-nav ma-mobile-nav d-lg-none" aria-label="Navigasi Mobile Master Admin">
        <a href="{{ route('master-admin.dashboard') }}" class="nb-mobile-nav-item {{ request()->routeIs('master-admin.dashboard') ? 'is-active' : '' }}">
            <i class="bi bi-speedometer2" aria-hidden="true"></i>
            <span>Overview</span>
        </a>
        <a href="{{ route('master-admin.companies.index') }}" class="nb-mobile-nav-item {{ request()->routeIs('master-admin.companies.*') ? 'is-active' : '' }}">
            <i class="bi bi-buildings" aria-hidden="true"></i>
            <span>Companies</span>
        </a>
        <a href="{{ route('master-admin.plans.index') }}" class="nb-mobile-nav-item {{ request()->routeIs('master-admin.plans.*', 'master-admin.billing.*') ? 'is-active' : '' }}">
            <i class="bi bi-layers" aria-hidden="true"></i>
            <span>Plans</span>
        </a>
        <a href="{{ route('master-admin.system.index') }}" class="nb-mobile-nav-item {{ request()->routeIs('master-admin.system.*', 'master-admin.audit-logs.*') ? 'is-active' : '' }}">
            <i class="bi bi-heart-pulse" aria-hidden="true"></i>
            <span>System</span>
        </a>
        <button type="button" class="nb-mobile-nav-item" data-sheet-open="maMobileMoreSheet" aria-haspopup="dialog" aria-controls="maMobileMoreSheet" aria-expanded="false">
            <i class="bi bi-grid-fill" aria-hidden="true"></i>
            <span>More</span>
        </button>
    </nav>

    <div id="nbSheetBackdrop" class="nb-sheet-backdrop d-lg-none" aria-hidden="true"></div>
    <div id="maMobileMoreSheet" class="nb-bottom-sheet d-lg-none" role="dialog" aria-modal="true" aria-labelledby="maMoreTitle" aria-hidden="true">
        <div class="nb-sheet-handle" aria-hidden="true"></div>
        <div class="nb-sheet-header">
            <h2 id="maMoreTitle" class="nb-sheet-title">Master Admin Console</h2>
            <button type="button" class="btn-nb btn-nb-sm" data-sheet-close aria-label="Tutup menu">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </div>
        <div class="nb-sheet-grid">
            @if ($maUser?->hasPlatformCapability('manage_support'))
                <a href="{{ route('master-admin.tickets.index') }}" class="nb-sheet-link">
                    <i class="bi bi-life-preserver" aria-hidden="true"></i>
                    <div><div class="fw-bold">Support Tickets</div><div class="small text-muted">Antrean tiket pelanggan</div></div>
                </a>
            @endif
            @if ($maUser?->hasPlatformCapability('leads'))
                <a href="{{ route('master-admin.leads.index') }}" class="nb-sheet-link">
                    <i class="bi bi-person-lines-fill" aria-hidden="true"></i>
                    <div><div class="fw-bold">Customer Leads</div><div class="small text-muted">Prospek pendaftaran &amp; consent</div></div>
                </a>
            @endif
            @if ($maUser?->hasPlatformCapability('manage_security'))
                <a href="{{ route('master-admin.abuse.index') }}" class="nb-sheet-link">
                    <i class="bi bi-shield-fill-exclamation" aria-hidden="true"></i>
                    <div><div class="fw-bold">Trial &amp; IP Anti-Abuse</div><div class="small text-muted">Review risiko &amp; aturan trial</div></div>
                </a>
                <a href="{{ route('master-admin.audit-logs.index') }}" class="nb-sheet-link">
                    <i class="bi bi-journal-text" aria-hidden="true"></i>
                    <div><div class="fw-bold">Audit Logs</div><div class="small text-muted">Riwayat keamanan platform</div></div>
                </a>
            @endif
            @if ($maUser?->hasPlatformCapability('manage_integrations'))
                <a href="{{ route('master-admin.google-integration.index') }}" class="nb-sheet-link">
                    <i class="bi bi-google" aria-hidden="true"></i>
                    <div><div class="fw-bold">Google Integration</div><div class="small text-muted">OAuth &amp; Search Console</div></div>
                </a>
                <a href="{{ route('master-admin.serp-provider.index') }}" class="nb-sheet-link">
                    <i class="bi bi-binoculars" aria-hidden="true"></i>
                    <div><div class="fw-bold">SERP &amp; Free Discovery</div><div class="small text-muted">Serper, SerpAPI &amp; SearXNG</div></div>
                </a>
                <a href="{{ route('master-admin.email-provider.index') }}" class="nb-sheet-link">
                    <i class="bi bi-envelope-at" aria-hidden="true"></i>
                    <div><div class="fw-bold">Email Configuration</div><div class="small text-muted">SMTP, Resend, Brevo &amp; OTP</div></div>
                </a>
            @endif
            @if ($maUser?->hasPlatformCapability('manage_users'))
                <a href="{{ route('master-admin.internal-workspace.index') }}" class="nb-sheet-link">
                    <i class="bi bi-building-lock" aria-hidden="true"></i>
                    <div><div class="fw-bold">Internal Workspace</div><div class="small text-muted">Support session &amp; recovery akun</div></div>
                </a>
                <a href="{{ route('master-admin.directory.index') }}" class="nb-sheet-link">
                    <i class="bi bi-people" aria-hidden="true"></i>
                    <div><div class="fw-bold">Users &amp; Domains</div><div class="small text-muted">Direktori lintas perusahaan</div></div>
                </a>
            @endif
            @if ($maUser?->hasPlatformCapability('manage_companies'))
                <a href="{{ route('master-admin.disputes.index') }}" class="nb-sheet-link">
                    <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
                    <div><div class="fw-bold">Verification &amp; Disputes</div><div class="small text-muted">Klaim perusahaan &amp; domain</div></div>
                </a>
            @endif
            @if ($maUser?->hasPlatformCapability('manage_billing'))
                <a href="{{ route('master-admin.billing.index') }}" class="nb-sheet-link">
                    <i class="bi bi-receipt-cutoff" aria-hidden="true"></i>
                    <div><div class="fw-bold">Billing &amp; Invoices</div><div class="small text-muted">Verifikasi pembayaran</div></div>
                </a>
            @endif
            @if ($maUser?->hasPlatformCapability('manage_platform_settings'))
                <a href="{{ route('master-admin.platform.index') }}" class="nb-sheet-link">
                    <i class="bi bi-sliders" aria-hidden="true"></i>
                    <div><div class="fw-bold">Platform Settings</div><div class="small text-muted">Audit TTL &amp; Feature Flags</div></div>
                </a>
            @endif
            <a href="{{ route('master-admin.account.index') }}" class="nb-sheet-link">
                <i class="bi bi-shield-lock" aria-hidden="true"></i>
                <div><div class="fw-bold">Account &amp; MFA</div><div class="small text-muted">Profil, TOTP &amp; Sesi Aktif</div></div>
            </a>
        </div>
        <div class="mt-3 pt-3 border-top">
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="btn-nb btn-nb-danger w-100">
                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
                    <span>Keluar Master Console</span>
                </button>
            </form>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
