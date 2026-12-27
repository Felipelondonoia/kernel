<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Prueba en línea de una actividad. Al enviarla, la nota se calcula y pasa a la planilla. */
#[Fillable(['assessment_id', 'instructions', 'time_limit_minutes', 'opens_at', 'closes_at', 'shuffle_questions', 'shuffle_options', 'show_results', 'published_at'])]
class Quiz extends Model
{
    public const TYPES = ['single' => 'Selección múltiple', 'true_false' => 'Verdadero o falso', 'short' => 'Respuesta corta'];

    protected function casts(): array
    {
        return ['opens_at' => 'datetime', 'closes_at' => 'datetime', 'published_at' => 'datetime', 'shuffle_questions' => 'boolean', 'shuffle_options' => 'boolean', 'show_results' => 'boolean', 'time_limit_minutes' => 'integer'];
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class)->orderBy('position')->orderBy('id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function isOpenAt(\DateTimeInterface $at): bool
    {
        return $this->published_at !== null && ($this->opens_at === null || $this->opens_at <= $at) && ($this->closes_at === null || $this->closes_at > $at);
    }
}
