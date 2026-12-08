<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\DashboardSummaryRequest;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class DashboardController extends Controller
{
    public function summary(DashboardSummaryRequest $request, DashboardService $dashboard): JsonResponse
    {
        Gate::authorize('dashboard.view');
        $filters = DashboardFilters::fromArray($request->validated());

        return response()->json([
            'data' => [
                'filters' => ['from' => $filters->from->toDateString(), 'to' => $filters->to->toDateString()],
                'widgets' => $dashboard->summary($request->user(), $filters),
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }
}
