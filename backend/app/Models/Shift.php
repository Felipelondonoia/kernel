<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Jornada (mañana, tarde, noche, única…). */
#[Fillable(['institution_id', 'code', 'name', 'start_time', 'end_time', 'is_active'])]
class Shift extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
