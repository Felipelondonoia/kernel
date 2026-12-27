<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nota homologada de un corte para un estudiante que llega trasladado, con su soporte. */
#[Fillable(['institution_id', 'student_subject_enrollment_id', 'assessment_period_id', 'score', 'origin_institution', 'support', 'recorded_by'])]
class GradeHomologation extends Model
{
    protected function casts(): array
    {
        return ['score' => 'float'];
    }

    public function sse(): BelongsTo
    {
        return $this->belongsTo(StudentSubjectEnrollment::class, 'student_subject_enrollment_id');
    }

    public function assessmentPeriod(): BelongsTo
    {
        return $this->belongsTo(AssessmentPeriod::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
