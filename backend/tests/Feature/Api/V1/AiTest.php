<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AiGeneration;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Grade;
use App\Models\LessonPlan;
use App\Models\Rubric;
use App\Models\RubricCriterion;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\Submission;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiEngine;
use App\Services\Ai\AiException;
use App\Services\Ai\AiRequest;
use App\Services\Ai\Anonymizer;
use App\Services\Ai\AnthropicAiClient;
use App\Services\Ai\FakeAiClient;
use App\Services\Ai\OpenAiAiClient;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class AiTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private SubjectOffering $mat;

    private SubjectOffering $len;

    private User $teacherUser;

    private User $coordinator;

    /** @var list<StudentSubjectEnrollment> */
    private array $sses;

    private FakeAiClient $fake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
        $group = $this->makeGroup();
        $this->mat = $this->makeOffering($group, 'MAT', 5);
        $this->len = $this->makeOffering($group, 'LEN', 4);
        $teacher = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->mat, $teacher);
        $this->sses = $this->enrollStudents($group, 2, $this->mat);
        $this->teacherUser = $this->makeUser(RoleName::Teacher, ['person_id' => $teacher->person_id]);
        $this->coordinator = $this->makeUser(RoleName::AcademicCoordinator);
        $this->fake = new FakeAiClient;
        $this->app->instance(AiClient::class, $this->fake);
    }

    private function grades(SubjectOffering $offering, array $scores): void
    {
        $a = Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $offering->id,
            'assessment_period_id' => $this->corte(1)->id, 'title' => 'Prueba', 'weight' => 100]);
        foreach ($scores as $i => $score) {
            $sse = StudentSubjectEnrollment::where('subject_offering_id', $offering->id)
                ->whereHas('enrollment', fn ($q) => $q->where('student_id', $this->sses[$i]->enrollment->student_id))->first();
            Grade::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $sse->id, 'score' => $score]);
        }
    }

    public function test_anonymizer_masks_names_documents_and_contact_data_and_restores_names(): void
    {
        $a = new Anonymizer;
        $a->person('[ESTUDIANTE_1]', 'Paola Andrea Benavídez', '1023456789', ['Paola']);
        $masked = $a->mask('PAOLA andrea benavídez (doc. 1023456789) escribió a familia@correo.co y al 310 555 1234. Paola mejoró; Paolita no es ella.');
        $this->assertStringNotContainsStringIgnoringCase('paola andrea', $masked);
        $this->assertStringNotContainsString('1023456789', $masked);
        $this->assertStringNotContainsString('@', $masked);
        $this->assertStringNotContainsString('555', $masked);
        $this->assertStringContainsString('[ESTUDIANTE_1] (doc. [DOCUMENTO])', $masked);
        $this->assertStringContainsString('Paolita', $masked); // solo palabras completas
        $this->assertSame(['ok' => 'Paola Andrea Benavídez avanzó'], $a->unmask(['ok' => '[ESTUDIANTE_1] avanzó']));
    }

    public function test_plan_copilot_uses_previous_plans_logs_cost_and_requires_human_decision(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $base = '/api/v1/planning/'.$this->mat->id.'/';
        // Plan anterior (corte 1) con contenido: se usa como contexto.
        $prev = $this->postJson($base.$this->corte(1)->id)->assertCreated()->json('data.plan.id');
        $this->putJson("/api/v1/lesson-plans/{$prev}", ['competencies' => 'Resuelve problemas con fracciones.'])->assertOk();
        $id = $this->postJson($base.$this->corte(2)->id)->assertCreated()->json('data.plan.id');

        $this->getJson('/api/v1/ai/status')->assertOk()->assertJsonPath('data.configured', true)->assertJsonPath('data.features.plan_draft.available', true);
        $r = $this->postJson("/api/v1/ai/lesson-plans/{$id}/draft", ['focus' => 'Trabajo por proyectos'])->assertOk()->json('data');
        $this->assertSame(1, $r['context']['previous_plans']);
        $prompt = $this->fake->requests[0]->user;
        $this->assertStringContainsString('Resuelve problemas con fracciones', $prompt);
        $this->assertStringContainsString('Trabajo por proyectos', $prompt);
        $this->assertSame('plan_draft@1', $this->fake->requests[0]->template);
        $this->assertSame('object', $this->fake->requests[0]->schema['type']);

        // Unidades dentro del corte y un descriptor por nivel de la escala.
        $c = $this->corte(2);
        $units = $r['draft']['units'];
        $this->assertCount(2, $units);
        $this->assertSame($c->starts_on->toDateString(), $units[0]['starts_on']);
        $this->assertSame($c->ends_on->toDateString(), $units[1]['ends_on']);
        $this->assertGreaterThan($units[0]['ends_on'], $units[1]['starts_on']);
        $this->assertNotEmpty($r['draft']['performance_levels']);
        $this->assertTrue(collect($r['draft']['performance_levels'])->every(fn ($v) => str_starts_with($v, 'Desempeño')));
        // El borrador no se guarda solo.
        $this->assertNull(LessonPlan::find($id)->competencies);

        $g = AiGeneration::findOrFail($r['generation_id']);
        $this->assertSame(['completed', 'pending', 'plan_draft@1', 'LessonPlan'], [$g->status, $g->decision, $g->template_version, $g->subject_type]);
        $this->assertGreaterThan(0, $g->input_tokens);
        $this->assertTrue(AuditLog::where('event', 'ai.generated')->exists());
        $this->postJson("/api/v1/ai/generations/{$g->id}/decision", ['decision' => 'accepted'])->assertOk()->assertJsonPath('data.decision', 'accepted');

        // Coordinación no es titular: no usa el copiloto en el plan ajeno, ni registra decisiones ajenas.
        Sanctum::actingAs($this->coordinator);
        $this->postJson("/api/v1/ai/lesson-plans/{$id}/draft")->assertForbidden();
        $this->postJson("/api/v1/ai/generations/{$g->id}/decision", ['decision' => 'discarded'])->assertForbidden();
        // Un estudiante no tiene acceso a la IA.
        Sanctum::actingAs($this->makeUser(RoleName::Student));
        $this->postJson("/api/v1/ai/lesson-plans/{$id}/draft")->assertForbidden();
    }

    public function test_availability_settings_budget_and_failures_are_enforced_and_logged(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $a = Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->mat->id, 'assessment_period_id' => $this->corte(1)->id, 'title' => 'Prueba', 'weight' => 50]);
        $url = "/api/v1/ai/assessments/{$a->id}/questions";
        $body = ['topic' => 'Fracciones equivalentes', 'count' => 4, 'types' => ['single', 'true_false', 'short'], 'difficulty' => 'medium'];

        $q = $this->postJson($url, $body)->assertOk()->json('data.draft.questions');
        $this->assertCount(4, $q);
        $this->assertSame(['single', 'true_false', 'short', 'single'], array_column($q, 'type'));
        $this->assertSame([['text' => 'Verdadero', 'correct' => true], ['text' => 'Falso', 'correct' => false]], $q[1]['options']);
        $this->assertSame(['sustantivo', 'nombre'], $q[2]['accepted_answers']);
        $this->assertSame(1, collect($q[0]['options'])->where('correct', true)->count());
        $this->postJson($url, ['topic' => 'x', 'count' => 40, 'types' => ['essay'], 'difficulty' => 'x'])->assertUnprocessable()
            ->assertJsonValidationErrors(['topic', 'count', 'types.0', 'difficulty']);
        // Otro docente no genera preguntas en la asignatura ajena.
        Sanctum::actingAs($this->makeUser(RoleName::Teacher, ['person_id' => $this->makeTeacher(['LEN'])->person_id]));
        $this->postJson($url, $body)->assertForbidden();

        // Una negativa del modelo queda registrada como fallida y no consume presupuesto.
        Sanctum::actingAs($this->teacherUser);
        $this->fake->respond('quiz_questions@1', new AiException('refused'));
        $this->postJson($url, $body)->assertUnprocessable()->assertJsonPath('code', 'ai_refused');
        $this->assertSame(1, AiGeneration::where('status', 'failed')->where('error_code', 'refused')->count());

        // Ajustes: solo quien administra los cambia.
        $this->putJson('/api/v1/ai/settings', ['enabled' => true, 'features' => ['quiz_questions' => false], 'monthly_budget_usd' => 5])->assertForbidden();
        $this->getJson('/api/v1/ai/usage')->assertForbidden();
        $admin = $this->makeUser(RoleName::InstitutionAdmin);
        Sanctum::actingAs($admin);
        $this->putJson('/api/v1/ai/settings', ['enabled' => true, 'features' => ['quiz_questions' => false], 'monthly_budget_usd' => 5])->assertOk()
            ->assertJsonPath('data.status.features.quiz_questions.reason', 'feature_disabled')->assertJsonPath('data.status.features.plan_draft.available', true);
        Sanctum::actingAs($this->teacherUser);
        $this->postJson($url, $body)->assertUnprocessable()->assertJsonPath('code', 'ai_feature_disabled');

        // Presupuesto mensual agotado: todo queda en pausa.
        AiGeneration::create(['institution_id' => $this->institution->id, 'user_id' => $this->teacherUser->id, 'feature' => 'plan_draft', 'template_version' => 'plan_draft@1',
            'status' => 'completed', 'cost_usd' => 5.2]);
        $this->getJson('/api/v1/ai/status')->assertJsonPath('data.features.plan_draft.reason', 'budget_exceeded');
        Sanctum::actingAs($admin);
        $this->putJson('/api/v1/ai/settings', ['enabled' => false, 'features' => [], 'monthly_budget_usd' => 50])->assertOk()
            ->assertJsonPath('data.status.features.plan_draft.reason', 'disabled');
        $u = $this->getJson('/api/v1/ai/usage')->assertOk()->json('data');
        $this->assertSame(3, $u['summary']['total']);
        $this->assertSame(1, $u['summary']['failed']);
        $this->assertEqualsWithDelta(5.2, $u['summary']['cost_usd'], 0.001);
        $this->assertSame('quiz_questions@1', collect($u['generations'])->firstWhere('feature', 'quiz_questions')['template_version']);

        // Sin llave de API, la IA aparece como no configurada.
        $this->app->instance(AiClient::class, new AnthropicAiClient(null, 'claude-opus-5-6', 'medium'));
        $this->putJson('/api/v1/ai/settings', ['enabled' => true, 'features' => [], 'monthly_budget_usd' => 50])->assertOk();
        $this->getJson('/api/v1/ai/status')->assertJsonPath('data.configured', false)->assertJsonPath('data.features.plan_draft.reason', 'not_configured');
    }

    public function test_feedback_comment_and_minutes_never_send_student_names(): void
    {
        $student = $this->sses[0]->enrollment->student->load('person');
        $name = $student->person->full_name;
        $a = Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->mat->id, 'assessment_period_id' => $this->corte(1)->id,
            'title' => 'Ensayo', 'description' => 'Explique qué es una fracción.', 'weight' => 50, 'accepts_submissions' => true]);
        $rubric = Rubric::create(['institution_id' => $this->institution->id, 'assessment_id' => $a->id, 'owner_id' => $this->teacherUser->id, 'title' => 'Rúbrica',
            'levels' => [['name' => 'Bajo', 'score' => 2], ['name' => 'Básico', 'score' => 3.5], ['name' => 'Alto', 'score' => 4.3], ['name' => 'Superior', 'score' => 5]]]);
        RubricCriterion::create(['rubric_id' => $rubric->id, 'title' => 'Claridad', 'weight' => 100, 'descriptors' => ['a', 'b', 'c', 'd'], 'position' => 1]);
        $sub = Submission::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $this->sses[0]->id, 'body' => "Soy {$name}. Una fracción es una parte de un todo.",
            'submitted_at' => now()]);

        Sanctum::actingAs($this->teacherUser);
        $d = $this->postJson("/api/v1/ai/submissions/{$sub->id}/feedback")->assertOk()->json('data.draft');
        $this->assertStringNotContainsString($name, $this->fake->requests[0]->user);
        $this->assertStringContainsString('Soy [ESTUDIANTE]', $this->fake->requests[0]->user);
        $this->assertSame([['criterion_id' => RubricCriterion::first()->id, 'criterion' => 'Claridad', 'level_index' => 3, 'level' => 'Superior',
            'reason' => 'La entrega cumple este criterio de forma consistente.']], $d['suggested_levels']);
        $this->assertNull($sub->fresh()->feedback); // nada se guarda sin que el docente lo revise

        // Observación del boletín (coordinación) y acta de comisión, con notas del corte 1.
        $this->grades($this->mat, [2.0, 4.5]);
        $this->grades($this->len, [2.5, 4.0]);
        Sanctum::actingAs($this->coordinator);
        $this->postJson('/api/v1/ai/report-comments/draft', ['enrollment_id' => $this->sses[1]->enrollment_id, 'assessment_period_id' => $this->corte(2)->id])
            ->assertUnprocessable()->assertJsonPath('code', 'ai_not_enough_context');
        $c = $this->postJson('/api/v1/ai/report-comments/draft', ['enrollment_id' => $this->sses[0]->enrollment_id, 'assessment_period_id' => $this->corte(1)->id])
            ->assertOk()->json('data.draft.comment');
        $prompt = end($this->fake->requests)->user;
        $this->assertStringNotContainsString($name, $prompt);
        $this->assertMatchesRegularExpression('/Matemáticas: 2[.,]0 \(Bajo\)/u', $prompt);
        $this->assertStringStartsWith($student->person->first_name, $c);

        $m = $this->postJson('/api/v1/ai/commission/minutes', ['group_id' => $this->mat->academic_group_id, 'assessment_period_id' => (string) $this->corte(1)->id])->assertOk()->json('data.draft');
        $prompt = end($this->fake->requests)->user;
        $this->assertStringNotContainsString($name, $prompt);
        $this->assertStringContainsString('[ESTUDIANTE_1]: promedio', $prompt);
        $this->assertSame($name, $m['cases'][0]['student']); // el nombre se restaura en el servidor
        $this->assertSame(1, AiGeneration::where('feature', 'commission_minutes')->value('anonymized_count'));
    }

    public function test_piar_easy_read_is_generated_without_diagnosis_and_saved_after_review(): void
    {
        $student = $this->sses[0]->enrollment->student;
        $counselor = $this->makeUser(RoleName::SchoolCounselor);
        Sanctum::actingAs($counselor);
        $piarId = $this->postJson("/api/v1/inclusion/students/{$student->id}", ['diagnosis' => 'Dislexia (F81.0) confirmada por neuropsicología', 'diagnosis_source' => 'Neuropsicología'])
            ->assertCreated()->json('data.piar.id');

        $d = $this->postJson("/api/v1/ai/piars/{$piarId}/easy-read")->assertOk()->json('data');
        $prompt = $this->fake->requests[0]->user;
        $this->assertStringNotContainsString('Dislexia (F81.0)', $prompt);
        $this->assertStringNotContainsString('Neuropsicología', $prompt);
        $this->assertStringNotContainsString($student->person->full_name, $prompt);
        $this->assertStringContainsString('Ajustes en la evaluación', $prompt);

        $this->putJson("/api/v1/ai/piars/{$piarId}/easy-read", ['generation_id' => $d['generation_id'], ...$d['draft'], 'summary' => 'Resumen revisado por orientación.'])
            ->assertOk()->assertJsonPath('data.easy_read.summary', 'Resumen revisado por orientación.')->assertJsonPath('data.easy_read.ai_assisted', true);
        $this->assertSame('accepted', AiGeneration::find($d['generation_id'])->decision);
        $this->assertTrue(AuditLog::where('event', 'piar.easy_read_saved')->exists());

        // El docente de otra asignatura no la prepara; un estudiante tampoco.
        Sanctum::actingAs($this->makeUser(RoleName::Student, ['person_id' => $student->person_id]));
        $this->postJson("/api/v1/ai/piars/{$piarId}/easy-read")->assertForbidden();
    }

    public function test_anthropic_client_sends_structured_request_with_fallbacks_and_handles_stops(): void
    {
        $history = [];
        $mock = new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_reason' => 'end_turn', 'stop_sequence' => null,
                'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'x'], ['type' => 'text', 'text' => '{"comment":"Buen trabajo."}']],
                'usage' => ['input_tokens' => 1200, 'output_tokens' => 300],
            ])),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'id' => 'msg_2', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'stop_reason' => 'refusal', 'stop_sequence' => null,
                'content' => [], 'usage' => ['input_tokens' => 10, 'output_tokens' => 0],
            ])),
            new Response(401, ['Content-Type' => 'application/json'], json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']])),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $client = new AnthropicAiClient('sk-test-dummy', 'claude-opus-5-6', 'medium', 30, new GuzzleClient(['handler' => $stack]));
        $req = new AiRequest('report_comment@1', 'Sistema', 'Mensaje', ['type' => 'object', 'properties' => ['comment' => ['type' => 'string']], 'required' => ['comment'], 'additionalProperties' => false], 3000);

        $r = $client->complete($req);
        $this->assertSame(['comment' => 'Buen trabajo.'], $r->data);
        $this->assertSame([1200, 300, 'claude-opus-5-6'], [$r->inputTokens, $r->outputTokens, $r->model]);
        $sent = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('claude-opus-5-6', $sent['model']);
        $this->assertSame('default', $sent['fallbacks']);
        $this->assertSame(['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => $req->schema]], $sent['output_config']);
        $this->assertSame('ephemeral', $sent['system'][0]['cache_control']['type']);
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $history[0]['request']->getHeaderLine('anthropic-beta'));
        $this->assertSame('Bearer sk-test-dummy', $history[0]['request']->getHeaderLine('Authorization'));
        $this->assertEqualsWithDelta(0.0108, app(AiEngine::class)->cost($r), 0.00001);

        try {
            $client->complete($req);
            $this->fail('Se esperaba una negativa.');
        } catch (AiException $e) {
            $this->assertSame('refused', $e->reason);
        }
        try {
            $client->complete($req);
            $this->fail('Se esperaba un error de autenticación.');
        } catch (AiException $e) {
            $this->assertSame('auth_failed', $e->reason);
        }
    }

    public function test_openai_client_sends_strict_json_schema_and_maps_errors(): void
    {
        $history = [];
        $json = fn (int $status, array $b) => new Response($status, ['Content-Type' => 'application/json'], json_encode($b));
        $mock = new MockHandler([
            $json(200, ['id' => 'c1', 'model' => 'gpt-4.1-mini-2025-04-14', 'choices' => [['index' => 0, 'finish_reason' => 'stop',
                'message' => ['role' => 'assistant', 'content' => '{"comment":"Buen trabajo."}', 'refusal' => null]]],
                'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 500]]),
            $json(200, ['id' => 'c2', 'model' => 'gpt-4.1-mini', 'choices' => [['index' => 0, 'finish_reason' => 'stop',
                'message' => ['role' => 'assistant', 'content' => null, 'refusal' => 'No puedo ayudar con eso.']]], 'usage' => ['prompt_tokens' => 10, 'completion_tokens' => 5]]),
            $json(429, ['error' => ['message' => 'You exceeded your current quota', 'type' => 'insufficient_quota', 'code' => 'insufficient_quota']]),
            $json(401, ['error' => ['message' => 'Incorrect API key provided', 'type' => 'invalid_request_error', 'code' => 'invalid_api_key']]),
            $json(404, ['error' => ['message' => 'The model does not exist', 'type' => 'invalid_request_error', 'code' => 'model_not_found']]),
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $client = new OpenAiAiClient('sk-test-dummy', 'gpt-4.1-mini', 'https://api.openai.com/v1', 30, new GuzzleClient(['handler' => $stack]));
        $req = new AiRequest('report_comment@1', 'Sistema', 'Mensaje', ['type' => 'object', 'properties' => ['comment' => ['type' => 'string']], 'required' => ['comment'], 'additionalProperties' => false], 3000);

        $r = $client->complete($req);
        $this->assertSame(['comment' => 'Buen trabajo.'], $r->data);
        $this->assertSame([1000, 500], [$r->inputTokens, $r->outputTokens]);
        $sent = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('https://api.openai.com/v1/chat/completions', (string) $history[0]['request']->getUri());
        $this->assertSame('Bearer sk-test-dummy', $history[0]['request']->getHeaderLine('Authorization'));
        $this->assertSame(['system', 'user'], array_column($sent['messages'], 'role'));
        $this->assertSame(['type' => 'json_schema', 'json_schema' => ['name' => 'report_comment_1', 'strict' => true, 'schema' => $req->schema]], $sent['response_format']);
        $this->assertSame(3000, $sent['max_completion_tokens']);
        // Versión con fecha: toma el precio de gpt-4.1-mini (no el de gpt-4.1).
        $this->assertEqualsWithDelta(0.0012, app(AiEngine::class)->cost($r), 0.000001);

        foreach (['refused', 'no_credit', 'auth_failed', 'model_unavailable'] as $expected) {
            try {
                $client->complete($req);
                $this->fail("Se esperaba {$expected}.");
            } catch (AiException $e) {
                $this->assertSame($expected, $e->reason);
            }
        }

        // Con AI_DRIVER=openai el estado muestra el proveedor y pide su propia llave.
        config(['ai.driver' => 'openai', 'ai.openai.model' => 'gpt-4.1-mini']);
        $this->app->instance(AiClient::class, new OpenAiAiClient(null, 'gpt-4.1-mini'));
        Sanctum::actingAs($this->teacherUser);
        $this->getJson('/api/v1/ai/status')->assertJsonPath('data.provider', 'openai')->assertJsonPath('data.model', 'gpt-4.1-mini')
            ->assertJsonPath('data.features.plan_draft.reason', 'not_configured');
    }
}
