<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Solicitud de cambio de una nota de un corte cerrado; la aprueba o rechaza coordinación. */
#[Fillable([
    'institution_id', 'assessment_id', 'student_subject_enrollment_id', 'current_score', 'requested_score',
    'reason', 'status', 'requested_by', 'reviewed_by', 'reviewed_at', 'review_notes',
])]
class GradeChangeRequest extends Model
{
    protected function casts(): array
    {
        return ['current_score' => 'float', 'requested_score' => 'float', 'reviewed_at' => 'datetime'];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class)->withTrashed();
    }

    public function studentSubject(): BelongsTo
    {
        return $this->belongsTo(StudentSubjectEnrollment::class, 'student_subject_enrollment_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
