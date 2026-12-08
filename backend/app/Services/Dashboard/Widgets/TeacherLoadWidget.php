<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\AcademicPeriod;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Academic\TeachingAssignmentService;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardWidget;
use App\Support\InstitutionContext;

/** Horas semanales asignadas por docente activo en el periodo vigente. */
class TeacherLoadWidget implements DashboardWidget
{
    public function __construct(private readonly TeachingAssignmentService $assignments) {}

    public function key(): string
    {
        return 'teacher_load';
    }

    public function permission(): string
    {
        return 'teaching_assignments.view';
    }

    public function resolve(User $user, DashboardFilters $filters): array
    {
        $inst = InstitutionContext::idFor($user);
        $period = $filters->academicPeriodId ? AcademicPeriod::find($filters->academicPeriodId) : AcademicPeriod::currentFor($inst);
        $teachers = Teacher::with('person')->where('institution_id', $inst)->where('status', 'active')->get();
        $loads = $period ? $this->assignments->loadsByTeacher($teachers->pluck('id')->all(), $period->id) : [];

        return [
            'type' => 'distribution',
            'title' => 'Carga semanal por docente (horas)',
            'data' => $teachers
                ->map(fn (Teacher $t) => ['label' => trim($t->person->first_name.' '.$t->person->last_name), 'value' => $loads[$t->id] ?? 0.0])
                ->sortByDesc('value')->values()->all(),
        ];
    }
}
