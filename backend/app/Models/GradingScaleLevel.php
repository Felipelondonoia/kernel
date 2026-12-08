<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Desempeño del Decreto 1290: Bajo, Básico, Alto, Superior. */
#[Fillable(['grading_scale_id', 'name', 'min_score', 'max_score', 'sort_order'])]
class GradingScaleLevel extends Model
{
    protected function casts(): array
    {
        return ['min_score' => 'float', 'max_score' => 'float', 'sort_order' => 'integer'];
    }
}
