<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\AcademicPeriod;
use App\Models\Schedule;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardWidget;
use App\Services\Scheduling\ScheduleService;
use App\Support\InstitutionContext;

/** Asignaturas cuyo horario semanal no cubre la intensidad horaria del grupo. */
class IncompleteSchedulesWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'incomplete_schedules';
    }

    public function permission(): string
    {
        return 'schedules.view';
    }

    public function resolve(User $user, DashboardFilters $filters): array
    {
        $inst = InstitutionContext::idFor($user);
        $period = $filters->academicPeriodId ? AcademicPeriod::find($filters->academicPeriodId) : AcademicPeriod::currentFor($inst);
        $classMinutes = ScheduleService::classMinutes($inst);
        $offerings = SubjectOffering::where('institution_id', $inst)->where('academic_period_id', $period?->id ?? 0)->where('status', 'active')->get(['id', 'weekly_hours']);
        $minutes = Schedule::query()->active()->whereIn('subject_offering_id', $offerings->pluck('id'))->get(['subject_offering_id', 'start_time', 'end_time'])
            ->groupBy('subject_offering_id')->map(fn ($rows) => $rows->sum(fn (Schedule $s) => $s->minutes()));
        $incomplete = $offerings->filter(fn ($o) => ($minutes[$o->id] ?? 0) < (float) $o->weekly_hours * $classMinutes)->count();

        return [
            'type' => 'kpi',
            'title' => 'Asignaturas con horario incompleto',
            'value' => $incomplete,
            'description' => $offerings->isEmpty() ? 'No hay asignaturas programadas' : sprintf('%d de %d con horario completo', $offerings->count() - $incomplete, $offerings->count()),
            'tone' => $incomplete > 0 ? 'warning' : 'default',
        ];
    }
}
