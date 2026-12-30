<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMasterAdmin
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isActive() || ! $user->isMasterAdmin()) {
            abort(403, 'Akses ditolak. Panel ini khusus untuk Master Admin platform SEO TRACKER.');
        }

        return $next($request);
    }
}
