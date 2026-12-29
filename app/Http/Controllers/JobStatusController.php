<?php

namespace App\Http\Controllers;

use App\Services\Queue\JobProgressTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JobStatusController extends Controller
{
    public function index(Request $request, JobProgressTracker $tracker): JsonResponse
    {
        $jobs = $tracker->snapshotForUser($request->user());
        $hasActive = collect($jobs)->contains(static fn (array $job): bool => ! ($job['is_terminal'] ?? false));

        return response()->json([
            'jobs' => $jobs,
            'has_active' => $hasActive,
            'checked_at' => now()->toIso8601String(),
        ]);
    }
}
