<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Franja semanal en la que el docente puede dictar clase (weekday: 1 = lunes … 7 = domingo). */
#[Fillable(['teacher_id', 'weekday', 'start_time', 'end_time'])]
class TeacherAvailability extends Model
{
    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }
}
