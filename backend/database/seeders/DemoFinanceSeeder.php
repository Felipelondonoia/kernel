<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\AcademicPeriod;
use App\Models\BankLine;
use App\Models\BankStatement;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\FeeConcept;
use App\Models\FeeSchedule;
use App\Models\FeeSubscription;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentBenefit;
use App\Models\User;
use App\Services\Finance\ChargeGenerator;
use App\Services\Finance\FinanceService;
use App\Services\Finance\FinanceSettings;
use App\Services\Finance\LedgerService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Finanzas de demostración (valores ficticios en pesos): tarifas 2026 y 2027, cuotas, pagos de casi todo el año,
 * deudores en distintas edades, un acuerdo de pago, un pago anulado y un extracto bancario por conciliar.
 * Paola (hija del acudiente demo) está al día; Hugo debe la pensión de noviembre.
 */
class DemoFinanceSeeder extends Seeder
{
    public function run(ChargeGenerator $generator, LedgerService $ledger, FinanceService $finance, FinanceSettings $settings): void
    {
        $inst = Institution::where('code', 'DEMO')->value('id') ?? Institution::value('id');
        $treasurer = User::role(RoleName::Treasurer->value)->where('institution_id', $inst)->first();
        $y2026 = AcademicPeriod::where('institution_id', $inst)->where('name', 'like', '%2026')->first();
        $y2027 = AcademicPeriod::where('institution_id', $inst)->where('name', 'like', '%2027')->first();
        if (! $y2026 || ! $treasurer) {
            return;
        }
        $settings->save($inst, ['late_fee_percent' => 1.5, 'grace_days' => 5, 'require_clearance' => false, 'bank_name' => 'Banco Demostración',
            'bank_account' => '000-123456-78', 'bank_account_type' => 'Corriente', 'instructions' => 'Consigne o transfiera indicando el código del estudiante como referencia. El pago se refleja en 1 a 2 días hábiles.'], $treasurer->id);

        $c = fn (string $code, string $name, string $kind, bool $optional = false, bool $lateFee = true, int $sort = 0) => FeeConcept::create([
            'institution_id' => $inst, 'code' => $code, 'name' => $name, 'kind' => $kind, 'is_optional' => $optional, 'late_fee' => $lateFee, 'sort' => $sort, 'is_active' => true]);
        $enrollment = $c('MATRICULA', 'Matrícula', 'enrollment', false, false, 0);
        $tuition = $c('PENSION', 'Pensión', 'tuition', false, true, 1);
        $transport = $c('TRANSPORTE', 'Transporte escolar', 'service', true, false, 2);
        $c('ALIMENTACION', 'Alimentación', 'service', true, false, 3);
        $grad = $c('GRADO', 'Derechos de grado', 'other', false, false, 4);
        $levels = DB::table('academic_levels')->orderBy('sequence')->pluck('id', 'sequence');

        $sch = fn (AcademicPeriod $p, FeeConcept $con, ?int $level, int $amount, int $n, string $first) => FeeSchedule::create([
            'institution_id' => $inst, 'academic_period_id' => $p->id, 'fee_concept_id' => $con->id, 'academic_level_id' => $level, 'amount' => $amount, 'installments' => $n, 'first_due_on' => $first]);
        $sch($y2026, $enrollment, null, 480000, 1, '2026-01-15');
        $sch($y2026, $tuition, null, 420000, 10, '2026-02-05');
        $sch($y2026, $tuition, $levels[10], 460000, 10, '2026-02-05');
        $sch($y2026, $tuition, $levels[11], 460000, 10, '2026-02-05');
        $sch($y2026, $transport, null, 180000, 10, '2026-02-05');
        $sch($y2026, $grad, $levels[11], 250000, 1, '2026-12-01');
        if ($y2027) {
            $sch($y2027, $enrollment, null, 510000, 1, '2027-01-15');
            $sch($y2027, $tuition, null, 445000, 10, '2027-02-05');
            $sch($y2027, $tuition, $levels[10], 490000, 10, '2027-02-05');
            $sch($y2027, $tuition, $levels[11], 490000, 10, '2027-02-05');
            $sch($y2027, $transport, null, 190000, 10, '2027-02-05');
        }

        $enrolled = Enrollment::where('academic_period_id', $y2026->id)->where('status', 'enrolled')->orderBy('student_id')->pluck('student_id')->values();
        // Transporte para uno de cada cinco; descuento de hermanos para Hugo y beca del 50 % para dos estudiantes.
        foreach ($enrolled as $i => $sid) {
            if ($i % 5 === 3) {
                FeeSubscription::create(['student_id' => $sid, 'academic_period_id' => $y2026->id, 'fee_concept_id' => $transport->id, 'created_by' => $treasurer->id]);
            }
        }
        $benefit = fn (int $sid, ?int $concept, string $kind, int $value, string $reason) => StudentBenefit::create([
            'institution_id' => $inst, 'student_id' => $sid, 'academic_period_id' => $y2026->id, 'fee_concept_id' => $concept, 'kind' => $kind, 'value' => $value, 'reason' => $reason, 'created_by' => $treasurer->id]);
        $benefit(2, $tuition->id, 'percent', 10, 'Descuento por hermanos');
        $benefit($enrolled[20], $tuition->id, 'percent', 50, 'Beca por rendimiento académico');
        $benefit($enrolled[40], null, 'percent', 30, 'Hijo de empleado');

        $generator->forPeriod($inst, $y2026->id, $treasurer->id);
        if ($y2027) {
            $generator->forPeriod($inst, $y2027->id, $treasurer->id);
        }

        // Quién debe qué (determinista): la mayoría está al día hasta noviembre.
        $today = now()->startOfDay();
        $owes = function (int $i, int $sid): int { // meses de pensión de 2026 sin pagar, contando desde noviembre hacia atrás
            if ($sid === 1) {
                return 0;
            }
            if ($sid === 2) {
                return 1;
            }

            return match (true) {
                $i % 31 === 7 => 4, $i % 17 === 5 => 3, $i % 12 === 4 => 2, $i % 9 === 1 => 1, default => 0,
            };
        };
        $rows = [];
        foreach ($enrolled as $i => $sid) {
            $unpaid = $owes($i, $sid);
            $cutoff = Carbon::parse('2026-11-05')->subMonthsNoOverflow($unpaid);
            $charges = Charge::where('student_id', $sid)->where('academic_period_id', $y2026->id)->where('due_on', '<=', min($today, Carbon::parse('2026-11-30')))
                ->whereIn('status', Charge::OPEN)->orderBy('due_on')->get();
            foreach ($charges as $ch) {
                $isTuitionDebt = $ch->fee_concept_id !== $enrollment->id && $ch->due_on->gt($cutoff);
                if ($isTuitionDebt) {
                    continue;
                }
                $method = ['transfer', 'deposit', 'cash', 'transfer', 'deposit'][($sid + $ch->installment) % 5];
                $rows[] = ['sid' => $sid, 'charge' => $ch, 'paid_on' => $ch->due_on->copy()->subDays(($sid + $ch->installment) % 6)->toDateString(), 'method' => $method];
            }
            // Los grados de undécimo pagan derechos de grado (los deudores no).
            if ($unpaid === 0 && $i % 2 === 0) {
                foreach (Charge::where('student_id', $sid)->where('fee_concept_id', $grad->id)->whereIn('status', Charge::OPEN)->get() as $ch) {
                    $rows[] = ['sid' => $sid, 'charge' => $ch, 'paid_on' => '2026-11-28', 'method' => 'transfer'];
                }
            }
        }
        $idx = $enrolled->flip();
        // Matrícula 2027 pagada por adelantado por la mitad de los renovados.
        if ($y2027) {
            foreach (Charge::where('academic_period_id', $y2027->id)->where('fee_concept_id', $enrollment->id)->orderBy('student_id')->get() as $k => $ch) {
                if ($k % 2 === 0 && isset($idx[$ch->student_id]) && $owes($idx[$ch->student_id], $ch->student_id) === 0) {
                    $rows[] = ['sid' => $ch->student_id, 'charge' => $ch, 'paid_on' => '2026-12-1'.($k % 9), 'method' => 'transfer'];
                }
            }
        }
        usort($rows, fn ($a, $b) => [$a['paid_on'], $a['sid']] <=> [$b['paid_on'], $b['sid']]);
        // Un pago por estudiante y fecha (puede cubrir varias cuotas: pensión + transporte).
        $grouped = collect($rows)->groupBy(fn ($r) => $r['paid_on'].'|'.$r['sid']);
        $seq = ['2026' => 0, '2027' => 0];
        $now = now();
        foreach ($grouped as $items) {
            $first = $items->first();
            $year = substr($first['paid_on'], 0, 4);
            $amount = $items->sum(fn ($r) => $r['charge']->balance());
            if ($amount <= 0) {
                continue;
            }
            $number = 'RC-'.$year.'-'.str_pad((string) ++$seq[$year], 6, '0', STR_PAD_LEFT);
            $pid = DB::table('payments')->insertGetId(['institution_id' => $inst, 'student_id' => $first['sid'], 'number' => $number, 'paid_on' => $first['paid_on'], 'amount' => $amount,
                'method' => $first['method'], 'bank_reference' => $first['method'] === 'cash' ? null : 'BCO-'.substr(md5($number), 0, 8), 'received_by' => $treasurer->id, 'status' => 'valid',
                'created_at' => $now, 'updated_at' => $now]);
            $alloc = [];
            foreach ($items as $r) {
                $ch = $r['charge'];
                $alloc[] = ['payment_id' => $pid, 'charge_id' => $ch->id, 'amount' => $ch->balance(), 'created_at' => $now, 'updated_at' => $now];
                $ch->paid = $ch->total();
                $ch->syncStatus();
                $ch->save();
            }
            DB::table('payment_allocations')->insert($alloc);
        }

        $ledger->applyLateFees($inst);

        // Abono parcial y acuerdo de pago con dos deudores de varios meses.
        $big = $enrolled->filter(fn ($sid, $i) => $owes($i, $sid) >= 3)->values();
        if ($big->count() >= 2) {
            $s1 = Student::find($big[0]);
            $ledger->pay($treasurer, $s1, ['paid_on' => '2026-12-14', 'amount' => 200000, 'method' => 'cash', 'notes' => 'Abono parcial; la familia se comprometió a pagar el resto en enero.']);
            $s2 = Student::find($big[1]);
            $ids = Charge::where('student_id', $s2->id)->whereIn('status', Charge::OPEN)->where('due_on', '<', $today)->pluck('id')->all();
            $plan = $ledger->createPlan($treasurer, $s2, ['charge_ids' => $ids, 'installments' => 4, 'first_due_on' => '2027-01-20',
                'notes' => 'Acuerdo firmado con la madre. Situación laboral temporal.']);
        }
        // Un recibo anulado por error de digitación (y su pago correcto).
        $s3 = Student::find($enrolled[10]);
        $nov = Charge::where('student_id', $s3->id)->where('description', 'like', '%noviembre%')->first();
        if ($nov && $nov->paid > 0) {
            $wrong = Payment::whereHas('allocations', fn ($q) => $q->where('charge_id', $nov->id))->first();
            $ledger->voidPayment($treasurer, $wrong, 'Se registró en el estudiante equivocado; se volvió a registrar.');
            $ledger->pay($treasurer, $s3, ['paid_on' => '2026-11-04', 'amount' => $nov->fresh()->balance(), 'method' => 'transfer', 'bank_reference' => 'BCO-CORRIGE01']);
        }

        // Extracto bancario de diciembre por conciliar.
        $debtors = collect($finance->portfolio($treasurer, ['bucket' => 'overdue'])['rows'])->reject(fn ($r) => $r['in_plan'] || $r['student_id'] === 2)->values();
        $st = BankStatement::create(['institution_id' => $inst, 'file_name' => 'extracto-diciembre-2026.csv', 'lines' => 5, 'uploaded_by' => $treasurer->id]);
        $line = fn (string $date, string $desc, ?string $ref, int $amount, ?int $sid) => BankLine::create([
            'bank_statement_id' => $st->id, 'posted_on' => $date, 'description' => $desc, 'reference' => $ref, 'amount' => $amount, 'status' => 'unmatched', 'suggested_student_id' => $sid]);
        foreach ($debtors->take(3) as $k => $d) {
            $amount = Charge::where('student_id', $d['student_id'])->whereIn('status', Charge::OPEN)->where('due_on', '<', $today)->orderBy('due_on')->first()?->balance() ?? 420000;
            $line('2026-12-2'.($k + 1), 'CONSIGNACION NACIONAL', (string) $d['code'], $amount, $d['student_id']);
        }
        $line('2026-12-22', 'TRANSFERENCIA PSE SIN REFERENCIA', null, 420000, null);
        $other = $line('2026-12-23', 'ABONO INTERESES CUENTA', null, 3150, null);
        $other->update(['status' => 'ignored']);

        // Recordatorio a la familia demo (Hugo debe noviembre).
        $finance->remind($treasurer, [2]);
    }
}
