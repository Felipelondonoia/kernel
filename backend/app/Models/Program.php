<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Programa, nivel educativo o carrera (p. ej. "Básica secundaria y media", "Ingeniería de Sistemas"). */
#[Fillable(['institution_id', 'code', 'name', 'program_type', 'is_active'])]
class Program extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function levels(): HasMany
    {
        return $this->hasMany(AcademicLevel::class)->orderBy('sequence');
    }
}
