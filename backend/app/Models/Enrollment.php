<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Matrícula de un estudiante en un periodo (y su grupo). */
#[Fillable(['institution_id', 'student_id', 'academic_period_id', 'academic_group_id', 'status', 'enrolled_at', 'withdrawn_at', 'withdrawal_reason'])]
class Enrollment extends Model
{
    protected function casts(): array
    {
        return ['enrolled_at' => 'date', 'withdrawn_at' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'academic_period_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class, 'academic_group_id');
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(StudentSubjectEnrollment::class);
    }
}
