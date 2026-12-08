<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\Teacher;
use App\Models\User;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardWidget;
use App\Support\InstitutionContext;

class ActiveTeachersWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'active_teachers';
    }

    public function permission(): string
    {
        return 'teachers.view';
    }

    public function resolve(User $user, DashboardFilters $filters): array
    {
        $base = Teacher::where('institution_id', InstitutionContext::idFor($user));
        $active = (clone $base)->where('status', 'active')->count();
        $onLeave = (clone $base)->where('status', 'on_leave')->count();

        return [
            'type' => 'kpi',
            'title' => 'Docentes activos',
            'value' => $active,
            'description' => $onLeave > 0 ? "{$onLeave} en licencia" : 'Ninguno en licencia',
        ];
    }
}
