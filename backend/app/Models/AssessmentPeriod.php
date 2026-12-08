<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Corte evaluativo (p. ej. "Primer periodo", 25 %). Cerrado = notas oficiales y publicadas. */
#[Fillable(['institution_id', 'academic_period_id', 'name', 'sequence', 'weight', 'starts_on', 'ends_on', 'status', 'closed_at', 'closed_by'])]
class AssessmentPeriod extends Model
{
    protected function casts(): array
    {
        return ['weight' => 'float', 'sequence' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date', 'closed_at' => 'datetime'];
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }
}
