<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\Campus;
use App\Models\Institution;
use App\Models\Program;
use App\Models\Shift;
use App\Models\SubjectOffering;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class GroupAndSubjectTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
    }

    private function groupPayload(array $overrides = []): array
    {
        $inst = $this->institution->id;

        return [
            'academic_period_id' => $this->period->id,
            'academic_level_id' => AcademicLevel::whereHas('program', fn ($q) => $q->where('institution_id', $inst))->where('sequence', 7)->value('id'),
            'campus_id' => Campus::where('institution_id', $inst)->where('code', 'PRINCIPAL')->value('id'),
            'shift_id' => Shift::where('institution_id', $inst)->where('code', 'MAN')->value('id'),
            'code' => '7a',
            'name' => 'Séptimo A',
            'capacity' => 36,
            ...$overrides,
        ];
    }

    public function test_admin_creates_group_with_subjects_using_default_hours(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);

        $this->postJson('/api/v1/groups', $this->groupPayload(['subject_ids' => [$this->subject('MAT')->id, $this->subject('LEN')->id]]))
            ->assertCreated()
            ->assertJsonPath('data.code', '7A')
            ->assertJsonPath('data.subjects_count', 2)
            ->assertJsonPath('data.pending_teachers_count', 2)
            ->assertJsonPath('data.weekly_hours', 9)
            ->assertJsonPath('data.offerings.1.subject.code', 'MAT');
    }

    public function test_group_code_is_unique_per_campus_and_period(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $this->postJson('/api/v1/groups', $this->groupPayload())->assertCreated();

        $this->postJson('/api/v1/groups', $this->groupPayload())
            ->assertStatus(422)->assertJsonValidationErrors(['code']);

        $north = Campus::where('institution_id', $this->institution->id)->where('code', 'NORTE')->value('id');
        $this->postJson('/api/v1/groups', $this->groupPayload(['campus_id' => $north]))->assertCreated();
    }

    public function test_group_references_must_belong_to_the_institution(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $other = Institution::factory()->create();
        $foreignLevel = AcademicLevel::create([
            'program_id' => Program::create(['institution_id' => $other->id, 'code' => 'X', 'name' => 'Otro', 'program_type' => 'other'])->id,
            'code' => 'X1', 'name' => 'Otro nivel', 'sequence' => 1,
        ]);

        $this->postJson('/api/v1/groups', $this->groupPayload(['academic_level_id' => $foreignLevel->id]))
            ->assertStatus(422)->assertJsonValidationErrors(['academic_level_id']);
    }

    public function test_closed_period_does_not_accept_new_groups(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $this->period->forceFill(['status' => 'closed'])->save();

        $this->postJson('/api/v1/groups', $this->groupPayload())->assertStatus(422)->assertJsonPath('code', 'period_closed');
    }

    public function test_list_defaults_to_current_period_and_filters_pending_teachers(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $complete = $this->makeGroup('601');
        $this->assignDirectly($this->makeOffering($complete, 'MAT'), $this->makeTeacher(['MAT']));
        $pending = $this->makeGroup('602');
        $this->makeOffering($pending, 'MAT');
        $planning = AcademicPeriod::where('institution_id', $this->institution->id)->where('status', 'planning')->firstOrFail();
        $this->makeGroup('701', $planning);

        $this->getJson('/api/v1/groups')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('meta.academic_period_id', $this->period->id);
        $this->getJson('/api/v1/groups?filter[pending_teachers]=1')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.code', '602');
        $this->getJson("/api/v1/groups?filter[academic_period_id]={$planning->id}")->assertOk()->assertJsonPath('data.0.code', '701');
    }

    public function test_adding_subjects_is_idempotent_and_removal_keeps_history(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $group = $this->makeGroup();
        $mat = $this->subject('MAT')->id;

        $this->postJson("/api/v1/groups/{$group->id}/subjects", ['subjects' => [['subject_id' => $mat, 'weekly_hours' => 6]]])
            ->assertOk()->assertJsonPath('data.offerings.0.weekly_hours', 6);
        $this->postJson("/api/v1/groups/{$group->id}/subjects", ['subjects' => [['subject_id' => $mat]]])
            ->assertOk()->assertJsonPath('data.subjects_count', 1);

        $offering = SubjectOffering::where('academic_group_id', $group->id)->firstOrFail();
        $this->assignDirectly($offering, $this->makeTeacher(['MAT']));
        $this->deleteJson("/api/v1/subject-offerings/{$offering->id}")->assertOk();

        $this->assertSame('cancelled', $offering->fresh()->status);
        $this->assertSame(0, $offering->leadAssignment()->count());
    }

    public function test_group_with_assigned_teachers_cannot_be_deactivated(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $group = $this->makeGroup();
        $this->assignDirectly($this->makeOffering($group, 'MAT'), $this->makeTeacher(['MAT']));

        $this->patchJson("/api/v1/groups/{$group->id}/status", ['is_active' => false])
            ->assertStatus(422)->assertJsonPath('code', 'group_has_assignments');
    }

    public function test_group_codes_sort_naturally(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        foreach (['1101', '601', '701', '1001'] as $code) {
            $this->makeGroup($code);
        }

        $codes = collect($this->getJson('/api/v1/groups?sort=code')->assertOk()->json('data'))->pluck('code')->all();
        $this->assertSame(['601', '701', '1001', '1101'], $codes);
    }

    public function test_teacher_role_cannot_list_groups(): void
    {
        $this->actingAsRole(RoleName::Teacher);
        $this->getJson('/api/v1/groups')->assertStatus(403);
    }

    public function test_subject_crud_normalizes_code_and_blocks_deactivation_in_use(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);

        $id = $this->postJson('/api/v1/subjects', ['code' => 'emp-1', 'name' => 'Emprendimiento', 'default_weekly_hours' => 2])
            ->assertCreated()->assertJsonPath('data.code', 'EMP-1')->json('data.id');
        $this->postJson('/api/v1/subjects', ['code' => 'EMP-1', 'name' => 'Otra', 'default_weekly_hours' => 2])
            ->assertStatus(422)->assertJsonValidationErrors(['code']);

        $this->makeOffering($this->makeGroup(), 'MAT');
        $mat = $this->subject('MAT');
        $this->patchJson("/api/v1/subjects/{$mat->id}/status", ['is_active' => false])
            ->assertStatus(422)->assertJsonPath('code', 'subject_in_use');
        $this->patchJson("/api/v1/subjects/{$id}/status", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    }

    public function test_coordinator_can_read_subjects_but_not_create_them(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);

        $this->getJson('/api/v1/subjects?per_page=50')->assertOk()->assertJsonPath('meta.total', 13);
        $this->postJson('/api/v1/subjects', ['code' => 'X', 'name' => 'X', 'default_weekly_hours' => 1])->assertStatus(403);
    }

    public function test_academic_catalog_returns_current_period_and_structure(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);

        $this->getJson('/api/v1/academic-catalog')
            ->assertOk()
            ->assertJsonPath('data.current_period_id', $this->period->id)
            ->assertJsonCount(6, 'data.programs.0.levels')
            ->assertJsonCount(2, 'data.campuses')
            ->assertJsonCount(2, 'data.shifts');
    }
}
