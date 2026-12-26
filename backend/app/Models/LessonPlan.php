<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Planeación de una asignatura (grupo) para un corte. Sus actividades son las de la planilla. */
#[Fillable(['institution_id', 'subject_offering_id', 'assessment_period_id', 'status', 'competencies', 'standards', 'dba', 'criteria', 'evidences',
    'methodology', 'resources', 'performance_levels', 'copied_from_id', 'submitted_at', 'reviewed_at', 'reviewed_by', 'review_comment', 'created_by', 'updated_by'])]
class LessonPlan extends Model
{
    public const STATUSES = ['draft' => 'Borrador', 'submitted' => 'Enviado', 'approved' => 'Aprobado', 'returned' => 'Devuelto'];

    /** Campos de contenido que el docente edita. */
    public const CONTENT = ['competencies', 'standards', 'dba', 'criteria', 'evidences', 'methodology', 'resources', 'performance_levels'];

    protected function casts(): array
    {
        return ['performance_levels' => 'array', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(SubjectOffering::class, 'subject_offering_id');
    }

    public function assessmentPeriod(): BelongsTo
    {
        return $this->belongsTo(AssessmentPeriod::class);
    }

    public function units(): HasMany
    {
        return $this->hasMany(LessonPlanUnit::class)->orderBy('starts_on')->orderBy('position')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(LessonPlanEvent::class)->orderBy('id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
