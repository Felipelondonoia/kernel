<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Citación al acudiente de un estudiante del caso. */
#[Fillable(['coexistence_case_id', 'student_id', 'guardian_id', 'scheduled_at', 'place', 'reason', 'status', 'outcome', 'created_by', 'updated_by'])]
class CoexistenceCitation extends Model
{
    public const STATUSES = ['scheduled' => 'Programada', 'attended' => 'Asistió', 'missed' => 'No asistió', 'cancelled' => 'Cancelada'];

    protected function casts(): array
    {
        return ['scheduled_at' => 'datetime', 'outcome' => 'encrypted'];
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(CoexistenceCase::class, 'coexistence_case_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }
}
