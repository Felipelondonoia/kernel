<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Recuperación (actividad de apoyo, Decreto 1290) de un estudiante con desempeño bajo en un corte cerrado. */
#[Fillable(['institution_id', 'student_subject_enrollment_id', 'assessment_period_id', 'original_score', 'activity', 'due_date', 'score', 'result_score', 'status', 'created_by', 'graded_by', 'graded_at'])]
class Recovery extends Model
{
    protected function casts(): array
    {
        return ['original_score' => 'float', 'score' => 'float', 'result_score' => 'float', 'due_date' => 'date', 'graded_at' => 'datetime'];
    }

    public function sse(): BelongsTo
    {
        return $this->belongsTo(StudentSubjectEnrollment::class, 'student_subject_enrollment_id');
    }

    public function assessmentPeriod(): BelongsTo
    {
        return $this->belongsTo(AssessmentPeriod::class);
    }

    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }
}
