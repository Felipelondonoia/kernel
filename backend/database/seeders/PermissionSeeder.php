<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sincroniza el catálogo de permisos y los roles de sistema. Idempotente:
 * puede ejecutarse en cada despliegue (`php artisan db:seed --class=PermissionSeeder --force`).
 * Los permisos de roles de sistema se restablecen a la matriz base; los roles
 * personalizados creados desde la interfaz no se tocan.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (PermissionCatalog::all() as $p) {
            Permission::updateOrCreate(
                ['name' => $p['name'], 'guard_name' => 'web'],
                ['module' => $p['module'], 'action' => $p['action'], 'description' => $p['description']],
            );
        }

        foreach (PermissionCatalog::roleMatrix() as $roleName => $permissions) {
            $role = Role::updateOrCreate(
                ['name' => $roleName, 'guard_name' => 'web'],
                ['display_name' => RoleName::from($roleName)->label(), 'is_system' => true, 'is_active' => true],
            );
            $role->syncPermissions($permissions === ['*'] ? PermissionCatalog::names() : $permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
