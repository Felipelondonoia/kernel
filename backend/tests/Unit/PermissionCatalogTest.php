<?php

namespace Tests\Unit;

use App\Enums\RoleName;
use App\Support\PermissionCatalog;
use PHPUnit\Framework\TestCase;

class PermissionCatalogTest extends TestCase
{
    public function test_permission_names_are_unique_and_follow_convention(): void
    {
        $names = PermissionCatalog::names();

        $this->assertSame(count($names), count(array_unique($names)));
        foreach ($names as $name) {
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+$/', $name);
        }
    }

    public function test_every_role_in_matrix_is_a_system_role_and_uses_known_permissions(): void
    {
        $known = PermissionCatalog::names();
        $matrix = PermissionCatalog::roleMatrix();

        $this->assertEqualsCanonicalizing(array_column(RoleName::cases(), 'value'), array_keys($matrix));

        foreach ($matrix as $role => $permissions) {
            if ($permissions === ['*']) {
                continue;
            }
            $this->assertSame([], array_values(array_diff($permissions, $known)), "Rol {$role} usa permisos inexistentes");
        }
    }

    public function test_only_superadmin_and_admin_can_manage_users_and_no_student_can_write_grades(): void
    {
        $matrix = PermissionCatalog::roleMatrix();

        foreach ([RoleName::Student, RoleName::Guardian, RoleName::Teacher] as $role) {
            $this->assertNotContains('users.create', $matrix[$role->value]);
            $this->assertNotContains('roles.update', $matrix[$role->value]);
        }
        $this->assertNotContains('grades.create', $matrix[RoleName::Student->value]);
        $this->assertNotContains('grades.create', $matrix[RoleName::Guardian->value]);
        $this->assertNotContains('roles.create', $matrix[RoleName::InstitutionAdmin->value]);
    }
}
