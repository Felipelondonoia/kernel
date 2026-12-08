<?php

namespace App\Services\Scheduling;

use App\Models\Classroom;
use App\Models\Schedule;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\TeacherAvailability;
use Illuminate\Support\Collection;

/**
 * Detección de conflictos de programación.
 *
 *  Duros (nunca se autorizan):  docente en dos clases a la vez · grupo con dos clases a la vez · fuera del periodo.
 *  Excepcionables (requieren permiso schedules.override y motivo):
 *      aula ocupada · fuera de la disponibilidad del docente · fuera de la jornada del grupo · aula sin cupo suficiente.
 */
class ScheduleConflictService
{
    public const HARD = ['group', 'teacher', 'period', 'inactive'];

    /**
     * @param  array{weekday: int, start_time: string, end_time: string, valid_from: string, valid_to: string, classroom_id: ?int}  $slot
     * @return list<array{type: string, message: string, overridable: bool, schedule_id?: int|null}>
     */
    /** @param int|list<int>|null $ignore bloques que no cuentan como ocupados (el propio, o ambos en un intercambio) */
    public function check(SubjectOffering $offering, array $slot, int|array|null $ignore = null): array
    {
        $offering->loadMissing(['period', 'group.shift', 'subject', 'leadAssignment.teacher.person']);
        [$w, $start, $end, $from, $to] = [(int) $slot['weekday'], $slot['start_time'], $slot['end_time'], $slot['valid_from'], $slot['valid_to']];
        $ignoreIds = array_values(array_filter((array) $ignore));
        $out = [];
        $base = fn () => Schedule::query()->overlapping($w, $start, $end, $from, $to)
            ->when($ignoreIds, fn ($q) => $q->whereNotIn('schedules.id', $ignoreIds))
            ->with(['offering.subject:id,name', 'offering.group:id,code']);

        if ($offering->status !== 'active') {
            $out[] = $this->hard('inactive', 'La asignatura fue retirada de este grupo.');
        }

        $period = $offering->period;
        if ($from < $period->starts_on->toDateString() || $to > $period->ends_on->toDateString()) {
            $out[] = $this->hard('period', sprintf('La vigencia debe estar dentro del periodo (%s a %s).', $period->starts_on->format('d/m/Y'), $period->ends_on->format('d/m/Y')));
        }

        // Grupo: no puede tener dos clases simultáneas.
        if ($offering->academic_group_id) {
            foreach ($base()->whereHas('offering', fn ($q) => $q->where('academic_group_id', $offering->academic_group_id))->get() as $s) {
                $out[] = $this->hard('group', "El grupo {$s->offering->group->code} ya tiene {$s->offering->subject->name} el {$s->label()}.", $s->id);
            }
        }

        // Docente: no puede estar en dos clases a la vez.
        $teacher = $offering->leadAssignment?->teacher;
        if ($teacher) {
            foreach ($this->teacherClashes($teacher, $w, $start, $end, $from, $to, $offering->id, $ignoreIds) as $s) {
                $out[] = $this->hard('teacher', "{$teacher->person->full_name} ya dicta {$s->offering->subject->name} en {$s->offering->group?->code} el {$s->label()}.", $s->id);
            }

            $blocks = TeacherAvailability::where('teacher_id', $teacher->id)->get();
            if ($blocks->isNotEmpty() && ! $blocks->contains(fn ($b) => $b->weekday === $w && $b->start_time <= $start && $b->end_time >= $end)) {
                $out[] = $this->soft('availability', "La franja está fuera de la disponibilidad registrada de {$teacher->person->full_name}.");
            }
        }

        // Aula: no se comparte, salvo excepción autorizada (p. ej. un escenario deportivo).
        if (! empty($slot['classroom_id'])) {
            $classroom = Classroom::find($slot['classroom_id']);
            foreach ($base()->where('schedules.classroom_id', $slot['classroom_id'])->get() as $s) {
                $out[] = $this->soft('classroom', "{$classroom->name} está ocupada por {$s->offering->group?->code} ({$s->offering->subject->name}) el {$s->label()}.", $s->id);
            }
            $groupCapacity = $offering->group?->capacity;
            if ($groupCapacity && $classroom->capacity < $groupCapacity) {
                $out[] = $this->soft('capacity', "{$classroom->name} tiene capacidad para {$classroom->capacity} estudiantes y el grupo tiene cupo de {$groupCapacity}.");
            }
        }

        // Jornada del grupo.
        $shift = $offering->group?->shift;
        if ($shift && $shift->start_time && $shift->end_time && ($start < $shift->start_time || $end > $shift->end_time)) {
            $out[] = $this->soft('shift', sprintf('La clase está fuera de la jornada %s del grupo (%s a %s).', mb_strtolower($shift->name), substr($shift->start_time, 0, 5), substr($shift->end_time, 0, 5)));
        }

        return $out;
    }

    /**
     * Choques que tendría un docente si asumiera las clases de una oferta (para reasignaciones).
     *
     * @return list<string>
     */
    public function teacherConflictsForOffering(Teacher $teacher, SubjectOffering $offering): array
    {
        $messages = [];
        foreach ($offering->schedules()->get() as $slot) {
            foreach ($this->teacherClashes($teacher, $slot->weekday, $slot->start_time, $slot->end_time, $slot->valid_from->toDateString(), $slot->valid_to->toDateString(), $offering->id) as $s) {
                $messages[] = "el {$slot->label()} dicta {$s->offering->subject->name} en {$s->offering->group?->code}";
            }
        }

        return array_values(array_unique($messages));
    }

    /** @return Collection<int, Schedule> */
    private function teacherClashes(Teacher $teacher, int $w, string $start, string $end, string $from, string $to, int $excludeOfferingId, array $ignoreIds = [])
    {
        return Schedule::query()->overlapping($w, $start, $end, $from, $to)
            ->where('schedules.subject_offering_id', '!=', $excludeOfferingId)
            ->when($ignoreIds, fn ($q) => $q->whereNotIn('schedules.id', $ignoreIds))
            ->whereHas('offering', fn ($q) => $q->where('status', 'active')->whereHas('leadAssignment', fn ($a) => $a->where('teacher_id', $teacher->id)))
            ->with(['offering.subject:id,name', 'offering.group:id,code'])
            ->get();
    }

    private function hard(string $type, string $message, ?int $scheduleId = null): array
    {
        return ['type' => $type, 'message' => $message, 'overridable' => false, 'schedule_id' => $scheduleId];
    }

    private function soft(string $type, string $message, ?int $scheduleId = null): array
    {
        return ['type' => $type, 'message' => $message, 'overridable' => true, 'schedule_id' => $scheduleId];
    }
}
