<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Soporte de pago que sube la familia (o secretaría) y que secretaría verifica. */
#[Fillable([
    'applicant_id', 'file_path', 'file_name', 'mime', 'size', 'amount', 'paid_on', 'reference', 'status', 'comment',
    'uploaded_by', 'reviewed_by', 'reviewed_at', 'finance_payment_id',
])]
class ApplicantPayment extends Model
{
    public const STATUSES = ['pending' => 'Por verificar', 'verified' => 'Verificado', 'rejected' => 'Rechazado'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'reviewed_at' => 'datetime', 'amount' => 'integer'];
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
