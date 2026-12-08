<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\TeachingAssignment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class TeachingAssignmentTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
    }

    public function test_coordinator_assigns_a_qualified_teacher_and_it_is_audited(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT']);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT', 5);

        $this->putJson("/api/v1/subject-offerings/{$offering->id}/teacher", ['teacher_id' => $teacher->id])
            ->assertOk()
            ->assertJsonPath('data.teacher.id', $teacher->id)
            ->assertJsonPath('data.weekly_hours', 5);

        $this->assertSame(5.0, $teacher->assignedHoursIn($this->period->id));
        $this->assertTrue(AuditLog::where('event', 'teaching_assignment.assigned')->where('auditable_id', $offering->id)->exists());
    }

    public function test_teacher_must_be_qualified_for_the_subject(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['LEN']);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');

        $this->putJson("/api/v1/subject-offerings/{$offering->id}/teacher", ['teacher_id' => $teacher->id])
            ->assertStatus(422)->assertJsonPath('code', 'teacher_not_qualified');
    }

    public function test_weekly_load_cannot_exceed_teacher_maximum(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT'], ['max_weekly_hours' => 8]);
        $group = $this->makeGroup();
        $this->assignDirectly($this->makeOffering($group, 'MAT', 5), $teacher);
        $second = $this->makeOffering($this->makeGroup('602'), 'MAT', 5);

        $this->putJson("/api/v1/subject-offerings/{$second->id}/teacher", ['teacher_id' => $teacher->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'teacher_overloaded')
            ->assertJsonPath('message', 'Supera la carga máxima del docente: 5 h asignadas + 5 h = 10 h (máximo 8 h).');
    }

    public function test_inactive_teacher_cannot_be_assigned(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT'], ['status' => 'on_leave']);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');

        $this->putJson("/api/v1/subject-offerings/{$offering->id}/teacher", ['teacher_id' => $teacher->id])
            ->assertStatus(422)->assertJsonPath('code', 'teacher_inactive');
    }

    public function test_reassigning_closes_previous_assignment_and_keeps_history(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $first = $this->makeTeacher(['MAT']);
        $second = $this->makeTeacher(['MAT']);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');

        $this->putJson("/api/v1/subject-offerings/{$offering->id}/teacher", ['teacher_id' => $first->id])->assertOk();
        $this->putJson("/api/v1/subject-offerings/{$offering->id}/teacher", ['teacher_id' => $second->id])
            ->assertOk()->assertJsonPath('data.teacher.id', $second->id);

        $history = TeachingAssignment::where('subject_offering_id', $offering->id)->orderBy('id')->get();
        $this->assertCount(2, $history);
        $this->assertSame(['ended', 'active'], $history->pluck('status')->all());
        $this->assertNotNull($history[0]->ends_on);
        $this->assertSame(0.0, $first->assignedHoursIn($this->period->id));
    }

    public function test_removing_the_teacher_keeps_history(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT']);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');
        $this->assignDirectly($offering, $teacher);

        $this->deleteJson("/api/v1/subject-offerings/{$offering->id}/teacher")->assertOk()->assertJsonPath('data.teacher', null);

        $this->assertSame(1, TeachingAssignment::where('subject_offering_id', $offering->id)->where('status', 'ended')->count());
    }

    public function test_database_rejects_two_active_lead_teachers_for_one_offering(): void
    {
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');
        $this->assignDirectly($offering, $this->makeTeacher(['MAT']));

        $this->expectException(QueryException::class);
        $this->assignDirectly($offering, $this->makeTeacher(['MAT']));
    }

    public function test_candidates_report_eligibility_and_reason(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $free = $this->makeTeacher(['MAT']);
        $full = $this->makeTeacher(['MAT'], ['max_weekly_hours' => 4]);
        $this->makeTeacher(['LEN']); // no habilitado: no aparece
        $offering = $this->makeOffering($this->makeGroup(), 'MAT', 5);

        $data = collect($this->getJson("/api/v1/subject-offerings/{$offering->id}/candidates")->assertOk()->json('data'))->keyBy('id');

        $this->assertCount(2, $data);
        $this->assertTrue($data[$free->id]['eligible']);
        $this->assertFalse($data[$full->id]['eligible']);
        $this->assertStringContainsString('carga máxima', $data[$full->id]['reason']);
    }

    public function test_roles_without_manage_permission_cannot_assign(): void
    {
        $teacher = $this->makeTeacher(['MAT']);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');

        foreach ([RoleName::AcademicSecretary, RoleName::Teacher, RoleName::Rector] as $role) {
            $this->actingAsRole($role);
            $this->putJson("/api/v1/subject-offerings/{$offering->id}/teacher", ['teacher_id' => $teacher->id])->assertStatus(403);
        }
    }

    public function test_closed_period_blocks_assignments(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT']);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');
        $this->period->forceFill(['status' => 'closed'])->save();

        $this->putJson("/api/v1/subject-offerings/{$offering->id}/teacher", ['teacher_id' => $teacher->id])
            ->assertStatus(422)->assertJsonPath('code', 'period_closed');
    }

    public function test_offerings_of_another_institution_are_not_accessible(): void
    {
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');
        $this->actingAsRole(RoleName::AcademicCoordinator, ['institution_id' => Institution::factory()->create()->id]);

        $this->getJson("/api/v1/subject-offerings/{$offering->id}/candidates")->assertStatus(403);
    }

    public function test_changing_hours_respects_assigned_teacher_load(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT'], ['max_weekly_hours' => 6]);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT', 4);
        $this->assignDirectly($offering, $teacher);

        $this->patchJson("/api/v1/subject-offerings/{$offering->id}", ['weekly_hours' => 7])->assertStatus(422)->assertJsonPath('code', 'teacher_overloaded');
        $this->patchJson("/api/v1/subject-offerings/{$offering->id}", ['weekly_hours' => 6])->assertOk()->assertJsonPath('data.weekly_hours', 6);
        $this->assertSame(6.0, $teacher->assignedHoursIn($this->period->id));
    }
}
