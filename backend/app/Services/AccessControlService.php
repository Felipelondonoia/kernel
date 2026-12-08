<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Exceptions\BusinessRuleException;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Reglas de gobierno de privilegios. Se aplican además de los permisos Spatie:
 *  1. Nadie modifica sus propios roles, permisos ni estado.
 *  2. Solo un superadministrador asigna/retira el rol superadministrador o gestiona a otro superadministrador.
 *  3. Un usuario solo puede otorgar permisos que él mismo posee.
 *  4. No se puede desactivar ni degradar al último superadministrador activo.
 *  5. Los roles de sistema no se eliminan ni renombran; el rol superadministrador conserva todos los permisos.
 *  6. Un usuario (no superadmin) no puede editar los permisos de un rol que él mismo tiene.
 */
class AccessControlService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function isSuperAdmin(User $user): bool
    {
        return $user->hasRole(RoleName::SuperAdmin->value);
    }

    /** Verifica que el actor puede administrar al usuario objetivo (no superadmin salvo que el actor lo sea). */
    public function assertCanManageUser(User $actor, User $target): void
    {
        if ($this->isSuperAdmin($target) && ! $this->isSuperAdmin($actor)) {
            throw new AuthorizationException('Solo un superadministrador puede gestionar a otro superadministrador.');
        }
    }

    /** @param list<string> $roleNames */
    public function syncUserRoles(User $actor, User $target, array $roleNames): User
    {
        $this->assertNotSelf($actor, $target, 'No puede modificar sus propios roles.');
        $this->assertCanManageUser($actor, $target);

        $roles = Role::query()->with('permissions:id,name')->whereIn('name', $roleNames)->get();
        $inactive = $roles->where('is_active', false)->pluck('name');
        if ($inactive->isNotEmpty()) {
            throw new BusinessRuleException('No se pueden asignar roles inactivos: '.$inactive->implode(', '));
        }

        $grantsSuper = $roles->contains('name', RoleName::SuperAdmin->value);
        if ($grantsSuper && ! $this->isSuperAdmin($actor)) {
            throw new AuthorizationException('Solo un superadministrador puede asignar el rol superadministrador.');
        }

        if ($this->isSuperAdmin($target) && ! $grantsSuper) {
            $this->assertNotLastSuperAdmin($target);
        }

        $before = $target->getRoleNames()->sort()->values()->all();
        $newRoles = $roles->pluck('name')->diff($before);
        $this->assertActorHoldsPermissions($actor, $roles->whereIn('name', $newRoles)->flatMap(
            fn (Role $role) => $role->permissions->pluck('name')
        ));

        DB::transaction(function () use ($target, $roles, $before) {
            $target->syncRoles($roles);
            $this->audit->log('user.roles_updated', $target, ['roles' => $before], ['roles' => $roles->pluck('name')->sort()->values()->all()]);
        });

        return $target->load('roles');
    }

    /** @param list<string> $permissionNames */
    public function syncUserDirectPermissions(User $actor, User $target, array $permissionNames): User
    {
        $this->assertNotSelf($actor, $target, 'No puede modificar sus propios permisos.');
        $this->assertCanManageUser($actor, $target);

        $before = $target->getDirectPermissions()->pluck('name')->sort()->values();
        $added = collect($permissionNames)->diff($before);
        $this->assertActorHoldsPermissions($actor, $added);

        DB::transaction(function () use ($target, $permissionNames, $before) {
            $target->syncPermissions($permissionNames);
            $this->audit->log('user.permissions_updated', $target, ['permissions' => $before->all()], ['permissions' => collect($permissionNames)->sort()->values()->all()]);
        });

        return $target->load('permissions');
    }

    public function setUserActive(User $actor, User $target, bool $active): User
    {
        $this->assertNotSelf($actor, $target, 'No puede cambiar el estado de su propia cuenta.');
        $this->assertCanManageUser($actor, $target);

        if (! $active && $this->isSuperAdmin($target)) {
            $this->assertNotLastSuperAdmin($target);
        }

        DB::transaction(function () use ($target, $active) {
            $old = $target->is_active;
            $target->forceFill(['is_active' => $active])->save();
            if (! $active) {
                // Revoca todas las sesiones móviles activas del usuario desactivado.
                $target->tokens()->delete();
            }
            $this->audit->log($active ? 'user.activated' : 'user.deactivated', $target, ['is_active' => $old], ['is_active' => $active]);
        });

        return $target;
    }

    /**
     * @param  array{display_name?: string, description?: ?string, name?: string}  $attributes
     * @param  list<string>|null  $permissionNames
     */
    public function saveRole(User $actor, Role $role, array $attributes, ?array $permissionNames): Role
    {
        $isNew = ! $role->exists;

        if (! $isNew) {
            if ($role->name === RoleName::SuperAdmin->value) {
                throw new BusinessRuleException('El rol superadministrador no se puede modificar.');
            }
            if ($role->is_system && ! $this->isSuperAdmin($actor)) {
                throw new AuthorizationException('Solo un superadministrador puede modificar roles de sistema.');
            }
            if (! $this->isSuperAdmin($actor) && $actor->hasRole($role->name)) {
                throw new AuthorizationException('No puede modificar un rol que usted mismo tiene asignado.');
            }
            if ($role->is_system) {
                unset($attributes['name']); // Los roles de sistema no se renombran.
            }
        }

        if ($permissionNames !== null) {
            $current = $isNew ? collect() : $role->permissions->pluck('name');
            $this->assertActorHoldsPermissions($actor, collect($permissionNames)->diff($current));
        }

        return DB::transaction(function () use ($role, $attributes, $permissionNames, $isNew) {
            $old = $isNew ? [] : [
                'display_name' => $role->display_name,
                'description' => $role->description,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            ];

            $role->fill($attributes);
            $role->guard_name ??= 'web';
            $role->save();

            if ($permissionNames !== null) {
                $role->syncPermissions($permissionNames);
            }

            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $role->load('permissions');

            $this->audit->log($isNew ? 'role.created' : 'role.updated', $role, $old, [
                'display_name' => $role->display_name,
                'description' => $role->description,
                'permissions' => $role->permissions->pluck('name')->sort()->values()->all(),
            ]);

            return $role;
        });
    }

    public function setRoleActive(User $actor, Role $role, bool $active): Role
    {
        if ($role->is_system && ! $active) {
            throw new BusinessRuleException('Los roles de sistema no se pueden desactivar.');
        }
        if (! $this->isSuperAdmin($actor) && $actor->hasRole($role->name)) {
            throw new AuthorizationException('No puede cambiar el estado de un rol que usted mismo tiene asignado.');
        }

        DB::transaction(function () use ($role, $active) {
            $old = $role->is_active;
            $role->forceFill(['is_active' => $active])->save();
            $this->audit->log($active ? 'role.activated' : 'role.deactivated', $role, ['is_active' => $old], ['is_active' => $active]);
        });

        return $role;
    }

    private function assertNotSelf(User $actor, User $target, string $message): void
    {
        if ($actor->is($target)) {
            throw new AuthorizationException($message);
        }
    }

    /** @param Collection<int, string> $permissions */
    private function assertActorHoldsPermissions(User $actor, Collection $permissions): void
    {
        if ($this->isSuperAdmin($actor)) {
            return;
        }

        $unknown = $permissions->diff(PermissionCatalog::names());
        if ($unknown->isNotEmpty()) {
            throw new BusinessRuleException('Permisos desconocidos: '.$unknown->implode(', '));
        }

        $held = $actor->getAllPermissions()->pluck('name');
        $missing = $permissions->unique()->diff($held);
        if ($missing->isNotEmpty()) {
            throw new AuthorizationException('No puede otorgar permisos que usted no posee: '.$missing->values()->implode(', '));
        }
    }

    private function assertNotLastSuperAdmin(User $target): void
    {
        $activeSupers = User::role(RoleName::SuperAdmin->value)->active()->count();
        if ($target->is_active && $activeSupers <= 1) {
            throw new BusinessRuleException('Debe existir al menos un superadministrador activo.', 'last_superadmin');
        }
    }
}
