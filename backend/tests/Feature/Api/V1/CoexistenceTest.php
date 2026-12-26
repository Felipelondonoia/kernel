<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\ClassSessionNote;
use App\Models\CoexistenceCase;
use App\Models\CoexistenceCaseStep;
use App\Models\Guardian;
use App\Models\Person;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class CoexistenceTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private SubjectOffering $mat;

    private Teacher $teacher;

    private User $teacherUser;

    /** @var list<Student> */
    private array $students;

    private Student $outsider;

    /** Miércoles 14 de octubre de 2026. */
    private const TODAY = '2026-10-14';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse(self::TODAY.' 10:00', 'America/Bogota'));
        $this->seedAcademicStructure();
        $group = $this->makeGroup();
        $this->mat = $this->makeOffering($group, 'MAT');
        $this->teacher = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->mat, $this->teacher);
        $sses = $this->enrollStudents($group, 3, $this->mat);
        $this->students = array_map(fn ($sse) => StudentSubjectEnrollment::with('enrollment.student')->find($sse->id)->enrollment->student, $sses);
        $g2 = $this->makeGroup('602');
        $other = $this->enrollStudents($g2, 1, $this->makeOffering($g2, 'MAT'))[0];
        $this->outsider = StudentSubjectEnrollment::with('enrollment.student')->find($other->id)->enrollment->student;
        $this->teacherUser = $this->makeUser(RoleName::Teacher, ['person_id' => $this->teacher->person_id]);
    }

    private function payload(array $over = []): array
    {
        return [
            'situation_type' => 2, 'category' => 'agresion_verbal', 'title' => 'Insultos repetidos en el descanso',
            'description' => 'Durante el descanso un estudiante insultó a otro frente al grupo, por tercera vez esta semana.',
            'occurred_on' => self::TODAY, 'place' => 'Patio principal',
            'students' => [
                ['student_id' => $this->students[0]->id, 'role' => 'afectado'],
                ['student_id' => $this->students[1]->id, 'role' => 'presunto_responsable'],
            ],
            ...$over,
        ];
    }

    private function coordinator(): User
    {
        return $this->actingAsRole(RoleName::AcademicCoordinator);
    }

    private function openCase(array $over = []): CoexistenceCase
    {
        $this->coordinator();

        return CoexistenceCase::findOrFail($this->postJson('/api/v1/coexistence/cases', $this->payload($over))->assertCreated()->json('data.id'));
    }

    private function guardianFor(Student $student): User
    {
        $person = Person::factory()->create(['institution_id' => $this->institution->id, 'document_type' => 'CC']);
        $g = Guardian::create(['institution_id' => $this->institution->id, 'person_id' => $person->id]);
        $student->guardians()->attach($g->id, ['relationship' => 'madre', 'is_primary' => true]);

        return $this->makeUser(RoleName::Guardian, ['person_id' => $person->id]);
    }

    public function test_coordination_opens_a_type_ii_case_with_its_protocol_and_deadlines(): void
    {
        $user = $this->coordinator();
        $res = $this->postJson('/api/v1/coexistence/cases', $this->payload())->assertCreated()
            ->assertJsonPath('data.code', 'CONV-2026-0001')
            ->assertJsonPath('data.access', 'full')
            ->assertJsonPath('data.responsible.id', $user->id)
            ->assertJsonCount(7, 'data.steps')
            ->assertJsonPath('data.steps.0.code', 'atencion_salud')
            ->assertJsonPath('data.steps.0.due_on', self::TODAY)
            // Descargos: 3 días hábiles desde el miércoles 14 → lunes 19.
            ->assertJsonPath('data.steps.3.code', 'descargos')
            ->assertJsonPath('data.steps.3.due_on', '2026-10-19');
        $this->assertSame('presunto_responsable', collect($res->json('data.students'))->firstWhere('id', $this->students[1]->id)['role']);

        // La descripción se guarda cifrada y la auditoría no la copia.
        $raw = DB::table('coexistence_cases')->value('description');
        $this->assertStringNotContainsString('insultó', $raw);
        $log = AuditLog::where('event', 'coexistence.case_opened')->firstOrFail();
        $this->assertStringNotContainsString('insultó', json_encode($log->new_values));
    }

    public function test_teacher_reports_from_a_class_note_and_only_sees_the_reporter_view(): void
    {
        $session = ClassSession::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->mat->id,
            'session_date' => self::TODAY, 'start_time' => '07:00', 'end_time' => '07:55']);
        $note = ClassSessionNote::create(['institution_id' => $this->institution->id, 'class_session_id' => $session->id,
            'student_id' => $this->students[1]->id, 'type' => 'indisciplina', 'recorded_by' => $this->teacherUser->id]);

        Sanctum::actingAs($this->teacherUser);
        $id = $this->postJson('/api/v1/coexistence/cases', $this->payload(['class_session_note_id' => $note->id, 'situation_type' => 1, 'category' => 'conflicto']))
            ->assertCreated()->assertJsonPath('data.access', 'reporter')
            ->assertJsonPath('data.responsible', null)
            ->assertJsonPath('data.source_note.label', 'Interrumpe la clase')
            ->assertJsonPath('data.permissions.manage', false)
            ->assertJsonMissingPath('data.actions')
            ->json('data.id');
        $step = CoexistenceCaseStep::where('coexistence_case_id', $id)->firstOrFail();
        $this->patchJson("/api/v1/coexistence/steps/{$step->id}", ['status' => 'done'])->assertForbidden();

        // No puede reportar estudiantes de otros grupos.
        $this->postJson('/api/v1/coexistence/cases', $this->payload(['students' => [['student_id' => $this->outsider->id, 'role' => 'involucrado']]]))
            ->assertUnprocessable()->assertJsonValidationErrors('students');

        // Solo ve los casos que él reportó.
        $this->openCase();
        Sanctum::actingAs($this->teacherUser);
        $this->getJson('/api/v1/coexistence/cases')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
    }

    public function test_steps_require_justification_and_track_overdue(): void
    {
        $case = $this->openCase();
        $steps = $case->steps()->get();
        $this->patchJson("/api/v1/coexistence/steps/{$steps[0]->id}", ['status' => 'not_applicable'])
            ->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->patchJson("/api/v1/coexistence/steps/{$steps[0]->id}", ['status' => 'not_applicable', 'notes' => 'No hubo daño físico.'])->assertOk()
            ->assertJsonPath('data.status', 'follow_up');
        $this->patchJson("/api/v1/coexistence/steps/{$steps[1]->id}", ['status' => 'done', 'notes' => 'Llamada a ambas familias.'])->assertOk();

        $this->travelTo(Carbon::parse('2026-10-22 10:00', 'America/Bogota'));
        $this->coordinator();
        $res = $this->getJson("/api/v1/coexistence/cases/{$case->id}")->assertOk();
        $this->assertTrue(collect($res->json('data.steps'))->firstWhere('code', 'descargos')['overdue']);
        $this->assertFalse(collect($res->json('data.steps'))->firstWhere('code', 'seguimiento')['overdue']);
        $this->getJson('/api/v1/coexistence/cases?overdue=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.counts.overdue', 1);
    }

    public function test_closing_requires_the_route_complete_and_a_summary(): void
    {
        $case = $this->openCase(['situation_type' => 1, 'category' => 'conflicto']);
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/close", ['summary' => 'Las partes se reconciliaron y cumplen los acuerdos.'])
            ->assertUnprocessable()->assertJsonPath('code', 'pending_steps')->assertJsonCount(3, 'details.steps');
        foreach ($case->steps()->get() as $s) {
            $this->patchJson("/api/v1/coexistence/steps/{$s->id}", ['status' => 'done'])->assertOk();
        }
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/close", ['summary' => 'corto'])->assertUnprocessable()->assertJsonValidationErrors('summary');
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/close", ['summary' => 'Las partes se reconciliaron y cumplen los acuerdos.'])->assertOk()
            ->assertJsonPath('data.status', 'closed')->assertJsonPath('data.permissions.reopen', true);
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/entries", ['type' => 'note', 'body' => 'Nueva nota de seguimiento.'])
            ->assertUnprocessable()->assertJsonPath('code', 'case_closed');
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/reopen", ['reason' => 'Se repitió la situación en clase.'])->assertOk()
            ->assertJsonPath('data.status', 'follow_up');
    }

    public function test_statements_citations_and_family_view(): void
    {
        $mother = $this->guardianFor($this->students[1]);
        $this->guardianFor($this->students[0]);
        $case = $this->openCase();
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/entries", ['type' => 'statement', 'body' => 'Reconoce los insultos y pide disculpas.'])
            ->assertUnprocessable()->assertJsonValidationErrors('student_id');
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/entries", ['type' => 'statement', 'student_id' => $this->outsider->id, 'body' => 'Texto de descargos de prueba.'])
            ->assertUnprocessable()->assertJsonValidationErrors('student_id');
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/entries", ['type' => 'statement', 'student_id' => $this->students[1]->id, 'body' => 'Reconoce los insultos y pide disculpas.'])
            ->assertCreated();

        $foreignGuardian = Guardian::whereHas('students', fn ($q) => $q->whereKey($this->students[0]->id))->firstOrFail();
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/citations", ['student_id' => $this->students[1]->id, 'guardian_id' => $foreignGuardian->id,
            'scheduled_at' => '2026-10-16 07:00', 'place' => 'Coordinación', 'reason' => 'Revisar la situación y acordar compromisos.'])
            ->assertUnprocessable()->assertJsonValidationErrors('guardian_id');
        $res = $this->postJson("/api/v1/coexistence/cases/{$case->id}/citations", ['student_id' => $this->students[1]->id,
            'scheduled_at' => '2026-10-16 07:00', 'place' => 'Coordinación', 'reason' => 'Revisar la situación y acordar compromisos.'])->assertCreated();
        $citationId = $res->json('data.citations.0.id');
        $this->patchJson("/api/v1/coexistence/citations/{$citationId}", ['status' => 'attended'])->assertUnprocessable()->assertJsonValidationErrors('outcome');
        $this->patchJson("/api/v1/coexistence/citations/{$citationId}", ['status' => 'attended', 'outcome' => 'La familia se compromete a acompañar.'])->assertOk();
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/commitments", ['party' => 'student', 'student_id' => $this->students[1]->id,
            'description' => 'Ofrecer disculpas al compañero y respetar el turno.', 'due_on' => '2026-10-30'])->assertCreated();

        // La madre del presunto responsable ve el tipo, su hijo, la citación y el compromiso; no la descripción ni al otro estudiante.
        Sanctum::actingAs($mother);
        $this->getJson("/api/v1/coexistence/cases/{$case->id}")->assertOk()
            ->assertJsonPath('data.access', 'family')
            ->assertJsonPath('data.title', 'Agresión verbal')
            ->assertJsonMissingPath('data.description')
            ->assertJsonMissingPath('data.actions')
            ->assertJsonCount(1, 'data.students')
            ->assertJsonPath('data.students.0.id', $this->students[1]->id)
            ->assertJsonCount(1, 'data.citations')
            ->assertJsonCount(1, 'data.commitments');
        $this->getJson("/api/v1/students/{$this->students[1]->id}/coexistence")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/students/{$this->students[0]->id}/coexistence")->assertForbidden();
    }

    public function test_orientation_attends_referrals_and_the_response_is_reserved(): void
    {
        $case = $this->openCase();
        $id = $this->postJson("/api/v1/coexistence/cases/{$case->id}/referrals", ['student_id' => $this->students[0]->id, 'destination' => 'orientacion',
            'reason' => 'Acompañamiento emocional después de la agresión.'])->assertCreated()->json('data.referrals.0.id');
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/referrals", ['student_id' => $this->students[0]->id, 'destination' => 'orientacion',
            'reason' => 'Acompañamiento emocional después de la agresión.'])->assertUnprocessable()->assertJsonPath('code', 'duplicate_referral');
        $this->patchJson("/api/v1/coexistence/referrals/{$id}", ['status' => 'attended', 'response' => 'Atendido'])->assertForbidden();

        $this->actingAsRole(RoleName::SchoolCounselor);
        $this->getJson('/api/v1/coexistence/referrals?status=open')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_respond', true);
        $this->patchJson("/api/v1/coexistence/referrals/{$id}", ['status' => 'attended'])->assertUnprocessable()->assertJsonValidationErrors('response');
        $this->patchJson("/api/v1/coexistence/referrals/{$id}", ['status' => 'attended', 'response' => 'Dos sesiones de acompañamiento; buena evolución.'])->assertOk()
            ->assertJsonPath('data.response', 'Dos sesiones de acompañamiento; buena evolución.');

        $this->coordinator();
        $this->getJson("/api/v1/coexistence/cases/{$case->id}")->assertOk()
            ->assertJsonPath('data.referrals.0.status', 'attended')
            ->assertJsonPath('data.referrals.0.response', null)
            ->assertJsonPath('data.referrals.0.has_response', true);
    }

    public function test_open_referrals_block_closing_and_reclassifying_keeps_done_steps(): void
    {
        $case = $this->openCase(['situation_type' => 1, 'category' => 'conflicto']);
        $first = $case->steps()->firstOrFail();
        $this->patchJson("/api/v1/coexistence/steps/{$first->id}", ['status' => 'done'])->assertOk();
        $res = $this->patchJson("/api/v1/coexistence/cases/{$case->id}", ['situation_type' => 3, 'category' => 'porte_armas'])->assertOk();
        $codes = array_column($res->json('data.steps'), 'code');
        $this->assertContains('mediacion', $codes);
        $this->assertContains('policia', $codes);
        $this->assertContains('siuce', $codes);
        $this->assertNotContains('solucion', $codes);

        foreach ($case->steps()->where('status', 'pending')->get() as $s) {
            $this->patchJson("/api/v1/coexistence/steps/{$s->id}", ['status' => 'done'])->assertOk();
        }
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/referrals", ['student_id' => $this->students[1]->id, 'destination' => 'policia',
            'reason' => 'Porte de arma blanca reportado a la autoridad.'])->assertCreated();
        $this->postJson("/api/v1/coexistence/cases/{$case->id}/close", ['summary' => 'Situación atendida por la autoridad competente.'])
            ->assertUnprocessable()->assertJsonPath('code', 'open_referrals');
    }

    public function test_responsible_must_be_able_to_manage_cases(): void
    {
        $this->coordinator();
        $this->postJson('/api/v1/coexistence/cases', $this->payload(['responsible_id' => $this->teacherUser->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('responsible_id');
        $counselor = $this->makeUser(RoleName::SchoolCounselor);
        $this->postJson('/api/v1/coexistence/cases', $this->payload(['responsible_id' => $counselor->id]))->assertCreated()
            ->assertJsonPath('data.responsible.id', $counselor->id)
            ->assertJsonPath('data.steps.0.responsible.id', $counselor->id);
    }

    public function test_guardians_and_teachers_without_link_cannot_open_cases(): void
    {
        $case = $this->openCase();
        Sanctum::actingAs($this->makeUser(RoleName::Guardian));
        $this->getJson("/api/v1/coexistence/cases/{$case->id}")->assertForbidden();
        $this->postJson('/api/v1/coexistence/cases', $this->payload())->assertForbidden();
        Sanctum::actingAs($this->makeUser(RoleName::Teacher));
        $this->getJson("/api/v1/coexistence/cases/{$case->id}")->assertForbidden();
    }
}
