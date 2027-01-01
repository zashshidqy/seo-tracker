<?php

namespace App\Http\Controllers;

use App\Services\Monitoring\SystemHealthService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonitoringController extends Controller
{
    public function index(Request $request, SystemHealthService $healthService): View
    {
        abort_unless($request->user()?->isMasterAdmin() ?? false, 403);

        return view('monitoring.index', [
            'user' => $request->user(),
            'health' => $healthService->snapshot(),
        ]);
    }
}
