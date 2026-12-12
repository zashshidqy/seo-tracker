@php
    $currentUser = auth()->user();
    $isAdmin = $currentUser?->isAdmin() ?? false;

    $navActive = [
        'dashboard' => request()->routeIs('dashboard'),
        'articles' => request()->routeIs(
            'articles.index',
            'articles.create',
            'articles.edit',
            'articles.store',
            'articles.update',
            'articles.destroy',
            'articles.import.csv',
            'articles.import.sitemap'
        ),
        'seo_checker' => request()->routeIs('audits.index', 'audits.show'),
        'gsc_performance' => request()->routeIs('performance.index', 'google.sync-runs.index'),
        'keyword_monitor' => request()->routeIs('keywords.index', 'keywords.show'),
        'manage_keywords' => request()->routeIs(
            'manage-keywords.index',
            'manage-keywords.create',
            'manage-keywords.show',
            'manage-keywords.edit'
        ),
        'seo_issues' => request()->routeIs('seo-issues.index', 'seo-issues.show'),
        'audit_history' => request()->routeIs('audits.compare'),
        'reports' => request()->routeIs('reports.index'),
        'ai_assistant' => request()->routeIs('ai.assistant.index', 'ai.assistant.show'),
        'ai_usage' => request()->routeIs('ai.usage.index'),
        'ai_admin' => request()->routeIs('ai.usage.admin'),
        'google_connection' => request()->routeIs(
            'google.connection.show',
            'google.connect',
            'google.callback',
            'google.properties.select',
            'google.test',
            'google.disconnect'
        ),
        'users' => request()->routeIs('users.index', 'users.create', 'users.edit'),
        'settings' => request()->routeIs('settings.edit'),
        'operations' => request()->routeIs('operations.index'),
        'profile' => request()->routeIs('profile.show'),
    ];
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
                    class="nb-nav-link {{ $navActive['dashboard'] ? 'is-active' : '' }}"
                    @if($navActive['dashboard']) aria-current="page" @endif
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
                    class="nb-nav-link {{ $navActive['articles'] ? 'is-active' : '' }}"
                    @if($navActive['articles']) aria-current="page" @endif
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
                    class="nb-nav-link {{ $navActive['seo_checker'] ? 'is-active' : '' }}"
                    @if($navActive['seo_checker']) aria-current="page" @endif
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
                    class="nb-nav-link {{ $navActive['gsc_performance'] ? 'is-active' : '' }}"
                    @if($navActive['gsc_performance']) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>
                        <span>GSC Performance</span>
                    </span>
                </a>
            </li>
            <li>
                <a
                    href="{{ route('keywords.index') }}"
                    class="nb-nav-link {{ $navActive['keyword_monitor'] ? 'is-active' : '' }}"
                    @if($navActive['keyword_monitor']) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-binoculars-fill" aria-hidden="true"></i>
                        <span>Keyword Monitor</span>
                    </span>
                    <span class="nb-badge nb-badge-warning ms-auto">BETA</span>
                </a>
            </li>
            <li>
                <a
                    href="{{ route('manage-keywords.index') }}"
                    class="nb-nav-link {{ $navActive['manage_keywords'] ? 'is-active' : '' }}"
                    @if($navActive['manage_keywords']) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-tags-fill" aria-hidden="true"></i>
                        <span>Manage Keywords</span>
                    </span>
                    <span class="nb-badge nb-badge-warning ms-auto">BETA</span>
                </a>
            </li>
            <li>
                <a
                    href="{{ route('seo-issues.index') }}"
                    class="nb-nav-link {{ $navActive['seo_issues'] ? 'is-active' : '' }}"
                    @if($navActive['seo_issues']) aria-current="page" @endif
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
                    class="nb-nav-link {{ $navActive['audit_history'] ? 'is-active' : '' }}"
                    @if($navActive['audit_history']) aria-current="page" @endif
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
                    class="nb-nav-link {{ $navActive['reports'] ? 'is-active' : '' }}"
                    @if($navActive['reports']) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i>
                        <span>Reports</span>
                    </span>
                </a>
            </li>
            <li>
                <a
                    href="{{ route('ai.assistant.index') }}"
                    class="nb-nav-link {{ $navActive['ai_assistant'] ? 'is-active' : '' }}"
                    @if($navActive['ai_assistant']) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-stars" aria-hidden="true"></i>
                        <span>AI SEO Assistant</span>
                    </span>
                </a>
            </li>
            <li>
                <a
                    href="{{ route('ai.usage.index') }}"
                    class="nb-nav-link {{ $navActive['ai_usage'] ? 'is-active' : '' }}"
                    @if($navActive['ai_usage']) aria-current="page" @endif
                >
                    <span class="nb-nav-link-left">
                        <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>
                        <span>AI Usage &amp; Credits</span>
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
                        class="nb-nav-link {{ $navActive['google_connection'] ? 'is-active' : '' }}"
                        @if($navActive['google_connection']) aria-current="page" @endif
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
                        class="nb-nav-link {{ $navActive['users'] ? 'is-active' : '' }}"
                        @if($navActive['users']) aria-current="page" @endif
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
                        class="nb-nav-link {{ $navActive['settings'] ? 'is-active' : '' }}"
                        @if($navActive['settings']) aria-current="page" @endif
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
                        class="nb-nav-link {{ $navActive['operations'] ? 'is-active' : '' }}"
                        @if($navActive['operations']) aria-current="page" @endif
                    >
                        <span class="nb-nav-link-left">
                            <i class="bi bi-activity" aria-hidden="true"></i>
                            <span>Operations</span>
                        </span>
                    </a>
                </li>
                <li>
                    <a
                        href="{{ route('ai.usage.admin') }}"
                        class="nb-nav-link {{ $navActive['ai_admin'] ? 'is-active' : '' }}"
                        @if($navActive['ai_admin']) aria-current="page" @endif
                    >
                        <span class="nb-nav-link-left">
                            <i class="bi bi-cpu-fill" aria-hidden="true"></i>
                            <span>AI Admin &amp; Quotas</span>
                        </span>
                    </a>
                </li>
            @endif
            <li>
                <a
                    href="{{ route('profile.show') }}"
                    class="nb-nav-link {{ $navActive['profile'] ? 'is-active' : '' }}"
                    @if($navActive['profile']) aria-current="page" @endif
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
