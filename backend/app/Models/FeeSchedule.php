<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tarifa de un concepto en un año lectivo, para un grado o para todos; se cobra en N cuotas mensuales. */
#[Fillable(['institution_id', 'academic_period_id', 'fee_concept_id', 'academic_level_id', 'amount', 'installments', 'first_due_on'])]
class FeeSchedule extends Model
{
    protected function casts(): array
    {
        return ['amount' => 'integer', 'installments' => 'integer', 'first_due_on' => 'date'];
    }

    public function concept(): BelongsTo
    {
        return $this->belongsTo(FeeConcept::class, 'fee_concept_id');
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level_id');
    }
}
