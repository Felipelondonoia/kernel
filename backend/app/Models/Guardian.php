<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Acudiente: una persona vinculada a uno o varios estudiantes. */
#[Fillable(['institution_id', 'person_id', 'occupation', 'workplace'])]
class Guardian extends Model
{
    public const RELATIONSHIPS = [
        'madre' => 'Madre', 'padre' => 'Padre', 'abuela' => 'Abuela', 'abuelo' => 'Abuelo', 'tia' => 'Tía', 'tio' => 'Tío',
        'hermana' => 'Hermana', 'hermano' => 'Hermano', 'madrastra' => 'Madrastra', 'padrastro' => 'Padrastro',
        'tutor_legal' => 'Tutor legal', 'otro' => 'Otro',
    ];

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class, 'student_guardian')
            ->withPivot(['id', 'relationship', 'is_primary', 'lives_with_student', 'can_pick_up', 'is_financial_responsible'])
            ->withTimestamps();
    }
}
