<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Entrega de un estudiante en una actividad: texto y/o archivo. El texto y la retroalimentación se guardan cifrados. */
#[Fillable(['assessment_id', 'student_subject_enrollment_id', 'body', 'file_path', 'file_name', 'file_mime', 'file_size', 'submitted_at', 'is_late', 'versions', 'feedback', 'feedback_by', 'feedback_at'])]
class Submission extends Model
{
    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'feedback' => 'encrypted', 'submitted_at' => 'datetime', 'feedback_at' => 'datetime', 'is_late' => 'boolean', 'file_size' => 'integer', 'versions' => 'integer'];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function sse(): BelongsTo
    {
        return $this->belongsTo(StudentSubjectEnrollment::class, 'student_subject_enrollment_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'feedback_by');
    }
}
