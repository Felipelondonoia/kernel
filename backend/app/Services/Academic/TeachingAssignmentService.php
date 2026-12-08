<?php

namespace App\Services\Academic;

use App\Exceptions\BusinessRuleException;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Scheduling\ScheduleConflictService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asociación docente ↔ asignatura ↔ grupo.
 *
 * Reglas:
 *  1. La oferta debe estar activa y su periodo no cerrado.
 *  2. El docente debe estar activo, ser de la misma institución y estar habilitado para la asignatura.
 *  3. La carga semanal resultante no puede superar el máximo del docente.
 *  4. El docente no puede tener clases a la misma hora que el horario de la oferta.
 *  5. Un solo titular activo por oferta (garantizado además por índice único en MySQL).
 *  6. Reasignar o retirar cierra la asignación anterior (historial), nunca la borra.
 */
class TeachingAssignmentService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ScheduleConflictService $schedules,
    ) {}

    public function assign(User $actor, SubjectOffering $offering, Teacher $teacher): TeachingAssignment
    {
        return DB::transaction(function () use ($actor, $offering, $teacher) {
            // Bloqueos en orden fijo (oferta, docente) para serializar asignaciones concurrentes.
            $offering = SubjectOffering::whereKey($offering->id)->lockForUpdate()->firstOrFail();
            $teacher = Teacher::whereKey($teacher->id)->lockForUpdate()->firstOrFail();
            $offering->load(['period', 'subject', 'group']);

            $this->assertOfferingOpen($offering);
            $current = $offering->leadAssignment()->first();
            if ($current && $current->teacher_id === $teacher->id) {
                return $current;
            }

            foreach ($this->violations($offering, $teacher) as $violation) {
                throw new BusinessRuleException($violation['message'], $violation['code']);
            }

            if ($current) {
                $this->close($current);
            }

            $assignment = TeachingAssignment::create([
                'subject_offering_id' => $offering->id,
                'teacher_id' => $teacher->id,
                'role' => 'lead',
                'starts_on' => now()->toDateString(),
                'assigned_hours' => $offering->weekly_hours,
                'status' => 'active',
                'assigned_by' => $actor->id,
            ]);

            $this->audit->log('teaching_assignment.assigned', $offering, [
                'teacher_id' => $current?->teacher_id,
            ], [
                'teacher_id' => $teacher->id,
                'teacher' => $teacher->person->full_name,
                'subject' => $offering->subject->name,
                'group' => $offering->group?->code,
                'hours' => (float) $offering->weekly_hours,
            ]);

            return $assignment;
        });
    }

    public function unassign(SubjectOffering $offering): void
    {
        DB::transaction(function () use ($offering) {
            $offering = SubjectOffering::whereKey($offering->id)->lockForUpdate()->firstOrFail();
            $offering->load('period');
            $this->assertOfferingOpen($offering);

            $current = $offering->leadAssignment()->first();
            if (! $current) {
                return;
            }
            $this->close($current);
            $this->audit->log('teaching_assignment.removed', $offering, ['teacher_id' => $current->teacher_id], ['teacher_id' => null]);
        });
    }

    /**
     * Docentes candidatos para una oferta, con su carga y si pueden recibirla.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function candidates(SubjectOffering $offering): Collection
    {
        $offering->loadMissing(['subject', 'period']);
        $currentTeacherId = $offering->leadAssignment()->value('teacher_id');

        $teachers = Teacher::query()
            ->with('person')
            ->where('institution_id', $offering->institution_id)
            ->where(fn ($q) => $q->whereHas('subjects', fn ($s) => $s->whereKey($offering->subject_id))
                ->orWhere('id', $currentTeacherId ?? 0))
            ->get();

        $loads = $this->loadsByTeacher($teachers->pluck('id')->all(), $offering->academic_period_id);

        return $teachers->map(function (Teacher $t) use ($offering, $loads, $currentTeacherId) {
            $assigned = $loads[$t->id] ?? 0.0;
            $isCurrent = $t->id === $currentTeacherId;
            $violations = $isCurrent ? [] : $this->violations($offering, $t, $assigned);

            return [
                'id' => $t->id,
                'name' => $t->person->full_name,
                'employee_code' => $t->employee_code,
                'status' => $t->status->value,
                'assigned_hours' => $assigned,
                'max_weekly_hours' => $t->max_weekly_hours !== null ? (float) $t->max_weekly_hours : null,
                'is_current' => $isCurrent,
                'eligible' => $violations === [],
                'reason' => $violations[0]['message'] ?? null,
            ];
        })->sortBy([['eligible', 'desc'], ['assigned_hours', 'asc'], ['name', 'asc']])->values();
    }

    /**
     * @param  list<int>  $teacherIds
     * @return array<int, float>
     */
    public function loadsByTeacher(array $teacherIds, int $periodId): array
    {
        if ($teacherIds === []) {
            return [];
        }

        return TeachingAssignment::query()
            ->join('subject_offerings', 'subject_offerings.id', '=', 'teaching_assignments.subject_offering_id')
            ->whereIn('teaching_assignments.teacher_id', $teacherIds)
            ->where('teaching_assignments.status', 'active')
            ->where('subject_offerings.academic_period_id', $periodId)
            ->groupBy('teaching_assignments.teacher_id')
            ->selectRaw('teaching_assignments.teacher_id, SUM(teaching_assignments.assigned_hours) as total')
            ->pluck('total', 'teacher_id')
            ->map(fn ($v) => (float) $v)
            ->all();
    }

    /** @return list<array{code: string, message: string}> */
    private function violations(SubjectOffering $offering, Teacher $teacher, ?float $assignedHours = null): array
    {
        $out = [];
        if ($teacher->institution_id !== $offering->institution_id) {
            return [['code' => 'teacher_other_institution', 'message' => 'El docente pertenece a otra institución.']];
        }
        if (! $teacher->isActive()) {
            $out[] = ['code' => 'teacher_inactive', 'message' => "El docente no está activo ({$teacher->status->label()})."];
        }
        if (! $teacher->subjects()->whereKey($offering->subject_id)->exists()) {
            $out[] = ['code' => 'teacher_not_qualified', 'message' => "El docente no está habilitado para orientar {$offering->subject->name}. Agréguela a sus asignaturas en el perfil del docente."];
        }
        if ($teacher->max_weekly_hours !== null) {
            $assigned = $assignedHours ?? $teacher->assignedHoursIn($offering->academic_period_id);
            $after = $assigned + (float) $offering->weekly_hours;
            if ($after > (float) $teacher->max_weekly_hours) {
                $out[] = ['code' => 'teacher_overloaded', 'message' => sprintf(
                    'Supera la carga máxima del docente: %s h asignadas + %s h = %s h (máximo %s h).',
                    $this->fmt($assigned), $this->fmt((float) $offering->weekly_hours), $this->fmt($after), $this->fmt((float) $teacher->max_weekly_hours),
                )];
            }
        }

        $clashes = $this->schedules->teacherConflictsForOffering($teacher, $offering);
        if ($clashes !== []) {
            $out[] = ['code' => 'teacher_schedule_conflict', 'message' => 'Cruce de horario: '.implode('; ', array_slice($clashes, 0, 2)).(count($clashes) > 2 ? ' y '.(count($clashes) - 2).' más.' : '.')];
        }

        return $out;
    }

    private function assertOfferingOpen(SubjectOffering $offering): void
    {
        if ($offering->status !== 'active') {
            throw new BusinessRuleException('La asignatura fue retirada de este grupo.', 'offering_inactive');
        }
        if ($offering->period->isClosed()) {
            throw new BusinessRuleException('El periodo académico está cerrado; no se pueden modificar asignaciones.', 'period_closed');
        }
    }

    private function close(TeachingAssignment $assignment): void
    {
        $assignment->forceFill(['status' => 'ended', 'ends_on' => max(now()->toDateString(), $assignment->starts_on->toDateString())])->save();
    }

    private function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, ',', ''), '0'), ',');
    }
}
