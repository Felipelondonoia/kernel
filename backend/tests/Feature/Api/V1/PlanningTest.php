<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\Grade;
use App\Models\LessonPlan;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class PlanningTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private SubjectOffering $offering;

    private User $teacherUser;

    private User $coordinator;

    /** @var list<StudentSubjectEnrollment> */
    private array $students;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
        $group = $this->makeGroup();
        $this->offering = $this->makeOffering($group, 'MAT', 5);
        $teacher = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->offering, $teacher);
        $this->students = $this->enrollStudents($group, 2, $this->offering);
        $this->teacherUser = $this->makeUser(RoleName::Teacher, ['person_id' => $teacher->person_id]);
        $this->coordinator = $this->makeUser(RoleName::AcademicCoordinator);
    }

    private function url(int $corte = 1, ?SubjectOffering $o = null): string
    {
        return '/api/v1/planning/'.($o ?? $this->offering)->id.'/'.$this->corte($corte)->id;
    }

    /** Plan completo listo para enviar: contenido, una unidad, niveles y actividades al 100 %. */
    private function completePlan(): int
    {
        $c = $this->corte(1);
        $id = $this->postJson($this->url())->assertCreated()->json('data.plan.id');
        $levels = collect($this->getJson($this->url())->json('data.levels'))->mapWithKeys(fn ($l) => [$l['name'] => "Descripción {$l['name']}"])->all();
        $unit = $this->putJson("/api/v1/lesson-plans/{$id}", [
            'competencies' => 'Resuelve problemas con números racionales.', 'criteria' => 'Plantea y verifica soluciones.', 'evidences' => 'Talleres y prueba escrita.',
            'performance_levels' => $levels,
            'units' => [['title' => 'Fracciones', 'topics' => 'Equivalencia; suma y resta', 'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->starts_on->addDays(20)->toDateString()]],
        ])->assertOk()->json('data.plan.units.0.id');
        $this->postJson('/api/v1/assessments', ['subject_offering_id' => $this->offering->id, 'assessment_period_id' => $c->id, 'title' => 'Taller',
            'description' => 'Ejercicios en parejas', 'lesson_plan_unit_id' => $unit, 'category' => 'hacer', 'weight' => 40])->assertCreated();
        $this->postJson('/api/v1/assessments', ['subject_offering_id' => $this->offering->id, 'assessment_period_id' => $c->id, 'title' => 'Prueba', 'weight' => 60])->assertCreated();

        return $id;
    }

    public function test_plan_activities_are_the_gradebook_activities_and_submission_requires_a_complete_plan(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $id = $this->postJson($this->url())->assertCreated()->assertJsonPath('data.plan.status', 'draft')->json('data.plan.id');
        $this->postJson($this->url())->assertStatus(409)->assertJsonPath('code', 'plan_exists');

        // Un plan vacío no se puede enviar y la respuesta dice qué falta.
        $missing = $this->postJson("/api/v1/lesson-plans/{$id}/submit")->assertStatus(422)->assertJsonPath('code', 'plan_incomplete')->json('details.missing');
        $this->assertContains('las competencias', $missing);
        $this->assertContains('actividades que sumen 100 % (van 0 %)', $missing);
        LessonPlan::whereKey($id)->delete();

        $id = $this->completePlan();
        $show = $this->getJson($this->url())->assertOk()->assertJsonPath('data.missing', [])->assertJsonPath('data.weight_total', 100);
        $this->assertSame('Ejercicios en parejas', $show->json('data.activities.0.description'));
        // La actividad del plan es la misma de la planilla.
        $this->getJson("/api/v1/gradebook/offerings/{$this->offering->id}?assessment_period_id=".$this->corte(1)->id)
            ->assertOk()->assertJsonCount(2, 'data.assessments')->assertJsonPath('data.weight_total', 100);

        // Una unidad con fechas fuera del corte se rechaza.
        $this->putJson("/api/v1/lesson-plans/{$id}", ['units' => [['title' => 'X', 'starts_on' => '2020-01-01', 'ends_on' => '2020-01-10']]])
            ->assertStatus(422)->assertJsonPath('code', 'unit_out_of_period');
        // Una unidad de otro plan no se puede asignar a una actividad.
        $other = $this->makeOffering($this->offering->group, 'LEN', 4);
        $this->assignDirectly($other, Teacher::where('person_id', $this->teacherUser->person_id)->first());
        $otherPlan = $this->postJson($this->url(1, $other))->assertCreated()->json('data.plan.id');
        $c = $this->corte(1);
        $otherUnit = $this->putJson("/api/v1/lesson-plans/{$otherPlan}", ['units' => [['title' => 'Lectura', 'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->starts_on->toDateString()]]])->json('data.plan.units.0.id');
        $this->postJson('/api/v1/assessments', ['subject_offering_id' => $this->offering->id, 'assessment_period_id' => $c->id, 'title' => 'X', 'weight' => 1, 'lesson_plan_unit_id' => $otherUnit])
            ->assertStatus(422)->assertJsonPath('code', 'unit_mismatch');

        $this->postJson("/api/v1/lesson-plans/{$id}/submit")->assertOk()->assertJsonPath('data.plan.status', 'submitted');
        // En revisión no se edita; el docente puede retirarlo.
        $this->putJson("/api/v1/lesson-plans/{$id}", ['methodology' => 'Aula invertida'])->assertStatus(422)->assertJsonPath('code', 'plan_submitted');
        $this->assertTrue(UserNotification::where('user_id', $this->coordinator->id)->where('type', 'plan')->exists());
        $this->assertTrue(AuditLog::where('event', 'lesson_plan.submitted')->exists());
    }

    public function test_coordination_reviews_returns_with_comment_and_editing_an_approved_plan_reopens_it(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $id = $this->completePlan();
        $this->postJson("/api/v1/lesson-plans/{$id}/submit")->assertOk();
        // El docente no revisa su propio plan.
        $this->postJson("/api/v1/lesson-plans/{$id}/review", ['approve' => true])->assertForbidden();

        Sanctum::actingAs($this->coordinator);
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.can_review', true)->assertJsonPath('data.can_edit', false);
        $this->putJson("/api/v1/lesson-plans/{$id}", ['methodology' => 'x'])->assertForbidden();
        $this->postJson("/api/v1/lesson-plans/{$id}/review", ['approve' => false, 'comment' => 'Corto'])->assertStatus(422)->assertJsonPath('code', 'comment_required');
        $this->postJson("/api/v1/lesson-plans/{$id}/review", ['approve' => false, 'comment' => 'Agregue la evidencia de la prueba escrita.'])
            ->assertOk()->assertJsonPath('data.plan.status', 'returned')->assertJsonPath('data.plan.review_comment', 'Agregue la evidencia de la prueba escrita.');
        $note = UserNotification::where('user_id', $this->teacherUser->id)->where('type', 'plan')->firstOrFail();
        $this->assertStringContainsString('devuelta', $note->title);

        Sanctum::actingAs($this->teacherUser);
        $this->putJson("/api/v1/lesson-plans/{$id}", ['evidences' => 'Talleres, prueba escrita y autoevaluación.'])->assertOk()->assertJsonPath('data.plan.status', 'returned');
        $this->postJson("/api/v1/lesson-plans/{$id}/submit")->assertOk();
        Sanctum::actingAs($this->coordinator);
        $this->postJson("/api/v1/lesson-plans/{$id}/review", ['approve' => true])->assertOk()->assertJsonPath('data.plan.status', 'approved');

        Sanctum::actingAs($this->teacherUser);
        $events = $this->putJson("/api/v1/lesson-plans/{$id}", ['resources' => 'Material concreto'])
            ->assertOk()->assertJsonPath('data.plan.status', 'draft')->json('data.plan.events');
        $this->assertSame(['created', 'submitted', 'returned', 'submitted', 'approved', 'reopened'], array_column($events, 'action'));

        // Tablero de coordinación.
        Sanctum::actingAs($this->coordinator);
        $this->getJson('/api/v1/planning?assessment_period_id='.$this->corte(1)->id)->assertOk()
            ->assertJsonPath('data.counts.draft', 1)->assertJsonPath('data.rows.0.activities.weight', 100);
    }

    public function test_copy_shifts_unit_dates_and_activities_and_respects_permissions_and_closed_periods(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $source = $this->completePlan();
        $c1 = $this->corte(1);
        $c2 = $this->corte(2);

        $sources = $this->getJson($this->url(2).'/sources')->assertOk()->json('data');
        $this->assertSame([$source], array_column($sources, 'id'));
        $copy = $this->postJson($this->url(2), ['copy_from_id' => $source, 'with_activities' => true])->assertCreated();
        $unit = $copy->json('data.plan.units.0');
        $this->assertSame($c2->starts_on->toDateString(), $unit['starts_on']);
        $this->assertSame($c2->starts_on->addDays(20)->toDateString(), $unit['ends_on']);
        $this->assertSame(100.0, (float) $copy->json('data.weight_total'));
        $this->assertSame($unit['id'], $copy->json('data.activities.0.lesson_plan_unit_id'));
        $this->assertSame('Resuelve problemas con números racionales.', $copy->json('data.plan.competencies'));
        $this->assertSame(4, Assessment::where('subject_offering_id', $this->offering->id)->count());

        // Copiar en un corte que ya tiene actividades no puede pasar del 100 %.
        Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->offering->id, 'assessment_period_id' => $this->corte(3)->id, 'title' => 'Quiz', 'weight' => 30]);
        $this->postJson($this->url(3), ['copy_from_id' => $source, 'with_activities' => true])->assertStatus(422)->assertJsonPath('code', 'weights_exceed');
        $this->assertFalse(LessonPlan::where('assessment_period_id', $this->corte(3)->id)->exists());
        $this->postJson($this->url(3), ['copy_from_id' => $source, 'with_activities' => false])->assertCreated()->assertJsonPath('data.weight_total', 30);

        // Otro docente no ve ni edita el plan.
        $intruder = $this->makeUser(RoleName::Teacher, ['person_id' => $this->makeTeacher(['MAT'])->person_id]);
        Sanctum::actingAs($intruder);
        $this->getJson($this->url())->assertForbidden();
        $this->postJson($this->url(4))->assertForbidden();
        $this->assertSame([], $this->getJson('/api/v1/planning')->assertOk()->json('data.rows'));

        // Corte cerrado: el plan queda de solo lectura.
        $c1->forceFill(['status' => 'closed'])->save();
        Sanctum::actingAs($this->teacherUser);
        $this->getJson($this->url())->assertOk()->assertJsonPath('data.can_edit', false)->assertJsonPath('data.closed', true);
        $this->putJson("/api/v1/lesson-plans/{$source}", ['resources' => 'x'])->assertStatus(422)->assertJsonPath('code', 'assessment_period_closed');
    }

    public function test_class_session_suggests_the_planned_unit_for_its_date(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $this->completePlan();
        $c = $this->corte(1);
        $session = ClassSession::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->offering->id,
            'session_date' => $c->starts_on->addDays(3)->toDateString(), 'start_time' => '07:00', 'end_time' => '08:00']);
        $this->getJson("/api/v1/class-sessions/{$session->id}")->assertOk()->assertJsonPath('data.planned_units.0.title', 'Fracciones');
        // Una actividad con notas sigue protegida aunque se edite desde el plan.
        $a = Assessment::where('title', 'Taller')->firstOrFail();
        Grade::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[0]->id, 'score' => 4]);
        $this->deleteJson("/api/v1/assessments/{$a->id}")->assertStatus(422)->assertJsonPath('code', 'assessment_has_grades');
    }
}
