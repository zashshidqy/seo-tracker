<?php

namespace App\Http\Middleware;

use App\Services\Settings\MaintenanceModeService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceMaintenanceMode
{
    public function __construct(private readonly MaintenanceModeService $maintenanceService) {}

    public function handle(Request $request, Closure $next): Response
    {
        $maintenance = $this->maintenanceService->settings();

        if (! $maintenance['enabled']) {
            return $next($request);
        }

        // Always allow health probe and authentication endpoints so administrators
        // are never locked out and non-admin sessions can log out cleanly.
        if ($request->is('up', 'login', 'logout') || $request->routeIs('login', 'login.store', 'logout')) {
            return $next($request);
        }

        $user = $request->user();

        if ($user !== null && $user->isActive() && $user->isAdmin()) {
            return $next($request);
        }

        $retryAfter = (string) $maintenance['retry_after_seconds'];

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => $maintenance['title'],
                'maintenance' => true,
                'title' => $maintenance['title'],
                'description' => $maintenance['description'],
                'estimated_end_at' => $maintenance['eta_iso'],
            ], 503, [
                'Retry-After' => $retryAfter,
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            ]);
        }

        return response()
            ->view('errors.maintenance', [
                'maintenance' => $maintenance,
            ], 503)
            ->header('Retry-After', $retryAfter)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }
}
