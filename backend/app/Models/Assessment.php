<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Actividad evaluativa de una asignatura en un corte, con su porcentaje dentro del corte. */
#[Fillable(['institution_id', 'subject_offering_id', 'assessment_period_id', 'lesson_plan_unit_id', 'title', 'description', 'accepts_submissions', 'category', 'weight', 'due_date', 'position', 'created_by'])]
class Assessment extends Model
{
    use SoftDeletes;

    public const CATEGORIES = ['saber' => 'Saber', 'hacer' => 'Hacer', 'ser' => 'Ser'];

    protected function casts(): array
    {
        return ['weight' => 'float', 'due_date' => 'date', 'position' => 'integer', 'accepts_submissions' => 'boolean'];
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(SubjectOffering::class, 'subject_offering_id');
    }

    public function assessmentPeriod(): BelongsTo
    {
        return $this->belongsTo(AssessmentPeriod::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(LessonPlanUnit::class, 'lesson_plan_unit_id');
    }

    public function rubric(): HasOne
    {
        return $this->hasOne(Rubric::class);
    }

    public function quiz(): HasOne
    {
        return $this->hasOne(Quiz::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }
}
