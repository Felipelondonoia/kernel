<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Historial inmutable de cambios de una nota. */
#[Fillable(['grade_id', 'old_score', 'new_score', 'reason', 'changed_by', 'grade_change_request_id'])]
class GradeHistory extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['old_score' => 'float', 'new_score' => 'float', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('El historial de notas es inmutable.'));
        static::deleting(fn () => throw new LogicException('El historial de notas no se elimina.'));
    }
}
