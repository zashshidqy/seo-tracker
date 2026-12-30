@php
    $currentUser = auth()->user();
    $isAdmin = $currentUser?->isAdmin() ?? false;
    $isMasterAdmin = $currentUser?->isMasterAdmin() ?? false;
    $isCompanyAdminNav = ! $isAdmin && ($isActiveCompanyAdmin ?? false);
    $featureKeywordMonitor = (bool) config('seo.features.keyword_monitor', false);
    $featureArticlePerformance = (bool) config('seo.features.article_performance', false);
    $featureAiAssistant = (bool) config('seo.features.ai_assistant', false);
    $featureRankingBeta = (bool) ($rankingBetaEnabled ?? config('seo.features.ranking_monitor_beta', true));

    $navActive = [
        'dashboard' => request()->routeIs('dashboard'),
        'monitoring' => request()->routeIs('monitoring.index'),
        'articles' => request()->routeIs(
            'articles.index',
            'articles.create',
            'articles.show',
            'articles.edit',
            'articles.store',
            'articles.update',
            'articles.destroy',
            'articles.import.csv',
            'articles.import.sitemap'
        ),
        'seo_tools_hub' => request()->routeIs('seo-tools.index'),
        'seo_checker' => request()->routeIs('audits.index', 'audits.show'),
        'audit_history' => request()->routeIs('audits.compare'),
        'seo_issues' => request()->routeIs('seo-issues.index', 'seo-issues.show'),
        'ai_assistant' => request()->routeIs('ai.assistant.index', 'ai.assistant.show'),
        'ai_usage' => request()->routeIs('ai.usage.index'),
        'gsc_performance' => request()->routeIs('performance.index', 'google.sync-runs.index'),
        'keyword_inventory' => request()->routeIs('keyword-inventory.*'),
        'keyword_monitor' => request()->routeIs('keywords.index', 'keywords.show'),
        'article_performance' => request()->routeIs('article-performance.index', 'article-performance.show'),
        'ranking_monitor' => request()->routeIs('ranking-monitor.*'),
        'reports' => request()->routeIs('reports.index'),
        'websites' => request()->routeIs('websites.*'),
        'google_connection' => request()->routeIs(
            'google.connection.show',
            'google.connect',
            'google.callback',
            'google.properties.select',
            'google.test',
            'google.disconnect'
        ),
        'settings' => request()->routeIs('settings.edit'),
        'users' => request()->routeIs('users.index', 'users.create', 'users.edit'),
        'operations' => request()->routeIs('operations.index'),
        'data_management' => request()->routeIs('admin.data-management.*'),
        'subscriptions' => request()->routeIs('admin.subscriptions.*'),
        'ai_admin' => request()->routeIs('ai.usage.admin'),
        'company_team' => request()->routeIs('company.team.*'),
        'company_subscription' => request()->routeIs('company.subscription.*'),
        'company_settings' => request()->routeIs('company.settings.*'),
        'company_verification' => request()->routeIs('company.verification.*'),
        'profile' => request()->routeIs('profile.show'),
    ];

    $seoToolsGroupActive = $navActive['seo_tools_hub']
        || $navActive['seo_checker']
        || $navActive['audit_history']
        || $navActive['seo_issues']
        || $navActive['keyword_inventory']
        || ($featureRankingBeta && $navActive['ranking_monitor'])
        || ($featureAiAssistant && ($navActive['ai_assistant'] || $navActive['ai_usage']));
@endphp

