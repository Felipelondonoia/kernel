<?php

namespace App\Models;

use App\Enums\ContractType;
use App\Enums\TeacherStatus;
use Database\Factories\TeacherFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'institution_id', 'person_id', 'employee_code', 'hire_date', 'contract_type', 'specialty',
    'education_level', 'max_weekly_hours', 'main_campus_id', 'status',
])]
class Teacher extends Model
{
    /** @use HasFactory<TeacherFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'max_weekly_hours' => 'decimal:1',
            'status' => TeacherStatus::class,
            'contract_type' => ContractType::class,
        ];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function mainCampus(): BelongsTo
    {
        return $this->belongsTo(Campus::class, 'main_campus_id');
    }

    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'teacher_subjects')->withTimestamps()->orderBy('name');
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(TeacherAvailability::class)->orderBy('weekday')->orderBy('start_time');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class);
    }

    public function activeAssignments(): HasMany
    {
        return $this->assignments()->where('teaching_assignments.status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === TeacherStatus::Active;
    }

    /** Horas semanales asignadas en un periodo (asignaciones activas). */
    public function assignedHoursIn(int $periodId): float
    {
        return (float) $this->activeAssignments()
            ->whereHas('offering', fn ($q) => $q->where('academic_period_id', $periodId))
            ->sum('assigned_hours');
    }
}
