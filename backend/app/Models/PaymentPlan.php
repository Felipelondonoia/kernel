<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Acuerdo de pago: refinancia cuotas vencidas en nuevas cuotas, sin recargo mientras se cumpla. */
#[Fillable(['institution_id', 'student_id', 'total', 'installments', 'status', 'notes', 'created_by'])]
class PaymentPlan extends Model
{
    public const STATUSES = ['active' => 'Vigente', 'completed' => 'Cumplido', 'cancelled' => 'Anulado'];

    protected function casts(): array
    {
        return ['total' => 'integer', 'installments' => 'integer', 'notes' => 'encrypted'];
    }

    public function charges(): HasMany
    {
        return $this->hasMany(Charge::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
