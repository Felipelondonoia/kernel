<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class TeacherTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
    }

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'person' => ['document_type' => 'CC', 'document_number' => '99.123.456', 'first_name' => 'Laura', 'last_name' => 'Ficticia', 'email' => 'laura@ejemplo.test'],
            'employee_code' => 'DOC-100',
            'contract_type' => 'full_time',
            'max_weekly_hours' => 22,
            'subject_ids' => [$this->subject('MAT')->id, $this->subject('FIS')->id],
        ], $overrides);
    }

    public function test_admin_registers_teacher_with_identity_subjects_and_access_account(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);

        $response = $this->postJson('/api/v1/teachers', $this->payload([
            'account' => ['email' => 'Laura.Docente@sige.test', 'password' => 'Segura12345', 'password_confirmation' => 'Segura12345'],
        ]))->assertCreated()
            ->assertJsonPath('data.full_name', 'Laura Ficticia')
            ->assertJsonPath('data.person.document_number', '99123456')
            ->assertJsonPath('data.user.email', 'laura.docente@sige.test')
            ->assertJsonCount(2, 'data.subjects');

        $teacher = Teacher::findOrFail($response->json('data.id'));
        $user = User::where('email', 'laura.docente@sige.test')->firstOrFail();
        $this->assertSame($teacher->person_id, $user->person_id);
        $this->assertTrue($user->hasRole(RoleName::Teacher->value));
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(AuditLog::where('event', 'teacher.created')->where('auditable_id', $teacher->id)->exists());
    }

    public function test_document_must_be_unique_within_institution(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $this->postJson('/api/v1/teachers', $this->payload())->assertCreated();

        $this->postJson('/api/v1/teachers', $this->payload(['employee_code' => 'DOC-101']))
            ->assertStatus(422)->assertJsonValidationErrors(['person.document_number']);
    }

    public function test_subjects_from_another_institution_are_rejected(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $foreign = Subject::factory()->create(['institution_id' => Institution::factory()->create()->id]);

        $this->postJson('/api/v1/teachers', $this->payload(['subject_ids' => [$foreign->id]]))
            ->assertStatus(422)->assertJsonValidationErrors(['subject_ids.0']);
    }

    public function test_coordinator_lists_teachers_with_period_load_but_cannot_register(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->makeOffering($this->makeGroup(), 'MAT', 5), $teacher);

        $this->getJson('/api/v1/teachers?search='.$teacher->person->last_name)
            ->assertOk()
            ->assertJsonPath('data.0.id', $teacher->id)
            ->assertJsonPath('data.0.period_hours', 5)
            ->assertJsonPath('meta.academic_period_id', $this->period->id);

        $this->postJson('/api/v1/teachers', $this->payload())->assertStatus(403);
    }

    public function test_teacher_sees_only_own_profile_and_teaching_load(): void
    {
        $own = $this->makeTeacher(['LEN']);
        $other = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->makeOffering($this->makeGroup(), 'LEN', 4), $own);
        $user = $this->makeUser(RoleName::Teacher, ['person_id' => $own->person_id]);
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/teachers/{$own->id}")
            ->assertOk()->assertJsonPath('data.period_hours', 4)->assertJsonPath('data.assignments.0.subject.code', 'LEN');
        $this->getJson("/api/v1/teachers/{$other->id}")->assertStatus(403);
        $this->getJson('/api/v1/teachers')->assertStatus(403);
    }

    public function test_cannot_inactivate_teacher_with_current_assignments(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $teacher = $this->makeTeacher(['MAT']);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');
        $this->assignDirectly($offering, $teacher);

        $this->patchJson("/api/v1/teachers/{$teacher->id}/status", ['status' => 'inactive'])
            ->assertStatus(422)->assertJsonPath('code', 'teacher_has_assignments');

        $offering->leadAssignment()->update(['status' => 'ended', 'ends_on' => now()->toDateString()]);
        $this->patchJson("/api/v1/teachers/{$teacher->id}/status", ['status' => 'inactive'])
            ->assertOk()->assertJsonPath('data.status', 'inactive');
    }

    public function test_cannot_remove_a_subject_the_teacher_is_currently_teaching(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $teacher = $this->makeTeacher(['MAT', 'FIS']);
        $this->assignDirectly($this->makeOffering($this->makeGroup(), 'MAT'), $teacher);

        $this->putJson("/api/v1/teachers/{$teacher->id}", ['subject_ids' => [$this->subject('FIS')->id]])
            ->assertStatus(422)->assertJsonPath('code', 'subject_in_use');

        $this->putJson("/api/v1/teachers/{$teacher->id}", ['subject_ids' => [$this->subject('MAT')->id], 'specialty' => 'Matemáticas'])
            ->assertOk()->assertJsonCount(1, 'data.subjects')->assertJsonPath('data.specialty', 'Matemáticas');
        $this->assertTrue(AuditLog::where('event', 'teacher.updated')->where('auditable_id', $teacher->id)->exists());
    }

    public function test_teachers_of_another_institution_are_not_visible(): void
    {
        $foreignInstitution = Institution::factory()->create();
        $foreign = Teacher::factory()->create(['institution_id' => $foreignInstitution->id]);
        $this->actingAsRole(RoleName::InstitutionAdmin);

        $this->getJson("/api/v1/teachers/{$foreign->id}")->assertStatus(403);
        $this->getJson('/api/v1/teachers')->assertOk()->assertJsonPath('meta.total', 0);
    }
}
