<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_lists_only_users_of_own_institution_with_pagination_and_filters(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $this->makeUser(RoleName::Teacher, ['name' => 'Docente Alfa']);
        $this->makeUser(RoleName::Teacher, ['name' => 'Docente Beta', 'is_active' => false]);
        $this->makeUser(RoleName::Teacher, ['name' => 'Docente Externo'], Institution::factory()->create());

        $this->getJson('/api/v1/users?per_page=2&sort=name')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/users?filter[role]=docente&filter[is_active]=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'Docente Alfa');

        $this->getJson('/api/v1/users?search=Externo')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/users?sort=password')->assertStatus(422);
    }

    public function test_roles_without_permission_cannot_list_users(): void
    {
        foreach ([RoleName::Teacher, RoleName::Student, RoleName::Guardian] as $role) {
            $this->actingAsRole($role);
            $this->getJson('/api/v1/users')->assertStatus(403)->assertJsonPath('code', 'forbidden');
        }
    }

    public function test_admin_creates_user_with_roles_and_operation_is_audited(): void
    {
        $admin = $this->actingAsRole(RoleName::InstitutionAdmin);

        $response = $this->postJson('/api/v1/users', [
            'name' => 'Nueva Coordinación',
            'email' => 'Nueva.Coordinacion@sige.test',
            'password' => 'Segura12345',
            'password_confirmation' => 'Segura12345',
            'roles' => [RoleName::AcademicSecretary->value],
        ])->assertCreated()
            ->assertJsonPath('data.email', 'nueva.coordinacion@sige.test')
            ->assertJsonPath('data.roles.0.name', RoleName::AcademicSecretary->value)
            ->assertJsonMissingPath('data.password');

        $created = User::find($response->json('data.id'));
        $this->assertSame($admin->institution_id, $created->institution_id);
        $this->assertTrue(AuditLog::where('event', 'user.created')->where('auditable_id', $created->id)->exists());
        $log = AuditLog::where('event', 'user.roles_updated')->where('auditable_id', $created->id)->firstOrFail();
        $this->assertSame([RoleName::AcademicSecretary->value], $log->new_values['roles']);
        $this->assertArrayNotHasKey('password', $log->new_values);
    }

    public function test_admin_cannot_assign_a_role_with_permissions_the_admin_lacks(): void
    {
        // El coordinador incluye followups.view_confidential, que el administrador no posee:
        // asignarlo sería escalar privilegios por interpuesta persona. Debe hacerlo un superadministrador.
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $target = $this->makeUser(RoleName::Teacher);

        $this->putJson("/api/v1/users/{$target->id}/roles", ['roles' => [RoleName::AcademicCoordinator->value]])
            ->assertStatus(403)
            ->assertJsonPath('message', 'No puede otorgar permisos que usted no posee: followups.view_confidential');

        $this->assertTrue($target->fresh()->hasRole(RoleName::Teacher->value));
    }

    public function test_role_assignment_works_with_cold_permission_cache_and_strict_models(): void
    {
        // Regresión: la verificación de permisos de los roles no debe depender de carga diferida.
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $target = $this->makeUser(RoleName::Teacher);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::query()->get()->each->unsetRelation('permissions');

        $this->putJson("/api/v1/users/{$target->id}/roles", ['roles' => [RoleName::AcademicSecretary->value, RoleName::AcademicCoordinator->value]])
            ->assertStatus(403)->assertJsonPath('code', 'forbidden');
        $this->putJson("/api/v1/users/{$target->id}/roles", ['roles' => [RoleName::AcademicSecretary->value]])
            ->assertOk();
    }

    public function test_unauthorized_users_get_403_before_any_validation(): void
    {
        $this->actingAsRole(RoleName::Teacher);
        $this->postJson('/api/v1/users', [])->assertStatus(403);
    }

    public function test_validation_errors_use_standard_format(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);

        $this->postJson('/api/v1/users', ['email' => 'no-es-correo', 'password' => 'corta'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'validation_error')
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_admin_cannot_grant_superadmin_role(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $target = $this->makeUser(RoleName::Teacher);

        $this->putJson("/api/v1/users/{$target->id}/roles", ['roles' => [RoleName::SuperAdmin->value]])
            ->assertStatus(403);
        $this->assertFalse($target->fresh()->hasRole(RoleName::SuperAdmin->value));
    }

    public function test_users_cannot_change_their_own_roles_permissions_or_status(): void
    {
        $admin = $this->actingAsRole(RoleName::InstitutionAdmin);

        $this->putJson("/api/v1/users/{$admin->id}/roles", ['roles' => [RoleName::Rector->value]])->assertStatus(403);
        $this->putJson("/api/v1/users/{$admin->id}/permissions", ['permissions' => ['roles.create']])->assertStatus(403);
        $this->patchJson("/api/v1/users/{$admin->id}/status", ['is_active' => false])->assertStatus(403);

        $superadmin = $this->makeUser(RoleName::SuperAdmin);
        Sanctum::actingAs($superadmin);
        $this->putJson("/api/v1/users/{$superadmin->id}/roles", ['roles' => []])->assertStatus(403);
    }

    public function test_cannot_grant_permissions_the_actor_does_not_hold(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin); // no posee roles.create
        $target = $this->makeUser(RoleName::Teacher);

        $this->putJson("/api/v1/users/{$target->id}/permissions", ['permissions' => ['roles.create']])
            ->assertStatus(403);

        $this->putJson("/api/v1/users/{$target->id}/permissions", ['permissions' => ['reports.export']])
            ->assertOk()->assertJsonPath('data.direct_permissions', ['reports.export']);
        $this->assertTrue($target->fresh()->can('reports.export'));
    }

    public function test_admin_cannot_view_or_edit_users_of_another_institution(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $foreign = $this->makeUser(RoleName::Teacher, [], Institution::factory()->create());

        $this->getJson("/api/v1/users/{$foreign->id}")->assertStatus(403);
        $this->putJson("/api/v1/users/{$foreign->id}", ['name' => 'Cambio'])->assertStatus(403);
    }

    public function test_non_superadmin_cannot_manage_a_superadmin_in_same_institution(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $super = $this->makeUser(RoleName::SuperAdmin);

        $this->putJson("/api/v1/users/{$super->id}", ['name' => 'Cambio'])->assertStatus(403);
        $this->patchJson("/api/v1/users/{$super->id}/status", ['is_active' => false])->assertStatus(403);
    }

    public function test_deactivating_a_user_revokes_tokens_and_is_audited(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $target = $this->makeUser(RoleName::Teacher);
        $target->createToken('móvil');

        $this->patchJson("/api/v1/users/{$target->id}/status", ['is_active' => false])
            ->assertOk()->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $target->tokens()->count());
        $this->assertTrue(AuditLog::where('event', 'user.deactivated')->where('auditable_id', $target->id)->exists());
    }

    public function test_changing_password_revokes_devices_and_is_not_logged_in_clear(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $target = $this->makeUser(RoleName::Teacher);
        $target->createToken('móvil');

        $this->putJson("/api/v1/users/{$target->id}", ['password' => 'Distinta12345', 'password_confirmation' => 'Distinta12345'])->assertOk();

        $this->assertSame(0, $target->tokens()->count());
        $log = AuditLog::where('event', 'user.updated')->where('auditable_id', $target->id)->firstOrFail();
        $this->assertArrayNotHasKey('password', $log->new_values ?? []);
    }

    public function test_superadmin_can_manage_another_superadmin(): void
    {
        $this->actingAsRole(RoleName::SuperAdmin);
        $other = $this->makeUser(RoleName::SuperAdmin);

        $this->putJson("/api/v1/users/{$other->id}/roles", ['roles' => [RoleName::Rector->value]])
            ->assertOk()->assertJsonPath('data.roles.0.name', RoleName::Rector->value);
    }

    public function test_inactive_roles_cannot_be_assigned(): void
    {
        $this->actingAsRole(RoleName::SuperAdmin);
        $this->postJson('/api/v1/roles', ['display_name' => 'Rol temporal', 'permissions' => ['dashboard.view']])->assertCreated();
        $this->patchJson('/api/v1/roles/'.Role::where('name', 'rol_temporal')->value('id').'/status', ['is_active' => false])->assertOk();
        $target = $this->makeUser(RoleName::Teacher);

        $this->putJson("/api/v1/users/{$target->id}/roles", ['roles' => ['rol_temporal']])
            ->assertStatus(422)->assertJsonPath('code', 'business_rule');
    }
}