<aside id="nbSidebar" class="nb-sidebar d-none d-lg-flex" aria-label="Navigasi utama">
    <div class="nb-sidebar-header">
        <a
            href="{{ route('dashboard') }}"
            class="nb-sidebar-brand flex-grow-1"
            title="{{ config('app.name', 'SEO TRACKER') }}"
            aria-label="{{ config('app.name', 'SEO TRACKER') }} — Dashboard"
        >
            <x-nb.brand-logo size="md" />
            <span class="nb-sidebar-text min-w-0">
                <span class="d-block nb-brand-title text-truncate">{{ config('app.name', 'SEO TRACKER') }}</span>
                <span class="d-block nb-brand-subtitle text-truncate">SEO Audit &amp; Search Console</span>
            </span>
        </a>
    </div>

    <div id="nbSidebarScroll" class="nb-sidebar-scroll" data-sidebar-scroll>
        @if ($isAdmin)
            {{-- ADMIN NAVIGATION (Full Administrative Access Preserved) --}}
            <nav class="nb-nav-section" aria-label="Dashboard">
                <p class="nb-nav-heading">Dashboard</p>
                <ul class="nb-nav-list">
                    <li>
                        <a
                            href="{{ route('dashboard') }}"
                            class="nb-nav-link {{ $navActive['dashboard'] ? 'is-active' : '' }}"
                            title="Dashboard"
                            @if($navActive['dashboard']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-grid-1x2-fill" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Dashboard</span>
                            </span>
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('monitoring.index') }}"
                            class="nb-nav-link {{ $navActive['monitoring'] ? 'is-active' : '' }}"
                            title="System Health"
                            @if($navActive['monitoring']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-heart-pulse-fill" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">System Health</span>
                            </span>
                        </a>
                    </li>
                </ul>
            </nav>

            <nav class="nb-nav-section" aria-label="Konten">
                <p class="nb-nav-heading">Konten</p>
                <ul class="nb-nav-list">
                    <li>
                        <a
                            href="{{ route('articles.index') }}"
                            class="nb-nav-link {{ $navActive['articles'] ? 'is-active' : '' }}"
                            title="Article Management"
                            @if($navActive['articles']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Article Management</span>
                            </span>
                        </a>
                    </li>
                </ul>
            </nav>

            <nav class="nb-nav-section" aria-label="SEO Tools">
                <p class="nb-nav-heading">SEO Tools</p>
                <ul class="nb-nav-list">
                    <li>
                        <a
                            href="{{ route('audits.index') }}"
                            class="nb-nav-link {{ $navActive['seo_checker'] ? 'is-active' : '' }}"
                            title="SEO Checker"
                            @if($navActive['seo_checker']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-search" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">SEO Checker</span>
                            </span>
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('audits.compare') }}"
                            class="nb-nav-link {{ $navActive['audit_history'] ? 'is-active' : '' }}"
                            title="Audit History"
                            @if($navActive['audit_history']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-clock-history" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Audit History</span>
                            </span>
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('seo-issues.index') }}"
                            class="nb-nav-link {{ $navActive['seo_issues'] ? 'is-active' : '' }}"
                            title="SEO Issues"
                            @if($navActive['seo_issues']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">SEO Issues</span>
                            </span>
                        </a>
                    </li>
                    @if($featureAiAssistant)
                        <li>
                            <a
                                href="{{ route('ai.assistant.index') }}"
                                class="nb-nav-link {{ $navActive['ai_assistant'] ? 'is-active' : '' }}"
                                title="AI SEO Assistant"
                                @if($navActive['ai_assistant']) aria-current="page" @endif
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-stars" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">AI SEO Assistant</span>
                                </span>
                            </a>
                        </li>
                        <li>
                            <a
                                href="{{ route('ai.usage.index') }}"
                                class="nb-nav-link {{ $navActive['ai_usage'] ? 'is-active' : '' }}"
                                title="AI Usage & Credits"
                                @if($navActive['ai_usage']) aria-current="page" @endif
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">AI Usage &amp; Credits</span>
                                </span>
                            </a>
                        </li>
                    @endif
                </ul>
            </nav>

            <nav class="nb-nav-section" aria-label="Search Performance">
                <p class="nb-nav-heading">Search Performance</p>
                <ul class="nb-nav-list">
                    <li>
                        <a
                            href="{{ route('performance.index') }}"
                            class="nb-nav-link {{ $navActive['gsc_performance'] ? 'is-active' : '' }}"
                            title="GSC Performance"
                            @if($navActive['gsc_performance']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">GSC Performance</span>
                            </span>
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('keyword-inventory.index') }}"
                            class="nb-nav-link {{ $navActive['keyword_inventory'] ? 'is-active' : '' }}"
                            title="Keyword Inventory"
                            @if($navActive['keyword_inventory']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-key-fill" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Keyword Inventory</span>
                            </span>
                        </a>
                    </li>
                    @if($featureKeywordMonitor)
                        <li>
                            <a
                                href="{{ route('keywords.index') }}"
                                class="nb-nav-link {{ $navActive['keyword_monitor'] ? 'is-active' : '' }}"
                                title="Keyword Monitor (GSC)"
                                @if($navActive['keyword_monitor']) aria-current="page" @endif
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-binoculars-fill" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">Keyword Monitor</span>
                                </span>
                                <span class="nb-badge nb-badge-info nb-sidebar-badge ms-auto">GSC</span>
                            </a>
                        </li>
                    @endif
                    @if($featureArticlePerformance)
                        <li>
                            <a
                                href="{{ route('article-performance.index') }}"
                                class="nb-nav-link {{ $navActive['article_performance'] ? 'is-active' : '' }}"
                                title="Article Performance (GSC)"
                                @if($navActive['article_performance']) aria-current="page" @endif
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">Article Performance</span>
                                </span>
                                <span class="nb-badge nb-badge-info nb-sidebar-badge ms-auto">GSC</span>
                            </a>
                        </li>
                    @endif
                    @if($featureRankingBeta)
                        <li>
                            <a
                                href="{{ route('ranking-monitor.index') }}"
                                class="nb-nav-link {{ $navActive['ranking_monitor'] ? 'is-active' : '' }}"
                                title="Ranking Monitor (Beta)"
                                @if($navActive['ranking_monitor']) aria-current="page" @endif
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-bar-chart-steps" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">Ranking Monitor</span>
                                </span>
                                <span class="nb-badge nb-badge-warning nb-sidebar-badge ms-auto">BETA</span>
                            </a>
                        </li>
                    @endif
                </ul>
            </nav>

            <nav class="nb-nav-section" aria-label="Reports">
                <p class="nb-nav-heading">Reports</p>
                <ul class="nb-nav-list">
                    <li>
                        <a
                            href="{{ route('reports.index') }}"
                            class="nb-nav-link {{ $navActive['reports'] ? 'is-active' : '' }}"
                            title="Reports"
                            @if($navActive['reports']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Reports</span>
                            </span>
                        </a>
                    </li>
                </ul>
            </nav>

            <nav class="nb-nav-section" aria-label="Configuration">
                <p class="nb-nav-heading">Configuration</p>
                <ul class="nb-nav-list">
                    <li>
                        <a
                            href="{{ route('websites.index') }}"
                            class="nb-nav-link {{ $navActive['websites'] ? 'is-active' : '' }}"
                            title="Website Connections"
                            @if($navActive['websites']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-globe2" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Website Connections</span>
                            </span>
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('google.connection.show') }}"
                            class="nb-nav-link {{ $navActive['google_connection'] ? 'is-active' : '' }}"
                            title="Google Connection"
                            @if($navActive['google_connection']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-google" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Google Connection</span>
                            </span>
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('settings.edit') }}"
                            class="nb-nav-link {{ $navActive['settings'] ? 'is-active' : '' }}"
                            title="Settings"
                            @if($navActive['settings']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-sliders" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Settings</span>
                            </span>
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('users.index') }}"
                            class="nb-nav-link {{ $navActive['users'] ? 'is-active' : '' }}"
                            title="User Management"
                            @if($navActive['users']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-people" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">User Management</span>
                            </span>
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('operations.index') }}"
                            class="nb-nav-link {{ $navActive['operations'] ? 'is-active' : '' }}"
                            title="Operations"
                            @if($navActive['operations']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-activity" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Operations</span>
                            </span>
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('admin.data-management.index') }}"
                            class="nb-nav-link {{ $navActive['data_management'] ? 'is-active' : '' }}"
                            title="Data Management"
                            @if($navActive['data_management']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-database-gear" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Data Management</span>
                            </span>
                        </a>
                    </li>
                    <li>
                        <a
                            href="{{ route('admin.subscriptions.index') }}"
                            class="nb-nav-link {{ $navActive['subscriptions'] ? 'is-active' : '' }}"
                            title="Subscriptions"
                            @if($navActive['subscriptions']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-credit-card-2-front" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Subscriptions</span>
                            </span>
                        </a>
                    </li>
                    @if($featureAiAssistant)
                        <li>
                            <a
                                href="{{ route('ai.usage.admin') }}"
                                class="nb-nav-link {{ $navActive['ai_admin'] ? 'is-active' : '' }}"
                                title="AI Admin & Quotas"
                                @if($navActive['ai_admin']) aria-current="page" @endif
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-cpu-fill" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">AI Admin &amp; Quotas</span>
                                </span>
                            </a>
                        </li>
                    @endif
                    <li>
                        <a
                            href="{{ route('profile.show') }}"
                            class="nb-nav-link {{ $navActive['profile'] ? 'is-active' : '' }}"
                            title="Profil Saya"
                            @if($navActive['profile']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-person-badge" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Profil Saya</span>
                            </span>
                        </a>
                    </li>
                </ul>
            </nav>
        @else
            {{-- SIMPLIFIED NAVIGATION FOR SEO STAFF & MANAGEMENT (6 Primary Items + Collapsible SEO Tools) --}}
            <nav class="nb-nav-section" aria-label="Menu Utama">
                <p class="nb-nav-heading">Menu Utama</p>
                <ul class="nb-nav-list" data-staff-nav>
                    {{-- 1. Dashboard --}}
                    <li>
                        <a
                            href="{{ route('dashboard') }}"
                            class="nb-nav-link {{ ($navActive['dashboard'] || $navActive['monitoring']) ? 'is-active' : '' }}"
                            title="Dashboard"
                            @if($navActive['dashboard'] || $navActive['monitoring']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-grid-1x2-fill" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Dashboard</span>
                            </span>
                        </a>
                    </li>

                    {{-- 2. Article Management --}}
                    <li>
                        <a
                            href="{{ route('articles.index') }}"
                            class="nb-nav-link {{ $navActive['articles'] ? 'is-active' : '' }}"
                            title="Article Management"
                            @if($navActive['articles']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Article Management</span>
                            </span>
                        </a>
                    </li>

                    {{-- 3. SEO Tools (Collapsible Group) --}}
                    <li class="nb-nav-group {{ $seoToolsGroupActive ? 'is-open' : '' }}">
                        <button
                            type="button"
                            class="nb-nav-link nb-nav-group-toggle w-100 {{ $seoToolsGroupActive ? 'is-group-active' : '' }}"
                            data-nav-accordion="nbSeoToolsSubmenu"
                            aria-expanded="{{ $seoToolsGroupActive ? 'true' : 'false' }}"
                            aria-controls="nbSeoToolsSubmenu"
                            title="SEO Tools"
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-tools" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">SEO Tools</span>
                            </span>
                            <i class="bi bi-chevron-down nb-nav-chevron nb-sidebar-text" aria-hidden="true"></i>
                        </button>

                        <ul
                            id="nbSeoToolsSubmenu"
                            class="nb-nav-submenu {{ $seoToolsGroupActive ? '' : 'd-none' }}"
                            aria-label="Submenu SEO Tools"
                        >
                            <li>
                                <a
                                    href="{{ route('seo-tools.index') }}"
                                    class="nb-nav-link nb-nav-sublink {{ $navActive['seo_tools_hub'] ? 'is-active' : '' }}"
                                    @if($navActive['seo_tools_hub']) aria-current="page" @endif
                                >
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-grid" aria-hidden="true"></i>
                                        <span class="nb-sidebar-text">Semua SEO Tools</span>
                                    </span>
                                </a>
                            </li>
                            <li>
                                <a
                                    href="{{ route('audits.index') }}"
                                    class="nb-nav-link nb-nav-sublink {{ $navActive['seo_checker'] ? 'is-active' : '' }}"
                                    @if($navActive['seo_checker']) aria-current="page" @endif
                                >
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-search" aria-hidden="true"></i>
                                        <span class="nb-sidebar-text">SEO Checker</span>
                                    </span>
                                </a>
                            </li>
                            <li>
                                <a
                                    href="{{ route('audits.compare') }}"
                                    class="nb-nav-link nb-nav-sublink {{ $navActive['audit_history'] ? 'is-active' : '' }}"
                                    @if($navActive['audit_history']) aria-current="page" @endif
                                >
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-clock-history" aria-hidden="true"></i>
                                        <span class="nb-sidebar-text">Audit History</span>
                                    </span>
                                </a>
                            </li>
                            <li>
                                <a
                                    href="{{ route('seo-issues.index') }}"
                                    class="nb-nav-link nb-nav-sublink {{ $navActive['seo_issues'] ? 'is-active' : '' }}"
                                    @if($navActive['seo_issues']) aria-current="page" @endif
                                >
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                                        <span class="nb-sidebar-text">SEO Issues</span>
                                    </span>
                                </a>
                            </li>
                            <li>
                                <a
                                    href="{{ route('keyword-inventory.index') }}"
                                    class="nb-nav-link nb-nav-sublink {{ $navActive['keyword_inventory'] ? 'is-active' : '' }}"
                                    @if($navActive['keyword_inventory']) aria-current="page" @endif
                                >
                                    <span class="nb-nav-link-left">
                                        <i class="bi bi-key-fill" aria-hidden="true"></i>
                                        <span class="nb-sidebar-text">Keyword Inventory</span>
                                    </span>
                                </a>
                            </li>
                            @if($featureRankingBeta)
                                <li>
                                    <a
                                        href="{{ route('ranking-monitor.index') }}"
                                        class="nb-nav-link nb-nav-sublink {{ $navActive['ranking_monitor'] ? 'is-active' : '' }}"
                                        @if($navActive['ranking_monitor']) aria-current="page" @endif
                                    >
                                        <span class="nb-nav-link-left">
                                            <i class="bi bi-bar-chart-steps" aria-hidden="true"></i>
                                            <span class="nb-sidebar-text">Ranking Monitor</span>
                                        </span>
                                        <span class="nb-badge nb-badge-warning nb-sidebar-badge ms-auto">BETA</span>
                                    </a>
                                </li>
                            @endif
                            @if($featureAiAssistant)
                                <li>
                                    <a
                                        href="{{ route('ai.assistant.index') }}"
                                        class="nb-nav-link nb-nav-sublink {{ $navActive['ai_assistant'] ? 'is-active' : '' }}"
                                        @if($navActive['ai_assistant']) aria-current="page" @endif
                                    >
                                        <span class="nb-nav-link-left">
                                            <i class="bi bi-stars" aria-hidden="true"></i>
                                            <span class="nb-sidebar-text">AI SEO Assistant</span>
                                        </span>
                                    </a>
                                </li>
                                <li>
                                    <a
                                        href="{{ route('ai.usage.index') }}"
                                        class="nb-nav-link nb-nav-sublink {{ $navActive['ai_usage'] ? 'is-active' : '' }}"
                                        @if($navActive['ai_usage']) aria-current="page" @endif
                                    >
                                        <span class="nb-nav-link-left">
                                            <i class="bi bi-lightning-charge-fill" aria-hidden="true"></i>
                                            <span class="nb-sidebar-text">AI Usage &amp; Credits</span>
                                        </span>
                                    </a>
                                </li>
                            @endif
                        </ul>
                    </li>

                    {{-- 4. Search Performance (Google Search Console) --}}
                    <li>
                        <a
                            href="{{ route('performance.index') }}"
                            class="nb-nav-link {{ $navActive['gsc_performance'] ? 'is-active' : '' }}"
                            title="Search Performance"
                            @if($navActive['gsc_performance']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-graph-up-arrow" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Search Performance</span>
                            </span>
                        </a>
                    </li>

                    {{-- 5. Reports --}}
                    <li>
                        <a
                            href="{{ route('reports.index') }}"
                            class="nb-nav-link {{ $navActive['reports'] ? 'is-active' : '' }}"
                            title="Reports"
                            @if($navActive['reports']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-file-earmark-bar-graph" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Reports</span>
                            </span>
                        </a>
                    </li>

                    {{-- 6. Profile --}}
                    <li>
                        <a
                            href="{{ route('profile.show') }}"
                            class="nb-nav-link {{ $navActive['profile'] ? 'is-active' : '' }}"
                            title="Profile"
                            @if($navActive['profile']) aria-current="page" @endif
                        >
                            <span class="nb-nav-link-left">
                                <i class="bi bi-person-badge" aria-hidden="true"></i>
                                <span class="nb-sidebar-text">Profile</span>
                            </span>
                        </a>
                    </li>
                </ul>
            </nav>

            @if ($isCompanyAdminNav)
                <nav class="nb-nav-section" aria-label="Company Management">
                    <p class="nb-nav-heading">Company Management</p>
                    <ul class="nb-nav-list">
                        <li>
                            <a
                                href="{{ route('websites.index') }}"
                                class="nb-nav-link {{ $navActive['websites'] ? 'is-active' : '' }}"
                                title="Websites"
                                @if($navActive['websites']) aria-current="page" @endif
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-globe2" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">Websites &amp; GSC</span>
                                </span>
                            </a>
                        </li>
                        <li>
                            <a
                                href="{{ route('company.team.index') }}"
                                class="nb-nav-link {{ $navActive['company_team'] ? 'is-active' : '' }}"
                                title="Team Members"
                                @if($navActive['company_team']) aria-current="page" @endif
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-people" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">Team Members</span>
                                </span>
                            </a>
                        </li>
                        <li>
                            <a
                                href="{{ route('company.subscription.index') }}"
                                class="nb-nav-link {{ $navActive['company_subscription'] ? 'is-active' : '' }}"
                                title="My Subscription"
                                @if($navActive['company_subscription']) aria-current="page" @endif
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-credit-card-2-front" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">My Subscription</span>
                                </span>
                            </a>
                        </li>
                        <li>
                            <a
                                href="{{ route('company.settings.edit') }}"
                                class="nb-nav-link {{ $navActive['company_settings'] ? 'is-active' : '' }}"
                                title="Company Settings"
                                @if($navActive['company_settings']) aria-current="page" @endif
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-building-gear" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">Company Settings</span>
                                </span>
                            </a>
                        </li>
                        <li>
                            <a
                                href="{{ route('company.verification.index') }}"
                                class="nb-nav-link {{ $navActive['company_verification'] ? 'is-active' : '' }}"
                                title="Company Verification"
                                @if($navActive['company_verification']) aria-current="page" @endif
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi bi-patch-check" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">Company Verification</span>
                                </span>
                            </a>
                        </li>
                    </ul>
                </nav>
            @endif
        @endif
    </div>

    <div class="nb-sidebar-footer">
        <div class="nb-sidebar-text">
            @if ($isMasterAdmin)
                <a href="{{ route('master-admin.dashboard') }}" class="btn-nb btn-nb-sm btn-nb-primary w-100 mb-2">
                    <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                    <span>Master Admin Panel</span>
                </a>
            @endif
            <div class="fw-bold mb-1">{{ isset($activeCompany) && $activeCompany ? $activeCompany->name : 'Sistem Internal' }}</div>
            <div class="text-muted">
                Zona waktu: <span class="fw-semibold text-dark">{{ config('app.timezone') }}</span>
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
    </div>
</aside>
