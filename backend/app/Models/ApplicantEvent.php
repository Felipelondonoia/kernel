<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['applicant_id', 'action', 'comment', 'user_id'])]
class ApplicantEvent extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'submitted' => 'Pre-inscripción recibida', 'document_uploaded' => 'Documento cargado', 'document_approved' => 'Documento aprobado',
        'document_rejected' => 'Documento rechazado', 'interview' => 'Entrevista programada', 'interview_notes' => 'Notas de entrevista',
        'appointments' => 'Citas programadas', 'interview_test' => 'Entrevista con psicología registrada', 'validated' => 'Validación de coordinación',
        'in_process' => 'Vuelve a «en proceso»', 'payment_uploaded' => 'Soporte de pago cargado', 'payment_verified' => 'Pago verificado',
        'payment_rejected' => 'Soporte de pago rechazado',
        'admitted' => 'Admitido', 'waitlisted' => 'En lista de espera', 'rejected' => 'No admitido', 'enrolled' => 'Matriculado', 'withdrawn' => 'Desistió',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
