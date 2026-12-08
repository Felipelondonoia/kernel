<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['assessment_id', 'student_subject_enrollment_id', 'score', 'comment', 'recorded_by'])]
class Grade extends Model
{
    protected function casts(): array
    {
        return ['score' => 'float'];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class)->withTrashed();
    }
}
