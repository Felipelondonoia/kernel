<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Caso de convivencia escolar (Ley 1620 de 2013). La descripción y el cierre se guardan cifrados. */
#[Fillable([
    'institution_id', 'academic_period_id', 'code', 'situation_type', 'category', 'title', 'description', 'occurred_on', 'place',
    'status', 'responsible_id', 'class_session_note_id', 'reported_by', 'closing_summary', 'closed_at', 'closed_by',
])]
class CoexistenceCase extends Model
{
    public const TYPES = [
        1 => 'Tipo I · Conflicto manejado inadecuadamente',
        2 => 'Tipo II · Agresión, acoso o ciberacoso',
        3 => 'Tipo III · Presunto delito',
    ];

    public const CATEGORIES = [
        'conflicto' => 'Conflicto entre estudiantes',
        'agresion_fisica' => 'Agresión física',
        'agresion_verbal' => 'Agresión verbal',
        'agresion_relacional' => 'Agresión relacional (exclusión, rumores)',
        'agresion_electronica' => 'Agresión electrónica',
        'acoso_escolar' => 'Acoso escolar (bullying)',
        'ciberacoso' => 'Ciberacoso',
        'violencia_sexual' => 'Presunta violencia sexual',
        'consumo_sustancias' => 'Consumo o porte de sustancias',
        'porte_armas' => 'Porte de armas',
        'otra' => 'Otra situación',
    ];

    public const STUDENT_ROLES = ['afectado' => 'Afectado', 'presunto_responsable' => 'Presunto responsable', 'testigo' => 'Testigo', 'involucrado' => 'Involucrado'];

    public const STATUSES = ['open' => 'Abierto', 'follow_up' => 'En seguimiento', 'closed' => 'Cerrado'];

    protected function casts(): array
    {
        return [
            'situation_type' => 'integer', 'occurred_on' => 'date', 'closed_at' => 'datetime',
            'description' => 'encrypted', 'closing_summary' => 'encrypted',
        ];
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'coexistence_case_students')->withPivot('role')->withTimestamps();
    }

    public function steps(): HasMany
    {
        return $this->hasMany(CoexistenceCaseStep::class)->orderBy('sequence');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(CoexistenceCaseAction::class)->latest('id');
    }

    public function citations(): HasMany
    {
        return $this->hasMany(CoexistenceCitation::class)->orderBy('scheduled_at');
    }

    public function commitments(): HasMany
    {
        return $this->hasMany(CoexistenceCommitment::class)->orderBy('due_on');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(CoexistenceReferral::class)->latest('id');
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function sourceNote(): BelongsTo
    {
        return $this->belongsTo(ClassSessionNote::class, 'class_session_note_id');
    }

    public function isClosed(): bool
    {
        return $this->status === 'closed';
    }
}
