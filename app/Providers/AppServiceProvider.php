<?php

namespace App\Providers;

use App\Models\ActivityLog;
use App\Models\AiSeoAnalysis;
use App\Models\ApplicationSetting;
use App\Models\Article;
use App\Models\Audit;
use App\Models\GscConnection;
use App\Models\ManagedKeyword;
use App\Models\SeoIssue;
use App\Models\User;
use App\Policies\ActivityLogPolicy;
use App\Policies\AiSeoAnalysisPolicy;
use App\Policies\ApplicationSettingPolicy;
use App\Policies\ArticlePolicy;
use App\Policies\AuditPolicy;
use App\Policies\GscConnectionPolicy;
use App\Policies\ManagedKeywordPolicy;
use App\Policies\SeoIssuePolicy;
use App\Policies\UserPolicy;
use App\Services\Dashboard\DashboardSummaryService;
use App\Services\Keywords\CompetitorProviderInterface;
use App\Services\Keywords\UnconfiguredCompetitorProvider;
use App\Services\Ranking\RankingBetaSettingsService;
use App\Services\Ranking\RankingProviderInterface;
use App\Services\Ranking\UnconfiguredRankingProvider;
use App\Services\Seo\Crawler\DnsResolverInterface;
use App\Services\Seo\Crawler\NativeDnsResolver;
use App\Services\Settings\MaintenanceModeService;
use App\Services\Subscriptions\CompanyEntitlementService;
use App\Services\Subscriptions\NullPaymentGateway;
use App\Services\Subscriptions\PaymentGatewayInterface;
use App\Services\Tenancy\TenantContextService;
use App\Services\Websites\DnsTxtResolverInterface;
use App\Services\Websites\NativeDnsTxtResolver;
use App\Services\Websites\WebsiteAccessService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DnsResolverInterface::class, NativeDnsResolver::class);
        $this->app->bind(DnsTxtResolverInterface::class, NativeDnsTxtResolver::class);
        $this->app->bind(RankingProviderInterface::class, UnconfiguredRankingProvider::class);
        $this->app->bind(CompetitorProviderInterface::class, UnconfiguredCompetitorProvider::class);
        $this->app->bind(PaymentGatewayInterface::class, NullPaymentGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (app()->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Paginator::useBootstrapFive();

        Gate::policy(Article::class, ArticlePolicy::class);
        Gate::policy(Audit::class, AuditPolicy::class);
        Gate::policy(SeoIssue::class, SeoIssuePolicy::class);
        Gate::policy(GscConnection::class, GscConnectionPolicy::class);
        Gate::policy(ManagedKeyword::class, ManagedKeywordPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(ApplicationSetting::class, ApplicationSettingPolicy::class);
        Gate::policy(ActivityLog::class, ActivityLogPolicy::class);
        Gate::policy(AiSeoAnalysis::class, AiSeoAnalysisPolicy::class);

        Gate::define('view-performance', static fn (User $user): bool => $user->isActive());
        Gate::define('view-reports', static fn (User $user): bool => $user->isActive());
        Gate::define('export-reports', static fn (User $user): bool => $user->isActive());
        Gate::define('manage-settings', static fn (User $user): bool => $user->isActive() && $user->isAdmin());
        Gate::define('manage-users', static fn (User $user): bool => $user->isActive() && $user->isAdmin());

        RateLimiter::for('sensitive-mutations', static function (Request $request): Limit {
            $key = $request->user() ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(30)->by($key);
        });

        RateLimiter::for('report-exports', static function (Request $request): Limit {
            $key = $request->user() ? 'user:'.$request->user()->id : 'ip:'.$request->ip();

            return Limit::perMinute(15)->by($key);
        });

        RateLimiter::for('otp-requests', static function (Request $request): Limit {
            $email = strtolower(trim((string) $request->input('email', $request->user()?->email ?? '')));
            $key = 'otp-req:'.$request->ip().':'.sha1($email);

            return Limit::perMinute(5)->by($key);
        });

        RateLimiter::for('otp-verify', static function (Request $request): Limit {
            return Limit::perMinute(10)->by('otp-verify:'.$request->ip());
        });

        View::composer(['partials.topbar', 'partials.sidebar', 'partials.mobile-nav', 'layouts.app'], function (\Illuminate\View\View $view): void {
            $request = request();
            $cached = $request->attributes->get('_v2_shell_context');
            if (is_array($cached)) {
                $view->with($cached);

                return;
            }

            $user = auth()->user();
            if (! ($user instanceof User)) {
                $payload = [
                    'activeCompany' => null,
                    'accessibleCompanies' => collect(),
                    'activeCompanyRole' => null,
                    'isActiveCompanyAdmin' => false,
                    'companySubscription' => null,
                    'sidebarSubscription' => null,
                    'masterSupportContext' => null,
                ];
                $request->attributes->set('_v2_shell_context', $payload);
                $view->with($payload);

                return;
            }

            try {
                $tenantContext = app(TenantContextService::class);
                $activeCompany = $tenantContext->resolveActiveCompany($user, $request);
                $accessibleCompanies = $tenantContext->accessibleCompanies($user);
                $activeCompanyRole = $activeCompany ? $user->companyRoleFor($activeCompany) : null;
                $isActiveCompanyAdmin = $activeCompany ? $tenantContext->canManageCompany($user, $activeCompany) : false;
                $entitlementSvc = app(CompanyEntitlementService::class);
                $companySubscription = $activeCompany ? $entitlementSvc->resolveForCompany($activeCompany) : null;
                $sidebarSubscription = $activeCompany ? $entitlementSvc->sidebarSubscriptionSummary($activeCompany, $user) : null;
                $masterSupportContext = $tenantContext->supportContext($user, $request);

                $payload = [
                    'activeCompany' => $activeCompany,
                    'accessibleCompanies' => $accessibleCompanies,
                    'activeCompanyRole' => $activeCompanyRole,
                    'isActiveCompanyAdmin' => $isActiveCompanyAdmin,
                    'companySubscription' => $companySubscription,
                    'sidebarSubscription' => $sidebarSubscription,
                    'masterSupportContext' => $masterSupportContext,
                ];
            } catch (\Throwable) {
                $payload = [
                    'activeCompany' => null,
                    'accessibleCompanies' => collect(),
                    'activeCompanyRole' => null,
                    'isActiveCompanyAdmin' => false,
                    'companySubscription' => null,
                    'sidebarSubscription' => null,
                    'masterSupportContext' => null,
                ];
            }

            $request->attributes->set('_v2_shell_context', $payload);
            $view->with($payload);
        });

        View::composer('partials.topbar', function (\Illuminate\View\View $view): void {
            $request = request();
            $cached = $request->attributes->get('_v2_topbar_context');
            if (is_array($cached)) {
                $view->with($cached);

                return;
            }

            $user = auth()->user();
            $activeWebsite = null;
            $activeCompany = null;
            $topbarWebsites = collect();

            if ($user instanceof User) {
                try {
                    $shell = $request->attributes->get('_v2_shell_context');
                    $activeCompany = is_array($shell) ? ($shell['activeCompany'] ?? null) : app(TenantContextService::class)->resolveActiveCompany($user, $request);
                    $websiteAccess = app(WebsiteAccessService::class);
                    $activeWebsite = $websiteAccess->resolveSelectedWebsite($request);
                    $topbarWebsites = $websiteAccess->accessibleWebsites($user);
                } catch (\Throwable) {
                    $topbarWebsites = collect();
                    $activeWebsite = null;
                }
            }

            $payload = [
                'topbarWebsites' => $topbarWebsites,
                'topbarActiveWebsite' => $activeWebsite,
                'gscTopbarStatus' => app(DashboardSummaryService::class)->getTopbarGscStatus($activeWebsite, $activeCompany),
            ];
            $request->attributes->set('_v2_topbar_context', $payload);
            $view->with($payload);
        });

        View::composer(['partials.topbar', 'layouts.app', 'auth.login'], function (\Illuminate\View\View $view): void {
            $request = request();
            $status = $request->attributes->get('_v2_maintenance_status');
            if (! is_array($status)) {
                $status = app(MaintenanceModeService::class)->settings();
                $request->attributes->set('_v2_maintenance_status', $status);
            }
            $view->with('maintenanceStatus', $status);
        });

        View::composer(['partials.sidebar', 'partials.mobile-nav'], function (\Illuminate\View\View $view): void {
            $request = request();
            $enabled = $request->attributes->get('_v2_ranking_beta');
            if (! is_bool($enabled)) {
                $enabled = app(RankingBetaSettingsService::class)->isEnabled();
                $request->attributes->set('_v2_ranking_beta', $enabled);
            }
            $view->with('rankingBetaEnabled', $enabled);
        });
    }
}
