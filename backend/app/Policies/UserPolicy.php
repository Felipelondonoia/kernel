<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\User;

/**
 * Autorización sobre cuentas de usuario. Combina permiso Spatie + pertenencia a la institución.
 * Las reglas anti-escalamiento (auto-modificación, superadmin) viven en AccessControlService.
 */
class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('users.view');
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->is($target) || ($actor->can('users.view') && $this->sameInstitution($actor, $target));
    }

    public function create(User $actor): bool
    {
        return $actor->can('users.create');
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->can('users.update') && $this->sameInstitution($actor, $target);
    }

    public function changeStatus(User $actor, User $target): bool
    {
        return $actor->can('users.delete') && $this->sameInstitution($actor, $target);
    }

    public function assignRoles(User $actor, User $target): bool
    {
        return $actor->can('users.assign_roles') && $this->sameInstitution($actor, $target);
    }

    public function assignPermissions(User $actor, User $target): bool
    {
        return $actor->can('users.assign_permissions') && $this->sameInstitution($actor, $target);
    }

    private function sameInstitution(User $actor, User $target): bool
    {
        if ($actor->institution_id === null && $actor->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $actor->institution_id !== null && $actor->institution_id === $target->institution_id;
    }
}
