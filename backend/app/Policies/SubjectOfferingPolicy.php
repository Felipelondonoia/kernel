<?php

namespace App\Policies;

use App\Models\SubjectOffering;
use App\Models\User;
use App\Support\InstitutionContext;

class SubjectOfferingPolicy
{
    public function view(User $actor, SubjectOffering $offering): bool
    {
        return $actor->canAny(['teaching_assignments.view', 'teaching_assignments.manage', 'groups.view'])
            && InstitutionContext::sameInstitution($actor, $offering->institution_id);
    }

    /** Asignar, cambiar o retirar el docente de una asignatura en un grupo. */
    public function assignTeacher(User $actor, SubjectOffering $offering): bool
    {
        return $actor->can('teaching_assignments.manage') && InstitutionContext::sameInstitution($actor, $offering->institution_id);
    }

    public function update(User $actor, SubjectOffering $offering): bool
    {
        return $actor->canAny(['groups.update', 'teaching_assignments.manage']) && InstitutionContext::sameInstitution($actor, $offering->institution_id);
    }
}
