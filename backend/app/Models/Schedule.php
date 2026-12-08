<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bloque recurrente del horario: una asignatura de un grupo, un día de la semana y una franja. */
#[Fillable([
    'institution_id', 'subject_offering_id', 'classroom_id', 'weekday', 'start_time', 'end_time',
    'valid_from', 'valid_to', 'status', 'is_override', 'override_reason', 'override_by', 'created_by',
])]
class Schedule extends Model
{
    public const WEEKDAYS = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'valid_from' => 'date', 'valid_to' => 'date', 'is_override' => 'boolean'];
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(SubjectOffering::class, 'subject_offering_id');
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('schedules.status', 'active');
    }

    /** Bloques activos que se cruzan con la franja dada (mismo día, horas y vigencia solapadas). */
    public function scopeOverlapping(Builder $q, int $weekday, string $start, string $end, string $from, string $to): Builder
    {
        return $q->active()
            ->where('schedules.weekday', $weekday)
            ->where('schedules.start_time', '<', $end)
            ->where('schedules.end_time', '>', $start)
            ->where('schedules.valid_from', '<=', $to)
            ->where('schedules.valid_to', '>=', $from);
    }

    public function minutes(): int
    {
        return (int) ((strtotime($this->end_time) - strtotime($this->start_time)) / 60);
    }

    public function label(): string
    {
        return sprintf('%s %s–%s', self::WEEKDAYS[$this->weekday], substr($this->start_time, 0, 5), substr($this->end_time, 0, 5));
    }
}
