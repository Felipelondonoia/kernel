<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['rubric_id', 'title', 'weight', 'descriptors', 'position'])]
class RubricCriterion extends Model
{
    protected $table = 'rubric_criteria';

    protected function casts(): array
    {
        return ['weight' => 'float', 'descriptors' => 'array', 'position' => 'integer'];
    }

    public function rubric(): BelongsTo
    {
        return $this->belongsTo(Rubric::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(RubricScore::class);
    }
}
