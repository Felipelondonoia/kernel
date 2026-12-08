<?php

namespace App\Services\Scheduling;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\ScheduleConflictException;
use App\Models\AcademicGroup;
use App\Models\Classroom;
use App\Models\InstitutionSetting;
use App\Models\Schedule;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class ScheduleService
{
    public function __construct(
        private readonly ScheduleConflictService $conflicts,
        private readonly AuditLogger $audit,
    ) {}

    /** Minutos de una "hora clase" (parámetro institucional; 55 por defecto). */
    public static function classMinutes(int $institutionId): int
    {
        $value = InstitutionSetting::where('institution_id', $institutionId)->where('key', 'schedule.class_minutes')->value('value');

        return max(1, (int) ($value ?? 55));
    }

    /**
     * @param  array<string, mixed>  $data  weekday, start_time, end_time, classroom_id, valid_from?, valid_to?
     */
    public function save(User $actor, SubjectOffering $offering, array $data, ?Schedule $schedule = null, bool $override = false, ?string $reason = null): Schedule
    {
        return DB::transaction(function () use ($actor, $offering, $data, $schedule, $override, $reason) {
            // Bloqueos en orden fijo para serializar programaciones concurrentes del mismo grupo, docente o aula.
            $offering = SubjectOffering::whereKey($offering->id)->lockForUpdate()->firstOrFail();
            if ($offering->academic_group_id) {
                AcademicGroup::whereKey($offering->academic_group_id)->lockForUpdate()->first();
            }
            $teacherId = $offering->leadAssignment()->value('teacher_id');
            if ($teacherId) {
                Teacher::whereKey($teacherId)->lockForUpdate()->first();
            }
            if (! empty($data['classroom_id'])) {
                Classroom::whereKey($data['classroom_id'])->lockForUpdate()->first();
            }

            $offering->load('period');
            if ($offering->period->isClosed()) {
                throw new BusinessRuleException('El periodo académico está cerrado; el horario no se puede modificar.', 'period_closed');
            }

            $slot = $this->normalize($offering, $data, $schedule);
            $found = $this->conflicts->check($offering, $slot, $schedule?->id);
            $this->assertResolvable($actor, $found, $override, $reason);
            $overridden = array_values(array_filter($found, fn ($c) => $c['overridable']));

            $old = $schedule ? $this->snapshot($schedule) : [];
            $schedule ??= new Schedule(['institution_id' => $offering->institution_id, 'subject_offering_id' => $offering->id, 'created_by' => $actor->id, 'status' => 'active']);
            $schedule->fill([
                ...$slot,
                'is_override' => $overridden !== [],
                'override_reason' => $overridden !== [] ? $reason : null,
                'override_by' => $overridden !== [] ? $actor->id : null,
            ])->save();

            $this->audit->log($old === [] ? 'schedule.created' : 'schedule.updated', $schedule, $old, [
                ...$this->snapshot($schedule),
                'overridden_conflicts' => array_map(fn ($c) => $c['message'], $overridden) ?: null,
            ]);

            return $schedule;
        });
    }

    /**
     * Intercambia día y hora de dos clases (cada una conserva su aula). Ambas posiciones nuevas
     * se validan como si las dos clases ya hubieran salido de su franja original.
     */
    public function swap(User $actor, Schedule $a, Schedule $b, bool $override = false, ?string $reason = null): array
    {
        if ($a->id === $b->id) {
            throw new BusinessRuleException('Seleccione dos clases distintas para intercambiar.');
        }

        return DB::transaction(function () use ($actor, $a, $b, $override, $reason) {
            [$a, $b] = [Schedule::whereKey($a->id)->lockForUpdate()->firstOrFail(), Schedule::whereKey($b->id)->lockForUpdate()->firstOrFail()];
            if ($a->status !== 'active' || $b->status !== 'active') {
                throw new BusinessRuleException('Una de las clases ya no está en el horario. Actualice la vista.', 'schedule_stale');
            }
            $a->load('offering.period');
            $b->load('offering.period');
            if ($a->offering->academic_period_id !== $b->offering->academic_period_id) {
                throw new BusinessRuleException('Solo se pueden intercambiar clases del mismo periodo.');
            }
            if ($a->offering->period->isClosed()) {
                throw new BusinessRuleException('El periodo académico está cerrado; el horario no se puede modificar.', 'period_closed');
            }

            $slot = fn (Schedule $s) => ['weekday' => $s->weekday, 'start_time' => $s->start_time, 'end_time' => $s->end_time];
            [$slotA, $slotB] = [$slot($a), $slot($b)];
            $newA = [...$this->normalize($a->offering, $slotB, $a)];
            $newB = [...$this->normalize($b->offering, $slotA, $b)];
            $found = [
                ...$this->conflicts->check($a->offering, $newA, [$a->id, $b->id]),
                ...$this->conflicts->check($b->offering, $newB, [$a->id, $b->id]),
            ];
            $this->assertResolvable($actor, $found, $override, $reason);
            $overridden = array_values(array_filter($found, fn ($c) => $c['overridable']));
            $before = ['a' => $this->snapshot($a), 'b' => $this->snapshot($b)];

            foreach ([[$a, $newA], [$b, $newB]] as [$s, $new]) {
                $s->fill([...$new, 'is_override' => $s->is_override || $overridden !== [],
                    'override_reason' => $overridden !== [] ? $reason : $s->override_reason,
                    'override_by' => $overridden !== [] ? $actor->id : $s->override_by])->save();
            }
            $this->audit->log('schedule.swapped', $a, $before, [
                'a' => ['id' => $a->id, ...$slotB], 'b' => ['id' => $b->id, ...$slotA],
                'overridden_conflicts' => array_map(fn ($c) => $c['message'], $overridden) ?: null,
            ]);

            return [$a->refresh(), $b->refresh()];
        });
    }

    public function cancel(Schedule $schedule): void
    {
        DB::transaction(function () use ($schedule) {
            if ($schedule->offering->period->isClosed()) {
                throw new BusinessRuleException('El periodo académico está cerrado; el horario no se puede modificar.', 'period_closed');
            }
            $schedule->forceFill(['status' => 'cancelled'])->save();
            $this->audit->log('schedule.cancelled', $schedule, $this->snapshot($schedule), []);
        });
    }

    /** @return array{weekday: int, start_time: string, end_time: string, valid_from: string, valid_to: string, classroom_id: ?int} */
    public function normalize(SubjectOffering $offering, array $data, ?Schedule $current = null): array
    {
        $offering->loadMissing('period');
        $time = fn (?string $t) => $t === null ? null : substr($t, 0, 5).':00';

        return [
            'weekday' => (int) ($data['weekday'] ?? $current?->weekday),
            'start_time' => $time($data['start_time'] ?? $current?->start_time),
            'end_time' => $time($data['end_time'] ?? $current?->end_time),
            'valid_from' => $data['valid_from'] ?? $current?->valid_from?->toDateString() ?? $offering->period->starts_on->toDateString(),
            'valid_to' => $data['valid_to'] ?? $current?->valid_to?->toDateString() ?? $offering->period->ends_on->toDateString(),
            'classroom_id' => array_key_exists('classroom_id', $data) ? ($data['classroom_id'] ? (int) $data['classroom_id'] : null) : $current?->classroom_id,
        ];
    }

    private function assertResolvable(User $actor, array $found, bool $override, ?string $reason): void
    {
        if ($found === []) {
            return;
        }
        $hard = array_filter($found, fn ($c) => ! $c['overridable']);
        if ($hard !== [] || ! $override) {
            throw new ScheduleConflictException($found);
        }
        if (! $actor->can('schedules.override')) {
            throw new AuthorizationException('Autorizar excepciones de horario requiere el permiso correspondiente.');
        }
        if (mb_strlen(trim((string) $reason)) < 10) {
            throw new BusinessRuleException('Explique el motivo de la excepción (mínimo 10 caracteres).', 'override_reason_required');
        }
    }

    private function snapshot(Schedule $s): array
    {
        return [
            'subject_offering_id' => $s->subject_offering_id,
            'weekday' => $s->weekday,
            'start_time' => substr((string) $s->start_time, 0, 5),
            'end_time' => substr((string) $s->end_time, 0, 5),
            'classroom_id' => $s->classroom_id,
            'valid_from' => $s->valid_from?->toDateString(),
            'valid_to' => $s->valid_to?->toDateString(),
        ];
    }
}
