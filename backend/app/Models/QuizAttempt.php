<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['quiz_id', 'student_subject_enrollment_id', 'layout', 'answers', 'points', 'score', 'status', 'started_at', 'deadline_at', 'submitted_at'])]
class QuizAttempt extends Model
{
    protected function casts(): array
    {
        return ['layout' => 'array', 'answers' => 'array', 'points' => 'array', 'score' => 'float', 'started_at' => 'datetime', 'deadline_at' => 'datetime', 'submitted_at' => 'datetime'];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }

    public function sse(): BelongsTo
    {
        return $this->belongsTo(StudentSubjectEnrollment::class, 'student_subject_enrollment_id');
    }
}
