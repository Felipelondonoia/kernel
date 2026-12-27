<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Assessment;
use App\Models\Grade;
use App\Models\GradeHistory;
use App\Models\Recovery;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Grading\AssessmentPeriodService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class EvaluationTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private SubjectOffering $offering;

    private User $teacherUser;

    /** @var list<StudentSubjectEnrollment> */
    private array $students;

    /** @var list<User> */
    private array $studentUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
        $group = $this->makeGroup();
        $this->offering = $this->makeOffering($group, 'MAT', 5);
        $teacher = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->offering, $teacher);
        $this->students = $this->enrollStudents($group, 3, $this->offering);
        $this->teacherUser = $this->makeUser(RoleName::Teacher, ['person_id' => $teacher->person_id]);
        $this->studentUsers = array_map(fn ($sse) => $this->makeUser(RoleName::Student, ['person_id' => $sse->enrollment->student->person_id]), $this->students);
    }

    private function assessment(int $corte = 1, float $weight = 50, array $extra = []): Assessment
    {
        return Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->offering->id,
            'assessment_period_id' => $this->corte($corte)->id, 'title' => 'Actividad', 'weight' => $weight, ...$extra]);
    }

    private function rubricPayload(): array
    {
        $levels = [['name' => 'Bajo', 'score' => 2.0], ['name' => 'Básico', 'score' => 3.5], ['name' => 'Alto', 'score' => 4.3], ['name' => 'Superior', 'score' => 5.0]];

        return ['title' => 'Exposición', 'levels' => $levels, 'criteria' => [
            ['title' => 'Dominio del tema', 'weight' => 60, 'descriptors' => ['a', 'b', 'c', 'd']],
            ['title' => 'Expresión oral', 'weight' => 40, 'descriptors' => ['a', 'b', 'c', 'd']],
        ]];
    }

    public function test_rubric_scores_flow_to_the_gradebook_and_lock_structure_once_used(): void
    {
        $a = $this->assessment();
        Sanctum::actingAs($this->teacherUser);
        $url = "/api/v1/evaluation/assessments/{$a->id}/rubric";
        $this->getJson($url)->assertOk()->assertJsonPath('data.rubric', null)->assertJsonCount(4, 'data.default_levels');
        $criteria = $this->putJson($url, $this->rubricPayload())->assertOk()->json('data.rubric.criteria');

        // Dominio Superior (5.0 × 60) + Expresión Básico (3.5 × 40) = 4.4
        $this->putJson("$url/scores/{$this->students[0]->id}", ['levels' => [$criteria[0]['id'] => 3, $criteria[1]['id'] => 1]])->assertOk()->assertJsonPath('data.score', 4.4);
        $this->assertSame(4.4, (float) Grade::where('assessment_id', $a->id)->where('student_subject_enrollment_id', $this->students[0]->id)->value('score'));
        $this->assertSame(1, GradeHistory::count());
        $this->putJson("$url/scores/{$this->students[1]->id}", ['levels' => [$criteria[0]['id'] => 3]])->assertUnprocessable()->assertJsonValidationErrors("levels.{$criteria[1]['id']}");

        // Con calificaciones: se corrigen textos, no la estructura.
        $changed = $this->rubricPayload();
        $changed['criteria'][0]['weight'] = 50;
        $this->putJson($url, $changed)->assertUnprocessable()->assertJsonPath('code', 'rubric_in_use');
        $texts = $this->rubricPayload();
        $texts['criteria'][0]['title'] = 'Dominio conceptual';
        $res = $this->putJson($url, $texts)->assertOk()->assertJsonPath('data.rubric.criteria.0.title', 'Dominio conceptual');
        $this->assertSame(4.4, collect($res->json('data.students'))->firstWhere('sse_id', $this->students[0]->id)['score']);
        $this->deleteJson($url)->assertUnprocessable();

        // Biblioteca: se guarda y se aplica a otra actividad.
        $libId = $this->postJson("$url/library")->assertCreated()->json('data.id');
        $b = $this->assessment(1, 30);
        $this->putJson("/api/v1/evaluation/assessments/{$b->id}/rubric", ['from_rubric_id' => $libId])->assertOk()->assertJsonPath('data.rubric.title', 'Exposición');
        $this->getJson('/api/v1/evaluation/rubrics')->assertOk()->assertJsonCount(1, 'data');

        // Niveles fuera de escala o desordenados se rechazan.
        $bad = $this->rubricPayload();
        $bad['levels'][1]['score'] = 1.5;
        $this->postJson('/api/v1/evaluation/rubrics', $bad)->assertUnprocessable()->assertJsonValidationErrors('levels.1.score');

        Sanctum::actingAs($this->studentUsers[0]);
        $this->getJson($url)->assertForbidden();
    }

    public function test_student_submits_teacher_reviews_and_files_stay_private(): void
    {
        Storage::fake('local');
        $a = $this->assessment(1, 50, ['accepts_submissions' => true, 'due_date' => now()->subDays(2)->toDateString()]);
        Sanctum::actingAs($this->studentUsers[0]);
        $this->getJson('/api/v1/my-activities')->assertOk()->assertJsonPath('data.activities.0.status', 'overdue')->assertJsonPath('data.counts.todo', 1);
        $this->postJson("/api/v1/my-activities/{$a->id}/submission", [])->assertUnprocessable()->assertJsonPath('code', 'submission_empty');
        $this->post("/api/v1/my-activities/{$a->id}/submission", ['body' => 'Mi ensayo sobre fracciones.', 'file' => UploadedFile::fake()->create('ensayo.pdf', 120, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.submission.is_late', true)->assertJsonPath('data.submission.file.name', 'ensayo.pdf');
        $this->post("/api/v1/my-activities/{$a->id}/submission", ['file' => UploadedFile::fake()->create('virus.exe', 10)], ['Accept' => 'application/json'])->assertUnprocessable();
        $subId = $this->getJson("/api/v1/my-activities/{$a->id}")->json('data.submission.id');
        $this->get("/api/v1/evaluation/submissions/{$subId}/file")->assertOk();

        // Otro estudiante no ve la entrega ni la actividad de otro curso.
        Sanctum::actingAs($this->studentUsers[1]);
        $this->get("/api/v1/evaluation/submissions/{$subId}/file", ['Accept' => 'application/json'])->assertForbidden();

        Sanctum::actingAs($this->teacherUser);
        $inbox = $this->getJson("/api/v1/evaluation/assessments/{$a->id}/submissions")->assertOk();
        $inbox->assertJsonPath('data.counts.submitted', 1)->assertJsonPath('data.counts.missing', 2)->assertJsonPath('data.counts.late', 1);
        $this->assertSame('Mi ensayo sobre fracciones.', collect($inbox->json('data.students'))->firstWhere('sse_id', $this->students[0]->id)['submission']['body']);
        $this->get("/api/v1/evaluation/submissions/{$subId}/file")->assertOk();
        $this->getJson('/api/v1/evaluation/inbox')->assertOk()->assertJsonPath('data.counts.pending_review', 1);
        $this->putJson("/api/v1/evaluation/submissions/{$subId}/review", ['feedback' => 'Buen planteamiento; revise la conclusión.', 'score' => 4.2])->assertOk();
        $this->assertSame(4.2, (float) Grade::where('assessment_id', $a->id)->where('student_subject_enrollment_id', $this->students[0]->id)->value('score'));
        $this->assertDatabaseMissing('submissions', ['feedback' => 'Buen planteamiento; revise la conclusión.']); // cifrada
        $this->assertTrue(UserNotification::where('user_id', $this->studentUsers[0]->id)->where('type', 'evaluation')->exists());

        Sanctum::actingAs($this->studentUsers[0]);
        $mine = $this->getJson("/api/v1/my-activities/{$a->id}")->assertOk();
        $mine->assertJsonPath('data.submission.feedback', 'Buen planteamiento; revise la conclusión.')->assertJsonPath('data.score', null)->assertJsonPath('data.can_submit', false);
        $this->postJson("/api/v1/my-activities/{$a->id}/submission", ['body' => 'otra'])->assertUnprocessable()->assertJsonPath('code', 'submission_reviewed');
    }

    public function test_online_quiz_variants_auto_grading_time_limit_and_review(): void
    {
        $a = $this->assessment();
        Sanctum::actingAs($this->teacherUser);
        $quiz = ['time_limit_minutes' => 20, 'shuffle_questions' => true, 'shuffle_options' => true, 'show_results' => false, 'questions' => [
            ['type' => 'single', 'prompt' => '¿Cuánto es 1/2 + 1/4?', 'points' => 2, 'options' => [['text' => '3/4', 'correct' => true], ['text' => '2/6', 'correct' => false], ['text' => '1/8', 'correct' => false]]],
            ['type' => 'true_false', 'prompt' => '0,5 equivale a 1/2.', 'points' => 1, 'options' => [['text' => 'Verdadero', 'correct' => true], ['text' => 'Falso', 'correct' => false]]],
            ['type' => 'short', 'prompt' => 'Nombre del número de abajo en una fracción.', 'points' => 1, 'accepted_answers' => ['denominador']],
        ]];
        $this->putJson("/api/v1/evaluation/assessments/{$a->id}/quiz", ['questions' => [['type' => 'single', 'prompt' => 'x', 'points' => 1, 'options' => [['text' => 'a', 'correct' => true], ['text' => 'b', 'correct' => true]]]]])
            ->assertUnprocessable()->assertJsonValidationErrors('questions.0.options');
        $saved = $this->putJson("/api/v1/evaluation/assessments/{$a->id}/quiz", $quiz)->assertOk()->json('data.quiz');
        $this->assertSame(4.0, (float) $saved['total_points']);

        Sanctum::actingAs($this->studentUsers[0]);
        $this->getJson("/api/v1/my-activities/{$a->id}")->assertForbidden(); // sin publicar no es una actividad en línea
        Sanctum::actingAs($this->teacherUser);
        $this->postJson("/api/v1/evaluation/assessments/{$a->id}/quiz/publish", ['publish' => true])->assertOk();

        Sanctum::actingAs($this->studentUsers[0]);
        $this->getJson("/api/v1/my-activities/{$a->id}")->assertOk()->assertJsonPath('data.state', 'available');
        $att = $this->postJson("/api/v1/my-activities/{$a->id}/quiz/start")->assertOk()->json('data.attempt');
        $this->assertCount(3, $att['questions']);
        $this->assertArrayNotHasKey('correct', $att['questions'][0]);
        $q = collect($att['questions'])->keyBy('type');
        $correctKey = collect($q['single']['options'])->firstWhere('text', '3/4')['key'];
        // Respuesta corta sin tilde ni mayúsculas también vale; la prueba se envía.
        $this->putJson("/api/v1/my-activities/{$a->id}/quiz", ['answers' => [$q['single']['id'] => $correctKey, $q['true_false']['id'] => true, $q['short']['id'] => ' Denominador ']])->assertOk()->assertJsonPath('data.attempt.status', 'in_progress');
        $done = $this->putJson("/api/v1/my-activities/{$a->id}/quiz", ['answers' => [], 'submit' => true])->assertOk();
        $done->assertJsonPath('data.attempt.status', 'submitted')->assertJsonPath('data.attempt.score', null); // resultados ocultos
        $this->assertSame(5.0, (float) Grade::where('assessment_id', $a->id)->where('student_subject_enrollment_id', $this->students[0]->id)->value('score'));

        // Segundo estudiante: responde mal y se le acaba el tiempo; la prueba se cierra sola.
        Sanctum::actingAs($this->studentUsers[1]);
        $att2 = $this->postJson("/api/v1/my-activities/{$a->id}/quiz/start")->json('data.attempt');
        $short = collect($att2['questions'])->firstWhere('type', 'short')['id'];
        $this->putJson("/api/v1/my-activities/{$a->id}/quiz", ['answers' => [$short => 'numerador de abajo']]);
        $this->travel(21)->minutes();
        $this->getJson("/api/v1/my-activities/{$a->id}")->assertOk()->assertJsonPath('data.state', 'submitted');
        $this->assertSame(1.0, (float) Grade::where('assessment_id', $a->id)->where('student_subject_enrollment_id', $this->students[1]->id)->value('score'));

        // El docente revisa y ajusta los puntos de la respuesta corta.
        Sanctum::actingAs($this->teacherUser);
        $overview = $this->getJson("/api/v1/evaluation/assessments/{$a->id}/quiz")->assertOk()->assertJsonPath('data.counts.submitted', 2);
        $attemptId = collect($overview->json('data.students'))->firstWhere('sse_id', $this->students[1]->id)['attempt']['id'];
        $this->assertTrue(collect($overview->json('data.students'))->firstWhere('sse_id', $this->students[1]->id)['attempt']['pending_review']);
        $this->putJson("/api/v1/evaluation/quiz-attempts/{$attemptId}", ['points' => [$short => 0.5]])->assertOk();
        $this->assertSame(1.5, (float) Grade::where('assessment_id', $a->id)->where('student_subject_enrollment_id', $this->students[1]->id)->value('score'));
        $changed = $quiz;
        $changed['questions'][0]['prompt'] = 'Otra pregunta';
        $this->putJson("/api/v1/evaluation/assessments/{$a->id}/quiz", $changed)->assertUnprocessable()->assertJsonPath('code', 'quiz_in_use');
        $this->putJson("/api/v1/evaluation/assessments/{$a->id}/quiz", [...$quiz, 'time_limit_minutes' => 30])->assertOk();
        $this->deleteJson("/api/v1/assessments/{$a->id}")->assertUnprocessable();
        // Una prueba no puede además recibir archivos.
        $this->putJson("/api/v1/assessments/{$a->id}", ['accepts_submissions' => true])->assertUnprocessable()->assertJsonPath('code', 'quiz_conflict');
    }

    public function test_recovery_rule_and_homologation_replace_the_period_score(): void
    {
        $a = $this->assessment(1, 100);
        Sanctum::actingAs($this->teacherUser);
        $this->putJson("/api/v1/gradebook/offerings/{$this->offering->id}/grades", ['assessment_period_id' => $this->corte(1)->id, 'grades' => [
            ['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[0]->id, 'score' => 2.0],
            ['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[1]->id, 'score' => 4.0],
            ['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->students[2]->id, 'score' => 2.5],
        ]])->assertOk();

        // Con el corte abierto no hay recuperaciones.
        $payload = ['student_subject_enrollment_id' => $this->students[0]->id, 'assessment_period_id' => $this->corte(1)->id, 'activity' => 'Taller de refuerzo sobre fracciones equivalentes.'];
        $this->postJson('/api/v1/recoveries', $payload)->assertUnprocessable()->assertJsonPath('code', 'period_open');
        $this->corte(1)->update(['status' => 'closed', 'closed_at' => now()]);

        $list = $this->getJson('/api/v1/recoveries')->assertOk();
        $list->assertJsonPath('data.counts.eligible', 2)->assertJsonPath('data.rule.recovery_cap', 3);
        $this->postJson('/api/v1/recoveries', [...$payload, 'student_subject_enrollment_id' => $this->students[1]->id])->assertUnprocessable()->assertJsonPath('code', 'not_low');
        $recId = $this->postJson('/api/v1/recoveries', $payload)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/recoveries/{$recId}/grade", ['score' => 4.5])->assertOk()->assertJsonPath('data.result_score', 3)->assertJsonPath('data.passed', true);
        $this->deleteJson("/api/v1/recoveries/{$recId}")->assertUnprocessable();

        // La definitiva usa la nota recuperada; la nota de la actividad no cambia.
        $summary = $this->getJson("/api/v1/gradebook/offerings/{$this->offering->id}/summary")->assertOk();
        $row = collect($summary->json('data.students'))->firstWhere('sse_id', $this->students[0]->id);
        $this->assertSame(3, $row['periods'][0]['score']);
        $this->assertSame('recovery', $row['periods'][0]['override']['kind']);
        $this->assertSame(2.0, (float) Grade::where('assessment_id', $a->id)->where('student_subject_enrollment_id', $this->students[0]->id)->value('score'));

        // Sin tope (regla de coordinación), vale la nota de la recuperación.
        $coord = $this->makeUser(RoleName::AcademicCoordinator);
        $this->putJson('/api/v1/recoveries/rule', ['recovery_cap' => null])->assertForbidden();
        Sanctum::actingAs($coord);
        $this->putJson('/api/v1/recoveries/rule', ['recovery_cap' => null])->assertOk();
        $this->getJson('/api/v1/recoveries?status=graded')->assertOk()->assertJsonCount(1, 'data.rows');
        Sanctum::actingAs($this->teacherUser);
        $rec2 = $this->postJson('/api/v1/recoveries', [...$payload, 'student_subject_enrollment_id' => $this->students[2]->id])->json('data.id');
        $this->postJson("/api/v1/recoveries/{$rec2}/grade", ['score' => 3.8])->assertJsonPath('data.result_score', 3.8);
        $this->assertSame(2, Recovery::where('status', 'graded')->count());

        // Homologación: coordinación registra la nota del corte 2 de un estudiante trasladado.
        $b = $this->assessment(2, 100);
        $this->putJson("/api/v1/homologations/students/{$this->students[1]->enrollment->student_id}", ['origin_institution' => 'Colegio de origen', 'support' => 'Certificado 123', 'items' => [['sse_id' => $this->students[1]->id, 'assessment_period_id' => $this->corte(2)->id, 'score' => 4.0]]])->assertForbidden();
        Sanctum::actingAs($coord);
        $this->putJson("/api/v1/homologations/students/{$this->students[1]->enrollment->student_id}", ['origin_institution' => 'Colegio Ficticio del Norte', 'support' => 'Certificado de notas No. 456',
            'items' => [['sse_id' => $this->students[1]->id, 'assessment_period_id' => $this->corte(2)->id, 'score' => 4.6]]])->assertOk()->assertJsonPath('data.changed', 1);
        $this->getJson('/api/v1/homologations')->assertOk()->assertJsonPath('data.0.origin_institution', 'Colegio Ficticio del Norte');
        $issues = app(AssessmentPeriodService::class)->closingIssues($this->corte(2));
        $this->assertStringContainsString('Faltan 2 notas', $issues[0]['problem']);

        Sanctum::actingAs($this->teacherUser);
        $this->putJson("/api/v1/gradebook/offerings/{$this->offering->id}/grades", ['assessment_period_id' => $this->corte(2)->id, 'grades' => [
            ['assessment_id' => $b->id, 'student_subject_enrollment_id' => $this->students[1]->id, 'score' => 3.0],
        ]])->assertUnprocessable();
        $book = $this->getJson("/api/v1/gradebook/offerings/{$this->offering->id}?assessment_period_id={$this->corte(2)->id}")->assertOk();
        $this->assertSame('homologation', collect($book->json('data.students'))->firstWhere('sse_id', $this->students[1]->id)['period']['override']['kind']);
    }
}
