<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\LoginAttempt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class DashboardAndAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_only_receives_widgets_they_are_authorized_for(): void
    {
        $this->actingAsRole(RoleName::Teacher);

        $keys = collect($this->getJson('/api/v1/dashboard/summary')->assertOk()->json('data.widgets'))->pluck('key');

        $this->assertSame(['my_account', 'my_teaching_load'], $keys->all());
    }

    public function test_admin_widgets_reflect_real_database_values(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $this->makeUser(RoleName::Teacher);
        $this->makeUser(RoleName::Teacher, ['is_active' => false]);
        LoginAttempt::create(['email' => 'x@sige.test', 'ip_address' => '10.0.0.1', 'successful' => false, 'failure_reason' => 'invalid_credentials']);

        $widgets = collect($this->getJson('/api/v1/dashboard/summary')->assertOk()->json('data.widgets'))->keyBy('key');

        $this->assertSame(2, $widgets['active_users']['value']);
        $this->assertSame(1, $widgets['failed_logins']['value']);
        $teachers = collect($widgets['users_by_role']['data'])->firstWhere('label', 'Docente');
        $this->assertSame(1, $teachers['value']);
        $this->assertCount(14, $widgets['audit_activity']['data']);
    }

    public function test_dashboard_validates_date_range(): void
    {
        $this->actingAsRole(RoleName::Rector);

        $this->getJson('/api/v1/dashboard/summary?from=2026-05-10&to=2026-05-01')->assertStatus(422);
        $this->getJson('/api/v1/dashboard/summary?from=2024-01-01&to=2026-01-01')->assertStatus(422);
        $this->getJson('/api/v1/dashboard/summary?from=2026-05-01&to=2026-05-10')
            ->assertOk()->assertJsonPath('data.filters.from', '2026-05-01');
    }

    public function test_audit_log_is_filterable_and_scoped_to_institution(): void
    {
        $admin = $this->actingAsRole(RoleName::InstitutionAdmin);
        $target = $this->makeUser(RoleName::Teacher);
        $this->patchJson("/api/v1/users/{$target->id}/status", ['is_active' => false])->assertOk();
        AuditLog::create(['event' => 'user.created', 'institution_id' => null]); // otra institución / sistema

        $this->getJson('/api/v1/audit-logs?filter[event]=user.')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.event', 'user.deactivated')
            ->assertJsonPath('data.0.user.id', $admin->id);
    }

    public function test_teacher_cannot_read_audit_log(): void
    {
        $this->actingAsRole(RoleName::Teacher);
        $this->getJson('/api/v1/audit-logs')->assertStatus(403);
    }

    public function test_audit_records_are_immutable(): void
    {
        $log = AuditLog::create(['event' => 'test.event']);

        $this->expectException(LogicException::class);
        $log->update(['event' => 'alterado']);
    }
}
