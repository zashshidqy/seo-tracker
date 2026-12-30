<?php

namespace App\Http\Middleware;

use App\Services\Tenancy\TenantContextService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforceSupportSessionReadOnly
{
    public function __construct(
        private readonly TenantContextService $tenantContext,
    ) {}

    /**
     * When a Master Admin is inside a Secure Support Session:
     * - Read-Only mode strictly blocks mutating requests (POST/PUT/PATCH/DELETE) except support-exit and logout.
     * - Even Read-Write mode blocks high-risk permanent deletion, billing, and company ownership mutations from customer routes.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || ! $user->isMasterAdmin()) {
            return $next($request);
        }

        $support = $this->tenantContext->supportContext($user, $request);
        if ($support === null) {
            return $next($request);
        }

        // Always allow safe read verbs, exiting support mode, logging out, or working inside Master Admin Console
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
            || $request->routeIs('master-admin.*', 'logout')
        ) {
            return $next($request);
        }

        if ($support['is_read_only']) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sesi Support Master Admin aktif dalam mode READ-ONLY. Aksi perubahan data diblokir.',
                ], 403);
            }

            return back()->with('error', 'Aksi diblokir: Secure Support Session Anda berada dalam mode READ-ONLY. Keluar dan buka ulang dengan mode Write + konfirmasi password bila perubahan benar-benar diperlukan.');
        }

        // Even in Read-Write support mode, block sensitive irreversible / billing / admin-reset actions from customer UI
        if ($request->routeIs('admin.data-management.reset', 'company.subscription.change', 'websites.destroy', 'articles.destroy')) {
            abort(403, 'Aksi sensitif (penghapusan/billing) dibatasi selama Support Session dan memerlukan otorisasi langsung di Master Admin Console.');
        }

        return $next($request);
    }
}
