<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Assessment;
use App\Models\BankQuestion;
use App\Models\Quiz;
use App\Models\Resource;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class ResourcesTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private SubjectOffering $offering;

    private User $math;

    private User $math2;

    private User $language;

    private User $coordinator;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedAcademicStructure();
        $group = $this->makeGroup('601');
        $this->offering = $this->makeOffering($group, 'MAT', 5);
        $t1 = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->offering, $t1);
        $sse = $this->enrollStudents($group, 2, $this->offering);
        $this->math = $this->makeUser(RoleName::Teacher, ['person_id' => $t1->person_id]);
        $this->math2 = $this->makeUser(RoleName::Teacher, ['person_id' => $this->makeTeacher(['MAT'])->person_id]);
        $this->language = $this->makeUser(RoleName::Teacher, ['person_id' => $this->makeTeacher(['LEN'])->person_id]);
        $this->coordinator = $this->makeUser(RoleName::AcademicCoordinator);
        $this->student = $this->makeUser(RoleName::Student, ['person_id' => $sse[0]->enrollment->student->person_id]);
    }

    private function upload(array $over = []): array
    {
        return $this->post('/api/v1/resources', [
            'kind' => 'file', 'title' => 'Guía de fracciones', 'description' => 'Taller con ejercicios resueltos.', 'subject_id' => $this->subject('MAT')->id,
            'academic_level_id' => $this->offering->group->academic_level_id, 'tags' => ['fracciones', 'números racionales'], 'visibility' => 'area',
            'file' => UploadedFile::fake()->create('guia.pdf', 120, 'application/pdf'), ...$over,
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
    }

    public function test_library_visibility_ratings_and_curation(): void
    {
        Sanctum::actingAs($this->math);
        $this->post('/api/v1/resources', ['kind' => 'file', 'title' => 'Virus', 'visibility' => 'institution', 'file' => UploadedFile::fake()->create('x.exe', 5)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/api/v1/resources', ['kind' => 'link', 'title' => 'Video', 'visibility' => 'institution', 'url' => 'javascript:alert(1)'])
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_url');
        $area = $this->upload();
        $this->assertSame('document', $area['format']);
        $this->assertSame(['fracciones', 'números racionales'], $area['tags']);
        $private = $this->upload(['title' => 'Mis notas de clase', 'visibility' => 'private']);
        $video = $this->postJson('/api/v1/resources', ['kind' => 'link', 'title' => 'Video: suma de fracciones', 'visibility' => 'institution',
            'url' => 'https://www.youtube.com/watch?v=abc123', 'subject_id' => $this->subject('MAT')->id])->assertCreated()->json('data');
        $this->assertSame('video', $video['format']);
        $this->assertCount(3, $this->getJson('/api/v1/resources?scope=mine')->json('data.rows'));

        // Otro docente del área ve lo del área y lo institucional; el de otra área solo lo institucional; nadie ve lo privado.
        Sanctum::actingAs($this->math2);
        $this->assertEqualsCanonicalizing([$area['id'], $video['id']], collect($this->getJson('/api/v1/resources')->json('data.rows'))->pluck('id')->all());
        $this->getJson("/api/v1/resources/{$private['id']}")->assertForbidden();
        Sanctum::actingAs($this->language);
        $this->assertSame([$video['id']], collect($this->getJson('/api/v1/resources')->json('data.rows'))->pluck('id')->all());
        $this->get("/api/v1/resources/{$area['id']}/download")->assertForbidden();

        // Búsqueda por tema y descarga (suma un uso).
        Sanctum::actingAs($this->math2);
        $this->assertSame([$area['id']], collect($this->getJson('/api/v1/resources?search=racionales')->json('data.rows'))->pluck('id')->all());
        $this->assertSame([$area['id']], collect($this->getJson('/api/v1/resources?search=Números')->json('data.rows'))->pluck('id')->all());
        $this->get("/api/v1/resources/{$area['id']}/download")->assertOk();
        $this->assertSame(1, Resource::find($area['id'])->uses);
        $this->postJson("/api/v1/resources/{$area['id']}", ['title' => 'Cambiado'])->assertForbidden();

        // Calificación: no la propia; promedio entre docentes.
        $this->postJson("/api/v1/resources/{$area['id']}/rate", ['stars' => 5, 'comment' => 'Muy útil para sexto'])->assertOk()->assertJsonPath('data.rating_avg', 5);
        Sanctum::actingAs($this->coordinator);
        $this->postJson("/api/v1/resources/{$area['id']}/rate", ['stars' => 4])->assertOk()->assertJsonPath('data.rating_count', 2)->assertJsonPath('data.rating_avg', 4.5);
        Sanctum::actingAs($this->math);
        $this->postJson("/api/v1/resources/{$area['id']}/rate", ['stars' => 5])->assertUnprocessable()->assertJsonPath('code', 'own_resource');
        $this->assertSame($area['id'], $this->getJson('/api/v1/resources?sort=top')->json('data.rows.0.id'));
        $this->assertSame('Muy útil para sexto', $this->getJson("/api/v1/resources/{$area['id']}")->json('data.ratings.0.comment'));

        // Curaduría: coordinación destaca y retira (con motivo); el autor recibe el aviso; no cura lo privado.
        Sanctum::actingAs($this->math2);
        $this->postJson("/api/v1/resources/{$video['id']}/feature", ['featured' => true])->assertForbidden();
        Sanctum::actingAs($this->coordinator);
        $this->postJson("/api/v1/resources/{$private['id']}/remove", ['reason' => 'Contenido inapropiado'])->assertForbidden();
        $this->postJson("/api/v1/resources/{$area['id']}/feature", ['featured' => true])->assertOk()->assertJsonPath('data.featured', true);
        $this->assertSame([$area['id']], collect($this->getJson('/api/v1/resources?scope=featured')->json('data.rows'))->pluck('id')->all());
        $this->postJson("/api/v1/resources/{$video['id']}/remove", ['reason' => 'x'])->assertUnprocessable();
        $this->postJson("/api/v1/resources/{$video['id']}/remove", ['reason' => 'El video tiene publicidad inapropiada'])->assertOk();
        $this->assertTrue(UserNotification::where('user_id', $this->math->id)->where('title', 'Coordinación retiró un aporte')->exists());
        $this->assertSame([$video['id']], collect($this->getJson('/api/v1/resources?scope=removed')->json('data.rows'))->pluck('id')->all());
        Sanctum::actingAs($this->language);
        $this->assertSame([], $this->getJson('/api/v1/resources')->json('data.rows'));
        $this->getJson('/api/v1/resources?scope=removed')->assertForbidden();
        Sanctum::actingAs($this->math);
        $this->assertSame('El video tiene publicidad inapropiada', $this->getJson("/api/v1/resources/{$video['id']}")->json('data.removed.reason'));
        Sanctum::actingAs($this->coordinator);
        $this->postJson("/api/v1/resources/{$video['id']}/restore")->assertOk()->assertJsonPath('data.removed', null);

        // El autor edita y borra lo suyo (el archivo se elimina).
        Sanctum::actingAs($this->math);
        $path = Resource::find($private['id'])->file_path;
        $this->postJson("/api/v1/resources/{$private['id']}", ['title' => 'Notas de clase', 'visibility' => 'institution'])->assertOk()->assertJsonPath('data.visibility', 'institution');
        $this->deleteJson("/api/v1/resources/{$private['id']}")->assertOk();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_share_with_students_and_attach_to_plan(): void
    {
        Sanctum::actingAs($this->math);
        $r = $this->upload(['visibility' => 'institution']);
        $offeringOpt = collect($this->getJson('/api/v1/resources/options')->json('data.offerings'))->firstWhere('id', $this->offering->id);
        $this->assertNotNull($offeringOpt);

        // Solo publica en sus propias asignaturas.
        Sanctum::actingAs($this->math2);
        $this->postJson("/api/v1/resources/{$r['id']}/share", ['subject_offering_id' => $this->offering->id])->assertForbidden();
        Sanctum::actingAs($this->math);
        $this->postJson("/api/v1/resources/{$r['id']}/share", ['subject_offering_id' => $this->offering->id, 'note' => 'Resolver antes del viernes'])->assertCreated();
        $this->postJson("/api/v1/resources/{$r['id']}/share", ['subject_offering_id' => $this->offering->id])->assertUnprocessable()->assertJsonPath('code', 'already_shared');
        $this->assertTrue(UserNotification::where('user_id', $this->student->id)->where('type', 'resource')->exists());

        // El estudiante ve y descarga lo publicado para su grupo; no la biblioteca.
        Sanctum::actingAs($this->student);
        $mine = $this->getJson('/api/v1/my-resources')->assertOk()->json('data');
        $this->assertSame('Matemáticas', $mine[0]['subject']);
        $this->assertSame('Resolver antes del viernes', $mine[0]['items'][0]['note']);
        $shareId = $mine[0]['items'][0]['share_id'];
        $this->get("/api/v1/my-resources/{$shareId}/download")->assertOk();
        $this->getJson('/api/v1/resources')->assertForbidden();
        $this->get("/api/v1/resources/{$r['id']}/download")->assertForbidden();
        $outsider = $this->makeUser(RoleName::Student);
        Sanctum::actingAs($outsider);
        $this->get("/api/v1/my-resources/{$shareId}/download")->assertForbidden();

        // Si coordinación lo retira, el estudiante deja de verlo.
        Sanctum::actingAs($this->coordinator);
        $this->postJson("/api/v1/resources/{$r['id']}/remove", ['reason' => 'Tiene errores en las respuestas'])->assertOk();
        Sanctum::actingAs($this->student);
        $this->assertSame([], $this->getJson('/api/v1/my-resources')->json('data'));
        Sanctum::actingAs($this->coordinator);
        $this->postJson("/api/v1/resources/{$r['id']}/restore")->assertOk();

        // Planeación: el titular enlaza recursos a una unidad y ve sugerencias de su asignatura y grado.
        Sanctum::actingAs($this->math);
        $url = '/api/v1/planning/'.$this->offering->id.'/'.$this->corte(1)->id;
        $planId = $this->postJson($url)->assertCreated()->json('data.plan.id');
        $c = $this->corte(1);
        $unitId = $this->putJson("/api/v1/lesson-plans/{$planId}", ['units' => [['title' => 'Fracciones', 'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->starts_on->addDays(10)->toDateString()]]])
            ->assertOk()->json('data.plan.units.0.id');
        $this->assertSame([$r['id']], collect($this->getJson("/api/v1/resources/suggestions/{$this->offering->id}")->assertOk()->json('data'))->pluck('id')->all());
        $this->postJson("/api/v1/resources/units/{$unitId}", ['resource_id' => $r['id']])->assertOk()->assertJsonPath('data.0.id', $r['id']);
        $this->assertSame('Guía de fracciones', $this->getJson($url)->json('data.plan.units.0.resources.0.title'));
        Sanctum::actingAs($this->math2);
        $this->postJson("/api/v1/resources/units/{$unitId}", ['resource_id' => $r['id']])->assertForbidden();
        Sanctum::actingAs($this->math);
        $this->deleteJson("/api/v1/resources/units/{$unitId}/{$r['id']}")->assertOk()->assertJsonPath('data', []);

        // Retirar la publicación.
        $share = $this->getJson("/api/v1/resources/{$r['id']}")->json('data.shares.0.id');
        $this->deleteJson("/api/v1/resources/shares/{$share}")->assertOk();
        Sanctum::actingAs($this->student);
        $this->assertSame([], $this->getJson('/api/v1/my-resources')->json('data'));
    }

    public function test_question_bank_with_evaluation(): void
    {
        Sanctum::actingAs($this->math);
        $base = ['subject_id' => $this->subject('MAT')->id, 'academic_level_id' => $this->offering->group->academic_level_id, 'difficulty' => 'easy', 'visibility' => 'area', 'topic' => 'Fracciones'];
        $this->postJson('/api/v1/resources/questions', [...$base, 'type' => 'single', 'prompt' => '¿Cuánto es 1/2 + 1/4?', 'options' => [['text' => '3/4', 'correct' => false], ['text' => '2/6', 'correct' => false]]])
            ->assertUnprocessable()->assertJsonValidationErrors('questions.0.options');
        $q1 = $this->postJson('/api/v1/resources/questions', [...$base, 'type' => 'single', 'prompt' => '¿Cuánto es 1/2 + 1/4?',
            'options' => [['text' => '3/4', 'correct' => true], ['text' => '2/6', 'correct' => false]]])->assertCreated()->json('data');
        $this->postJson('/api/v1/resources/questions', [...$base, 'type' => 'single', 'prompt' => '  ¿cuánto es 1/2 + 1/4? ',
            'options' => [['text' => '3/4', 'correct' => true], ['text' => '2/6', 'correct' => false]]])->assertUnprocessable()->assertJsonPath('code', 'duplicate_question');
        $q2 = $this->postJson('/api/v1/resources/questions', [...$base, 'type' => 'true_false', 'prompt' => '0,5 es igual a 1/2.', 'options' => [['text' => 'Verdadero', 'correct' => true]]])->assertCreated()->json('data');
        $q3 = $this->postJson('/api/v1/resources/questions', [...$base, 'visibility' => 'private', 'type' => 'short', 'prompt' => 'Simplifique 2/4.', 'accepted_answers' => ['1/2', ' 1/2 ']])->assertCreated()->json('data');
        $this->assertSame(['1/2'], $q3['accepted_answers']);

        // Otro docente del área usa preguntas del banco en su prueba; no puede usar las privadas.
        Sanctum::actingAs($this->math2);
        $rows = collect($this->getJson('/api/v1/resources/questions?type=single')->json('data.rows'));
        $this->assertSame([$q1['id']], $rows->pluck('id')->all());
        $this->postJson('/api/v1/resources/questions/pick', ['ids' => [$q1['id'], $q3['id']]])->assertUnprocessable()->assertJsonPath('code', 'question_unavailable');
        $picked = $this->postJson('/api/v1/resources/questions/pick', ['ids' => [$q2['id'], $q1['id']]])->assertOk()->json('data');
        $this->assertSame(['true_false', 'single'], array_column($picked, 'type'));
        $this->assertSame(1, BankQuestion::find($q1['id'])->uses);
        $this->putJson("/api/v1/resources/questions/{$q1['id']}", [...$base, 'type' => 'short', 'prompt' => 'X otra', 'accepted_answers' => ['a']])->assertForbidden();
        Sanctum::actingAs($this->language);
        $this->assertSame([], $this->getJson('/api/v1/resources/questions')->json('data.rows'));

        // Guardar en el banco las preguntas de una prueba de Evaluar (sin duplicar).
        Sanctum::actingAs($this->math);
        $assessment = Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->offering->id, 'assessment_period_id' => $this->corte(1)->id,
            'title' => 'Prueba de fracciones', 'weight' => 20, 'created_by' => $this->math->id]);
        $quiz = Quiz::create(['assessment_id' => $assessment->id]);
        $quiz->questions()->create(['type' => 'single', 'prompt' => '¿Cuánto es 1/2 + 1/4?', 'options' => [['text' => '3/4', 'correct' => true], ['text' => '2/6', 'correct' => false]], 'points' => 1, 'position' => 0]);
        $quiz->questions()->create(['type' => 'short', 'prompt' => '¿Qué fracción es 0,25?', 'accepted_answers' => ['1/4'], 'points' => 2, 'position' => 1]);
        Sanctum::actingAs($this->math2);
        $this->postJson("/api/v1/resources/questions/from-quiz/{$assessment->id}", ['visibility' => 'institution', 'difficulty' => 'medium'])->assertForbidden();
        Sanctum::actingAs($this->math);
        $this->postJson("/api/v1/resources/questions/from-quiz/{$assessment->id}", ['visibility' => 'institution', 'difficulty' => 'medium', 'topic' => 'Decimales'])
            ->assertOk()->assertJsonPath('data.added', 1)->assertJsonPath('data.skipped', 1);
        $this->assertTrue(BankQuestion::where('prompt', '¿Qué fracción es 0,25?')->where('topic', 'Decimales')->where('academic_level_id', $this->offering->group->academic_level_id)->exists());

        // Curaduría del banco.
        Sanctum::actingAs($this->coordinator);
        $this->postJson("/api/v1/resources/questions/{$q1['id']}/remove", ['reason' => 'La respuesta correcta está mal marcada'])->assertOk();
        Sanctum::actingAs($this->math2);
        $this->assertNotContains($q1['id'], collect($this->getJson('/api/v1/resources/questions')->json('data.rows'))->pluck('id'));
        Sanctum::actingAs($this->math);
        $this->deleteJson("/api/v1/resources/questions/{$q1['id']}")->assertOk();
    }

    public function test_access_by_role(): void
    {
        Sanctum::actingAs($this->makeUser(RoleName::Guardian));
        $this->getJson('/api/v1/resources')->assertForbidden();
        $this->getJson('/api/v1/resources/questions')->assertForbidden();
        $this->getJson('/api/v1/my-resources')->assertForbidden();
        Sanctum::actingAs($this->makeUser(RoleName::AcademicSecretary));
        $this->getJson('/api/v1/resources')->assertForbidden();
        Sanctum::actingAs($this->makeUser(RoleName::Rector));
        $this->getJson('/api/v1/resources/options')->assertOk()->assertJsonPath('data.can.curate', true);
    }
}
