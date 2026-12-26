<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['lesson_plan_id', 'action', 'comment', 'user_id', 'created_at'])]
class LessonPlanEvent extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = ['created' => 'Creó el plan', 'copied' => 'Copió el plan', 'submitted' => 'Envió a revisión', 'approved' => 'Aprobó',
        'returned' => 'Devolvió con observaciones', 'reopened' => 'Retomó la edición'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
