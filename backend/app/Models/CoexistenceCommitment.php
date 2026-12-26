<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Compromiso del estudiante, de la familia o de la institución, con fecha de revisión. */
#[Fillable(['coexistence_case_id', 'student_id', 'party', 'description', 'due_on', 'status', 'review_notes', 'reviewed_at', 'reviewed_by', 'created_by'])]
class CoexistenceCommitment extends Model
{
    public const PARTIES = ['student' => 'Estudiante', 'guardian' => 'Familia', 'institution' => 'Institución'];

    public const STATUSES = ['pending' => 'Pendiente', 'fulfilled' => 'Cumplido', 'unfulfilled' => 'Incumplido'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'reviewed_at' => 'datetime'];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(CoexistenceCase::class, 'coexistence_case_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
