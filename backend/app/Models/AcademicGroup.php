<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'institution_id', 'academic_period_id', 'academic_level_id', 'campus_id', 'shift_id', 'classroom_id',
    'code', 'name', 'capacity', 'homeroom_teacher_id', 'is_active',
])]
class AcademicGroup extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'capacity' => 'integer'];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'academic_period_id');
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level_id');
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function homeroomTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'homeroom_teacher_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'academic_group_id');
    }

    public function offerings(): HasMany
    {
        return $this->hasMany(SubjectOffering::class);
    }

    public function activeOfferings(): HasMany
    {
        return $this->offerings()->where('subject_offerings.status', 'active');
    }

    /** Asignaturas activas del grupo que aún no tienen docente titular. */
    public function pendingOfferings(): HasMany
    {
        return $this->activeOfferings()->whereDoesntHave('leadAssignment');
    }
}
