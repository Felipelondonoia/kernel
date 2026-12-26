<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Horario de atención de un funcionario: a quién y cuándo responde mensajes. */
#[Fillable(['user_id', 'office_hours', 'away_message'])]
class CommunicationSetting extends Model
{
    public const DAYS = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];

    protected function casts(): array
    {
        return ['office_hours' => 'array'];
    }
}
