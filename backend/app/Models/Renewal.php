<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'institution_id', 'student_id', 'from_enrollment_id', 'academic_period_id', 'from_level_id', 'proposed_level_id', 'promotion',
    'failing_subjects', 'status', 'family_confirmed_by', 'family_confirmed_at', 'decline_reason', 'resolved_by', 'enrollment_id',
])]
class Renewal extends Model
{
    public const STATUSES = [
        'pending' => 'Espera a la familia', 'confirmed' => 'Confirmada por la familia', 'declined' => 'No continúa',
        'enrolled' => 'Matriculado', 'graduated' => 'Se gradúa',
    ];

    public const PROMOTIONS = [
        'promoted' => 'Promovido', 'pending' => 'Pendiente de nivelación', 'not_promoted' => 'No promovido', 'graduated' => 'Bachiller',
    ];

    protected function casts(): array
    {
        return ['family_confirmed_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function fromEnrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class, 'from_enrollment_id');
    }

    public function fromLevel(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'from_level_id');
    }

    public function proposedLevel(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'proposed_level_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'family_confirmed_by');
    }
}
