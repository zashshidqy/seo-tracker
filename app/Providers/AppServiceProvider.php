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
use App\Services\Seo\Crawler\DnsResolverInterface;
use App\Services\Seo\Crawler\NativeDnsResolver;
use App\Services\Serp\SerpProviderManager;
use App\Services\Serp\SerpRankProviderInterface;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->app->bind(SerpRankProviderInterface::class, static fn ($app): SerpRankProviderInterface => $app->make(SerpProviderManager::class)->activeProvider());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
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

        View::composer('partials.topbar', function (\Illuminate\View\View $view): void {
            $view->with('gscTopbarStatus', app(DashboardSummaryService::class)->getTopbarGscStatus());
        });
    }
}
