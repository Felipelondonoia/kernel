<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Remisión de un estudiante a orientación escolar o a una entidad externa. La respuesta es reservada. */
#[Fillable(['coexistence_case_id', 'student_id', 'destination', 'reason', 'status', 'response', 'sent_by', 'responded_by', 'responded_at'])]
class CoexistenceReferral extends Model
{
    public const DESTINATIONS = [
        'orientacion' => 'Orientación escolar',
        'psicologia' => 'Psicología externa',
        'eps' => 'EPS (salud)',
        'icbf' => 'ICBF',
        'comisaria' => 'Comisaría de familia',
        'policia' => 'Policía de Infancia y Adolescencia',
        'otra' => 'Otra entidad',
    ];

    public const STATUSES = ['sent' => 'Enviada', 'received' => 'Recibida', 'attended' => 'Atendida', 'closed' => 'Cerrada'];

    protected function casts(): array
    {
        return ['responded_at' => 'datetime', 'reason' => 'encrypted', 'response' => 'encrypted'];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(CoexistenceCase::class, 'coexistence_case_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
