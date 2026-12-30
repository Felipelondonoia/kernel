<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Aviso dentro de la plataforma (campana). */
#[Fillable(['institution_id', 'user_id', 'type', 'student_id', 'dedupe_key', 'title', 'body', 'url', 'read_at'])]
class UserNotification extends Model
{
    public const TYPES = [
        'message' => 'Mensaje', 'announcement' => 'Circular', 'absence' => 'Inasistencia', 'citation' => 'Citación',
        'grades_published' => 'Notas publicadas', 'report_card' => 'Boletín disponible',
        'plan' => 'Planeación', 'evaluation' => 'Evaluación', 'alert' => 'Alerta temprana', 'piar' => 'PIAR', 'admission' => 'Matrícula', 'finance' => 'Pagos', 'resource' => 'Recursos', 'loan' => 'Préstamos',
    ];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
