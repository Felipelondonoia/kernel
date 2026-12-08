<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\AcademicPeriod;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardWidget;

/** Para el docente: su carga del periodo vigente. */
class MyTeachingLoadWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'my_teaching_load';
    }

    public function permission(): string
    {
        return 'teachers.view_own';
    }

    public function resolve(User $user, DashboardFilters $filters): array
    {
        $teacher = $user->teacherProfile();
        if (! $teacher) {
            return ['type' => 'list', 'title' => 'Mi carga académica', 'items' => [['label' => 'Perfil docente', 'value' => 'Su cuenta no está vinculada a un docente']]];
        }

        $period = AcademicPeriod::currentFor($teacher->institution_id);
        $rows = TeachingAssignment::with(['offering.subject:id,name', 'offering.group:id,code'])
            ->where('teacher_id', $teacher->id)->where('status', 'active')
            ->whereHas('offering', fn ($q) => $q->where('academic_period_id', $period?->id ?? 0))
            ->get();
        $hours = (float) $rows->sum('assigned_hours');
        $max = $teacher->max_weekly_hours !== null ? (float) $teacher->max_weekly_hours : null;

        return [
            'type' => 'list',
            'title' => 'Mi carga académica',
            'items' => [
                ['label' => 'Periodo', 'value' => $period?->name ?? 'Sin periodo vigente'],
                ['label' => 'Horas semanales', 'value' => $max ? sprintf('%s de %s', $hours + 0, $max + 0) : (string) ($hours + 0)],
                ['label' => 'Grupos', 'value' => (string) $rows->pluck('offering.group.code')->filter()->unique()->count()],
                ['label' => 'Asignaturas', 'value' => $rows->pluck('offering.subject.name')->unique()->sort()->implode(', ') ?: 'Sin asignar'],
            ],
        ];
    }
}
