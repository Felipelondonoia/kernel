<?php

namespace App\Policies;

use App\Models\Classroom;
use App\Models\User;
use App\Support\InstitutionContext;

class ClassroomPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['academic_structure.view', 'schedules.view', 'groups.view']);
    }

    public function create(User $actor): bool
    {
        return $actor->can('academic_structure.create');
    }

    public function update(User $actor, Classroom $classroom): bool
    {
        return $actor->can('academic_structure.update') && InstitutionContext::sameInstitution($actor, $classroom->institution_id);
    }

    public function changeStatus(User $actor, Classroom $classroom): bool
    {
        return $actor->can('academic_structure.delete') && InstitutionContext::sameInstitution($actor, $classroom->institution_id);
    }
}
