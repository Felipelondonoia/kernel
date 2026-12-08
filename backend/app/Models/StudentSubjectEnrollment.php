<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Inscripción de un estudiante matriculado en una asignatura de su grupo. Las notas cuelgan de aquí. */
#[Fillable(['enrollment_id', 'subject_offering_id', 'status'])]
class StudentSubjectEnrollment extends Model
{
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function offering(): BelongsTo
    {
        return $this->belongsTo(SubjectOffering::class, 'subject_offering_id');
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }
}
