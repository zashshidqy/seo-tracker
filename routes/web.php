<?php

use App\Http\Controllers\AiSeoAssistantController;
use App\Http\Controllers\AiUsageController;
use App\Http\Controllers\ArticleController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GoogleConnectionController;
use App\Http\Controllers\GscPerformanceController;
use App\Http\Controllers\KeywordMonitorController;
use App\Http\Controllers\ManualSerpCheckController;
use App\Http\Controllers\OperationsMonitorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SeoIssueController;
use App\Http\Controllers\SerpRankingController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:15,1')
        ->name('login.store');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:sensitive-mutations')
        ->name('profile.password.update');

    // Article Management & Imports (authorization enforced via ArticlePolicy)
    Route::get('/articles', [ArticleController::class, 'index'])->name('articles.index');
    Route::get('/articles/create', [ArticleController::class, 'create'])->name('articles.create');
    Route::post('/articles', [ArticleController::class, 'store'])->name('articles.store');
    Route::post('/articles/import/csv', [ArticleController::class, 'importCsv'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.import.csv');
    Route::post('/articles/import/sitemap', [ArticleController::class, 'importSitemap'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.import.sitemap');
    Route::post('/articles/backfill-titles', [ArticleController::class, 'backfillTitles'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.backfill-titles');
    Route::post('/articles/sync-yoast-keywords', [ArticleController::class, 'syncYoastKeywords'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.sync-yoast-keywords');
    Route::get('/articles/{article}', [ArticleController::class, 'show'])->name('articles.show');
    Route::get('/articles/{article}/edit', [ArticleController::class, 'edit'])->name('articles.edit');
    Route::put('/articles/{article}', [ArticleController::class, 'update'])->name('articles.update');
    Route::patch('/articles/{article}/focus-keyword', [ArticleController::class, 'updateFocusKeyword'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.focus-keyword.update');
    Route::post('/articles/{article}/sync-yoast-keyword', [ArticleController::class, 'syncYoastKeyword'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.sync-yoast-keyword');
    Route::delete('/articles/{article}', [ArticleController::class, 'destroy'])->name('articles.destroy');

    // SEO Audits & Snapshots
    Route::post('/articles/{article}/audits', [AuditController::class, 'store'])
        ->middleware('throttle:sensitive-mutations')
        ->name('articles.audits.store');
    Route::get('/audits', [AuditController::class, 'index'])->name('audits.index');
    Route::get('/audits/compare', [AuditController::class, 'compare'])->name('audits.compare');
    Route::get('/audits/{audit}/status', [AuditController::class, 'status'])->name('audits.status');
    Route::get('/audits/{audit}', [AuditController::class, 'show'])->name('audits.show');

    // SEO Issues Workflow
    Route::get('/seo-issues', [SeoIssueController::class, 'index'])->name('seo-issues.index');
    Route::get('/seo-issues/{issue}', [SeoIssueController::class, 'show'])->name('seo-issues.show');
    Route::patch('/seo-issues/{issue}', [SeoIssueController::class, 'update'])->name('seo-issues.update');

    // GSC Performance & Sync
    Route::get('/performance', [GscPerformanceController::class, 'index'])->name('performance.index');
    Route::post('/google/sync', [GscPerformanceController::class, 'sync'])
        ->middleware('throttle:sensitive-mutations')
        ->name('google.sync');
    Route::get('/google/sync-runs', [GscPerformanceController::class, 'syncRuns'])->name('google.sync-runs.index');
    Route::get('/google/sync-runs/{syncRun}/status', [GscPerformanceController::class, 'syncRunStatus'])->name('google.sync-runs.status');

    // Keyword Monitor (Pure Google Search Console Query Performance)
    Route::get('/keywords', [KeywordMonitorController::class, 'index'])->name('keywords.index');
    Route::post('/keywords/sync', [KeywordMonitorController::class, 'sync'])
        ->middleware('throttle:sensitive-mutations')
        ->name('keywords.sync');
    Route::get('/keywords/sync/{syncHistory}/status', [KeywordMonitorController::class, 'syncStatus'])
        ->name('keywords.sync.status');
    Route::get('/keywords/{queryHash}', [KeywordMonitorController::class, 'show'])->name('keywords.show');

    // SERP Ranking (Beta — 100% Free Manual Keyword Management & Article Position Observation)
    Route::get('/serp-ranking', [SerpRankingController::class, 'index'])->name('serp-ranking.index');
    Route::get('/serp-ranking/create', [SerpRankingController::class, 'create'])->name('serp-ranking.create');
    Route::post('/serp-ranking', [SerpRankingController::class, 'store'])
        ->middleware('throttle:sensitive-mutations')
        ->name('serp-ranking.store');
    Route::post('/serp-ranking/checks', [ManualSerpCheckController::class, 'store'])
        ->middleware('throttle:sensitive-mutations')
        ->name('serp-ranking.checks.store');
    Route::get('/serp-ranking/{managedKeyword}', [SerpRankingController::class, 'show'])->name('serp-ranking.show');
    Route::get('/serp-ranking/{managedKeyword}/edit', [SerpRankingController::class, 'edit'])->name('serp-ranking.edit');
    Route::put('/serp-ranking/{managedKeyword}', [SerpRankingController::class, 'update'])
        ->middleware('throttle:sensitive-mutations')
        ->name('serp-ranking.update');
    Route::patch('/serp-ranking/{managedKeyword}/toggle-active', [SerpRankingController::class, 'toggleActive'])
        ->middleware('throttle:sensitive-mutations')
        ->name('serp-ranking.toggle-active');
    Route::delete('/serp-ranking/{managedKeyword}', [SerpRankingController::class, 'destroy'])
        ->middleware('throttle:sensitive-mutations')
        ->name('serp-ranking.destroy');

    // Legacy aliases preserved so existing links/bookmarks never break
    Route::post('/keywords/manual-checks', [ManualSerpCheckController::class, 'store'])
        ->middleware('throttle:sensitive-mutations')
        ->name('keywords.manual-checks.store');
    Route::get('/manage-keywords', [SerpRankingController::class, 'index'])->name('manage-keywords.index');
    Route::get('/manage-keywords/create', [SerpRankingController::class, 'create'])->name('manage-keywords.create');
    Route::post('/manage-keywords', [SerpRankingController::class, 'store'])
        ->middleware('throttle:sensitive-mutations')
        ->name('manage-keywords.store');
    Route::get('/manage-keywords/{managedKeyword}', [SerpRankingController::class, 'show'])->name('manage-keywords.show');
    Route::get('/manage-keywords/{managedKeyword}/edit', [SerpRankingController::class, 'edit'])->name('manage-keywords.edit');
    Route::put('/manage-keywords/{managedKeyword}', [SerpRankingController::class, 'update'])
        ->middleware('throttle:sensitive-mutations')
        ->name('manage-keywords.update');
    Route::patch('/manage-keywords/{managedKeyword}/toggle-active', [SerpRankingController::class, 'toggleActive'])
        ->middleware('throttle:sensitive-mutations')
        ->name('manage-keywords.toggle-active');
    Route::delete('/manage-keywords/{managedKeyword}', [SerpRankingController::class, 'destroy'])
        ->middleware('throttle:sensitive-mutations')
        ->name('manage-keywords.destroy');

    // Reports & Export (PDF / Excel)
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export/pdf', [ReportController::class, 'exportPdf'])
        ->middleware('throttle:report-exports')
        ->name('reports.export.pdf');
    Route::get('/reports/export/excel', [ReportController::class, 'exportExcel'])
        ->middleware('throttle:report-exports')
        ->name('reports.export.excel');

    // AI SEO Assistant & Personal AI Usage / Credits
    Route::get('/ai-seo-assistant', [AiSeoAssistantController::class, 'index'])->name('ai.assistant.index');
    Route::post('/ai-seo-assistant/analyze', [AiSeoAssistantController::class, 'analyze'])
        ->middleware('throttle:sensitive-mutations')
        ->name('ai.assistant.analyze');
    Route::get('/ai-seo-assistant/analyses/{analysis}', [AiSeoAssistantController::class, 'show'])->name('ai.assistant.show');
    Route::get('/ai-usage', [AiUsageController::class, 'index'])->name('ai.usage.index');

    // Admin-only Settings, Google OAuth Connection, Operations & User Management
    Route::middleware('role:admin')->group(function () {
        Route::get('/ai-usage/admin', [AiUsageController::class, 'admin'])->name('ai.usage.admin');
        Route::put('/ai-usage/admin/settings', [AiUsageController::class, 'updateSettings'])->name('ai.usage.admin.settings');
        Route::put('/ai-usage/admin/users/{user}/quota', [AiUsageController::class, 'updateUserQuota'])->name('ai.usage.admin.user-quota');
        Route::get('/google/connection', [GoogleConnectionController::class, 'show'])->name('google.connection.show');
        Route::get('/google/connect', [GoogleConnectionController::class, 'connect'])
            ->middleware('throttle:sensitive-mutations')
            ->name('google.connect');
        Route::get('/google/callback', [GoogleConnectionController::class, 'callback'])->name('google.callback');
        Route::post('/google/properties', [GoogleConnectionController::class, 'selectProperty'])->name('google.properties.select');
        Route::post('/google/test', [GoogleConnectionController::class, 'test'])
            ->middleware('throttle:sensitive-mutations')
            ->name('google.test');
        Route::post('/google/disconnect', [GoogleConnectionController::class, 'disconnect'])->name('google.disconnect');

        Route::get('/operations', [OperationsMonitorController::class, 'index'])->name('operations.index');
        Route::post('/operations/failed-jobs/{uuid}/retry', [OperationsMonitorController::class, 'retryFailedJob'])->name('operations.failed-jobs.retry');
        Route::delete('/operations/failed-jobs/{uuid}', [OperationsMonitorController::class, 'forgetFailedJob'])->name('operations.failed-jobs.forget');

        Route::get('/settings', [SettingController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [SettingController::class, 'update'])->name('settings.update');

        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('users.toggle-active');
    });
});
