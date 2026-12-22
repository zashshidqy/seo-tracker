<?php

namespace App\Http\Controllers;

use App\Services\Dashboard\DashboardSummaryService;
use App\Services\Monitoring\SystemHealthService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        DashboardSummaryService $summaryService,
        SystemHealthService $healthService
    ): View {
        $summary = $summaryService->getSummary();

        return view('dashboard.index', [
            'user' => $request->user(),
            'gsc' => $summary['gsc'],
            'audit' => $summary['audit'],
            'system' => $summary['system'],
            'health' => $healthService->snapshot(),
        ]);
    }
}
