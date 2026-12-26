<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Una clase del horario dictada en una fecha: asistencia, novedades, tema, diario de campo y tarea. */
#[Fillable([
    'institution_id', 'subject_offering_id', 'schedule_id', 'teacher_id', 'session_date', 'start_time', 'end_time',
    'topic', 'diary', 'homework', 'homework_due_on', 'assessment_id', 'attendance_taken_at', 'attendance_taken_by', 'created_by',
])]
class ClassSession extends Model
{
    protected function casts(): array
    {
        return ['session_date' => 'date', 'homework_due_on' => 'date', 'attendance_taken_at' => 'datetime'];
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(SubjectOffering::class, 'subject_offering_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(Schedule::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class)->withTrashed();
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class)->withTrashed();
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ClassSessionNote::class);
    }

    public function attendanceTaken(): bool
    {
        return $this->attendance_taken_at !== null;
    }
}
