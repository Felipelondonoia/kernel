<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Acción registrada sobre la alerta temprana de un estudiante en un corte. Las notas se cifran (Ley 1581). */
#[Fillable(['institution_id', 'student_id', 'assessment_period_id', 'level', 'reasons', 'action', 'notes', 'due_on', 'created_by'])]
class RiskFollowup extends Model
{
    public const ACTIONS = [
        'citacion_acudiente' => 'Citación al acudiente',
        'remision_orientacion' => 'Remisión a orientación',
        'plan_apoyo' => 'Plan de apoyo académico',
        'compromiso' => 'Compromiso con el estudiante',
        'seguimiento_docente' => 'Conversación y seguimiento del docente',
        'otro' => 'Otra acción',
    ];

    protected function casts(): array
    {
        return ['reasons' => 'array', 'notes' => 'encrypted', 'due_on' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assessmentPeriod(): BelongsTo
    {
        return $this->belongsTo(AssessmentPeriod::class);
    }
}
