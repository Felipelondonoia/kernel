<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Novedad de un estudiante durante una clase («sin tarea», «buena participación»…). */
#[Fillable(['institution_id', 'class_session_id', 'student_id', 'type', 'description', 'student_observation_id', 'client_uuid', 'recorded_by'])]
class ClassSessionNote extends Model
{
    /** tipo => [etiqueta, tono, tipo de observación si se lleva al observador] */
    public const TYPES = [
        'sin_tarea' => ['No trajo la tarea', 'negative', 'academica'],
        'sin_materiales' => ['Sin materiales', 'negative', 'academica'],
        'sin_uniforme' => ['Sin uniforme', 'negative', 'convivencia'],
        'indisciplina' => ['Interrumpe la clase', 'negative', 'convivencia'],
        'salida' => ['Salió de clase', 'neutral', 'general'],
        'participacion' => ['Buena participación', 'positive', 'positiva'],
        'otra' => ['Otra novedad', 'neutral', 'general'],
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** Caso de convivencia abierto a partir de esta novedad. */
    public function coexistenceCase(): HasOne
    {
        return $this->hasOne(CoexistenceCase::class, 'class_session_note_id');
    }

    public function label(): string
    {
        return self::TYPES[$this->type][0] ?? $this->type;
    }
}
