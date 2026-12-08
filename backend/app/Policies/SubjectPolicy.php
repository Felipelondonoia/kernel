<?php

namespace App\Policies;

use App\Models\Subject;
use App\Models\User;
use App\Support\InstitutionContext;

class SubjectPolicy
{
    /** Las asignaturas se consultan también para programar grupos y registrar docentes. */
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['academic_structure.view', 'groups.view', 'teachers.view']);
    }

    public function view(User $actor, Subject $subject): bool
    {
        return $this->viewAny($actor) && InstitutionContext::sameInstitution($actor, $subject->institution_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can('academic_structure.create');
    }

    public function update(User $actor, Subject $subject): bool
    {
        return $actor->can('academic_structure.update') && InstitutionContext::sameInstitution($actor, $subject->institution_id);
    }

    public function changeStatus(User $actor, Subject $subject): bool
    {
        return $actor->can('academic_structure.delete') && InstitutionContext::sameInstitution($actor, $subject->institution_id);
    }
}
