<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Grade;
use App\Models\GradeHistory;
use App\Models\Institution;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class GradingTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private SubjectOffering $offering;

    private Teacher $teacher;

    private User $teacherUser;

    /** @var list<StudentSubjectEnrollment> */
    private array $students;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
        $group = $this->makeGroup();
        $this->offering = $this->makeOffering($group, 'MAT', 5);
        $this->teacher = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->offering, $this->teacher);
        $this->students = $this->enrollStudents($group, 3, $this->offering);
        $this->teacherUser = $this->makeUser(RoleName::Teacher, ['person_id' => $this->teacher->person_id]);
    }

    private function assessment(int $corte = 1, float $weight = 50, string $title = 'Quiz'): Assessment
    {
        return Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->offering->id,
            'assessment_period_id' => $this->corte($corte)->id, 'title' => $title, 'weight' => $weight]);
    }

    private function grades(Assessment $a, array $scores): array
    {
        return array_map(fn ($sse, $score) => ['assessment_id' => $a->id, 'student_subject_enrollment_id' => $sse->id, 'score' => $score], $this->students, $scores);
    }

    public function test_lead_teacher_saves_grades_with_history_audit_and_live_period_score(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $a = $this->assessment(1, 50, 'Taller');
        $b = $this->assessment(1, 50, 'Examen');

        $response = $this->putJson("/api/v1/gradebook/offerings/{$this->offering->id}/grades", [
            'assessment_period_id' => $this->corte(1)->id,
            'grades' => [...$this->grades($a, [4.0, 2.5, 5.0]), ...$this->grades($b, [3.0, null, 4.6])],
        ])->assertOk()->assertJsonPath('data.changed', 5);

        $row = collect($response->json('data.students'))->firstWhere('sse_id', $this->students[0]->id);
        $this->assertSame(3.5, $row['period']['score']);
        $this->assertTrue($row['period']['complete']);
        $this->assertSame('Básico', $row['period']['level']);
        $partial = collect($response->json('data.students'))->firstWhere('sse_id', $this->students[1]->id);
        $this->assertFalse($partial['period']['complete']);
        $this->assertSame(5, GradeHistory::count());
        $this->assertTrue(AuditLog::where('event', 'grades.saved')->exists());

        // Cambiar una nota deja el valor anterior en el historial.
        $this->putJson("/api/v1/gradebook/offerings/{$this->offering->id}/grades", ['assessment_period_id' => $this->corte(1)->id,
            'grades' => [['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[0]->id, 'score' => 4.5]]])->assertOk();
        $last = GradeHistory::latest('id')->first();
        $this->assertSame([4.0, 4.5], [$last->old_score, $last->new_score]);
    }

    public function test_only_the_lead_teacher_can_record_grades(): void
    {
        $a = $this->assessment();
        $payload = ['assessment_period_id' => $this->corte(1)->id, 'grades' => $this->grades($a, [4.0, 4.0, 4.0])];

        $other = $this->makeTeacher(['MAT']);
        Sanctum::actingAs($this->makeUser(RoleName::Teacher, ['person_id' => $other->person_id]));
        $this->putJson("/api/v1/gradebook/offerings/{$this->offering->id}/grades", $payload)->assertStatus(403);
        $this->getJson("/api/v1/gradebook/offerings/{$this->offering->id}")->assertStatus(403);

        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->getJson("/api/v1/gradebook/offerings/{$this->offering->id}")->assertOk()->assertJsonPath('data.can_edit', false);
        $this->putJson("/api/v1/gradebook/offerings/{$this->offering->id}/grades", $payload)->assertStatus(403);
    }

    public function test_scores_must_respect_the_scale(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $a = $this->assessment();

        $this->putJson("/api/v1/gradebook/offerings/{$this->offering->id}/grades", ['assessment_period_id' => $this->corte(1)->id, 'grades' => $this->grades($a, [5.5, 0.8, 3.45])])
            ->assertStatus(422)
            ->assertJsonFragment(['grades.0.score' => ['La nota debe estar entre 1,0 y 5,0.']])
            ->assertJsonFragment(['grades.2.score' => ['Use máximo 1 decimal(es).']]);
        $this->assertSame(0, Grade::count());
    }

    public function test_closed_period_blocks_ordinary_changes(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $a = $this->assessment();
        $this->corte(1)->forceFill(['status' => 'closed'])->save();

        $this->putJson("/api/v1/gradebook/offerings/{$this->offering->id}/grades", ['assessment_period_id' => $this->corte(1)->id, 'grades' => $this->grades($a, [4.0, 4.0, 4.0])])
            ->assertStatus(422)->assertJsonPath('code', 'assessment_period_closed');
        $this->postJson('/api/v1/assessments', ['subject_offering_id' => $this->offering->id, 'assessment_period_id' => $this->corte(1)->id, 'title' => 'Otra', 'weight' => 10])
            ->assertStatus(422)->assertJsonPath('code', 'assessment_period_closed');
    }

    public function test_activity_weights_cannot_exceed_100_and_graded_activities_cannot_be_deleted(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $base = ['subject_offering_id' => $this->offering->id, 'assessment_period_id' => $this->corte(1)->id];
        $id = $this->postJson('/api/v1/assessments', [...$base, 'title' => 'Proyecto', 'weight' => 70, 'category' => 'hacer'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/assessments', [...$base, 'title' => 'Examen', 'weight' => 40])
            ->assertStatus(422)->assertJsonPath('code', 'weights_exceed')
            ->assertJsonPath('message', 'Los porcentajes del corte superarían el 100 %: ya hay 70 % asignado; disponible 30 %.');
        $this->putJson("/api/v1/assessments/{$id}", ['weight' => 100])->assertOk()->assertJsonPath('data.weight', 100);

        Grade::create(['assessment_id' => $id, 'student_subject_enrollment_id' => $this->students[0]->id, 'score' => 4.0]);
        $this->deleteJson("/api/v1/assessments/{$id}")->assertStatus(422)->assertJsonPath('code', 'assessment_has_grades');
    }

    public function test_closing_a_period_requires_complete_weights_and_grades(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $corte = $this->corte(1);

        $this->postJson("/api/v1/grading/assessment-periods/{$corte->id}/close")
            ->assertStatus(422)->assertJsonPath('code', 'period_incomplete')->assertJsonPath('details.0.problem', 'Sin actividades evaluativas');

        $a = $this->assessment(1, 100);
        foreach (array_slice($this->students, 0, 2) as $sse) {
            Grade::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $sse->id, 'score' => 4.0]);
        }
        $this->postJson("/api/v1/grading/assessment-periods/{$corte->id}/close")
            ->assertStatus(422)->assertJsonPath('details.0.problem', 'Faltan 1 notas por registrar');

        Grade::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[2]->id, 'score' => 3.0]);
        $this->postJson("/api/v1/grading/assessment-periods/{$this->corte(2)->id}/close")->assertStatus(422)->assertJsonPath('code', 'previous_period_open');
        $this->postJson("/api/v1/grading/assessment-periods/{$corte->id}/close")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertTrue(AuditLog::where('event', 'assessment_period.closed')->exists());
    }

    public function test_teacher_cannot_close_periods(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $this->postJson("/api/v1/grading/assessment-periods/{$this->corte(1)->id}/close")->assertStatus(403);
    }

    public function test_change_request_on_closed_period_is_applied_only_after_approval(): void
    {
        $a = $this->assessment(1, 100);
        Grade::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[0]->id, 'score' => 2.5]);
        $this->corte(1)->forceFill(['status' => 'closed'])->save();

        Sanctum::actingAs($this->teacherUser);
        $req = $this->postJson('/api/v1/grade-change-requests', ['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[0]->id,
            'requested_score' => 3.2, 'reason' => 'Error de digitación en la planilla'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/grade-change-requests', ['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[0]->id,
            'requested_score' => 3.3, 'reason' => 'Otra solicitud para la misma nota'])->assertStatus(422)->assertJsonPath('code', 'duplicate_request');
        $this->postJson("/api/v1/grade-change-requests/{$req}/approve")->assertStatus(403);
        $this->assertSame(2.5, Grade::first()->score);

        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->getJson('/api/v1/grade-change-requests')->assertOk()->assertJsonPath('data.0.requested_score', 3.2)->assertJsonPath('data.0.can_review', true);
        $this->postJson("/api/v1/grade-change-requests/{$req}/approve")->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertSame(3.2, Grade::first()->score);
        $this->assertSame($req, GradeHistory::latest('id')->first()->grade_change_request_id);
        $this->postJson("/api/v1/grade-change-requests/{$req}/reject", ['notes' => 'tarde'])->assertStatus(422)->assertJsonPath('code', 'request_reviewed');
    }

    public function test_rejecting_requires_notes(): void
    {
        $a = $this->assessment(1, 100);
        $this->corte(1)->forceFill(['status' => 'closed'])->save();
        Sanctum::actingAs($this->teacherUser);
        $req = $this->postJson('/api/v1/grade-change-requests', ['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[1]->id,
            'requested_score' => 4.0, 'reason' => 'Nota no registrada a tiempo'])->assertCreated()->json('data.id');

        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->postJson("/api/v1/grade-change-requests/{$req}/reject")->assertStatus(422)->assertJsonValidationErrors(['notes']);
        $this->postJson("/api/v1/grade-change-requests/{$req}/reject", ['notes' => 'No hay evidencia del trabajo'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame(0, Grade::count());
    }

    public function test_offerings_list_shows_teacher_only_own_subjects_with_progress(): void
    {
        $other = $this->makeOffering($this->makeGroup('602'), 'MAT');
        $this->assignDirectly($other, $this->makeTeacher(['MAT']));
        $a = $this->assessment(1, 100);
        Grade::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[0]->id, 'score' => 4.0]);

        Sanctum::actingAs($this->teacherUser);
        $data = $this->getJson('/api/v1/gradebook/offerings')->assertOk()->json('data');
        $this->assertSame([$this->offering->id], array_column($data['offerings'], 'id'));
        $this->assertSame(['graded' => 1, 'expected' => 3], array_intersect_key($data['offerings'][0]['progress'][0], ['graded' => 0, 'expected' => 0]));

        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->assertCount(2, $this->getJson('/api/v1/gradebook/offerings')->json('data.offerings'));
    }

    public function test_summary_projects_final_grade_until_all_periods_are_complete(): void
    {
        foreach ([1, 2, 3, 4] as $c) {
            $a = $this->assessment($c, 100);
            if ($c <= 2) {
                Grade::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[0]->id, 'score' => $c === 1 ? 3.0 : 4.0]);
            }
        }
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $row = collect($this->getJson("/api/v1/gradebook/offerings/{$this->offering->id}/summary")->assertOk()->json('data.students'))->firstWhere('sse_id', $this->students[0]->id);

        $this->assertSame([3, 4, null, null], array_column($row['periods'], 'score'));
        $this->assertSame(3.5, $row['final']['score']);
        $this->assertFalse($row['final']['complete']);
    }

    public function test_configuring_periods_requires_weights_to_sum_100(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $periods = fn (array $w) => array_map(fn ($x, $i) => ['name' => 'Corte '.($i + 1), 'weight' => $x, 'starts_on' => '2026-02-01', 'ends_on' => '2026-03-01'], $w, array_keys($w));

        $this->putJson('/api/v1/grading/assessment-periods', ['academic_period_id' => $this->period->id, 'periods' => $periods([30, 30, 30])])
            ->assertStatus(422)->assertJsonPath('code', 'weights_not_100');
        $this->putJson('/api/v1/grading/assessment-periods', ['academic_period_id' => $this->period->id, 'periods' => $periods([40, 60])])
            ->assertOk()->assertJsonCount(2, 'data.assessment_periods')->assertJsonPath('data.weight_total', 100);
    }

    public function test_other_institution_offerings_are_not_accessible(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator, ['institution_id' => Institution::factory()->create()->id]);
        $this->getJson("/api/v1/gradebook/offerings/{$this->offering->id}")->assertStatus(403);
    }
}
