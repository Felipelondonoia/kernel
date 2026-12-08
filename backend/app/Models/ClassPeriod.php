<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Hora clase de una jornada (p. ej. 1.ª hora de la mañana: 06:30–07:25). */
#[Fillable(['institution_id', 'shift_id', 'sequence', 'start_time', 'end_time'])]
class ClassPeriod extends Model
{
    protected function casts(): array
    {
        return ['sequence' => 'integer'];
    }
}
