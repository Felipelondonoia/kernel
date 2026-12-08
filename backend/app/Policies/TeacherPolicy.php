<?php

namespace App\Policies;

use App\Models\Teacher;
use App\Models\User;
use App\Support\InstitutionContext;

class TeacherPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('teachers.view');
    }

    /** Un docente con teachers.view_own consulta únicamente su propio perfil y carga. */
    public function view(User $actor, Teacher $teacher): bool
    {
        if ($actor->person_id !== null && $actor->person_id === $teacher->person_id && $actor->can('teachers.view_own')) {
            return true;
        }

        return $actor->can('teachers.view') && InstitutionContext::sameInstitution($actor, $teacher->institution_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can('teachers.create');
    }

    public function update(User $actor, Teacher $teacher): bool
    {
        return $actor->can('teachers.update') && InstitutionContext::sameInstitution($actor, $teacher->institution_id);
    }

    public function changeStatus(User $actor, Teacher $teacher): bool
    {
        return $actor->can('teachers.delete') && InstitutionContext::sameInstitution($actor, $teacher->institution_id);
    }
}
