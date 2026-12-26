<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Paso de la ruta de atención del caso, con responsable y fecha límite. */
#[Fillable(['coexistence_case_id', 'sequence', 'code', 'title', 'guidance', 'responsible_id', 'due_on', 'status', 'notes', 'completed_at', 'completed_by'])]
class CoexistenceCaseStep extends Model
{
    public const STATUSES = ['pending' => 'Pendiente', 'done' => 'Cumplido', 'not_applicable' => 'No aplica'];

    protected function casts(): array
    {
        return ['sequence' => 'integer', 'due_on' => 'date', 'completed_at' => 'datetime', 'notes' => 'encrypted'];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(CoexistenceCase::class, 'coexistence_case_id');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
