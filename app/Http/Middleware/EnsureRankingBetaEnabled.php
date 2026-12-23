<?php

namespace App\Http\Middleware;

use App\Services\Ranking\RankingBetaSettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRankingBetaEnabled
{
    public function __construct(private readonly RankingBetaSettingsService $betaSettings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->betaSettings->isEnabled()) {
            abort(404);
        }

        return $next($request);
    }
}
