<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'institution_id', 'student_id', 'number', 'paid_on', 'amount', 'method', 'bank_reference', 'notes', 'received_by',
    'status', 'void_reason', 'voided_by', 'voided_at',
])]
class Payment extends Model
{
    public const METHODS = ['cash' => 'Efectivo', 'transfer' => 'Transferencia', 'deposit' => 'Consignación', 'card' => 'Tarjeta (datáfono)', 'other' => 'Otro'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'paid_on' => 'date', 'voided_at' => 'datetime', 'notes' => 'encrypted'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
