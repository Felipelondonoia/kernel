<?php

namespace Tests;

use App\Enums\RoleName;
use App\Models\Institution;
use App\Models\User;
use App\Services\Inclusion\PiarService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PiarService::flushCache();
    }

    /** Los tests con RefreshDatabase cargan el catálogo de permisos y roles. */
    protected $seeder = PermissionSeeder::class;

    protected Institution $institution;

    protected function makeUser(RoleName|string|null $role = null, array $attributes = [], ?Institution $institution = null): User
    {
        $this->institution ??= Institution::factory()->create();
        // refresh(): carga todas las columnas, como ocurre con un usuario autenticado real (modo estricto).
        $user = User::factory()->create(['institution_id' => ($institution ?? $this->institution)->id, ...$attributes])->refresh();
        if ($role !== null) {
            $user->assignRole($role instanceof RoleName ? $role->value : $role);
        }

        return $user;
    }

    protected function actingAsRole(RoleName $role, array $attributes = []): User
    {
        $user = $this->makeUser($role, $attributes);
        Sanctum::actingAs($user, ['*']);

        return $user;
    }
}
