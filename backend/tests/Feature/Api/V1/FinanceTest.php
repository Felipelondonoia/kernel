<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\FeeConcept;
use App\Models\Guardian;
use App\Models\IssuedDocument;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Renewal;
use App\Models\Student;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Finance\ReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private AcademicGroup $group;

    private SubjectOffering $offering;

    private User $treasurer;

    /** @var list<Student> */
    private array $students;

    private FeeConcept $tuition;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-01-20 09:00'));
        $this->seedAcademicStructure();
        $this->group = $this->makeGroup('601');
        $this->offering = $this->makeOffering($this->group, 'MAT', 5);
        $this->assignDirectly($this->offering, $this->makeTeacher(['MAT']));
        $this->treasurer = $this->makeUser(RoleName::Treasurer);
        Sanctum::actingAs($this->treasurer);
        $this->putJson('/api/v1/finance/concepts', ['concepts' => [
            ['name' => 'Matrícula', 'kind' => 'enrollment', 'late_fee' => false],
            ['name' => 'Pensión', 'kind' => 'tuition', 'late_fee' => true],
            ['name' => 'Transporte', 'kind' => 'service', 'is_optional' => true, 'late_fee' => false],
        ]])->assertOk();
        $c = FeeConcept::pluck('id', 'name');
        $this->tuition = FeeConcept::find($c['Pensión']);
        $this->putJson('/api/v1/finance/schedules', ['academic_period_id' => $this->period->id, 'schedules' => [
            ['fee_concept_id' => $c['Matrícula'], 'academic_level_id' => null, 'amount' => 500000, 'installments' => 1, 'first_due_on' => '2026-01-15'],
            ['fee_concept_id' => $c['Pensión'], 'academic_level_id' => null, 'amount' => 300000, 'installments' => 10, 'first_due_on' => '2026-02-05'],
            ['fee_concept_id' => $c['Pensión'], 'academic_level_id' => $this->group->academic_level_id, 'amount' => 400000, 'installments' => 10, 'first_due_on' => '2026-02-05'],
            ['fee_concept_id' => $c['Transporte'], 'academic_level_id' => null, 'amount' => 100000, 'installments' => 10, 'first_due_on' => '2026-02-05'],
        ]])->assertOk();
        // Matricular después de tener tarifas genera las cuotas automáticamente.
        $this->students = $this->kids($this->enrollStudents($this->group, 3, $this->offering));
    }

    /** @return list<Student> */
    private function kids(array $sses): array
    {
        return array_map(fn ($sse) => Student::find(Enrollment::whereKey($sse->enrollment_id)->value('student_id')), $sses);
    }

    private function guardianOf(Student $student): User
    {
        $person = Person::factory()->create(['institution_id' => $this->institution->id, 'document_type' => 'CC']);
        $g = Guardian::create(['institution_id' => $this->institution->id, 'person_id' => $person->id]);
        $student->guardians()->attach($g->id, ['relationship' => 'madre', 'is_primary' => true]);

        return $this->makeUser(RoleName::Guardian, ['person_id' => $person->id]);
    }

    public function test_enrollment_generates_charges_with_grade_tariff_benefits_and_optional_services(): void
    {
        $s = $this->students[0];
        // 1 matrícula + 10 pensiones con la tarifa del grado (no la general); sin transporte porque no lo tomó.
        $this->assertSame(11, Charge::where('student_id', $s->id)->count());
        $this->assertSame(400000, Charge::where('student_id', $s->id)->where('fee_concept_id', $this->tuition->id)->value('amount'));

        // Generar otra vez no duplica.
        $this->postJson('/api/v1/finance/generate', ['academic_period_id' => $this->period->id])->assertOk()->assertJsonPath('data.created', 0);

        // Beca del 25 % en pensión: recalcula las cuotas sin pagos.
        $this->postJson("/api/v1/finance/students/{$s->id}/benefits", ['academic_period_id' => $this->period->id, 'fee_concept_id' => $this->tuition->id,
            'kind' => 'percent', 'value' => 25, 'reason' => 'Beca'])->assertCreated();
        $this->assertSame(100000, Charge::where('student_id', $s->id)->where('fee_concept_id', $this->tuition->id)->value('discount'));

        // Toma transporte: 10 cuotas nuevas; lo retira en junio: se anulan las futuras no pagadas.
        $transport = FeeConcept::where('name', 'Transporte')->value('id');
        $this->putJson("/api/v1/finance/students/{$s->id}/subscriptions", ['academic_period_id' => $this->period->id, 'fee_concept_ids' => [$transport]])->assertOk();
        $this->assertSame(10, Charge::where('student_id', $s->id)->where('fee_concept_id', $transport)->where('status', 'pending')->count());
        $this->travelTo(Carbon::parse('2026-06-10'));
        $this->putJson("/api/v1/finance/students/{$s->id}/subscriptions", ['academic_period_id' => $this->period->id, 'fee_concept_ids' => []])->assertOk();
        $this->assertSame(6, Charge::where('student_id', $s->id)->where('fee_concept_id', $transport)->where('status', 'void')->count());

        // Matrícula a mitad de año: no se cobran las pensiones ya vencidas.
        $late = $this->kids($this->enrollStudents($this->group, 1, $this->offering))[0];
        $this->assertSame(['2026-06-05', '2026-11-05'], [
            Charge::where('student_id', $late->id)->where('fee_concept_id', $this->tuition->id)->min('due_on'),
            Charge::where('student_id', $late->id)->where('fee_concept_id', $this->tuition->id)->max('due_on'),
        ]);
        $this->assertSame(1, Charge::where('student_id', $late->id)->where('description', 'like', 'Matrícula%')->count());
    }

    public function test_payment_is_applied_to_oldest_charges_and_voiding_reverses_it(): void
    {
        $s = $this->students[0];
        $this->travelTo(Carbon::parse('2026-03-10'));
        $id = $this->postJson("/api/v1/finance/students/{$s->id}/payments", ['paid_on' => '2026-03-10', 'amount' => 700000, 'method' => 'transfer', 'bank_reference' => 'ABC123'])
            ->assertCreated()->assertJsonPath('data.number', 'RC-2026-000001')->json('data.id');
        $byDue = Charge::where('student_id', $s->id)->orderBy('due_on')->get();
        $this->assertSame(['paid', 'partial', 'pending'], [$byDue[0]->status, $byDue[1]->status, $byDue[2]->status]);
        $this->assertSame(200000, $byDue[1]->paid);

        // No se acepta más de lo que se debe en las cuotas elegidas.
        $this->postJson("/api/v1/finance/students/{$s->id}/payments", ['paid_on' => '2026-03-10', 'amount' => 300000, 'method' => 'cash', 'charge_ids' => [$byDue[1]->id]])
            ->assertStatus(422)->assertJsonPath('code', 'overpayment');

        $this->get("/api/v1/finance/payments/{$id}/receipt")->assertOk()->assertHeader('content-type', 'application/pdf');

        // Anular exige motivo y devuelve las cuotas a pendiente.
        $this->postJson("/api/v1/finance/payments/{$id}/void", ['reason' => 'corto'])->assertStatus(422);
        $this->postJson("/api/v1/finance/payments/{$id}/void", ['reason' => 'Se registró en el estudiante equivocado'])->assertOk();
        $this->assertSame(0, (int) Charge::where('student_id', $s->id)->sum('paid'));
        $this->assertSame('void', Payment::find($id)->status);
    }

    public function test_family_sees_only_own_children_and_staff_permissions(): void
    {
        [$a, $b] = $this->students;
        $family = $this->guardianOf($a);
        Sanctum::actingAs($family);
        $this->getJson('/api/v1/finance/family')->assertOk()->assertJsonCount(1, 'data.children')
            ->assertJsonPath('data.children.0.student.id', $a->id)->assertJsonPath('data.children.0.reference', $a->student_code)
            ->assertJsonMissingPath('data.children.0.benefits');
        $this->getJson("/api/v1/finance/students/{$a->id}")->assertForbidden();
        $this->postJson("/api/v1/finance/students/{$a->id}/payments", ['paid_on' => '2026-01-20', 'amount' => 1000, 'method' => 'cash'])->assertForbidden();

        Sanctum::actingAs($this->makeUser(RoleName::Teacher));
        $this->getJson('/api/v1/finance/overview')->assertForbidden();
        $this->getJson('/api/v1/finance/family')->assertForbidden();

        // Rectoría consulta pero no cobra.
        Sanctum::actingAs($this->makeUser(RoleName::Rector));
        $this->getJson("/api/v1/finance/students/{$b->id}")->assertOk();
        $this->postJson("/api/v1/finance/students/{$b->id}/payments", ['paid_on' => '2026-01-20', 'amount' => 1000, 'method' => 'cash'])->assertForbidden();
    }

    public function test_late_fees_aging_payment_plan_reminders_and_clearance(): void
    {
        [$a, $b] = $this->students;
        $family = $this->guardianOf($a);
        $this->putJson('/api/v1/finance/settings', ['late_fee_percent' => 2, 'grace_days' => 5, 'require_clearance' => true])->assertOk();
        $this->travelTo(Carbon::parse('2026-04-20'));
        // b paga todo lo vencido; a no paga nada (matrícula + feb + mar + abr vencidas).
        $due = Charge::where('student_id', $b->id)->where('due_on', '<', '2026-04-20')->get()->sum(fn ($c) => $c->balance());
        $this->postJson("/api/v1/finance/students/{$b->id}/payments", ['paid_on' => '2026-04-20', 'amount' => $due, 'method' => 'cash'])->assertCreated();

        $this->postJson('/api/v1/finance/late-fees')->assertOk();
        // Pensión de febrero: 74 días de mora → 3 meses × 2 % × 400.000; la matrícula no causa recargo; abril (15 días) → 1 mes.
        $this->assertSame(24000, Charge::where('student_id', $a->id)->where('due_on', '2026-02-05')->value('late_fee'));
        $this->assertSame(0, Charge::where('student_id', $a->id)->where('due_on', '2026-01-15')->value('late_fee'));
        $this->assertSame(8000, Charge::where('student_id', $a->id)->where('due_on', '2026-04-05')->value('late_fee'));
        $this->assertSame(0, Charge::where('student_id', $b->id)->sum('late_fee'));

        $p = $this->getJson('/api/v1/finance/portfolio?bucket=overdue')->assertOk();
        $rows = collect($p->json('data.rows'))->keyBy('student_id');
        $this->assertTrue($rows->has($a->id) && ! $rows->has($b->id));
        $this->assertSame('d90plus', $rows[$a->id]['bucket']); // la matrícula venció hace 95 días

        // Recordatorio a la familia (una vez por semana).
        $this->postJson('/api/v1/finance/reminders')->assertOk()->assertJsonPath('data.students', 2);
        $this->postJson('/api/v1/finance/reminders')->assertOk();
        $this->assertSame(1, UserNotification::where('user_id', $family->id)->where('type', 'finance')->where('title', 'like', 'Saldo vencido%')->count());

        // Paz y salvo: a no puede; b sí.
        $this->postJson("/api/v1/finance/students/{$a->id}/clearance")->assertStatus(422)->assertJsonPath('code', 'has_debt');
        $doc = $this->postJson("/api/v1/finance/students/{$b->id}/clearance")->assertCreated()->json('data');
        $this->assertStringStartsWith('PYS-', $doc['number']);
        $issued = IssuedDocument::find($doc['id']);
        $this->assertSame('clearance', $issued->type);
        $this->getJson("/api/v1/public/documents/{$issued->verification_code}")->assertOk()->assertJsonPath('data.number', $doc['number']);
        $this->get("/api/v1/documents/{$issued->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');

        // Acuerdo de pago: las cuotas vencidas pasan a 3 cuotas nuevas; ya no hay saldo vencido, pero sin paz y salvo mientras esté vigente.
        $ids = Charge::where('student_id', $a->id)->whereIn('status', Charge::OPEN)->where('due_on', '<', '2026-04-20')->pluck('id')->all();
        $total = Charge::whereIn('id', $ids)->get()->sum(fn ($c) => $c->balance());
        $planId = $this->postJson("/api/v1/finance/students/{$a->id}/plans", ['charge_ids' => $ids, 'installments' => 3, 'first_due_on' => '2026-05-10'])->assertCreated()->json('data.id');
        $this->assertSame($total, (int) Charge::where('payment_plan_id', $planId)->where('status', 'pending')->sum('amount'));
        $this->assertSame(4, Charge::whereIn('id', $ids)->where('status', 'agreement')->count());
        $this->postJson("/api/v1/finance/students/{$a->id}/clearance")->assertStatus(422)->assertJsonPath('code', 'active_plan');

        // Renovación con paz y salvo exigido: a tiene saldo vencido si el acuerdo se anula.
        $this->postJson("/api/v1/finance/plans/{$planId}/cancel", ['reason' => 'La familia no firmó el acuerdo'])->assertOk();
        $this->assertSame(0, Charge::where('payment_plan_id', $planId)->whereIn('status', Charge::OPEN)->count());
        $next = AcademicPeriod::where('institution_id', $this->institution->id)->where('status', 'planning')->firstOrFail();
        $nextGroup = $this->makeGroup('701', $next);
        $r = Renewal::create(['institution_id' => $this->institution->id, 'academic_period_id' => $next->id, 'student_id' => $a->id,
            'from_enrollment_id' => Enrollment::where('student_id', $a->id)->value('id'), 'from_level_id' => $this->group->academic_level_id, 'proposed_level_id' => $nextGroup->academic_level_id, 'promotion' => 'promoted', 'status' => 'confirmed']);
        Sanctum::actingAs($this->makeUser(RoleName::AcademicSecretary));
        $this->postJson('/api/v1/admissions/renewals/enroll', ['renewal_ids' => [$r->id]])->assertOk()->assertJsonPath('data.errors.0.message', fn ($m) => str_contains($m, 'paz y salvo'));
    }

    public function test_bank_statement_import_suggests_student_and_matches(): void
    {
        $s = $this->students[0];
        $this->travelTo(Carbon::parse('2026-02-20'));
        $csv = "Fecha;Descripción;Referencia;Valor\n15/02/2026;CONSIGNACION;{$s->student_code};400.000,00\n16/02/2026;PSE SIN REF;;500.000\n17/02/2026;CUOTA MANEJO;;-12.500\n";
        $file = UploadedFile::fake()->createWithContent('extracto.csv', $csv);
        $id = $this->post('/api/v1/finance/statements', ['file' => $file], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $lines = $this->getJson("/api/v1/finance/statements/{$id}")->assertOk()->json('data.lines');
        $this->assertCount(2, $lines); // el débito no entra
        $this->assertSame(400000, $lines[0]['amount']);
        $this->assertSame($s->id, $lines[0]['student']['id']);
        $this->assertNull($lines[1]['student']);

        $this->postJson("/api/v1/finance/statements/{$id}/match-suggested")->assertOk()->assertJsonPath('data.matched', 1);
        $this->assertSame(400000, (int) Payment::where('student_id', $s->id)->where('method', 'deposit')->sum('amount'));
        $this->postJson("/api/v1/finance/bank-lines/{$lines[1]['id']}/ignore", ['ignore' => true])->assertOk();
        $this->postJson("/api/v1/finance/bank-lines/{$lines[0]['id']}/match", ['student_id' => $s->id])->assertStatus(422);

        $this->assertSame(1250000, ReconciliationService::amount('$ 1,250,000'));
        $this->assertSame(1250000, ReconciliationService::amount('1.250.000'));
        $this->assertSame(1250000, ReconciliationService::amount('1250000.00'));
        $this->assertSame('2026-02-15', ReconciliationService::date('15/02/2026'));
    }
}
