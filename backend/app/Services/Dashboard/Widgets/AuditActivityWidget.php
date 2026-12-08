<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardWidget;
use Carbon\CarbonPeriod;

class AuditActivityWidget implements DashboardWidget
{
    use ScopesToInstitution;

    public function key(): string
    {
        return 'audit_activity';
    }

    public function permission(): string
    {
        return 'audit.view';
    }

    public function resolve(User $user, DashboardFilters $filters): array
    {
        $counts = $this->scopeInstitution(AuditLog::query(), $user)
            ->whereBetween('created_at', [$filters->from, $filters->to])
            ->selectRaw('DATE(created_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $data = [];
        foreach (CarbonPeriod::create($filters->from, '1 day', $filters->to) as $day) {
            $key = $day->toDateString();
            $data[] = ['label' => $key, 'value' => (int) ($counts[$key] ?? 0)];
        }

        return [
            'type' => 'series',
            'title' => 'Operaciones auditadas por día',
            'data' => $data,
        ];
    }
}
