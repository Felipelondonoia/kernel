<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'campus_id', 'code', 'name', 'classroom_type', 'capacity', 'is_active'])]
class Classroom extends Model
{
    public const TYPES = ['classroom' => 'Aula', 'lab' => 'Laboratorio', 'computer_lab' => 'Sala de sistemas', 'sports' => 'Escenario deportivo', 'auditorium' => 'Auditorio', 'other' => 'Otro'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'capacity' => 'integer'];
    }

    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }
}
