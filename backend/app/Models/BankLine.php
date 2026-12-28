<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['bank_statement_id', 'posted_on', 'description', 'reference', 'amount', 'status', 'suggested_student_id', 'payment_id'])]
class BankLine extends Model
{
    public const STATUSES = ['unmatched' => 'Por conciliar', 'matched' => 'Conciliado', 'ignored' => 'No corresponde'];

    protected function casts(): array
    {
        return ['amount' => 'integer', 'posted_on' => 'date'];
    }

    public function statement(): BelongsTo
    {
        return $this->belongsTo(BankStatement::class, 'bank_statement_id');
    }

    public function suggestedStudent(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'suggested_student_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
