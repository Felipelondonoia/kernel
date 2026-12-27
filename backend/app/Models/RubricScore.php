<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['rubric_criterion_id', 'student_subject_enrollment_id', 'level_index', 'recorded_by'])]
class RubricScore extends Model
{
    protected function casts(): array
    {
        return ['level_index' => 'integer'];
    }

    public function criterion(): BelongsTo
    {
        return $this->belongsTo(RubricCriterion::class, 'rubric_criterion_id');
    }
}
