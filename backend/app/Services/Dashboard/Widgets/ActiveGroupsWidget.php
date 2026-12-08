<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\User;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardWidget;
use App\Support\InstitutionContext;

class ActiveGroupsWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'active_groups';
    }

    public function permission(): string
    {
        return 'groups.view';
    }

    public function resolve(User $user, DashboardFilters $filters): array
    {
        $inst = InstitutionContext::idFor($user);
        $period = $filters->academicPeriodId ? AcademicPeriod::find($filters->academicPeriodId) : AcademicPeriod::currentFor($inst);
        $groups = AcademicGroup::where('institution_id', $inst)->where('academic_period_id', $period?->id ?? 0)->where('is_active', true);
        $capacity = (int) (clone $groups)->sum('capacity');

        return [
            'type' => 'kpi',
            'title' => 'Grupos activos',
            'value' => $groups->count(),
            'description' => ($period?->name ?? 'Sin periodo vigente').' · '.number_format($capacity, 0, ',', '.').' cupos',
        ];
    }
}
