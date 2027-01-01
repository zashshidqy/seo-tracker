@php
    $currentUser = auth()->user();
    $isMasterAdmin = $currentUser?->isMasterAdmin() ?? false;
    $isAdmin = $isMasterAdmin;
    $isCompanyAdminNav = ! $isMasterAdmin && ($isActiveCompanyAdmin ?? false);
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
        'seo_analysis' => request()->routeIs('seo-analysis.*'),
        'competitors' => request()->routeIs('competitors.*'),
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
        'support_tickets' => request()->routeIs('support-tickets.*'),
        'profile' => request()->routeIs('profile.show'),
    ];

    $canWebsites = $isAdmin || $isCompanyAdminNav;

    // Workspace navigation: 6 purpose-based entries. Active ROUTE state and expanded GROUP state are computed separately.
    $navModel = [
        ['type' => 'link', 'label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'bi-grid-1x2-fill',
            'active' => $navActive['dashboard'] || (! $isAdmin && $navActive['monitoring'])],
    ];

    if ($canWebsites) {
        $navModel[] = ['type' => 'link', 'label' => 'Websites', 'route' => 'websites.index', 'icon' => 'bi-globe2', 'active' => $navActive['websites']];
    }

    $seoItems = [
        ['label' => 'Overview', 'route' => 'seo-analysis.index', 'icon' => 'bi-speedometer2', 'active' => $navActive['seo_analysis']],
        ['label' => 'Site Audit', 'route' => 'audits.index', 'icon' => 'bi-search', 'active' => $navActive['seo_checker'] || $navActive['audit_history']],
        ['label' => 'Pages &amp; Content', 'route' => 'articles.index', 'icon' => 'bi-file-earmark-text', 'active' => $navActive['articles']],
        ['label' => 'SEO Issues', 'route' => 'seo-issues.index', 'icon' => 'bi-exclamation-triangle', 'active' => $navActive['seo_issues']],
    ];
    if ($featureAiAssistant) {
        $seoItems[] = ['label' => 'AI SEO Assistant', 'route' => 'ai.assistant.index', 'icon' => 'bi-stars', 'active' => $navActive['ai_assistant']];
    }
    $navModel[] = ['type' => 'group', 'id' => 'nbGroupSeoAnalysis', 'label' => 'SEO Analysis', 'icon' => 'bi-clipboard-check', 'items' => $seoItems];

    $searchItems = [
        ['label' => 'Keyword Inventory', 'route' => 'keyword-inventory.index', 'icon' => 'bi-key-fill', 'active' => $navActive['keyword_inventory']],
    ];
    if ($featureRankingBeta) {
        $searchItems[] = ['label' => 'Rank Tracking', 'route' => 'ranking-monitor.index', 'icon' => 'bi-bar-chart-steps', 'active' => $navActive['ranking_monitor'], 'badge' => 'BETA'];
    }
    $searchItems[] = ['label' => 'Competitors', 'route' => 'competitors.index', 'icon' => 'bi-binoculars', 'active' => $navActive['competitors']];
    if ($featureKeywordMonitor) {
        $searchItems[] = ['label' => 'Keyword Monitor', 'route' => 'keywords.index', 'icon' => 'bi-binoculars-fill', 'active' => $navActive['keyword_monitor'], 'badge' => 'GSC'];
    }
    if ($featureArticlePerformance) {
        $searchItems[] = ['label' => 'Article Performance', 'route' => 'article-performance.index', 'icon' => 'bi-file-earmark-bar-graph', 'active' => $navActive['article_performance'], 'badge' => 'GSC'];
    }
    $searchItems[] = ['label' => 'Search Performance', 'route' => 'performance.index', 'icon' => 'bi-graph-up-arrow', 'active' => $navActive['gsc_performance']];
    $navModel[] = ['type' => 'group', 'id' => 'nbGroupSearchIntel', 'label' => 'Search Intelligence', 'icon' => 'bi-compass', 'items' => $searchItems];

    $navModel[] = ['type' => 'link', 'label' => 'Reports', 'route' => 'reports.index', 'icon' => 'bi-file-earmark-bar-graph', 'active' => $navActive['reports']];

    $settingsItems = [];
    if ($isCompanyAdminNav) {
        $settingsItems[] = ['label' => 'Team Members', 'route' => 'company.team.index', 'icon' => 'bi-people', 'active' => $navActive['company_team']];
        $settingsItems[] = ['label' => 'Subscription', 'route' => 'company.subscription.index', 'icon' => 'bi-credit-card-2-front', 'active' => $navActive['company_subscription']];
        $settingsItems[] = ['label' => 'Company Settings', 'route' => 'company.settings.edit', 'icon' => 'bi-building-gear', 'active' => $navActive['company_settings']];
        $settingsItems[] = ['label' => 'Company Verification', 'route' => 'company.verification.index', 'icon' => 'bi-patch-check', 'active' => $navActive['company_verification']];
    }
    if ($isMasterAdmin) {
        if ($currentUser->hasPlatformCapability('manage_users')) {
            $settingsItems[] = ['label' => 'User Management', 'route' => 'users.index', 'icon' => 'bi-people', 'active' => $navActive['users']];
        }
        if ($currentUser->hasPlatformCapability('manage_integrations')) {
            $settingsItems[] = ['label' => 'Google Connection', 'route' => 'google.connection.show', 'icon' => 'bi-google', 'active' => $navActive['google_connection']];
        }
        if ($currentUser->hasPlatformCapability('manage_platform_settings')) {
            $settingsItems[] = ['label' => 'Settings', 'route' => 'settings.edit', 'icon' => 'bi-gear', 'active' => $navActive['settings']];
            $settingsItems[] = ['label' => 'Data Management', 'route' => 'admin.data-management.index', 'icon' => 'bi-database-gear', 'active' => $navActive['data_management']];
        }
        if ($currentUser->hasPlatformCapability('view_system_health')) {
            $settingsItems[] = ['label' => 'System Health', 'route' => 'monitoring.index', 'icon' => 'bi-heart-pulse', 'active' => $navActive['monitoring']];
            $settingsItems[] = ['label' => 'Operations', 'route' => 'operations.index', 'icon' => 'bi-activity', 'active' => $navActive['operations']];
        }
        if ($currentUser->hasPlatformCapability('manage_subscriptions') || $currentUser->hasPlatformCapability('manage_pricing')) {
            $settingsItems[] = ['label' => 'Subscriptions', 'route' => 'admin.subscriptions.index', 'icon' => 'bi-credit-card-2-front', 'active' => $navActive['subscriptions']];
        }
    }
    if ($featureAiAssistant) {
        $settingsItems[] = ['label' => 'AI Usage &amp; Credits', 'route' => 'ai.usage.index', 'icon' => 'bi-lightning-charge-fill', 'active' => $navActive['ai_usage']];
        if ($isMasterAdmin && $currentUser->hasPlatformCapability('manage_integrations')) {
            $settingsItems[] = ['label' => 'AI Admin &amp; Quotas', 'route' => 'ai.usage.admin', 'icon' => 'bi-cpu', 'active' => $navActive['ai_admin']];
        }
    }
    $settingsItems[] = ['label' => 'Support Tickets', 'route' => 'support-tickets.index', 'icon' => 'bi-life-preserver', 'active' => $navActive['support_tickets']];
    $settingsItems[] = ['label' => 'Profile', 'route' => 'profile.show', 'icon' => 'bi-person-badge', 'active' => $navActive['profile']];
    $navModel[] = ['type' => 'group', 'id' => 'nbAdminSettingsSubmenu', 'label' => 'Team &amp; Settings', 'icon' => 'bi-sliders', 'items' => $settingsItems];
