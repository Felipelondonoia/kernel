<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Evento de la agenda institucional, visible según su público. */
#[Fillable(['institution_id', 'title', 'description', 'type', 'starts_at', 'ends_at', 'all_day', 'location', 'audience', 'created_by', 'cancelled_at'])]
class SchoolEvent extends Model
{
    public const TYPES = [
        'reunion_familias' => 'Reunión de familias', 'entrega_boletines' => 'Entrega de boletines', 'academico' => 'Académico',
        'salida' => 'Salida pedagógica', 'institucional' => 'Acto institucional', 'reunion_docentes' => 'Reunión de docentes',
        'sin_clases' => 'Sin clases', 'otro' => 'Otro',
    ];

    protected function casts(): array
    {
        return ['audience' => 'array', 'all_day' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
