<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cuota o cobro a un estudiante. Saldo = valor − descuento + recargo − pagado. */
#[Fillable([
    'institution_id', 'academic_period_id', 'student_id', 'fee_concept_id', 'fee_schedule_id', 'installment', 'payment_plan_id',
    'description', 'amount', 'discount', 'late_fee', 'paid', 'due_on', 'status', 'void_reason', 'created_by',
])]
class Charge extends Model
{
    public const STATUSES = ['pending' => 'Pendiente', 'partial' => 'Abono parcial', 'paid' => 'Pagado', 'agreement' => 'En acuerdo de pago', 'void' => 'Anulado'];

    /** Estados que todavía se deben. */
    public const OPEN = ['pending', 'partial'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'discount' => 'integer', 'late_fee' => 'integer', 'paid' => 'integer', 'installment' => 'integer', 'due_on' => 'date'];
    }

    public function total(): int
    {
        return max(0, $this->amount - $this->discount) + $this->late_fee;
    }

    public function balance(): int
    {
        return in_array($this->status, self::OPEN, true) ? max(0, $this->total() - $this->paid) : 0;
    }

    /** Recalcula el estado a partir de lo pagado (no toca anulados ni acuerdos). */
    public function syncStatus(): void
    {
        if (in_array($this->status, ['void', 'agreement'], true)) {
            return;
        }
        $this->status = $this->paid <= 0 ? 'pending' : ($this->paid >= $this->total() ? 'paid' : 'partial');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function concept(): BelongsTo
    {
        return $this->belongsTo(FeeConcept::class, 'fee_concept_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(FeeSchedule::class, 'fee_schedule_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PaymentPlan::class, 'payment_plan_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }
}
