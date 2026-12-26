<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AcademicGroup;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\IssuedDocument;
use App\Models\Person;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class DocumentsTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private AcademicGroup $group;

    private SubjectOffering $mat;

    /** @var list<StudentSubjectEnrollment> */
    private array $sses;

    /** @var list<Student> */
    private array $students;

    private Teacher $director;

    private User $directorUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
        $this->group = $this->makeGroup();
        $this->mat = $this->makeOffering($this->group, 'MAT');
        $this->director = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->mat, $this->director);
        $this->group->update(['homeroom_teacher_id' => $this->director->id]);
        $this->sses = $this->enrollStudents($this->group, 3, $this->mat);
        $this->students = array_map(fn ($sse) => StudentSubjectEnrollment::with('enrollment.student')->find($sse->id)->enrollment->student, $this->sses);
        $this->directorUser = $this->makeUser(RoleName::Teacher, ['person_id' => $this->director->person_id]);

        $a = Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->mat->id,
            'assessment_period_id' => $this->corte(1)->id, 'title' => 'Examen', 'weight' => 100]);
        foreach ($this->sses as $i => $sse) {
            Grade::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $sse->id, 'score' => [4.5, 2.8, 3.6][$i]]);
        }
    }

    private function closeCorte(int $n = 1): void
    {
        $this->corte($n)->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
    }

    private function enrollmentId(int $i): int
    {
        return $this->sses[$i]->enrollment_id;
    }

    private function guardianOf(Student $student): User
    {
        $person = Person::factory()->create(['institution_id' => $this->institution->id, 'document_type' => 'CC']);
        $g = Guardian::create(['institution_id' => $this->institution->id, 'person_id' => $person->id]);
        $student->guardians()->attach($g->id, ['relationship' => 'madre', 'is_primary' => true]);

        return $this->makeUser(RoleName::Guardian, ['person_id' => $person->id]);
    }

    public function test_director_writes_comments_only_for_their_group(): void
    {
        Sanctum::actingAs($this->directorUser);
        $this->getJson('/api/v1/documents/options')->assertOk()->assertJsonCount(1, 'data.groups')->assertJsonPath('data.groups.0.id', $this->group->id);
        $this->putJson('/api/v1/documents/report-cards/comments', ['enrollment_id' => $this->enrollmentId(0), 'assessment_period_id' => $this->corte(1)->id,
            'comment' => 'Excelente compromiso con sus tareas.'])->assertOk();
        $status = $this->getJson("/api/v1/documents/report-cards?group_id={$this->group->id}&assessment_period_id={$this->corte(1)->id}")->assertOk()
            ->assertJsonCount(3, 'data.students')
            ->assertJsonPath('data.permissions.comment', true)
            ->assertJsonPath('data.permissions.issue', false);
        $this->assertSame('Excelente compromiso con sus tareas.', collect($status->json('data.students'))->firstWhere('enrollment_id', $this->enrollmentId(0))['comment']);
        $this->assertStringNotContainsString('Excelente', DB::table('report_card_comments')->value('comment'));

        // No puede emitir ni escribir en otro grupo.
        $this->postJson('/api/v1/documents/report-cards', ['group_id' => $this->group->id, 'assessment_period_id' => $this->corte(1)->id])->assertForbidden();
        $other = $this->makeGroup('602');
        $otherSse = $this->enrollStudents($other, 1, $this->makeOffering($other, 'MAT'))[0];
        $this->putJson('/api/v1/documents/report-cards/comments', ['enrollment_id' => $otherSse->enrollment_id, 'assessment_period_id' => $this->corte(1)->id, 'comment' => 'Texto'])
            ->assertForbidden();
        Sanctum::actingAs($this->makeUser(RoleName::Teacher));
        $this->getJson("/api/v1/documents/report-cards?group_id={$this->group->id}&assessment_period_id={$this->corte(1)->id}")->assertForbidden();
    }

    public function test_report_cards_require_a_closed_period_and_replace_previous_issues(): void
    {
        $this->actingAsRole(RoleName::AcademicSecretary);
        $body = ['group_id' => $this->group->id, 'assessment_period_id' => $this->corte(1)->id];
        $this->postJson('/api/v1/documents/report-cards', $body)->assertUnprocessable()->assertJsonPath('code', 'period_open');

        $this->closeCorte();
        $res = $this->postJson('/api/v1/documents/report-cards', $body)->assertCreated()->assertJsonPath('data.count', 3)->assertJsonPath('data.numbers.0', 'BOL-'.now()->year.'-000001');
        $first = IssuedDocument::where('enrollment_id', $this->enrollmentId(1))->firstOrFail();
        $this->assertSame(2.8, $first->snapshot['subjects'][0]['score']);
        $this->assertSame('Bajo', $first->snapshot['subjects'][0]['level']);
        $this->assertSame(1, $first->snapshot['failed']);
        $this->assertStringNotContainsString($this->students[1]->person->last_name, DB::table('issued_documents')->where('id', $first->id)->value('snapshot'));

        // Un solo PDF con todo el grupo.
        $pdf = $this->get("/api/v1/documents/batches/{$res->json('data.batch_id')}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringStartsWith('%PDF', $this->get("/api/v1/documents/report-cards/pdf?group_id={$this->group->id}&assessment_period_id={$this->corte(1)->id}")->assertOk()->getContent());

        // Reemisión de un estudiante: el anterior queda anulado y enlazado.
        $this->postJson('/api/v1/documents/report-cards', [...$body, 'student_ids' => [$this->students[1]->id]])->assertCreated()->assertJsonPath('data.count', 1);
        $first->refresh();
        $this->assertNotNull($first->revoked_at);
        $this->assertStringStartsWith('Reemplazado por BOL-', $first->revoke_reason);
        $this->getJson("/api/v1/public/documents/{$first->verification_code}")->assertOk()->assertJsonPath('data.valid', false)->assertJsonPath('data.status', 'revoked');
        $this->assertTrue(AuditLog::where('event', 'documents.report_cards_issued')->exists());
    }

    public function test_preview_marks_document_without_registering_it(): void
    {
        Sanctum::actingAs($this->directorUser);
        $res = $this->get("/api/v1/documents/report-cards/preview?enrollment_id={$this->enrollmentId(0)}&assessment_period_id={$this->corte(1)->id}")->assertOk();
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertSame(0, IssuedDocument::count());
    }

    public function test_certificates_and_public_verification(): void
    {
        $this->actingAsRole(RoleName::AcademicSecretary);
        $student = $this->students[0];
        $con = $this->postJson('/api/v1/documents/certificates', ['student_id' => $student->id, 'type' => 'study_certificate', 'purpose' => 'Caja de compensación'])
            ->assertCreated()->assertJsonPath('data.type', 'study_certificate')->json('data');
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $con['verification_code']);

        $this->postJson('/api/v1/documents/certificates', ['student_id' => $student->id, 'type' => 'grades_certificate'])
            ->assertUnprocessable()->assertJsonPath('code', 'no_closed_periods');
        $this->closeCorte();
        $cer = $this->postJson('/api/v1/documents/certificates', ['student_id' => $student->id, 'type' => 'grades_certificate'])->assertCreated()
            ->assertJsonPath('data.title', 'Certificado parcial de notas — '.$this->period->name)->json('data');
        $this->assertStringStartsWith('%PDF', $this->get("/api/v1/documents/{$cer['id']}/pdf")->assertOk()->getContent());

        // La verificación pública no expone notas ni el documento completo; acepta el código sin guiones y en minúscula.
        auth()->forgetGuards();
        $this->app['auth']->guard('web')->logout();
        $code = strtolower(str_replace('-', '', $con['verification_code']));
        $doc = $student->person->document_number;
        $this->getJson("/api/v1/public/documents/{$code}")->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.number', $con['number'])
            ->assertJsonPath('data.document', $student->person->document_type->value.' ****'.substr($doc, -3))
            ->assertJsonMissingPath('data.subjects');
        $this->getJson('/api/v1/public/documents/AAAA-BBBB-CCCC')->assertNotFound();
    }

    public function test_revocation_requires_permission_and_reason(): void
    {
        $this->actingAsRole(RoleName::AcademicSecretary);
        $id = $this->postJson('/api/v1/documents/certificates', ['student_id' => $this->students[0]->id, 'type' => 'study_certificate'])->json('data.id');
        $this->postJson("/api/v1/documents/{$id}/revoke", ['reason' => 'Error en el documento'])->assertForbidden();
        $this->actingAsRole(RoleName::Rector);
        $this->postJson("/api/v1/documents/{$id}/revoke", ['reason' => 'corto'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/documents/{$id}/revoke", ['reason' => 'Se emitió con el destino equivocado.'])->assertOk()->assertJsonPath('data.status', 'revoked');
        $this->postJson("/api/v1/documents/{$id}/revoke", ['reason' => 'Se emitió con el destino equivocado.'])->assertUnprocessable()->assertJsonPath('code', 'already_revoked');
        $this->getJson('/api/v1/documents?status=revoked')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_guardians_download_only_their_childrens_valid_documents(): void
    {
        $this->closeCorte();
        $mother = $this->guardianOf($this->students[0]);
        $this->actingAsRole(RoleName::AcademicSecretary);
        $this->postJson('/api/v1/documents/report-cards', ['group_id' => $this->group->id, 'assessment_period_id' => $this->corte(1)->id])->assertCreated();
        $mine = IssuedDocument::where('student_id', $this->students[0]->id)->firstOrFail();
        $other = IssuedDocument::where('student_id', $this->students[1]->id)->firstOrFail();

        Sanctum::actingAs($mother);
        $this->getJson("/api/v1/students/{$this->students[0]->id}/documents")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.issued_by', null)->assertJsonPath('data.0.batch_id', null);
        $this->get("/api/v1/documents/{$mine->id}/pdf")->assertOk();
        $this->get("/api/v1/documents/{$other->id}/pdf")->assertForbidden();
        $this->getJson("/api/v1/students/{$this->students[1]->id}/documents")->assertForbidden();
        $this->getJson('/api/v1/documents')->assertForbidden();

        $mine->update(['revoked_at' => now(), 'revoke_reason' => 'Prueba']);
        $this->get("/api/v1/documents/{$mine->id}/pdf")->assertForbidden();
        $this->getJson("/api/v1/students/{$this->students[0]->id}/documents")->assertOk()->assertJsonCount(0, 'data');
    }
}
