<?php

namespace App\Http\Middleware;

use App\Services\Tenancy\TenantContextService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyAdmin
{
    public function __construct(
        private readonly TenantContextService $tenantContext,
    ) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || ! $user->isActive()) {
            abort(403);
        }

        $company = $this->tenantContext->resolveActiveCompany($user, $request);

        if ($company === null) {
            return redirect()->route('onboarding.index')
                ->with('error', 'Buat atau pilih perusahaan terlebih dahulu untuk mengelola workspace.');
        }

        if (! $this->tenantContext->canManageCompany($user, $company)) {
            abort(403, 'Akses ditolak. Halaman ini khusus untuk Company Admin perusahaan aktif.');
        }

        return $next($request);
    }
}
