<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Unidad o tema del plan, con las semanas en que se desarrolla. */
#[Fillable(['lesson_plan_id', 'title', 'topics', 'starts_on', 'ends_on', 'position'])]
class LessonPlanUnit extends Model
{
    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'position' => 'integer'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(LessonPlan::class, 'lesson_plan_id');
    }

    public function resources(): BelongsToMany
    {
        return $this->belongsToMany(Resource::class, 'lesson_plan_unit_resource')->withTimestamps();
    }
}
