<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\StudentSubjectEnrollment;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Services\AuditLogger;
use App\Services\Students\EnrollmentService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class GroupService
{
    public const FIELDS = ['academic_period_id', 'academic_level_id', 'campus_id', 'shift_id', 'classroom_id', 'code', 'name', 'capacity', 'homeroom_teacher_id'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly TeachingAssignmentService $assignments,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(int $institutionId, array $data): AcademicGroup
    {
        $this->assertPeriodOpen((int) $data['academic_period_id']);

        return DB::transaction(function () use ($institutionId, $data) {
            $group = AcademicGroup::create([...Arr::only($data, self::FIELDS), 'institution_id' => $institutionId, 'is_active' => true]);
            $this->audit->log('group.created', $group, [], Arr::only($group->getAttributes(), self::FIELDS));

            if (! empty($data['subject_ids'])) {
                $this->addSubjects($group, $data['subject_ids']);
            }

            return $group;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(AcademicGroup $group, array $data): AcademicGroup
    {
        $this->assertPeriodOpen($group->academic_period_id);
        if (isset($data['academic_period_id']) && (int) $data['academic_period_id'] !== $group->academic_period_id) {
            throw new BusinessRuleException('El periodo de un grupo no se cambia; cree el grupo en el nuevo periodo.', 'period_immutable');
        }

        return DB::transaction(function () use ($group, $data) {
            $old = Arr::only($group->getAttributes(), self::FIELDS);
            $group->fill(Arr::only($data, self::FIELDS))->save();
            $changes = Arr::except($group->getChanges(), ['updated_at']);
            if ($changes !== []) {
                $this->audit->log('group.updated', $group, Arr::only($old, array_keys($changes)), $changes);
            }

            return $group;
        });
    }

    public function setActive(AcademicGroup $group, bool $active): AcademicGroup
    {
        if (! $active && $group->offerings()->whereHas('leadAssignment')->exists()) {
            throw new BusinessRuleException('El grupo tiene docentes asignados. Retírelos antes de inactivarlo.', 'group_has_assignments');
        }
        $group->forceFill(['is_active' => $active])->save();
        $this->audit->log($active ? 'group.activated' : 'group.deactivated', $group, ['is_active' => ! $active], ['is_active' => $active]);

        return $group;
    }

    /**
     * Agrega asignaturas al grupo; las ya presentes se ignoran y las retiradas se reactivan.
     *
     * @param  list<int>  $subjectIds
     * @param  array<int, float>  $hours  horas semanales por asignatura (opcional)
     * @return list<SubjectOffering>
     */
    public function addSubjects(AcademicGroup $group, array $subjectIds, array $hours = []): array
    {
        $this->assertPeriodOpen($group->academic_period_id);

        return DB::transaction(function () use ($group, $subjectIds, $hours) {
            $subjects = Subject::query()->whereIn('id', $subjectIds)->where('institution_id', $group->institution_id)->get();
            $inactive = $subjects->where('is_active', false)->pluck('name');
            if ($inactive->isNotEmpty()) {
                throw new BusinessRuleException('Asignaturas inactivas: '.$inactive->implode(', '));
            }

            $created = [];
            foreach ($subjects as $subject) {
                $offering = SubjectOffering::firstOrNew(['academic_group_id' => $group->id, 'subject_id' => $subject->id]);
                if ($offering->exists && $offering->status === 'active') {
                    continue;
                }
                $offering->fill([
                    'institution_id' => $group->institution_id,
                    'academic_period_id' => $group->academic_period_id,
                    'weekly_hours' => $hours[$subject->id] ?? $subject->default_weekly_hours,
                    'status' => 'active',
                ])->save();
                $created[] = $offering;
            }

            if ($created !== []) {
                // Los estudiantes ya matriculados quedan inscritos en las nuevas asignaturas.
                app(EnrollmentService::class)->syncGroup($group);
                $this->audit->log('group.subjects_added', $group, [], ['subjects' => collect($created)->map(fn ($o) => $o->subject->code)->all()]);
            }

            return $created;
        });
    }

    public function updateOfferingHours(SubjectOffering $offering, float $hours): SubjectOffering
    {
        $this->assertPeriodOpen($offering->academic_period_id);

        return DB::transaction(function () use ($offering, $hours) {
            $offering = SubjectOffering::whereKey($offering->id)->lockForUpdate()->firstOrFail();
            $lead = $offering->leadAssignment()->with('teacher')->first();
            if ($lead && $lead->teacher->max_weekly_hours !== null) {
                $others = $lead->teacher->assignedHoursIn($offering->academic_period_id) - (float) $lead->assigned_hours;
                if ($others + $hours > (float) $lead->teacher->max_weekly_hours) {
                    throw new BusinessRuleException('Con esa intensidad el docente asignado superaría su carga máxima semanal.', 'teacher_overloaded');
                }
            }
            $old = (float) $offering->weekly_hours;
            $offering->forceFill(['weekly_hours' => $hours])->save();
            $lead?->forceFill(['assigned_hours' => $hours])->save();
            $this->audit->log('offering.hours_updated', $offering, ['weekly_hours' => $old], ['weekly_hours' => $hours]);

            return $offering;
        });
    }

    /** Retira una asignatura del grupo. Sin historial se elimina; con historial se marca retirada. */
    public function removeOffering(SubjectOffering $offering): void
    {
        $this->assertPeriodOpen($offering->academic_period_id);

        DB::transaction(function () use ($offering) {
            $this->assignments->unassign($offering);
            $code = $offering->subject->code;
            $hasStudents = StudentSubjectEnrollment::where('subject_offering_id', $offering->id)->exists();
            if ($offering->assignments()->exists() || $hasStudents) {
                $offering->forceFill(['status' => 'cancelled'])->save();
                // Las inscripciones (y sus notas) se conservan como historial.
                StudentSubjectEnrollment::where('subject_offering_id', $offering->id)->where('status', 'active')->update(['status' => 'cancelled']);
            } else {
                $offering->delete();
            }
            $this->audit->log('group.subject_removed', $offering->group, ['subject' => $code], []);
        });
    }

    private function assertPeriodOpen(int $periodId): void
    {
        if (AcademicPeriod::findOrFail($periodId)->isClosed()) {
            throw new BusinessRuleException('El periodo académico está cerrado; sus grupos no se pueden modificar.', 'period_closed');
        }
    }
}
