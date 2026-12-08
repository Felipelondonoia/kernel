<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_permission_catalog_is_grouped_by_module(): void
    {
        $this->actingAsRole(RoleName::SuperAdmin);

        $this->getJson('/api/v1/permissions')
            ->assertOk()
            ->assertJsonPath('data.0.module', 'dashboard')
            ->assertJsonStructure(['data' => [['module', 'label', 'permissions' => [['name', 'action', 'description']]]]]);
    }

    public function test_superadmin_creates_custom_role_and_it_is_audited(): void
    {
        $this->actingAsRole(RoleName::SuperAdmin);

        $this->postJson('/api/v1/roles', [
            'display_name' => 'Orientación Escolar',
            'description' => 'Psicoorientación',
            'permissions' => ['followups.view', 'followups.create'],
        ])->assertCreated()
            ->assertJsonPath('data.name', 'orientacion_escolar')
            ->assertJsonPath('data.is_system', false)
            ->assertJsonPath('data.permissions', ['followups.create', 'followups.view']);

        $this->assertTrue(AuditLog::where('event', 'role.created')->exists());
    }

    public function test_admin_can_view_roles_but_not_create_or_edit_them(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);

        $this->getJson('/api/v1/roles')->assertOk();
        $this->postJson('/api/v1/roles', ['display_name' => 'X', 'permissions' => []])->assertStatus(403);
        $role = Role::where('name', RoleName::Teacher->value)->first();
        $this->putJson("/api/v1/roles/{$role->id}", ['permissions' => ['users.view']])->assertStatus(403);
    }

    public function test_superadmin_role_and_system_roles_are_protected(): void
    {
        $this->actingAsRole(RoleName::SuperAdmin);
        $super = Role::where('name', RoleName::SuperAdmin->value)->first();
        $teacher = Role::where('name', RoleName::Teacher->value)->first();

        $this->putJson("/api/v1/roles/{$super->id}", ['permissions' => []])->assertStatus(422);
        $this->patchJson("/api/v1/roles/{$teacher->id}/status", ['is_active' => false])->assertStatus(422);

        // Un rol de sistema puede ajustar permisos, pero no se renombra su identificador.
        $this->putJson("/api/v1/roles/{$teacher->id}", ['display_name' => 'Profesor'])
            ->assertOk()->assertJsonPath('data.name', RoleName::Teacher->value)->assertJsonPath('data.display_name', 'Profesor');
    }

    public function test_delegated_role_editor_cannot_edit_own_role_or_grant_unheld_permissions(): void
    {
        $this->actingAsRole(RoleName::SuperAdmin);
        $this->postJson('/api/v1/roles', ['display_name' => 'Editor de roles', 'permissions' => ['roles.view', 'roles.update', 'dashboard.view']])->assertCreated();
        $this->postJson('/api/v1/roles', ['display_name' => 'Apoyo', 'permissions' => ['dashboard.view']])->assertCreated();

        $editor = $this->actingAsRole(RoleName::Teacher);
        $editor->assignRole('editor_de_roles');
        $own = Role::where('name', 'editor_de_roles')->first();
        $support = Role::where('name', 'apoyo')->first();

        $this->putJson("/api/v1/roles/{$own->id}", ['permissions' => ['roles.view', 'roles.update', 'roles.create']])->assertStatus(403);
        $this->putJson("/api/v1/roles/{$support->id}", ['permissions' => ['users.delete']])->assertStatus(403);
        $this->putJson("/api/v1/roles/{$support->id}", ['permissions' => ['dashboard.view', 'grades.create']])->assertOk();
    }
}
