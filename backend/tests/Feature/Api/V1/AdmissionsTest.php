<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\AdmissionRequirement;
use App\Models\Applicant;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Person;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\AdmissionRequirementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class AdmissionsTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private AcademicPeriod $next;

    private AcademicGroup $group;

    private User $coordinator;

    private User $secretary;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedAcademicStructure();
        $this->seed(AdmissionRequirementSeeder::class);
        $this->next = AcademicPeriod::where('institution_id', $this->institution->id)->where('status', 'planning')->firstOrFail();
        $this->group = $this->makeGroup('601');
        $offering = $this->makeOffering($this->group, 'MAT', 5);
        $this->assignDirectly($offering, $this->makeTeacher(['MAT']));
        $this->enrollStudents($this->group, 3, $offering);
        $this->coordinator = $this->makeUser(RoleName::AcademicCoordinator);
        $this->secretary = $this->makeUser(RoleName::AcademicSecretary);
    }

    private function level(int $sequence): AcademicLevel
    {
        return AcademicLevel::whereHas('program', fn ($q) => $q->where('institution_id', $this->institution->id))->where('sequence', $sequence)->firstOrFail();
    }

    public function test_prepare_year_copies_groups_subjects_and_teachers_without_duplicates(): void
    {
        Sanctum::actingAs($this->secretary);
        $this->postJson('/api/v1/admissions/prepare-year')->assertForbidden();
        Sanctum::actingAs($this->coordinator);
        $this->postJson('/api/v1/admissions/prepare-year', ['with_teachers' => true])->assertOk()
            ->assertJsonPath('data.groups', 1)->assertJsonPath('data.offerings', 1)->assertJsonPath('data.assignments', 1);
        $copy = AcademicGroup::where('academic_period_id', $this->next->id)->where('code', '601')->firstOrFail();
        $this->assertSame(35, $copy->capacity);
        $this->assertTrue(SubjectOffering::where('academic_group_id', $copy->id)->whereHas('leadAssignment')->exists());
        // Repetirlo no duplica.
        $this->postJson('/api/v1/admissions/prepare-year', ['with_teachers' => true])->assertOk()->assertJsonPath('data.groups', 0);
        $this->getJson('/api/v1/admissions/overview')->assertOk()->assertJsonPath('data.setup.ready', true)
            ->assertJsonPath('data.setup.target.name', 'Año lectivo 2027');
    }

    public function test_renewal_family_confirms_and_secretary_enrolls_in_next_year(): void
    {
        $seventh = AcademicGroup::create([...$this->group->only(['institution_id', 'campus_id', 'shift_id', 'capacity']), 'academic_period_id' => $this->next->id,
            'academic_level_id' => $this->level(7)->id, 'code' => '701', 'name' => 'Séptimo A', 'is_active' => true]);
        $students = Enrollment::where('academic_group_id', $this->group->id)->with('student')->get()->pluck('student');
        $guardianPerson = Person::factory()->create(['institution_id' => $this->institution->id]);
        $guardian = Guardian::create(['institution_id' => $this->institution->id, 'person_id' => $guardianPerson->id]);
        $students[0]->guardians()->attach($guardian->id, ['relationship' => 'madre', 'is_primary' => true]);
        $family = $this->makeUser(RoleName::Guardian, ['person_id' => $guardianPerson->id]);

        Sanctum::actingAs($this->secretary);
        $this->postJson('/api/v1/admissions/renewals/generate')->assertOk()->assertJsonPath('data.created', 3);
        $rows = collect($this->getJson('/api/v1/admissions/renewals')->assertOk()->json('data.rows'));
        $this->assertSame(['Séptimo'], $rows->pluck('proposed_level')->unique()->values()->all());
        $this->assertTrue(UserNotification::where('user_id', $family->id)->where('type', 'admission')->exists());
        $this->postJson('/api/v1/admissions/renewals/generate')->assertOk()->assertJsonPath('data.created', 0);

        // La familia ve solo a su hijo, actualiza datos y confirma.
        Sanctum::actingAs($family);
        $mine = $this->getJson('/api/v1/admissions/family')->assertOk()->json('data.children');
        $this->assertCount(1, $mine);
        $other = $rows->firstWhere('student_id', $students[1]->id);
        $this->postJson("/api/v1/admissions/renewals/{$other['id']}/answer", ['continue' => true])->assertForbidden();
        $this->postJson("/api/v1/admissions/renewals/{$mine[0]['id']}/answer", ['continue' => false])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/admissions/renewals/{$mine[0]['id']}/answer", ['continue' => true, 'address' => 'Carrera 1 # 2-3', 'guardian_mobile' => '3009998877'])
            ->assertOk()->assertJsonPath('data.children.0.status', 'confirmed');
        $this->assertSame('Carrera 1 # 2-3', Person::find($students[0]->person_id)->address);
        $this->assertSame('3009998877', $guardianPerson->fresh()->mobile);

        // Secretaría registra la respuesta de otra familia que no continúa, y matricula.
        Sanctum::actingAs($this->secretary);
        $this->patchJson("/api/v1/admissions/renewals/{$other['id']}", ['status' => 'declined', 'reason' => 'Traslado'])->assertOk()->assertJsonPath('data.status', 'declined');
        $this->patchJson("/api/v1/admissions/renewals/{$other['id']}", ['promotion' => 'not_promoted'])->assertForbidden();
        $result = $this->postJson('/api/v1/admissions/renewals/enroll', ['renewal_ids' => $rows->pluck('id')->all()])->assertOk()->json('data');
        $this->assertCount(1, $result['enrolled']);
        $this->assertSame('701', $result['enrolled'][0]['group']);
        $this->assertCount(2, $result['errors']);
        $this->assertTrue(Enrollment::where('student_id', $students[0]->id)->where('academic_group_id', $seventh->id)->where('status', 'enrolled')->exists());
        // La matrícula del año en curso no cambia.
        $this->assertTrue(Enrollment::where('student_id', $students[0]->id)->where('academic_group_id', $this->group->id)->where('status', 'enrolled')->exists());

        // Coordinación resuelve la promoción de un estudiante: no promovido repite el grado.
        Sanctum::actingAs($this->coordinator);
        $third = $rows->firstWhere('student_id', $students[2]->id);
        $this->patchJson("/api/v1/admissions/renewals/{$third['id']}", ['promotion' => 'not_promoted'])->assertOk()->assertJsonPath('data.proposed_level', 'Sexto');

        // Hoja de matrícula.
        $enrollmentId = $result['enrolled'][0]['enrollment_id'];
        $this->assertStringStartsWith('%PDF', $this->get("/api/v1/admissions/enrollments/{$enrollmentId}/sheet")->assertOk()->getContent());
        Sanctum::actingAs($family);
        $this->get("/api/v1/admissions/enrollments/{$enrollmentId}/sheet")->assertOk();
    }

    public function test_public_preregistration_documents_decision_and_enrollment(): void
    {
        AcademicGroup::create([...$this->group->only(['institution_id', 'academic_level_id', 'campus_id', 'shift_id']), 'academic_period_id' => $this->next->id,
            'code' => '601', 'name' => 'Sexto A', 'capacity' => 30, 'is_active' => true]);
        $base = '/api/v1/public/admissions/DEMO';
        $form = [
            'academic_level_id' => $this->level(6)->id, 'document_type' => 'TI', 'document_number' => '1100223344', 'first_name' => 'Ana', 'last_name' => 'Prueba',
            'birth_date' => '2015-05-05', 'guardian_document_type' => 'CC', 'guardian_document_number' => '43123456', 'guardian_first_name' => 'Luz',
            'guardian_last_name' => 'Prueba', 'guardian_relationship' => 'madre', 'guardian_email' => 'luz.prueba@familia.test', 'guardian_mobile' => '3001112233', 'consent' => true,
        ];
        // Cerradas: no recibe.
        $this->getJson($base)->assertOk()->assertJsonPath('data.open', false);
        $this->postJson($base, $form)->assertUnprocessable()->assertJsonPath('code', 'admissions_closed');

        Sanctum::actingAs($this->coordinator);
        $this->putJson('/api/v1/admissions/settings', ['open' => true])->assertOk();
        $this->app['auth']->forgetGuards();

        $opts = $this->getJson($base)->assertOk()->json('data');
        $this->assertTrue($opts['open']);
        $this->assertSame([['id' => $this->level(6)->id, 'name' => 'Sexto', 'has_seats' => true]], $opts['levels']);
        $this->assertArrayNotHasKey('free', $opts['levels'][0]);
        $this->postJson($base, [...$form, 'consent' => false])->assertUnprocessable()->assertJsonValidationErrors('consent');
        $this->postJson($base, [...$form, 'website' => 'spam'])->assertUnprocessable();
        $res = $this->postJson($base, $form)->assertCreated()->json('data');
        $this->postJson($base, $form)->assertUnprocessable()->assertJsonPath('code', 'duplicate_applicant');

        $this->getJson("{$base}/{$res['code']}?token=wrong")->assertNotFound();
        $track = $this->getJson("{$base}/{$res['code']}?token={$res['token']}")->assertOk()->json('data');
        $this->assertSame('submitted', $track['status']);
        $required = collect($track['documents'])->where('required', true);
        $this->postJson("{$base}/{$res['code']}/documents", ['token' => $res['token'], 'requirement_id' => $required->first()['id'], 'file' => UploadedFile::fake()->create('virus.exe', 10)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        foreach ($required as $r) {
            $this->post("{$base}/{$res['code']}/documents", ['token' => $res['token'], 'requirement_id' => $r['id'], 'file' => UploadedFile::fake()->create('doc.pdf', 50, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();
        }
        $a = Applicant::where('code', $res['code'])->firstOrFail();
        $this->assertSame(Hash::make('x') !== $a->token_hash, true);
        $this->assertNotSame($res['token'], $a->token_hash);

        // Secretaría revisa; no decide. Coordinación no admite sin documentos aprobados.
        Sanctum::actingAs($this->secretary);
        $this->assertTrue(UserNotification::where('user_id', $this->secretary->id)->where('type', 'admission')->exists());
        $show = $this->getJson("/api/v1/admissions/applicants/{$a->id}")->assertOk()->json('data');
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/decision", ['decision' => 'admitted'])->assertForbidden();
        Sanctum::actingAs($this->coordinator);
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/decision", ['decision' => 'admitted'])->assertUnprocessable()->assertJsonPath('code', 'documents_missing');
        Sanctum::actingAs($this->secretary);
        $docs = collect($show['documents'])->pluck('document')->filter();
        $first = $docs->first();
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/documents/{$first['id']}/review", ['status' => 'rejected'])->assertUnprocessable();
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/documents/{$first['id']}/review", ['status' => 'rejected', 'comment' => 'Borroso'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->assertSame('Borroso', collect($this->getJson("{$base}/{$res['code']}?token={$res['token']}")->json('data.documents'))->pluck('document')->filter()->firstWhere('status', 'rejected')['comment']);
        Sanctum::actingAs($this->secretary);
        foreach ($docs as $d) {
            $this->postJson("/api/v1/admissions/applicants/{$a->id}/documents/{$d['id']}/review", ['status' => 'approved'])->assertOk();
        }
        $this->get("/api/v1/admissions/applicants/{$a->id}/documents/{$first['id']}")->assertOk();

        Sanctum::actingAs($this->coordinator);
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/interview", ['interview_at' => now()->addDays(2)->toDateTimeString(), 'place' => 'Coordinación', 'notes' => 'Familia comprometida'])
            ->assertOk()->assertJsonPath('data.status', 'interview');
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/decision", ['decision' => 'admitted'])->assertOk()->assertJsonPath('data.status', 'admitted');

        // Las notas de la entrevista no llegan a la familia.
        $this->app['auth']->forgetGuards();
        $pub = $this->getJson("{$base}/{$res['code']}?token={$res['token']}")->assertOk()->json('data');
        $this->assertSame('admitted', $pub['status']);
        $this->assertStringNotContainsString('comprometida', json_encode($pub));

        Sanctum::actingAs($this->secretary);
        $group = AcademicGroup::where('academic_period_id', $this->next->id)->where('code', '601')->first();
        $enrolled = $this->postJson("/api/v1/admissions/applicants/{$a->id}/enroll", ['group_id' => $group->id])->assertOk()->json('data');
        $this->assertSame('luz.prueba@familia.test', $enrolled['account']['email']);
        $this->assertNotEmpty($enrolled['account']['temporary_password']);
        $account = User::where('email', 'luz.prueba@familia.test')->first();
        $this->assertTrue($account->must_change_password);
        $this->assertTrue($account->hasRole(RoleName::Guardian->value));
        $this->assertTrue(Enrollment::where('academic_group_id', $group->id)->where('status', 'enrolled')->exists());
        $this->assertSame('enrolled', $a->fresh()->status);
        // El aspirante ya es estudiante: no puede pre-inscribirse otra vez.
        $this->app['auth']->forgetGuards();
        $this->postJson($base, [...$form, 'document_number' => '1100223344'])->assertUnprocessable();
    }

    public function test_access_is_limited(): void
    {
        Sanctum::actingAs($this->makeUser(RoleName::Teacher));
        $this->getJson('/api/v1/admissions/overview')->assertForbidden();
        $this->getJson('/api/v1/admissions/applicants')->assertForbidden();
        $this->getJson('/api/v1/admissions/family')->assertForbidden();
        Sanctum::actingAs($this->makeUser(RoleName::Guardian));
        $this->getJson('/api/v1/admissions/overview')->assertForbidden();
        $this->getJson('/api/v1/admissions/family')->assertOk();
        Sanctum::actingAs($this->coordinator);
        $this->putJson('/api/v1/admissions/requirements', ['items' => [['name' => 'Registro civil', 'is_required' => true, 'level_ids' => [$this->level(6)->id]]]])
            ->assertOk()->assertJsonCount(1, 'data');
        $this->assertSame(1, AdmissionRequirement::where('institution_id', $this->institution->id)->count());
    }
}
