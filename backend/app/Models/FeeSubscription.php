<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Servicio opcional (transporte, alimentación) que toma un estudiante en un año. */
#[Fillable(['student_id', 'academic_period_id', 'fee_concept_id', 'created_by'])]
class FeeSubscription extends Model
{
    public function concept(): BelongsTo
    {
        return $this->belongsTo(FeeConcept::class, 'fee_concept_id');
    }
}
