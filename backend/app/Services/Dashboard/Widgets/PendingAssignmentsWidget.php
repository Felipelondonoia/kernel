<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\AcademicPeriod;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardWidget;
use App\Support\InstitutionContext;

/** Asignaturas programadas en grupos que aún no tienen docente titular. */
class PendingAssignmentsWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'pending_assignments';
    }

    public function permission(): string
    {
        return 'teaching_assignments.view';
    }

    public function resolve(User $user, DashboardFilters $filters): array
    {
        $inst = InstitutionContext::idFor($user);
        $period = $filters->academicPeriodId ? AcademicPeriod::find($filters->academicPeriodId) : AcademicPeriod::currentFor($inst);
        $base = SubjectOffering::where('institution_id', $inst)->where('academic_period_id', $period?->id ?? 0)->where('status', 'active');
        $total = (clone $base)->count();
        $pending = (clone $base)->whereDoesntHave('leadAssignment')->count();

        return [
            'type' => 'kpi',
            'title' => 'Asignaturas sin docente',
            'value' => $pending,
            'description' => $total > 0 ? sprintf('%d de %d asignadas (%d %%)', $total - $pending, $total, round(($total - $pending) * 100 / $total)) : 'No hay asignaturas programadas',
            'tone' => $pending > 0 ? 'warning' : 'default',
        ];
    }
}
