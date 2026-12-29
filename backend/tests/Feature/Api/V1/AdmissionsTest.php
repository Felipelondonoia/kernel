<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Mail\AdmissionMail;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\AdmissionInvitation;
use App\Models\AdmissionRequirement;
use App\Models\Applicant;
use App\Models\ApplicantPayment;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\FeeConcept;
use App\Models\FeeSchedule;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\Person;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\AdmissionRequirementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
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

    public function test_admission_route_from_invitation_to_enrollment(): void
    {
        Mail::fake();
        AcademicGroup::create([...$this->group->only(['institution_id', 'academic_level_id', 'campus_id', 'shift_id']), 'academic_period_id' => $this->next->id,
            'code' => '601', 'name' => 'Sexto A', 'capacity' => 30, 'is_active' => true]);
        $concept = FeeConcept::create(['institution_id' => $this->institution->id, 'code' => 'MAT', 'name' => 'Matrícula', 'kind' => 'enrollment', 'is_optional' => false, 'late_fee' => false, 'sort' => 1, 'is_active' => true]);
        FeeSchedule::create(['institution_id' => $this->institution->id, 'academic_period_id' => $this->next->id, 'fee_concept_id' => $concept->id,
            'academic_level_id' => null, 'amount' => 500000, 'installments' => 1, 'first_due_on' => $this->next->starts_on->toDateString()]);
        $counselor = $this->makeUser(RoleName::SchoolCounselor);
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
        $this->putJson('/api/v1/admissions/settings', ['open' => true, 'payment_instructions' => 'Consigne en la cuenta de ahorros 000-00000-00.'])->assertOk()->assertJsonPath('data.access', 'invitation');
        $this->app['auth']->forgetGuards();

        // Solo con invitación: sin enlace no se puede inscribir.
        $opts = $this->getJson($base)->assertOk()->json('data');
        $this->assertFalse($opts['open']);
        $this->assertTrue($opts['needs_invitation']);
        $this->postJson($base, $form)->assertUnprocessable()->assertJsonPath('code', 'invitation_required');

        // 0. Secretaría envía el enlace por correo.
        Sanctum::actingAs($this->secretary);
        $inv = $this->postJson('/api/v1/admissions/invitations', ['guardian_name' => 'Luz Prueba', 'email' => 'Luz.Prueba@familia.test'])->assertCreated()->json('data');
        $this->assertTrue($inv['mail_sent']);
        Mail::assertSent(AdmissionMail::class, fn ($m) => $m->hasTo('luz.prueba@familia.test') && str_contains((string) $m->actionUrl, '/inscripciones/DEMO?invitacion='));
        parse_str((string) parse_url($inv['url'], PHP_URL_QUERY), $q);
        $token = $q['invitacion'];
        $this->assertSame(1, AdmissionInvitation::count());
        $this->assertNotSame($token, AdmissionInvitation::first()->token_hash);
        $this->app['auth']->forgetGuards();

        $opts = $this->getJson("{$base}?invitacion={$token}")->assertOk()->json('data');
        $this->assertTrue($opts['open']);
        $this->assertSame('luz.prueba@familia.test', $opts['invitation']['email']);
        $this->assertSame([['id' => $this->level(6)->id, 'name' => 'Sexto', 'has_seats' => true]], $opts['levels']);
        $this->postJson($base, [...$form, 'invitation' => $token, 'consent' => false])->assertUnprocessable()->assertJsonValidationErrors('consent');
        $res = $this->postJson($base, [...$form, 'invitation' => $token])->assertCreated()->json('data');
        $this->assertTrue($res['mail_sent']);
        Mail::assertSent(AdmissionMail::class, fn ($m) => $m->title === 'Pre-inscripción recibida' && str_contains((string) $m->actionUrl, $res['token']));
        // El enlace sirve una sola vez.
        $this->postJson($base, [...$form, 'document_number' => '999', 'invitation' => $token])->assertUnprocessable()->assertJsonPath('code', 'invitation_required');
        $this->assertNotNull(AdmissionInvitation::first()->used_at);
        Sanctum::actingAs($this->secretary);
        $this->getJson('/api/v1/admissions/invitations')->assertOk()->assertJsonPath('data.0.state', 'used')->assertJsonPath('data.0.applicant.name', 'Ana Prueba');
        $this->app['auth']->forgetGuards();

        $this->getJson("{$base}/{$res['code']}?token=wrong")->assertNotFound();
        $track = $this->getJson("{$base}/{$res['code']}?token={$res['token']}")->assertOk()->json('data');
        $this->assertSame('submitted', $track['status']);
        $this->assertNull($track['payment']);
        $required = collect($track['documents'])->where('required', true);
        $this->postJson("{$base}/{$res['code']}/documents", ['token' => $res['token'], 'requirement_id' => $required->first()['id'], 'file' => UploadedFile::fake()->create('virus.exe', 10)])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        foreach ($required as $r) {
            $this->post("{$base}/{$res['code']}/documents", ['token' => $res['token'], 'requirement_id' => $r['id'], 'file' => UploadedFile::fake()->create('doc.pdf', 50, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();
        }
        $a = Applicant::where('code', $res['code'])->firstOrFail();

        // 1. Secretaría recibe los documentos y agenda las dos citas.
        Sanctum::actingAs($this->secretary);
        $this->assertTrue(UserNotification::where('user_id', $this->secretary->id)->where('type', 'admission')->exists());
        $show = $this->getJson("/api/v1/admissions/applicants/{$a->id}")->assertOk()->json('data');
        $this->assertTrue($show['invited']);
        $this->assertContains($counselor->id, collect($show['staff']['psychology'])->pluck('id'));
        $this->assertNotContains($this->secretary->id, collect($show['staff']['psychology'])->pluck('id'));
        $docs = collect($show['documents'])->pluck('document')->filter();
        $first = $docs->first();
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/documents/{$first['id']}/review", ['status' => 'rejected'])->assertUnprocessable();
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/documents/{$first['id']}/review", ['status' => 'rejected', 'comment' => 'Borroso'])->assertOk();
        foreach ($docs as $d) {
            $this->postJson("/api/v1/admissions/applicants/{$a->id}/documents/{$d['id']}/review", ['status' => 'approved'])->assertOk();
        }
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/decision", ['decision' => 'admitted'])->assertForbidden();
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/interview", ['answers' => [], 'concept' => 'favorable'])->assertForbidden();
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/appointments", [
            'interview_at' => now()->addDays(2)->setTime(8, 0)->toDateTimeString(), 'interview_place' => 'Psicología', 'interviewer_id' => $counselor->id,
            'coord_at' => now()->addDays(3)->setTime(9, 0)->toDateTimeString(), 'coord_place' => 'Coordinación', 'coordinator_id' => $this->coordinator->id,
        ])->assertOk()->assertJsonPath('data.status', 'in_process')->assertJsonPath('data.interview.test', null)->assertJsonPath('data.interview.concept', null);
        Mail::assertSent(AdmissionMail::class, fn ($m) => $m->title === 'Citas del proceso de admisión');

        // Coordinación no admite sin la ruta completa.
        Sanctum::actingAs($this->coordinator);
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/decision", ['decision' => 'admitted'])->assertUnprocessable()->assertJsonPath('code', 'route_incomplete');
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/validation", ['result' => 'approved', 'commitments' => []])->assertUnprocessable()->assertJsonPath('code', 'interview_missing');

        // 2. Psicología registra el test de la entrevista.
        Sanctum::actingAs($counselor);
        $template = $this->getJson("/api/v1/admissions/applicants/{$a->id}")->assertOk()->json('data.interview.template');
        $answers = collect($template)->mapWithKeys(fn ($q) => [$q['key'] => $q['type'] === 'scale' ? 4 : 'Respuesta reservada de psicología'])->all();
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/interview", ['answers' => array_slice($answers, 0, 3, true), 'concept' => 'favorable'])
            ->assertUnprocessable()->assertJsonPath('code', 'test_incomplete');
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/interview", ['answers' => $answers, 'concept' => 'favorable_with_notes'])
            ->assertUnprocessable()->assertJsonPath('code', 'recommendations_required');
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/interview", ['answers' => $answers, 'concept' => 'favorable_with_notes', 'recommendations' => 'Acompañar la adaptación', 'notes' => 'Nota privada'])
            ->assertOk()->assertJsonPath('data.interview.concept', 'favorable_with_notes');

        // 3. Coordinación valida y fija compromisos; ve el concepto, no el test.
        Sanctum::actingAs($this->coordinator);
        $show = $this->getJson("/api/v1/admissions/applicants/{$a->id}")->assertOk()->json('data');
        $this->assertNull($show['interview']['test']);
        $this->assertNull($show['interview']['notes']);
        $this->assertSame('Acompañar la adaptación', $show['interview']['recommendations']);
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/validation", ['result' => 'with_commitments', 'commitments' => ['']])
            ->assertUnprocessable()->assertJsonPath('code', 'commitments_required');
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/validation", ['result' => 'with_commitments', 'commitments' => ['Asistir a la escuela de padres', 'Nivelación en matemáticas'], 'accepted' => false])->assertOk();
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/decision", ['decision' => 'admitted'])->assertUnprocessable()->assertJsonPath('code', 'route_incomplete');
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/validation", ['result' => 'with_commitments', 'commitments' => ['Asistir a la escuela de padres', 'Nivelación en matemáticas'], 'accepted' => true])->assertOk();

        // 4. Coordinación cambia el estado: admitido (y puede volver a «en proceso»).
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/decision", ['decision' => 'admitted'])->assertOk()->assertJsonPath('data.status', 'admitted');
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/decision", ['decision' => 'in_process'])->assertOk()->assertJsonPath('data.status', 'in_process');
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/decision", ['decision' => 'admitted'])->assertOk();
        Mail::assertSent(AdmissionMail::class, fn ($m) => $m->title === 'Aspirante admitido' && str_contains(implode(' ', $m->lines), '500.000'));
        $group = AcademicGroup::where('academic_period_id', $this->next->id)->where('code', '601')->first();
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/enroll", ['group_id' => $group->id])->assertUnprocessable()->assertJsonPath('code', 'payment_pending');

        // La familia ve compromisos y el pago; nunca el test ni las notas.
        $this->app['auth']->forgetGuards();
        $pub = $this->getJson("{$base}/{$res['code']}?token={$res['token']}")->assertOk()->json('data');
        $this->assertSame('admitted', $pub['status']);
        $this->assertSame(500000, $pub['payment']['expected']);
        $this->assertTrue($pub['payment']['can_upload']);
        $this->assertStringContainsString('000-00000-00', $pub['payment']['instructions']);
        $this->assertSame(['Asistir a la escuela de padres', 'Nivelación en matemáticas'], $pub['commitments']['items']);
        $this->assertNotNull($pub['appointments']['psychology']);
        $json = json_encode($pub);
        $this->assertStringNotContainsString('reservada', $json);
        $this->assertStringNotContainsString('privada', $json);
        $this->assertStringNotContainsString('adaptación', $json);

        // 5. La familia sube los soportes y secretaría los verifica.
        $pay = fn (int $amount) => $this->post("{$base}/{$res['code']}/payments", ['token' => $res['token'], 'amount' => $amount, 'paid_on' => now()->toDateString(),
            'reference' => 'TRX-'.$amount, 'file' => UploadedFile::fake()->create('soporte.pdf', 40, 'application/pdf')], ['Accept' => 'application/json']);
        $pay(300000)->assertOk();
        $pay(100000)->assertOk();
        Sanctum::actingAs($this->secretary);
        $supports = collect($this->getJson("/api/v1/admissions/applicants/{$a->id}")->json('data.payment.supports'));
        $this->get("/api/v1/admissions/applicants/{$a->id}/payments/{$supports[0]['id']}")->assertOk();
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/payments/{$supports[0]['id']}/review", ['status' => 'verified'])->assertOk()->assertJsonPath('data.payment.complete', false);
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/payments/{$supports[1]['id']}/review", ['status' => 'rejected'])->assertUnprocessable();
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/payments/{$supports[1]['id']}/review", ['status' => 'rejected', 'comment' => 'No coincide el valor'])->assertOk();
        Mail::assertSent(AdmissionMail::class, fn ($m) => $m->title === 'Soporte de pago rechazado');
        $this->app['auth']->forgetGuards();
        $pay(200000)->assertOk();
        Sanctum::actingAs($this->secretary);
        $third = collect($this->getJson("/api/v1/admissions/applicants/{$a->id}")->json('data.payment.supports'))->firstWhere('status', 'pending');
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/payments/{$third['id']}/review", ['status' => 'verified'])->assertOk()->assertJsonPath('data.payment.complete', true);
        $this->app['auth']->forgetGuards();
        $pay(1000)->assertUnprocessable()->assertJsonPath('code', 'payment_closed');

        // Matricula coordinación (secretaría no); los pagos verificados quedan en Finanzas.
        Sanctum::actingAs($this->secretary);
        $this->postJson("/api/v1/admissions/applicants/{$a->id}/enroll", ['group_id' => $group->id])->assertForbidden();
        Sanctum::actingAs($this->coordinator);
        $enrolled = $this->postJson("/api/v1/admissions/applicants/{$a->id}/enroll", ['group_id' => $group->id])->assertOk()->json('data');
        $this->assertSame('luz.prueba@familia.test', $enrolled['account']['email']);
        $this->assertNotEmpty($enrolled['account']['temporary_password']);
        $account = User::where('email', 'luz.prueba@familia.test')->first();
        $this->assertTrue($account->must_change_password);
        $this->assertTrue($account->hasRole(RoleName::Guardian->value));
        $this->assertTrue(Enrollment::where('academic_group_id', $group->id)->where('status', 'enrolled')->exists());
        $this->assertSame('enrolled', $a->fresh()->status);
        $studentId = $a->fresh()->student_id;
        $this->assertSame(500000, (int) Payment::where('student_id', $studentId)->sum('amount'));
        $this->assertSame('paid', Charge::where('student_id', $studentId)->where('fee_concept_id', $concept->id)->value('status'));
        $this->assertSame(2, ApplicantPayment::whereNotNull('finance_payment_id')->count());
        // El aspirante ya es estudiante: no puede pre-inscribirse otra vez.
        $this->app['auth']->forgetGuards();
        $this->postJson($base, $form)->assertUnprocessable();
    }

    public function test_open_access_and_resend_invitation(): void
    {
        Mail::fake();
        AcademicGroup::create([...$this->group->only(['institution_id', 'academic_level_id', 'campus_id', 'shift_id']), 'academic_period_id' => $this->next->id,
            'code' => '601', 'name' => 'Sexto A', 'capacity' => 30, 'is_active' => true]);
        Sanctum::actingAs($this->coordinator);
        $this->putJson('/api/v1/admissions/settings', ['open' => true, 'access' => 'open'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/admissions/DEMO')->assertOk()->assertJsonPath('data.open', true)->assertJsonPath('data.needs_invitation', false);

        Sanctum::actingAs($this->secretary);
        $first = $this->postJson('/api/v1/admissions/invitations', ['guardian_name' => 'Pedro', 'email' => 'pedro@familia.test', 'academic_level_id' => $this->level(6)->id])->assertCreated()->json('data');
        $again = $this->postJson("/api/v1/admissions/invitations/{$first['invitation']['id']}/resend")->assertOk()->json('data');
        $this->assertNotSame($first['url'], $again['url']);
        $this->assertSame(2, $again['invitation']['sent_count']);
        $this->assertCount(1, $this->getJson('/api/v1/admissions/invitations')->assertOk()->json('data'));
        // El enlace anterior deja de servir.
        parse_str((string) parse_url($first['url'], PHP_URL_QUERY), $q);
        $this->app['auth']->forgetGuards();
        $this->assertNull($this->getJson('/api/v1/public/admissions/DEMO?invitacion='.$q['invitacion'])->json('data.invitation'));
        Sanctum::actingAs($this->makeUser(RoleName::Teacher));
        $this->getJson('/api/v1/admissions/invitations')->assertForbidden();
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
