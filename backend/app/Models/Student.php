<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['institution_id', 'person_id', 'student_code', 'admission_date', 'previous_school', 'status'])]
class Student extends Model
{
    use SoftDeletes;

    public const STATUSES = ['active' => 'Activo', 'withdrawn' => 'Retirado', 'graduated' => 'Graduado', 'inactive' => 'Inactivo'];

    protected function casts(): array
    {
        return ['admission_date' => 'date'];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'student_guardian')
            ->withPivot(['id', 'relationship', 'is_primary', 'lives_with_student', 'can_pick_up', 'is_financial_responsible'])
            ->withTimestamps();
    }

    public function profile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    public function observations(): HasMany
    {
        return $this->hasMany(StudentObservation::class);
    }

    /** Matrícula del periodo indicado (o null). */
    public function enrollmentFor(int $academicPeriodId): ?Enrollment
    {
        return $this->enrollments()->where('academic_period_id', $academicPeriodId)->first();
    }

    /**
     * Estudiantes que un usuario con permiso «propios» puede consultar:
     * - docente: matriculados en grupos donde dicta como titular o es director de grupo;
     * - acudiente: sus estudiantes vinculados; estudiante: él mismo.
     */
    public function scopeLinkedTo(Builder $query, User $user, ?int $academicPeriodId): Builder
    {
        $personId = $user->person_id ?? 0;
        $teacherId = $user->teacherProfile()?->id;

        return $query->where(function (Builder $q) use ($personId, $teacherId, $academicPeriodId) {
            $q->where('students.person_id', $personId)
                ->orWhereHas('guardians', fn ($g) => $g->where('guardians.person_id', $personId));
            if ($teacherId && $academicPeriodId) {
                $q->orWhereHas('enrollments', fn ($e) => $e->where('academic_period_id', $academicPeriodId)->where('status', 'enrolled')
                    ->whereHas('group', fn ($g) => $g->where(fn ($w) => $w->where('homeroom_teacher_id', $teacherId)
                        ->orWhereHas('offerings', fn ($o) => $o->where('status', 'active')
                            ->whereHas('leadAssignment', fn ($a) => $a->where('teacher_id', $teacherId))))));
            }
        });
    }
}
