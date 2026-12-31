<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformCapability
{
    /**
     * Enforce granular Master Admin platform capabilities on the backend.
     * Supports multiple capabilities (user must possess at least one listed capability).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$capabilities): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isActive() || ! $user->isMasterAdmin()) {
            abort(403, 'Akses ditolak. Otorisasi Master Admin diperlukan.');
        }

        if ($capabilities === []) {
            return $next($request);
        }

        foreach ($capabilities as $capability) {
            if ($user->hasPlatformCapability($capability)) {
                return $next($request);
            }
        }

        abort(403, 'Akses ditolak. Peran platform Anda tidak memiliki kapabilitas yang diperlukan untuk aksi ini.');
    }
}
