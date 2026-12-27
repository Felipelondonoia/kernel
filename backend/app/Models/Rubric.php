<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Rúbrica: criterios × niveles. Sin actividad es de la biblioteca del docente; con actividad, la copia aplicada a ella. */
#[Fillable(['institution_id', 'assessment_id', 'owner_id', 'title', 'description', 'levels'])]
class Rubric extends Model
{
    protected function casts(): array
    {
        return ['levels' => 'array'];
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(RubricCriterion::class)->orderBy('position')->orderBy('id');
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
