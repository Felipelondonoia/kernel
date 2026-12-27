<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Plan Individual de Ajustes Razonables (Decreto 1421 de 2017) de un estudiante en un año lectivo. */
#[Fillable([
    'institution_id', 'student_id', 'academic_period_id', 'diagnosis', 'diagnosis_source', 'diagnosis_date', 'has_medical_support',
    'categories', 'accommodations', 'content', 'version', 'status', 'review_comment', 'reviewed_by', 'reviewed_at',
    'family_ack_by', 'family_ack_at', 'created_by', 'updated_by', 'generated_at',
])]
class Piar extends Model
{
    public const STATUSES = ['in_review' => 'En revisión', 'approved' => 'Aprobado', 'returned' => 'Devuelto'];

    protected function casts(): array
    {
        return [
            'diagnosis' => 'encrypted',
            'diagnosis_source' => 'encrypted',
            'diagnosis_date' => 'date',
            'has_medical_support' => 'boolean',
            'categories' => 'array',
            'accommodations' => 'array',
            'content' => 'encrypted:array',
            'reviewed_at' => 'datetime',
            'family_ack_at' => 'datetime',
            'generated_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicPeriod(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function familyAcknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'family_ack_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PiarEvent::class);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }
}
