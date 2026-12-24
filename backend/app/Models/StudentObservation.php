<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Anotación del observador del estudiante. */
#[Fillable(['institution_id', 'student_id', 'academic_period_id', 'type', 'observed_on', 'description', 'actions_taken', 'is_confidential', 'recorded_by'])]
class StudentObservation extends Model
{
    public const TYPES = ['academica' => 'Académica', 'convivencia' => 'Convivencia', 'positiva' => 'Positiva', 'general' => 'General'];

    protected function casts(): array
    {
        return ['observed_on' => 'date', 'is_confidential' => 'boolean'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
