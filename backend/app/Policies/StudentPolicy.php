<?php

namespace App\Policies;

use App\Models\AcademicPeriod;
use App\Models\Student;
use App\Models\StudentObservation;
use App\Models\User;
use App\Support\InstitutionContext;

/**
 * Acceso a la ficha del estudiante. «students.view» ve toda la institución; «students.view_own»
 * solo a los estudiantes vinculados (docente de sus grupos, acudiente, el propio estudiante).
 */
class StudentPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['students.view', 'students.view_own']);
    }

    public function view(User $actor, Student $student): bool
    {
        if (! InstitutionContext::sameInstitution($actor, $student->institution_id)) {
            return false;
        }
        if ($actor->can('students.view')) {
            return true;
        }

        return $this->isLinked($actor, $student);
    }

    public function create(User $actor): bool
    {
        return $actor->can('students.create');
    }

    public function update(User $actor, Student $student): bool
    {
        return $actor->can('students.update') && InstitutionContext::sameInstitution($actor, $student->institution_id);
    }

    public function changeStatus(User $actor, Student $student): bool
    {
        return $actor->can('students.delete') && InstitutionContext::sameInstitution($actor, $student->institution_id);
    }

    /** Salud y contexto socioeconómico (dato sensible, Ley 1581). */
    public function viewSensitive(User $actor, Student $student): bool
    {
        return $actor->can('students.view_sensitive') && InstitutionContext::sameInstitution($actor, $student->institution_id);
    }

    public function updateSensitive(User $actor, Student $student): bool
    {
        return $this->viewSensitive($actor, $student) && $actor->can('students.update');
    }

    public function enroll(User $actor, Student $student): bool
    {
        return $actor->canAny(['enrollments.create', 'enrollments.update']) && InstitutionContext::sameInstitution($actor, $student->institution_id);
    }

    /** Datos de contacto y dirección: personal administrativo, el propio estudiante y sus acudientes. */
    public function viewContact(User $actor, Student $student): bool
    {
        if ($actor->can('students.view') && InstitutionContext::sameInstitution($actor, $student->institution_id)) {
            return true;
        }
        $personId = $actor->person_id;

        return $personId !== null && ($student->person_id === $personId || $student->guardians()->where('guardians.person_id', $personId)->exists());
    }

    public function viewObservations(User $actor, Student $student): bool
    {
        return $actor->canAny(['followups.view', 'followups.view_own', 'followups.create']) && $this->view($actor, $student);
    }

    public function createObservation(User $actor, Student $student): bool
    {
        return $actor->can('followups.create') && $this->view($actor, $student) && $student->person_id !== $actor->person_id
            && ! $student->guardians()->where('guardians.person_id', $actor->person_id ?? 0)->exists();
    }

    /** El autor corrige su anotación durante 48 horas; coordinación (followups.update) en cualquier momento. */
    public function updateObservation(User $actor, StudentObservation $observation): bool
    {
        if (! InstitutionContext::sameInstitution($actor, $observation->institution_id)) {
            return false;
        }
        if ($actor->can('followups.update')) {
            return true;
        }

        return $observation->recorded_by === $actor->id && $observation->created_at->gt(now()->subHours(48));
    }

    /** Las confidenciales solo las ven su autor y quien tenga followups.view_confidential. */
    public function seeObservation(User $actor, StudentObservation $observation): bool
    {
        return ! $observation->is_confidential || $observation->recorded_by === $actor->id || $actor->can('followups.view_confidential');
    }

    public function isLinked(User $actor, Student $student): bool
    {
        if (! $actor->can('students.view_own')) {
            return false;
        }
        $period = AcademicPeriod::currentFor($student->institution_id);

        return Student::query()->whereKey($student->id)->linkedTo($actor, $period?->id)->exists();
    }
}