@endphp

<aside id="nbSidebar" class="nb-sidebar" data-drawer-panel aria-label="Navigasi utama">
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
        <button
            type="button"
            class="nb-drawer-close"
            data-drawer-close
            aria-label="Tutup menu navigasi"
        >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>

    <div id="nbSidebarScroll" class="nb-sidebar-scroll" data-sidebar-scroll>
        <nav class="nb-nav-section" aria-label="Menu Utama">
            <ul class="nb-nav-list" @if(! $isAdmin) data-staff-nav @endif>
                @foreach ($navModel as $entry)
                    @if ($entry['type'] === 'link')
                        <li>
                            <a href="{{ route($entry['route']) }}" class="nb-nav-link{{ $entry['active'] ? ' is-active' : '' }}" @if($entry['active']) aria-current="page" @endif>
                                <span class="nb-nav-link-left">
                                    <i class="bi {{ $entry['icon'] }}" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">{!! $entry['label'] !!}</span>
                                </span>
                            </a>
                        </li>
                    @else
                        @php $groupOpen = collect($entry['items'])->contains(fn ($i) => $i['active']); @endphp
                        <li class="nb-nav-group{{ $groupOpen ? ' is-open' : '' }}">
                            <button
                                type="button"
                                class="nb-nav-link nb-nav-group-toggle w-100 {{ $groupOpen ? 'is-group-active' : '' }}"
                                data-nav-accordion="{{ $entry['id'] }}"
                                aria-expanded="{{ $groupOpen ? 'true' : 'false' }}"
                                aria-controls="{{ $entry['id'] }}"
                            >
                                <span class="nb-nav-link-left">
                                    <i class="bi {{ $entry['icon'] }}" aria-hidden="true"></i>
                                    <span class="nb-sidebar-text">{!! $entry['label'] !!}</span>
                                </span>
                                <i class="bi bi-chevron-down nb-nav-chevron nb-sidebar-text" aria-hidden="true"></i>
                            </button>
                            <ul id="{{ $entry['id'] }}" class="nb-nav-submenu {{ $groupOpen ? '' : 'd-none' }}" aria-label="Submenu {{ strip_tags(html_entity_decode($entry['label'])) }}">
                                @foreach ($entry['items'] as $item)
                                    <li>
                                        <a href="{{ route($item['route']) }}" class="nb-nav-link{{ $item['active'] ? ' is-active' : '' }}" @if($item['active']) aria-current="page" @endif>
                                            <span class="nb-nav-link-left">
                                                <i class="bi {{ $item['icon'] }}" aria-hidden="true"></i>
                                                <span class="nb-sidebar-text">{!! $item['label'] !!}</span>
                                            </span>
                                            @if (! empty($item['badge']))
                                                <span class="nb-badge {{ $item['badge'] === 'GSC' ? 'nb-badge-info' : 'nb-badge-warning' }} nb-sidebar-badge ms-auto">{{ $item['badge'] }}</span>
                                            @endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @endif
                @endforeach
            </ul>
        </nav>
    </div>

    <div class="nb-sidebar-footer">
        <div class="nb-sidebar-text">
            @if ($isMasterAdmin)
                <a href="{{ route('master-admin.dashboard') }}" class="btn-nb btn-nb-sm btn-nb-primary w-100 mb-2">
                    <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                    <span>Master Admin Panel</span>
                </a>
            @endif

            @if (! empty($sidebarSubscription) && ! ($sidebarSubscription['is_internal'] ?? false))
                <div class="p-2 mb-2 border border-dark rounded bg-light" data-trial-status-card>
                    <div class="d-flex align-items-center justify-content-between gap-1 mb-1">
                        <span class="fw-bold small text-uppercase">{{ $sidebarSubscription['status_label'] }}</span>
                        @if ($sidebarSubscription['remaining_days'] !== null)
                            <span class="small fw-semibold">Sisa {{ $sidebarSubscription['remaining_days'] }} hari</span>
                        @endif
                    </div>
                    @if ($sidebarSubscription['articles_limit'] !== null)
                        <div class="small text-muted mb-1">
                            {{ number_format((int) $sidebarSubscription['articles_used']) }} / {{ number_format((int) $sidebarSubscription['articles_limit']) }} Artikel
                        </div>
                    @endif
                    @if ($sidebarSubscription['can_upgrade'] && Route::has('company.subscription.index'))
                        <a href="{{ route('company.subscription.index') }}" class="btn-nb btn-nb-sm btn-nb-primary w-100 mt-1">
                            <i class="bi bi-arrow-up-circle" aria-hidden="true"></i>
                            <span>Upgrade Plan</span>
                        </a>
                    @endif
                </div>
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
