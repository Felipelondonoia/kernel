<?php

namespace App\Policies;

use App\Models\AcademicGroup;
use App\Models\User;
use App\Support\InstitutionContext;

class AcademicGroupPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('groups.view');
    }

    public function view(User $actor, AcademicGroup $group): bool
    {
        return $actor->can('groups.view') && InstitutionContext::sameInstitution($actor, $group->institution_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can('groups.create');
    }

    public function update(User $actor, AcademicGroup $group): bool
    {
        return $actor->can('groups.update') && InstitutionContext::sameInstitution($actor, $group->institution_id);
    }

    public function changeStatus(User $actor, AcademicGroup $group): bool
    {
        return $actor->can('groups.delete') && InstitutionContext::sameInstitution($actor, $group->institution_id);
    }

    /** Agregar o retirar asignaturas del grupo forma parte de su configuración. */
    public function manageSubjects(User $actor, AcademicGroup $group): bool
    {
        return $actor->canAny(['groups.update', 'teaching_assignments.manage']) && InstitutionContext::sameInstitution($actor, $group->institution_id);
    }
}
