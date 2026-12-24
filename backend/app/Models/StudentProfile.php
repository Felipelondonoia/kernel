<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Datos sensibles del estudiante (salud y contexto). Los textos de salud se guardan cifrados. */
#[Fillable([
    'student_id', 'blood_type', 'health_insurer', 'medical_conditions', 'allergies', 'medications', 'has_disability',
    'support_needs', 'socioeconomic_stratum', 'sisben_group', 'ethnic_group', 'is_conflict_victim', 'lives_with',
])]
class StudentProfile extends Model
{
    public const FIELDS = [
        'blood_type', 'health_insurer', 'medical_conditions', 'allergies', 'medications', 'has_disability',
        'support_needs', 'socioeconomic_stratum', 'sisben_group', 'ethnic_group', 'is_conflict_victim', 'lives_with',
    ];

    protected function casts(): array
    {
        return [
            'medical_conditions' => 'encrypted',
            'allergies' => 'encrypted',
            'medications' => 'encrypted',
            'support_needs' => 'encrypted',
            'has_disability' => 'boolean',
            'is_conflict_victim' => 'boolean',
            'socioeconomic_stratum' => 'integer',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
