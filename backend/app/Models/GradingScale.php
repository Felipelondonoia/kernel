<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Escala de calificación (p. ej. 1,0–5,0 con aprobación en 3,0 y un decimal). */
#[Fillable(['institution_id', 'name', 'min_score', 'max_score', 'passing_score', 'decimals', 'rounding_mode', 'is_default'])]
class GradingScale extends Model
{
    protected function casts(): array
    {
        return ['min_score' => 'float', 'max_score' => 'float', 'passing_score' => 'float', 'decimals' => 'integer', 'is_default' => 'boolean'];
    }

    public function levels(): HasMany
    {
        return $this->hasMany(GradingScaleLevel::class)->orderBy('sort_order');
    }

    public static function defaultFor(int $institutionId): self
    {
        return static::with('levels')->where('institution_id', $institutionId)->orderByDesc('is_default')->orderBy('id')->firstOrFail();
    }
}
