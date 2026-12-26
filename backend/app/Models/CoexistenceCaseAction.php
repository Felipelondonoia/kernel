<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bitácora del caso: notas, descargos y registro automático de cada actuación. */
#[Fillable(['coexistence_case_id', 'type', 'student_id', 'summary', 'body', 'recorded_by'])]
class CoexistenceCaseAction extends Model
{
    public const TYPES = ['note' => 'Nota', 'statement' => 'Descargos', 'event' => 'Actuación'];

    protected function casts(): array
    {
        return ['body' => 'encrypted'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
