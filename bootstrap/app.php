<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnforceMaintenanceMode;
use App\Http\Middleware\EnforceSupportSessionReadOnly;
use App\Http\Middleware\EnsureCompanyAdmin;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureMasterAdmin;
use App\Http\Middleware\EnsurePlatformCapability;
use App\Http\Middleware\EnsureRankingBetaEnabled;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxies = env('TRUSTED_PROXIES');
        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            $proxies = trim($trustedProxies) === '*'
                ? '*'
                : array_values(array_filter(array_map('trim', explode(',', $trustedProxies))));

            if ($proxies !== []) {
                $middleware->trustProxies(at: $proxies);
            }
        }

        $middleware->web(append: [
            AddSecurityHeaders::class,
            EnforceMaintenanceMode::class,
            EnforceSupportSessionReadOnly::class,
        ]);

        $middleware->prependToPriorityList(
            AuthenticatesRequests::class,
            EnforceMaintenanceMode::class,
        );

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'company-admin' => EnsureCompanyAdmin::class,
            'feature' => EnsureFeatureEnabled::class,
            'master-admin' => EnsureMasterAdmin::class,
            'platform-capability' => EnsurePlatformCapability::class,
            'ranking-beta' => EnsureRankingBetaEnabled::class,
            'role' => EnsureUserHasRole::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
