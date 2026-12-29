<?php

namespace App\Services\Finance;

use App\Exceptions\BusinessRuleException;
use App\Models\BankLine;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\FeeConcept;
use App\Models\FeeSubscription;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentPlan;
use App\Models\Student;
use App\Models\StudentBenefit;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use App\Support\InstitutionContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Movimientos de la cuenta de un estudiante: pagos, anulaciones, cobros manuales, beneficios y acuerdos de pago. */
class LedgerService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly ChargeGenerator $generator,
        private readonly FinanceSettings $settings,
    ) {}

    public function assertStaff(User $user, int $institutionId, string $permission): void
    {
        abort_unless($user->can($permission) && InstitutionContext::sameInstitution($user, $institutionId), 403);
    }

    /**
     * Registra un pago y lo aplica a las cuotas: primero a las elegidas, si se eligen; si no, a las más antiguas.
     *
     * @param  array{paid_on: string, amount: int, method: string, bank_reference?: ?string, notes?: ?string, charge_ids?: ?list<int>}  $data
     */
    public function pay(User $user, Student $student, array $data): Payment
    {
        $this->assertStaff($user, $student->institution_id, 'finance.collect');

        return $this->record($user->id, $student, $data);
    }

    /**
     * Registra un pago ya verificado por otro proceso (por ejemplo, el soporte de pago de matrícula que secretaría
     * aprobó en Admisiones). Quien llama responde por la autorización.
     */
    public function record(int $receivedBy, Student $student, array $data): Payment
    {
        $payment = DB::transaction(function () use ($receivedBy, $student, $data) {
            $charges = Charge::where('student_id', $student->id)->whereIn('status', Charge::OPEN)->lockForUpdate()
                ->when(! empty($data['charge_ids']), fn ($q) => $q->whereIn('id', $data['charge_ids']))
                ->orderBy('due_on')->orderBy('id')->get();
            $due = $charges->sum(fn (Charge $c) => $c->balance());
            if ($due === 0) {
                throw new BusinessRuleException('El estudiante no tiene saldo pendiente en las cuotas elegidas.', 'nothing_due');
            }
            if ($data['amount'] > $due) {
                throw new BusinessRuleException('El valor supera el saldo de las cuotas elegidas ($ '.number_format($due, 0, ',', '.').').', 'overpayment');
            }
            $payment = Payment::create([
                'institution_id' => $student->institution_id, 'student_id' => $student->id, 'number' => $this->nextNumber($student->institution_id, $data['paid_on']),
                'paid_on' => $data['paid_on'], 'amount' => $data['amount'], 'method' => $data['method'], 'bank_reference' => $data['bank_reference'] ?? null,
                'notes' => $data['notes'] ?? null, 'received_by' => $receivedBy,
            ]);
            $left = $data['amount'];
            foreach ($charges as $c) {
                if ($left <= 0) {
                    break;
                }
                $part = min($left, $c->balance());
                if ($part <= 0) {
                    continue;
                }
                PaymentAllocation::create(['payment_id' => $payment->id, 'charge_id' => $c->id, 'amount' => $part]);
                $c->paid += $part;
                $c->syncStatus();
                $c->save();
                $left -= $part;
            }
            $this->closePlans($student->id);

            return $payment;
        });
        $this->audit->log('finance.payment_registered', $payment, [], ['number' => $payment->number, 'amount' => $payment->amount, 'method' => $payment->method, 'student_id' => $student->id]);
        $this->notifyGuardians($student, 'Pago recibido: $ '.number_format($payment->amount, 0, ',', '.'), "Recibo {$payment->number}.", "finance-payment-{$payment->id}");

        return $payment;
    }

    public function voidPayment(User $user, Payment $payment, string $reason): Payment
    {
        $this->assertStaff($user, $payment->institution_id, 'finance.void');
        if ($payment->status === 'void') {
            throw new BusinessRuleException('El pago ya está anulado.', 'already_void');
        }
        DB::transaction(function () use ($user, $payment, $reason) {
            foreach ($payment->allocations()->with('charge')->get() as $a) {
                $c = Charge::lockForUpdate()->find($a->charge_id);
                $c->paid = max(0, $c->paid - $a->amount);
                $c->syncStatus();
                $c->save();
                if ($c->payment_plan_id) {
                    PaymentPlan::whereKey($c->payment_plan_id)->where('status', 'completed')->update(['status' => 'active']);
                }
            }
            $payment->update(['status' => 'void', 'void_reason' => trim($reason), 'voided_by' => $user->id, 'voided_at' => now()]);
            BankLine::where('payment_id', $payment->id)->update(['status' => 'unmatched', 'payment_id' => null]);
        });
        $this->audit->log('finance.payment_voided', $payment, [], ['number' => $payment->number, 'amount' => $payment->amount]);

        return $payment;
    }

    /** Cobro manual (otro concepto: salida pedagógica, carné, reposición…). */
    public function addCharge(User $user, Student $student, array $data): Charge
    {
        $this->assertStaff($user, $student->institution_id, 'finance.collect');
        $concept = isset($data['fee_concept_id']) ? FeeConcept::where('institution_id', $student->institution_id)->findOrFail($data['fee_concept_id']) : null;
        $charge = Charge::create([
            'institution_id' => $student->institution_id, 'academic_period_id' => $data['academic_period_id'], 'student_id' => $student->id,
            'fee_concept_id' => $concept?->id, 'description' => trim($data['description']), 'amount' => $data['amount'], 'due_on' => $data['due_on'], 'created_by' => $user->id,
        ]);
        $this->audit->log('finance.charge_created', $charge, [], ['student_id' => $student->id, 'amount' => $charge->amount]);

        return $charge;
    }

    public function voidCharge(User $user, Charge $charge, string $reason): Charge
    {
        $this->assertStaff($user, $charge->institution_id, 'finance.void');
        if ($charge->paid > 0) {
            throw new BusinessRuleException('La cuota tiene pagos aplicados: anule primero esos pagos.', 'charge_has_payments');
        }
        if (! in_array($charge->status, Charge::OPEN, true)) {
            throw new BusinessRuleException('Solo se anulan cuotas pendientes.', 'invalid_status');
        }
        $charge->update(['status' => 'void', 'void_reason' => trim($reason)]);
        $this->audit->log('finance.charge_voided', $charge, [], ['student_id' => $charge->student_id, 'amount' => $charge->amount]);

        return $charge;
    }

    public function addBenefit(User $user, Student $student, array $data): StudentBenefit
    {
        $this->assertStaff($user, $student->institution_id, 'finance.manage');
        if ($data['kind'] === 'percent' && $data['value'] > 100) {
            throw new BusinessRuleException('El porcentaje no puede pasar de 100.', 'invalid_percent');
        }
        $b = StudentBenefit::create([...$data, 'institution_id' => $student->institution_id, 'student_id' => $student->id, 'created_by' => $user->id]);
        $this->generator->refreshUnpaid($student->id, $b->academic_period_id);
        $this->audit->log('finance.benefit_added', $b, [], ['student_id' => $student->id, 'kind' => $b->kind, 'value' => $b->value]);

        return $b;
    }

    public function removeBenefit(User $user, StudentBenefit $b): void
    {
        $this->assertStaff($user, $b->institution_id, 'finance.manage');
        $b->delete();
        $this->generator->refreshUnpaid($b->student_id, $b->academic_period_id);
        $this->audit->log('finance.benefit_removed', null, [], ['student_id' => $b->student_id, 'reason' => $b->reason]);
    }

    /** Servicios opcionales del estudiante; al tomar uno se generan sus cuotas, al dejarlo se anulan las no pagadas futuras. */
    public function setSubscriptions(User $user, Student $student, int $periodId, array $conceptIds): array
    {
        $this->assertStaff($user, $student->institution_id, 'finance.manage');
        $optional = FeeConcept::where('institution_id', $student->institution_id)->where('is_optional', true)->pluck('id')->all();
        $wanted = array_values(array_intersect($optional, $conceptIds));
        DB::transaction(function () use ($user, $student, $periodId, $wanted) {
            $current = FeeSubscription::where('student_id', $student->id)->where('academic_period_id', $periodId)->pluck('fee_concept_id')->all();
            foreach (array_diff($current, $wanted) as $cid) {
                FeeSubscription::where('student_id', $student->id)->where('academic_period_id', $periodId)->where('fee_concept_id', $cid)->delete();
                Charge::where('student_id', $student->id)->where('academic_period_id', $periodId)->where('fee_concept_id', $cid)
                    ->where('status', 'pending')->where('paid', 0)->where('due_on', '>=', now()->startOfMonth()->toDateString())
                    ->update(['status' => 'void', 'void_reason' => 'Retiró el servicio']);
            }
            foreach (array_diff($wanted, $current) as $cid) {
                FeeSubscription::create(['student_id' => $student->id, 'academic_period_id' => $periodId, 'fee_concept_id' => $cid, 'created_by' => $user->id]);
                // Si había cuotas anuladas por retiro, se reactivan las futuras.
                Charge::where('student_id', $student->id)->where('academic_period_id', $periodId)->where('fee_concept_id', $cid)
                    ->where('status', 'void')->where('void_reason', 'Retiró el servicio')->update(['status' => 'pending', 'void_reason' => null]);
            }
            $e = Enrollment::where('student_id', $student->id)->where('academic_period_id', $periodId)->where('status', 'enrolled')->first();
            if ($e) {
                $this->generator->forEnrollment($e, $user->id);
            }
        });
        $this->audit->log('finance.subscriptions_updated', $student, [], ['academic_period_id' => $periodId, 'concepts' => $wanted]);

        return $wanted;
    }

    /** Acuerdo de pago: el saldo de las cuotas elegidas pasa a N cuotas nuevas mensuales, sin recargo. */
    public function createPlan(User $user, Student $student, array $data): PaymentPlan
    {
        $this->assertStaff($user, $student->institution_id, 'finance.collect');
        $plan = DB::transaction(function () use ($user, $student, $data) {
            $charges = Charge::where('student_id', $student->id)->whereIn('id', $data['charge_ids'])->whereIn('status', Charge::OPEN)->whereNull('payment_plan_id')->lockForUpdate()->get();
            if ($charges->count() !== count(array_unique($data['charge_ids']))) {
                throw new BusinessRuleException('Elija solo cuotas pendientes que no estén ya en un acuerdo.', 'invalid_charges');
            }
            $total = $charges->sum(fn (Charge $c) => $c->balance());
            $n = (int) $data['installments'];
            $plan = PaymentPlan::create(['institution_id' => $student->institution_id, 'student_id' => $student->id, 'total' => $total, 'installments' => $n,
                'notes' => $data['notes'] ?? null, 'created_by' => $user->id]);
            $periodId = $charges->max('academic_period_id');
            $base = intdiv($total, $n);
            $first = Carbon::parse($data['first_due_on']);
            for ($i = 1; $i <= $n; $i++) {
                Charge::create([
                    'institution_id' => $student->institution_id, 'academic_period_id' => $periodId, 'student_id' => $student->id, 'payment_plan_id' => $plan->id,
                    'description' => "Acuerdo de pago — cuota {$i} de {$n}", 'amount' => $i === $n ? $total - $base * ($n - 1) : $base,
                    'due_on' => $first->copy()->addMonthsNoOverflow($i - 1)->toDateString(), 'created_by' => $user->id,
                ]);
            }
            Charge::whereIn('id', $charges->pluck('id'))->update(['status' => 'agreement', 'payment_plan_id' => $plan->id]);

            return $plan;
        });
        $this->audit->log('finance.plan_created', $plan, [], ['student_id' => $student->id, 'total' => $plan->total, 'installments' => $plan->installments]);
        $this->notifyGuardians($student, 'Acuerdo de pago registrado', "{$plan->installments} cuotas. Consulte las fechas en el estado de cuenta.", "finance-plan-{$plan->id}");

        return $plan;
    }

    public function cancelPlan(User $user, PaymentPlan $plan, string $reason): PaymentPlan
    {
        $this->assertStaff($user, $plan->institution_id, 'finance.void');
        if ($plan->status !== 'active') {
            throw new BusinessRuleException('Solo se anulan acuerdos vigentes.', 'invalid_status');
        }
        $own = Charge::where('payment_plan_id', $plan->id)->where('status', '!=', 'agreement');
        if ((clone $own)->where('paid', '>', 0)->exists()) {
            throw new BusinessRuleException('El acuerdo ya tiene pagos: anule primero esos pagos.', 'plan_has_payments');
        }
        DB::transaction(function () use ($plan, $own, $reason) {
            (clone $own)->update(['status' => 'void', 'void_reason' => 'Acuerdo anulado: '.trim($reason)]);
            Charge::where('payment_plan_id', $plan->id)->where('status', 'agreement')->get()->each(function (Charge $c) {
                $c->status = 'pending';
                $c->payment_plan_id = null;
                $c->syncStatus();
                $c->save();
            });
            $plan->update(['status' => 'cancelled']);
        });
        $this->audit->log('finance.plan_cancelled', $plan, [], ['student_id' => $plan->student_id]);

        return $plan;
    }

    /**
     * Recargo por mora: % mensual sobre el saldo vencido de cada cuota, por mes o fracción después del periodo de gracia.
     * Nunca disminuye un recargo ya causado. Las cuotas de acuerdos de pago no causan recargo.
     */
    public function applyLateFees(int $inst, ?Carbon $today = null): int
    {
        $s = $this->settings->get($inst);
        if ($s['late_fee_percent'] <= 0) {
            return 0;
        }
        $today ??= now()->startOfDay();
        $n = 0;
        Charge::with('concept')->where('institution_id', $inst)->whereIn('status', Charge::OPEN)->whereNull('payment_plan_id')
            ->where('due_on', '<', $today->copy()->subDays($s['grace_days'])->toDateString())
            ->chunkById(500, function ($rows) use ($s, $today, &$n) {
                foreach ($rows as $c) {
                    if ($c->concept && ! $c->concept->late_fee) {
                        continue;
                    }
                    $principal = max(0, $c->amount - $c->discount - $c->paid);
                    $months = intdiv((int) $c->due_on->diffInDays($today), 30) + 1;
                    $fee = (int) round($principal * $s['late_fee_percent'] / 100 * $months);
                    if ($fee > $c->late_fee) {
                        $c->update(['late_fee' => $fee]);
                        $n++;
                    }
                }
            });

        return $n;
    }

    // ── Apoyo ──

    private function closePlans(int $studentId): void
    {
        PaymentPlan::where('student_id', $studentId)->where('status', 'active')->get()->each(function (PaymentPlan $p) {
            $open = Charge::where('payment_plan_id', $p->id)->whereIn('status', Charge::OPEN)->exists();
            if (! $open) {
                $p->update(['status' => 'completed']);
            }
        });
    }

    private function nextNumber(int $inst, string $paidOn): string
    {
        Institution::whereKey($inst)->lockForUpdate()->first();
        $prefix = 'RC-'.Carbon::parse($paidOn)->year.'-';
        $last = Payment::where('institution_id', $inst)->where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');

        return $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 6, '0', STR_PAD_LEFT);
    }

    public function notifyGuardians(Student $student, string $title, ?string $body, string $dedupe): void
    {
        $this->notifications->safely(function () use ($student, $title, $body, $dedupe) {
            $student->loadMissing(['guardians', 'person']);
            $users = User::whereIn('person_id', $student->guardians->pluck('person_id'))->where('is_active', true)->pluck('id');
            $this->notifications->notify($student->institution_id, $users, 'finance', $title.' · '.$student->person->first_name, $body, '/estado-de-cuenta', $student->id, $dedupe);
        });
    }
}
