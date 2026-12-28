<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'institution_id', 'type', 'number', 'verification_code', 'student_id', 'enrollment_id', 'academic_period_id', 'assessment_period_id',
    'title', 'snapshot', 'content_hash', 'batch_id', 'issued_by', 'issued_at', 'revoked_at', 'revoked_by', 'revoke_reason', 'replaced_by_id',
])]
class IssuedDocument extends Model
{
    public const TYPES = [
        'report_card' => 'Boletín de periodo',
        'study_certificate' => 'Constancia de estudio',
        'grades_certificate' => 'Certificado de notas',
        'clearance' => 'Paz y salvo',
    ];

    /** Prefijo del consecutivo por tipo. */
    public const PREFIX = ['report_card' => 'BOL', 'study_certificate' => 'CON', 'grades_certificate' => 'CER', 'clearance' => 'PYS'];

    protected $hidden = ['snapshot'];

    protected function casts(): array
    {
        return ['snapshot' => 'encrypted:array', 'issued_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function assessmentPeriod(): BelongsTo
    {
        return $this->belongsTo(AssessmentPeriod::class);
    }

    public function replacement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_id');
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }
}
