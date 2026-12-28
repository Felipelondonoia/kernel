<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Descuento o beca de un estudiante en un año: porcentaje o valor fijo por cuota. */
#[Fillable(['institution_id', 'student_id', 'academic_period_id', 'fee_concept_id', 'kind', 'value', 'reason', 'created_by'])]
class StudentBenefit extends Model
{
    public const KINDS = ['percent' => 'Porcentaje', 'fixed' => 'Valor fijo por cuota'];

    protected function casts(): array
    {
        return ['value' => 'integer'];
    }

    public function concept(): BelongsTo
    {
        return $this->belongsTo(FeeConcept::class, 'fee_concept_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Descuento que aplica a un valor dado. */
    public function discountOn(int $amount): int
    {
        return $this->kind === 'percent' ? (int) round($amount * min(100, $this->value) / 100) : min($amount, $this->value);
    }
}
