<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AcademicGroup;
use App\Models\Assessment;
use App\Models\AuditLog;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Person;
use App\Models\Student;
use App\Models\StudentObservation;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class StudentsTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private AcademicGroup $g601;

    private AcademicGroup $g602;

    private SubjectOffering $mat601;

    private Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
        $this->g601 = $this->makeGroup('601');
        $this->g602 = $this->makeGroup('602');
        $this->mat601 = $this->makeOffering($this->g601, 'MAT');
        $this->makeOffering($this->g601, 'CNA');
        $this->makeOffering($this->g602, 'MAT');
        $this->teacher = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->mat601, $this->teacher);
    }

    private function payload(array $over = []): array
    {
        $guardians = array_key_exists('guardians', $over) ? $over['guardians'] : null;
        unset($over['guardians']);
        $base = array_replace_recursive([
            'person' => ['document_type' => 'TI', 'document_number' => '1.098.765.432', 'first_name' => 'Valentina', 'last_name' => 'Ríos', 'second_last_name' => 'Gómez', 'birth_date' => '2014-03-10', 'sex' => 'F', 'address' => 'Calle 10 # 5-20'],
            'admission_date' => '2026-01-19',
            'academic_group_id' => $this->g601->id,
            'guardians' => [[
                'person' => ['document_type' => 'CC', 'document_number' => '43123456', 'first_name' => 'Marta', 'last_name' => 'Gómez', 'mobile' => '3001234567'],
                'relationship' => 'madre', 'lives_with_student' => true,
            ]],
        ], $over);
        if ($guardians !== null) {
            $base['guardians'] = $guardians;
        }

        return $base;
    }

    private function create(array $over = []): Student
    {
        $this->actingAsRole(RoleName::AcademicSecretary);
        $id = $this->postJson('/api/v1/students', $this->payload($over))->assertCreated()->json('data.id');

        return Student::findOrFail($id);
    }

    private function teacherUser(?Teacher $t = null): User
    {
        $u = $this->makeUser(RoleName::Teacher, ['person_id' => ($t ?? $this->teacher)->person_id]);
        Sanctum::actingAs($u);

        return $u;
    }

    public function test_secretary_registers_student_with_guardian_and_enrollment(): void
    {
        $this->actingAsRole(RoleName::AcademicSecretary);
        $res = $this->postJson('/api/v1/students', $this->payload())->assertCreated()
            ->assertJsonPath('data.person.document_number', '1098765432')
            ->assertJsonPath('data.enrollment.group.code', '601')
            ->assertJsonPath('data.guardians.0.relationship_label', 'Madre')
            ->assertJsonPath('data.guardians.0.is_primary', true);

        $this->assertMatchesRegularExpression('/^\d{8}$/', $res->json('data.student_code'));
        $enrollment = Enrollment::firstOrFail();
        $this->assertSame(2, StudentSubjectEnrollment::where('enrollment_id', $enrollment->id)->where('status', 'active')->count());
        $this->assertTrue(AuditLog::where('event', 'student.created')->exists());
        $this->assertTrue(AuditLog::where('event', 'enrollment.created')->exists());

        $this->postJson('/api/v1/students', $this->payload())->assertStatus(422)
            ->assertJsonFragment(['person.document_number' => ['Ya existe una persona registrada con este documento.']]);
    }

    public function test_sensitive_profile_is_encrypted_and_only_for_authorized_roles(): void
    {
        $student = $this->create(['profile' => ['blood_type' => 'O+', 'allergies' => 'Penicilina', 'socioeconomic_stratum' => 2, 'has_disability' => false]]);

        $this->assertNotSame('Penicilina', DB::table('student_profiles')->value('allergies'));
        $this->getJson("/api/v1/students/{$student->id}")->assertOk()->assertJsonPath('data.profile.allergies', 'Penicilina');

        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->getJson("/api/v1/students/{$student->id}")->assertOk()->assertJsonPath('data.profile.blood_type', 'O+');

        $this->teacherUser();
        $data = $this->getJson("/api/v1/students/{$student->id}")->assertOk()->json('data');
        $this->assertArrayNotHasKey('profile', $data);
        $this->assertNull($data['person']['address']);
        $this->assertSame('3001234567', $data['guardians'][0]['person']['mobile']); // el docente puede llamar a la familia
        $this->assertNull($data['guardians'][0]['person']['document_number']);
        $this->putJson("/api/v1/students/{$student->id}", ['profile' => ['allergies' => 'x']])->assertStatus(403);
    }

    public function test_teacher_only_sees_students_of_own_groups(): void
    {
        $mine = $this->create();
        $other = $this->create(['person' => ['document_number' => '222', 'first_name' => 'Samuel'], 'academic_group_id' => $this->g602->id, 'guardians' => []]);

        $this->teacherUser();
        $ids = array_column($this->getJson('/api/v1/students')->assertOk()->json('data'), 'id');
        $this->assertSame([$mine->id], $ids);
        $this->getJson("/api/v1/students/{$other->id}")->assertStatus(403);
        $this->postJson('/api/v1/students', $this->payload(['person' => ['document_number' => '333']]))->assertStatus(403);

        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->assertCount(2, $this->getJson('/api/v1/students?filter[enrollment]=enrolled')->json('data'));
        $this->assertSame([$other->id], array_column($this->getJson("/api/v1/students?filter[group_id]={$this->g602->id}")->json('data'), 'id'));
        $this->assertSame([$mine->id], array_column($this->getJson('/api/v1/students?search=valentina rios')->json('data'), 'id'));
    }

    public function test_transfer_keeps_previous_grades_and_moves_subjects(): void
    {
        $student = $this->create();
        $enrollment = Enrollment::firstOrFail();
        $sse = StudentSubjectEnrollment::where('subject_offering_id', $this->mat601->id)->firstOrFail();
        $a = Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->mat601->id, 'assessment_period_id' => $this->corte(1)->id, 'title' => 'Quiz', 'weight' => 50]);
        Grade::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $sse->id, 'score' => 4.2]);

        $this->postJson("/api/v1/students/{$student->id}/enrollments/{$enrollment->id}/transfer", ['academic_group_id' => $this->g601->id, 'reason' => 'Cambio'])
            ->assertStatus(422)->assertJsonPath('code', 'same_group');
        $this->postJson("/api/v1/students/{$student->id}/enrollments/{$enrollment->id}/transfer", ['academic_group_id' => $this->g602->id, 'reason' => 'Cambio de jornada'])
            ->assertOk()->assertJsonPath('data.enrollment.group.code', '602');

        $this->assertSame('transferred', $sse->fresh()->status);
        $this->assertSame(4.2, Grade::first()->score);
        $this->assertSame(1, StudentSubjectEnrollment::where('enrollment_id', $enrollment->id)->where('status', 'active')->count());
        $timeline = $this->getJson("/api/v1/students/{$student->id}/timeline")->assertOk()->json('data');
        $this->assertContains('Traslado del grupo 601 al 602', array_column($timeline, 'title'));
    }

    public function test_withdrawal_removes_student_from_gradebooks_and_blocks_inactivation_while_enrolled(): void
    {
        $student = $this->create();
        $enrollment = Enrollment::firstOrFail();

        $this->patchJson("/api/v1/students/{$student->id}/status", ['status' => 'inactive'])->assertStatus(422)->assertJsonPath('code', 'student_enrolled');
        $this->postJson("/api/v1/students/{$student->id}/enrollments/{$enrollment->id}/withdraw", ['withdrawn_at' => now()->toDateString(), 'reason' => 'Cambio de ciudad'])
            ->assertOk()->assertJsonPath('data.status', 'withdrawn')->assertJsonPath('data.enrollment.status', 'withdrawn');
        $this->assertSame(0, StudentSubjectEnrollment::where('status', 'active')->count());

        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->assertCount(0, $this->getJson("/api/v1/gradebook/offerings/{$this->mat601->id}")->assertOk()->json('data.students'));

        // Puede volver a matricularse en el mismo periodo.
        $this->actingAsRole(RoleName::AcademicSecretary);
        $this->postJson("/api/v1/students/{$student->id}/enrollments", ['academic_group_id' => $this->g601->id])->assertOk()
            ->assertJsonPath('data.status', 'active')->assertJsonPath('data.enrollment.status', 'enrolled');
        $this->postJson("/api/v1/students/{$student->id}/enrollments", ['academic_group_id' => $this->g602->id])->assertStatus(422)->assertJsonPath('code', 'already_enrolled');
    }

    public function test_group_capacity_is_enforced(): void
    {
        $this->g601->forceFill(['capacity' => 1])->save();
        $this->create();
        $this->postJson('/api/v1/students', $this->payload(['person' => ['document_number' => '999'], 'guardians' => []]))
            ->assertStatus(422)->assertJsonPath('code', 'group_full');
        $this->assertSame(1, Student::count()); // todo o nada
    }

    public function test_subjects_added_later_enroll_existing_students(): void
    {
        $this->create();
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $this->postJson("/api/v1/groups/{$this->g601->id}/subjects", ['subjects' => [['subject_id' => $this->subject('ING')->id]]])->assertSuccessful();
        $this->assertSame(3, StudentSubjectEnrollment::where('status', 'active')->count());
    }

    public function test_guardians_are_shared_between_siblings_and_one_is_always_primary(): void
    {
        $first = $this->create();
        $second = $this->create(['person' => ['document_number' => '555', 'first_name' => 'Tomás']]);
        $this->assertSame(1, Guardian::count());
        $this->assertSame('Tomás Ríos Gómez', $this->getJson("/api/v1/students/{$first->id}")->json('data.guardians.0.siblings.0.full_name'));

        $this->getJson('/api/v1/students/guardian-lookup?document_type=CC&document_number=43.123.456')->assertOk()->assertJsonPath('data.first_name', 'Marta');

        $father = ['person' => ['document_type' => 'CC', 'document_number' => '80111222', 'first_name' => 'Jorge', 'last_name' => 'Ríos', 'mobile' => '3109876543'], 'relationship' => 'padre', 'is_primary' => true];
        $this->postJson("/api/v1/students/{$first->id}/guardians", $father)->assertOk()->assertJsonPath('data.guardians.0.full_name', 'Jorge Ríos');
        $this->postJson("/api/v1/students/{$first->id}/guardians", $father)->assertStatus(422)->assertJsonPath('code', 'guardian_already_linked');

        $jorge = Guardian::whereHas('person', fn ($p) => $p->where('document_number', '80111222'))->firstOrFail();
        $this->deleteJson("/api/v1/students/{$first->id}/guardians/{$jorge->id}")->assertOk()
            ->assertJsonPath('data.guardians.0.full_name', 'Marta Gómez')->assertJsonPath('data.guardians.0.is_primary', true);

        $own = $first->person;
        $this->postJson("/api/v1/students/{$first->id}/guardians", ['person' => ['document_type' => 'TI', 'document_number' => $own->document_number, 'first_name' => 'X', 'last_name' => 'Y', 'mobile' => '1'], 'relationship' => 'otro'])
            ->assertStatus(422)->assertJsonPath('code', 'guardian_is_student');
        $this->assertNotNull($second);
    }

    public function test_observer_rules_confidentiality_and_edit_window(): void
    {
        $student = $this->create();
        $author = $this->teacherUser();
        $this->postJson("/api/v1/students/{$student->id}/observations", ['type' => 'convivencia', 'observed_on' => now()->toDateString(), 'description' => 'Discusión con un compañero en el descanso.', 'is_confidential' => true])
            ->assertCreated()->assertJsonPath('data.can_update', true);
        $this->postJson("/api/v1/students/{$student->id}/observations", ['type' => 'positiva', 'observed_on' => now()->toDateString(), 'description' => 'Excelente exposición de fracciones.'])->assertCreated();
        $confidential = StudentObservation::where('is_confidential', true)->firstOrFail();

        // Otro docente del grupo no ve la confidencial.
        $other = $this->makeTeacher(['CNA']);
        $this->assignDirectly(SubjectOffering::where('academic_group_id', $this->g601->id)->whereHas('subject', fn ($q) => $q->where('code', 'CNA'))->firstOrFail(), $other);
        $this->teacherUser($other);
        $this->assertSame(['positiva'], array_column($this->getJson("/api/v1/students/{$student->id}/observations")->assertOk()->json('data'), 'type'));
        $this->putJson("/api/v1/students/{$student->id}/observations/{$confidential->id}", ['description' => 'Cambio no autorizado del texto'])->assertStatus(403);

        // Un docente sin el estudiante no anota.
        $this->teacherUser($this->makeTeacher(['MAT']));
        $this->postJson("/api/v1/students/{$student->id}/observations", ['type' => 'general', 'observed_on' => now()->toDateString(), 'description' => 'Observación de alguien ajeno.'])->assertStatus(403);

        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->assertCount(2, $this->getJson("/api/v1/students/{$student->id}/observations")->json('data'));

        // El autor corrige dentro de 48 horas; después ya no.
        Sanctum::actingAs($author);
        $this->putJson("/api/v1/students/{$student->id}/observations/{$confidential->id}", ['actions_taken' => 'Diálogo y compromiso verbal.'])->assertOk();
        $this->travel(3)->days();
        $this->putJson("/api/v1/students/{$student->id}/observations/{$confidential->id}", ['actions_taken' => 'Cambio tardío del texto'])->assertStatus(403);
    }

    public function test_guardian_account_sees_only_own_child_and_published_grades(): void
    {
        $student = $this->create();
        $this->create(['person' => ['document_number' => '777'], 'guardians' => []]);
        $sse = StudentSubjectEnrollment::where('subject_offering_id', $this->mat601->id)->where('enrollment_id', $student->enrollments()->value('id'))->firstOrFail();
        foreach ([1, 2] as $c) {
            $a = Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->mat601->id, 'assessment_period_id' => $this->corte($c)->id, 'title' => 'Eval', 'weight' => 100]);
            Grade::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $sse->id, 'score' => $c === 1 ? 3.5 : 4.5]);
        }
        $this->corte(1)->forceFill(['status' => 'closed'])->save();

        $mother = Person::where('document_number', '43123456')->firstOrFail();
        Sanctum::actingAs($this->makeUser(RoleName::Guardian, ['person_id' => $mother->id]));
        $this->assertSame([$student->id], array_column($this->getJson('/api/v1/students')->assertOk()->json('data'), 'id'));
        $report = $this->getJson("/api/v1/students/{$student->id}/grades")->assertOk()->json('data.report');
        $mat = collect($report['subjects'])->firstWhere('subject.code', 'MAT');
        $this->assertTrue($report['published_only']);
        $this->assertSame([3.5, null], array_column(array_slice($mat['periods'], 0, 2), 'score'));
        $this->getJson("/api/v1/students/{$student->id}")->assertOk()->assertJsonPath('data.person.address', 'Calle 10 # 5-20');

        $this->actingAsRole(RoleName::AcademicCoordinator);
        $mat = collect($this->getJson("/api/v1/students/{$student->id}/grades")->json('data.report.subjects'))->firstWhere('subject.code', 'MAT');
        $this->assertSame([3.5, 4.5], array_column(array_slice($mat['periods'], 0, 2), 'score'));
    }

    public function test_csv_import_validates_everything_before_creating(): void
    {
        $this->actingAsRole(RoleName::AcademicSecretary);
        $header = "tipo_documento;número_documento;primer_nombre;primer_apellido;segundo_apellido;fecha_nacimiento;sexo;grupo;acudiente_tipo_documento;acudiente_documento;acudiente_nombres;acudiente_apellidos;acudiente_parentesco;acudiente_celular\n";
        $bad = "\xEF\xBB\xBF".$header
            ."TI;1001;Ana;Pérez;Luna;05/04/2014;F;601;CC;5001;Rosa;Luna;Madre;3001112233\n"
            ."XX;1002;Luis;Mora;;2014-02-30;M;999;;;;;;\n"
            ."TI;1001;Ana;Repetida;;;F;601;;;;;;\n";
        $file = fn ($c) => UploadedFile::fake()->createWithContent('estudiantes.csv', $c);

        $res = $this->post('/api/v1/students/import', ['file' => $file($bad), 'dry_run' => '0'], ['Accept' => 'application/json'])->assertStatus(422)->json('data');
        $this->assertSame(3, $res['total']);
        $this->assertSame(0, $res['created']);
        $cols = collect($res['errors'])->map(fn ($e) => $e['row'].':'.$e['column'])->all();
        $this->assertContains('3:tipo_documento', $cols);
        $this->assertContains('3:fecha_nacimiento', $cols);
        $this->assertContains('3:grupo', $cols);
        $this->assertContains('4:numero_documento', $cols);
        $this->assertSame(0, Student::count());

        $good = $header."TI;1001;Ana;Pérez;Luna;05/04/2014;F;601;CC;5001;Rosa;Luna;Madre;3001112233\nRC;1003;Sofía;Pérez;Luna;2016-08-01;F;601;CC;5001;Rosa;Luna;madre;3001112233\n";
        $this->post('/api/v1/students/import', ['file' => $file($good), 'dry_run' => '1'], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.valid', 2)->assertJsonPath('data.created', 0);
        $this->post('/api/v1/students/import', ['file' => $file($good), 'dry_run' => '0'], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.created', 2);

        $this->assertSame(2, Enrollment::where('academic_group_id', $this->g601->id)->count());
        $this->assertSame(1, Guardian::count()); // hermanas con la misma madre
        $this->assertSame('2014-04-05', Student::first()->person->birth_date->toDateString());
    }

    public function test_teacher_cannot_import_and_other_institution_is_isolated(): void
    {
        $student = $this->create();
        $this->teacherUser();
        $this->post('/api/v1/students/import', ['file' => UploadedFile::fake()->createWithContent('a.csv', "x\n")], ['Accept' => 'application/json'])->assertStatus(403);

        $this->actingAsRole(RoleName::AcademicSecretary, ['institution_id' => Institution::factory()->create()->id]);
        $this->getJson("/api/v1/students/{$student->id}")->assertStatus(403);
        $this->assertCount(0, $this->getJson('/api/v1/students')->json('data'));
    }
}
