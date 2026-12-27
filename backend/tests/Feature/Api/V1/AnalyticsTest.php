<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Assessment;
use App\Models\ClassSession;
use App\Models\Grade;
use App\Models\RiskFollowup;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private SubjectOffering $mat;

    private SubjectOffering $len;

    private User $teacherUser;

    /** @var list<StudentSubjectEnrollment> inscripciones en Matemáticas */
    private array $sses;

    /** @var list<int> */
    private array $students;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
        $group = $this->makeGroup();
        $this->mat = $this->makeOffering($group, 'MAT', 5);
        $this->len = $this->makeOffering($group, 'LEN', 5);
        $teacher = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->mat, $teacher);
        $this->sses = $this->enrollStudents($group, 3, $this->mat);
        $this->students = array_map(fn ($sse) => $sse->enrollment->student_id, $this->sses);
        $this->teacherUser = $this->makeUser(RoleName::Teacher, ['person_id' => $teacher->person_id]);

        // Corte 1: Matemáticas 2,0 / 4,0 / 3,5 · Lengua 2,5 / 4,5 / 2,0.
        $this->grades($this->mat, [2.0, 4.0, 3.5]);
        $this->grades($this->len, [2.5, 4.5, 2.0]);
    }

    private function grades(SubjectOffering $offering, array $scores): void
    {
        $a = Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $offering->id,
            'assessment_period_id' => $this->corte(1)->id, 'title' => 'Prueba', 'weight' => 100]);
        foreach ($scores as $i => $score) {
            $sse = StudentSubjectEnrollment::where('subject_offering_id', $offering->id)->whereHas('enrollment', fn ($q) => $q->where('student_id', $this->students[$i]))->first();
            Grade::create(['assessment_id' => $a->id, 'student_subject_enrollment_id' => $sse->id, 'score' => $score]);
        }
    }

    private function q(array $extra = []): string
    {
        return '?'.http_build_query(['assessment_period_id' => $this->corte(1)->id, ...$extra]);
    }

    public function test_dashboard_and_alerts_explain_the_risk_with_configurable_rules(): void
    {
        $coord = $this->makeUser(RoleName::AcademicCoordinator);
        Sanctum::actingAs($coord);

        // Dos clases de Matemáticas en el corte: el segundo estudiante falta a una.
        $day = $this->corte(1)->starts_on->copy()->addDays(3);
        foreach ([0, 1] as $k) {
            $session = ClassSession::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->mat->id, 'session_date' => $day->copy()->addDays($k)->toDateString(),
                'start_time' => '07:00', 'end_time' => '08:00', 'attendance_taken_at' => now()]);
            foreach ($this->sses as $i => $sse) {
                DB::table('attendance_records')->insert(['class_session_id' => $session->id, 'student_subject_enrollment_id' => $sse->id, 'student_id' => $this->students[$i],
                    'status' => $i === 1 && $k === 0 ? 'absent' : 'present', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        // El tercer estudiante es presunto responsable en una situación tipo II.
        $case = DB::table('coexistence_cases')->insertGetId(['institution_id' => $this->institution->id, 'academic_period_id' => $this->period->id, 'code' => 'CONV-T-1',
            'situation_type' => 2, 'category' => 'agresion_fisica', 'title' => 'Caso', 'description' => 'x', 'occurred_on' => $day->toDateString(), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('coexistence_case_students')->insert(['coexistence_case_id' => $case, 'student_id' => $this->students[2], 'role' => 'presunto_responsable', 'created_at' => now(), 'updated_at' => now()]);

        $o = $this->getJson('/api/v1/analytics/overview'.$this->q())->assertOk()->json('data');
        $this->assertSame(3, $o['kpis']['students']);
        $this->assertSame(2, $o['kpis']['failing_students']);
        $this->assertEquals(66.7, $o['kpis']['failing_students_pct']);
        $this->assertEquals(83.3, $o['kpis']['attendance_pct']);
        $this->assertSame(['total' => 1, 'type_1' => 0, 'type_2' => 1, 'type_3' => 0], $o['kpis']['cases']);
        $this->assertCount(2, $o['by_subject']);
        $this->assertNotNull($o['by_teacher']);

        // Con las reglas por defecto (rojo desde 3 asignaturas y 20 % de fallas).
        $alerts = collect($this->getJson('/api/v1/analytics/alerts'.$this->q())->assertOk()->json('data.students'))->keyBy('student_id');
        $this->assertSame('yellow', $alerts[$this->students[0]]['risk']);
        $this->assertStringContainsString('Desempeño Bajo en 2 asignaturas', $alerts[$this->students[0]]['reasons'][0]['text']);
        $this->assertSame('red', $alerts[$this->students[1]]['risk']);
        $this->assertStringContainsString('Fallas sin excusa: 50 % (1 de 2 clases)', $alerts[$this->students[1]]['reasons'][0]['text']);
        $this->assertSame('yellow', $alerts[$this->students[2]]['risk']);
        $this->assertStringContainsString('tipo II', collect($alerts[$this->students[2]]['reasons'])->firstWhere('code', 'coexistence')['text']);
        $this->assertSame('citacion_acudiente', $alerts[$this->students[1]]['actions'][0]['code']);

        // Coordinación baja el umbral rojo a 2 asignaturas.
        $rules = $this->getJson('/api/v1/analytics/rules')->json('data.rules');
        $this->putJson('/api/v1/analytics/rules', [...$rules, 'red_failing_subjects' => 1, 'yellow_failing_subjects' => 2])->assertUnprocessable()->assertJsonValidationErrors('red_failing_subjects');
        $this->putJson('/api/v1/analytics/rules', [...$rules, 'red_failing_subjects' => 2])->assertOk();
        $red = $this->getJson('/api/v1/analytics/alerts'.$this->q(['risk' => 'red']))->json('data.students');
        $this->assertEqualsCanonicalizing([$this->students[0], $this->students[1]], array_column($red, 'student_id'));
    }

    public function test_teacher_sees_own_scope_with_reserved_coexistence_and_registers_followups(): void
    {
        $day = $this->corte(1)->starts_on->copy()->addDays(3);
        $case = DB::table('coexistence_cases')->insertGetId(['institution_id' => $this->institution->id, 'academic_period_id' => $this->period->id, 'code' => 'CONV-T-2',
            'situation_type' => 3, 'category' => 'porte_armas', 'title' => 'Caso', 'description' => 'x', 'occurred_on' => $day->toDateString(), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('coexistence_case_students')->insert(['coexistence_case_id' => $case, 'student_id' => $this->students[1], 'role' => 'afectado', 'created_at' => now(), 'updated_at' => now()]);
        $counselor = $this->makeUser(RoleName::SchoolCounselor);

        Sanctum::actingAs($this->teacherUser);
        $o = $this->getJson('/api/v1/analytics/overview'.$this->q())->assertOk()->json('data');
        $this->assertFalse($o['scope']['all']);
        $this->assertNull($o['by_teacher']);
        $this->assertNull($o['kpis']['cases']);
        $this->assertSame(['Matemáticas'], array_column($o['by_subject'], 'name'));

        // La alerta usa todas las asignaturas del estudiante, aunque el docente solo dicte una.
        $alerts = collect($this->getJson('/api/v1/analytics/alerts'.$this->q())->json('data.students'))->keyBy('student_id');
        $this->assertStringContainsString('2 asignaturas', $alerts[$this->students[0]]['reasons'][0]['text']);
        $this->assertSame('red', $alerts[$this->students[1]]['risk']);
        $this->assertStringContainsString('detalle lo ven coordinación y orientación', $alerts[$this->students[1]]['reasons'][0]['text']);

        $this->getJson('/api/v1/analytics/dane')->assertForbidden();
        $this->putJson('/api/v1/analytics/rules', [])->assertForbidden();

        $this->postJson('/api/v1/analytics/students/'.$this->students[0].'/followups', ['action' => 'remision_orientacion', 'notes' => 'corto'])->assertUnprocessable();
        $f = $this->postJson('/api/v1/analytics/students/'.$this->students[0].'/followups', [
            'action' => 'remision_orientacion', 'notes' => 'Se remite por bajo rendimiento en dos asignaturas.', 'assessment_period_id' => $this->corte(1)->id,
        ])->assertCreated()->json('data');
        $this->assertSame('yellow', $f['level']);
        $this->assertStringContainsString('Desempeño Bajo', $f['reasons'][0]);
        $this->assertStringNotContainsString('dos asignaturas', (string) DB::table('risk_followups')->value('notes'));
        $this->assertTrue(UserNotification::where('user_id', $counselor->id)->where('type', 'alert')->exists());

        $card = $this->getJson('/api/v1/analytics/students/'.$this->students[0].'?assessment_period_id='.$this->corte(1)->id)->assertOk()->json('data');
        $this->assertSame('yellow', $card['alert']['risk']);
        $this->assertCount(1, $card['followups']);
        $this->assertSame(1, $card['alert']['followups']['count']);

        // Otro docente sin asignaturas en el grupo no ve a estos estudiantes.
        $other = $this->makeUser(RoleName::Teacher, ['person_id' => $this->makeTeacher(['LEN'])->person_id]);
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/analytics/students/'.$this->students[0])->assertForbidden();
        $this->postJson('/api/v1/analytics/students/'.$this->students[0].'/followups', ['action' => 'otro', 'notes' => 'Intento sin acceso al estudiante.'])->assertForbidden();
        $this->getJson('/api/v1/analytics/commission?group_id='.$this->mat->academic_group_id)->assertForbidden();

        // El seguimiento aparece en la línea de tiempo para coordinación.
        Sanctum::actingAs($this->makeUser(RoleName::AcademicCoordinator));
        $timeline = $this->getJson('/api/v1/students/'.$this->students[0].'/timeline')->assertOk()->json('data');
        $this->assertSame('followup', collect($timeline)->firstWhere('kind', 'followup')['kind'] ?? null);
        $this->assertSame(1, RiskFollowup::count());

        Sanctum::actingAs($this->makeUser(RoleName::Guardian));
        $this->getJson('/api/v1/analytics/students/'.$this->students[0])->assertForbidden();
        $this->getJson('/api/v1/analytics/options')->assertForbidden();
    }

    public function test_commission_consolidated_promotion_rule_and_exports(): void
    {
        Sanctum::actingAs($this->makeUser(RoleName::AcademicCoordinator));
        $group = $this->mat->academic_group_id;
        $c = $this->getJson('/api/v1/analytics/commission?group_id='.$group.'&assessment_period_id='.$this->corte(1)->id)->assertOk()->json('data');
        $this->assertFalse($c['final']);
        $rows = collect($c['students'])->keyBy('student_id');
        $this->assertSame(2, $rows[$this->students[0]]['failing']);
        $this->assertSame(1, $rows[$this->students[1]]['rank']);
        $this->assertEquals(3.0, $c['by_subject'][array_search($this->len->id, array_column($c['subjects'], 'offering_id'))]['average']);

        $f = $this->getJson('/api/v1/analytics/commission?group_id='.$group.'&assessment_period_id=final')->assertOk()->json('data');
        $this->assertTrue($f['final']);
        $this->assertTrue($f['projection']);
        $status = collect($f['students'])->pluck('status', 'student_id');
        $this->assertSame('pending', $status[$this->students[0]]);
        $this->assertSame('promoted', $status[$this->students[1]]);

        $rules = $this->getJson('/api/v1/analytics/rules')->json('data.rules');
        $this->putJson('/api/v1/analytics/rules', [...$rules, 'fail_year_subjects' => 2])->assertOk();
        $f = $this->getJson('/api/v1/analytics/commission?group_id='.$group.'&assessment_period_id=final')->json('data');
        $this->assertSame('not_promoted', collect($f['students'])->firstWhere('student_id', $this->students[0])['status']);
        $this->assertSame(['students' => 3, 'with_failing' => 2, 'promoted' => 1, 'pending' => 1, 'not_promoted' => 1], $f['summary']);

        $xlsx = $this->get('/api/v1/analytics/commission/export?format=xlsx&group_id='.$group)->assertOk();
        $this->assertStringStartsWith('PK', $xlsx->getContent());
        $pdf = $this->get('/api/v1/analytics/commission/export?format=pdf&group_id='.$group)->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertDatabaseHas('audit_logs', ['event' => 'analytics.exported']);

        Sanctum::actingAs($this->makeUser(RoleName::AcademicSecretary));
        $d = $this->getJson('/api/v1/analytics/dane')->assertOk()->json('data');
        $this->assertSame(3, $d['by_sex']['total']['total']);
        $this->assertSame(3, $d['results']['total']['enrolled']);
        $this->assertSame(1, $d['results']['total']['not_promoted']);
        $this->assertStringStartsWith('PK', $this->get('/api/v1/analytics/dane/export')->assertOk()->getContent());
        $this->getJson('/api/v1/analytics/overview')->assertForbidden();
    }
}
