<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Assessment;
use App\Models\Guardian;
use App\Models\Person;
use App\Models\Piar;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Inclusion\PiarDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class PiarTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private SubjectOffering $offering;

    private User $teacherUser;

    /** @var list<StudentSubjectEnrollment> */
    private array $sses;

    private Student $student;

    private User $counselor;

    private User $guardianUser;

    private User $studentUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
        $group = $this->makeGroup();
        $this->offering = $this->makeOffering($group, 'MAT', 5);
        $this->makeOffering($group, 'ING', 3);
        $teacher = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->offering, $teacher);
        $this->sses = $this->enrollStudents($group, 2, $this->offering);
        $this->student = $this->sses[0]->enrollment->student;
        $this->teacherUser = $this->makeUser(RoleName::Teacher, ['person_id' => $teacher->person_id]);
        $this->counselor = $this->makeUser(RoleName::SchoolCounselor);
        $this->studentUser = $this->makeUser(RoleName::Student, ['person_id' => $this->student->person_id]);
        $this->guardianUser = $this->makeUser(RoleName::Guardian);
        $guardian = Guardian::create(['institution_id' => $this->institution->id, 'person_id' => $this->guardianUser->person_id ?? Person::factory()->create(['institution_id' => $this->institution->id])->id]);
        if (! $this->guardianUser->person_id) {
            $this->guardianUser->update(['person_id' => $guardian->person_id]);
        }
        $this->student->guardians()->attach($guardian->id, ['relationship' => 'madre', 'is_primary' => true]);
    }

    public function test_detector_reads_names_and_cie10_codes_and_ignores_negations(): void
    {
        $d = new PiarDetector;
        $keys = fn (string $t) => array_column($d->detect($t), 'key');
        $this->assertSame(['tdah'], $keys('TDAH tipo combinado (CIE-10 F90.0). Se descarta autismo.'));
        $this->assertSame(['intelectual'], $keys('Niña con síndrome de Down'));
        $this->assertSame(['tea'], $keys('Diagnóstico F84.0'));
        $this->assertSame(['aprendizaje'], $keys('Dislexia y discalculia'));
        $this->assertSame(['sordoceguera'], $keys('Sordoceguera; baja visión e hipoacusia'));
        $this->assertSame([], $keys('Sin diagnóstico de TEA'));
        $this->assertSame([], $keys('Gripa'));
    }

    public function test_teacher_writes_diagnosis_and_platform_generates_the_three_annexes(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $this->postJson('/api/v1/inclusion/analyze', ['diagnosis' => 'Dislexia (F81.0)'])->assertOk()->assertJsonPath('data.detected.0.key', 'aprendizaje');

        // Un diagnóstico que no se reconoce pide elegir la categoría; los formatos nunca se diligencian a mano.
        $this->postJson("/api/v1/inclusion/students/{$this->student->id}", ['diagnosis' => 'Condición en estudio'])
            ->assertUnprocessable()->assertJsonPath('code', 'diagnosis_not_recognized');

        $d = $this->postJson("/api/v1/inclusion/students/{$this->student->id}", [
            'diagnosis' => 'Trastorno por déficit de atención con hiperactividad (F90.0) y dislexia', 'diagnosis_source' => 'Neuropediatría', 'has_medical_support' => true,
        ])->assertCreated()->json('data');
        $p = $d['piar'];
        $this->assertSame('in_review', $p['status']);
        $this->assertSame(['extra_time_pct' => 50, 'extra_days' => 2, 'read_aloud' => true, 'large_text' => false], $p['accommodations']);
        $this->assertSame($this->student->person->full_name, $p['content']['annex1']['student']['name']);
        $this->assertSame('Madre', $p['content']['annex1']['guardians'][0]['relationship']);
        $this->assertNotEmpty($p['content']['annex2']['barriers']);
        $this->assertCount(2, $p['content']['annex2']['subjects']);
        $ing = collect($p['content']['annex2']['subjects'])->firstWhere('subject', 'Inglés');
        $this->assertStringContainsString('comprensión oral', implode(' ', $ing['area_adjustments']));
        $this->assertNotEmpty($p['content']['annex3']['commitments']['family']);
        // Diagnóstico cifrado y fuera de la auditoría.
        $this->assertStringNotContainsString('dislexia', (string) DB::table('piars')->value('diagnosis'));
        $this->assertStringNotContainsString('dislexia', (string) DB::table('audit_logs')->where('event', 'piar.generated')->value('new_values'));
        $this->assertTrue(UserNotification::where('user_id', $this->counselor->id)->where('type', 'piar')->exists());

        // Sin el PDF del docente: lo genera la plataforma.
        $this->assertStringStartsWith('%PDF', $this->get("/api/v1/inclusion/students/{$this->student->id}/pdf")->assertOk()->getContent());

        // El docente no aprueba; orientación sí.
        $this->postJson("/api/v1/inclusion/piars/{$p['id']}/review", ['decision' => 'approve'])->assertForbidden();
        Sanctum::actingAs($this->counselor);
        $this->postJson("/api/v1/inclusion/piars/{$p['id']}/review", ['decision' => 'return'])->assertUnprocessable();
        $this->postJson("/api/v1/inclusion/piars/{$p['id']}/review", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.piar.status', 'approved');
        $this->assertTrue(UserNotification::where('user_id', $this->guardianUser->id)->where('type', 'piar')->exists());

        // La familia confirma el acta.
        Sanctum::actingAs($this->guardianUser);
        $this->getJson("/api/v1/inclusion/students/{$this->student->id}")->assertOk()->assertJsonPath('data.can.acknowledge', true)->assertJsonPath('data.piar.diagnosis', 'Trastorno por déficit de atención con hiperactividad (F90.0) y dislexia');
        $this->postJson("/api/v1/inclusion/piars/{$p['id']}/acknowledge")->assertOk()->assertJsonPath('data.can.acknowledge', false);
        $this->assertNotNull(Piar::first()->family_ack_at);

        // Regenerar con otro diagnóstico crea una nueva versión que vuelve a revisión.
        Sanctum::actingAs($this->teacherUser);
        $v2 = $this->postJson("/api/v1/inclusion/students/{$this->student->id}", ['diagnosis' => 'Baja visión'])->assertCreated()->json('data.piar');
        $this->assertSame(2, $v2['version']);
        $this->assertSame('in_review', $v2['status']);
        $this->assertNull($v2['family_ack_at']);
        $this->assertTrue($v2['accommodations']['large_text']);
    }

    public function test_access_is_limited_and_other_teachers_do_not_see_the_diagnosis(): void
    {
        Sanctum::actingAs($this->counselor);
        $this->postJson("/api/v1/inclusion/students/{$this->student->id}", ['diagnosis' => 'Autismo'])->assertCreated();

        // Docente del grupo que no escribió el diagnóstico: ve la categoría y los ajustes, no el texto.
        Sanctum::actingAs($this->teacherUser);
        $d = $this->getJson("/api/v1/inclusion/students/{$this->student->id}")->assertOk()->json('data');
        $this->assertNull($d['piar']['diagnosis']);
        $this->assertNull($d['piar']['content']['annex1']['health']['diagnosis']);
        $this->assertSame(['Trastorno del espectro autista (TEA)'], $d['piar']['categories']);

        // Otro docente sin clases con el estudiante no tiene acceso.
        Sanctum::actingAs($this->makeUser(RoleName::Teacher, ['person_id' => $this->makeTeacher(['LEN'])->person_id]));
        $this->getJson("/api/v1/inclusion/students/{$this->student->id}")->assertForbidden();
        $this->postJson("/api/v1/inclusion/students/{$this->student->id}", ['diagnosis' => 'Dislexia'])->assertForbidden();

        // Otro acudiente tampoco.
        $other = $this->makeUser(RoleName::Guardian, ['person_id' => Person::factory()->create(['institution_id' => $this->institution->id])->id]);
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/inclusion/students/{$this->student->id}")->assertForbidden();
        $this->assertSame([], $this->getJson('/api/v1/inclusion/piars')->assertOk()->json('data.rows'));

        Sanctum::actingAs($this->studentUser);
        $this->getJson('/api/v1/inclusion/piars')->assertForbidden();
    }

    public function test_approved_piar_adds_time_to_quizzes_and_days_to_submissions_and_marks_the_gradebook(): void
    {
        Sanctum::actingAs($this->counselor);
        $id = $this->postJson("/api/v1/inclusion/students/{$this->student->id}", ['diagnosis' => 'TDAH'])->json('data.piar.id');

        $corte = $this->corte(1);
        Carbon::setTestNow($corte->starts_on->copy()->addDays(10)->setTime(9, 0));
        $quizA = Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->offering->id, 'assessment_period_id' => $corte->id, 'title' => 'Prueba', 'weight' => 50]);
        $task = Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->offering->id, 'assessment_period_id' => $corte->id, 'title' => 'Taller', 'weight' => 50,
            'accepts_submissions' => true, 'due_date' => Carbon::now()->subDay()->toDateString()]);
        Sanctum::actingAs($this->teacherUser);
        $this->putJson("/api/v1/evaluation/assessments/{$quizA->id}/quiz", ['time_limit_minutes' => 20, 'questions' => [
            ['type' => 'true_false', 'prompt' => '1 + 1 = 2', 'points' => 1, 'options' => [['text' => 'Verdadero', 'correct' => true], ['text' => 'Falso', 'correct' => false]]],
        ]])->assertOk();
        $this->postJson("/api/v1/evaluation/assessments/{$quizA->id}/quiz/publish", ['publish' => true])->assertOk();

        // Mientras no esté aprobado, no hay ajustes.
        Sanctum::actingAs($this->studentUser);
        $this->getJson("/api/v1/my-activities/{$task->id}")->assertOk()->assertJsonPath('data.accommodations', null);

        Sanctum::actingAs($this->counselor);
        $this->postJson("/api/v1/inclusion/piars/{$id}/review", ['decision' => 'approve'])->assertOk();

        Sanctum::actingAs($this->studentUser);
        $act = $this->getJson("/api/v1/my-activities/{$task->id}")->assertOk()->json('data');
        $this->assertSame(Carbon::now()->addDay()->toDateString(), $act['due_date']);
        $this->assertSame(50, $act['accommodations']['extra_time_pct']);
        $this->postJson("/api/v1/my-activities/{$task->id}/submission", ['body' => 'Mi respuesta del taller.'])->assertSuccessful();
        $this->assertFalse((bool) DB::table('submissions')->value('is_late'));

        $att = $this->postJson("/api/v1/my-activities/{$quizA->id}/quiz/start")->assertOk()->json('data.attempt');
        $this->assertEqualsWithDelta(30, Carbon::now()->diffInMinutes(Carbon::parse($att['deadline_at'])), 0.1);

        Sanctum::actingAs($this->teacherUser);
        $rows = collect($this->getJson("/api/v1/gradebook/offerings/{$this->offering->id}?assessment_period_id={$corte->id}")->assertOk()->json('data.students'));
        $this->assertTrue($rows->firstWhere('student.id', $this->student->id)['student']['piar']);
        $this->assertFalse($rows->firstWhere('student.id', $this->sses[1]->enrollment->student_id)['student']['piar']);
        Carbon::setTestNow();
    }
}
