<?php

namespace App\Services\Finance;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\FeeConcept;
use App\Models\FeeSubscription;
use App\Models\IssuedDocument;
use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Models\Student;
use App\Models\StudentBenefit;
use App\Models\User;
use App\Services\Documents\DocumentService;
use App\Support\InstitutionContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Consultas de tesorería: estado de cuenta, cartera, recaudo, recordatorios y paz y salvo. */
class FinanceService
{
    public const BUCKETS = ['current' => 'Por vencer (30 días)', 'd30' => '1 a 30 días', 'd60' => '31 a 60 días', 'd90' => '61 a 90 días', 'd90plus' => 'Más de 90 días'];

    public function __construct(
        private readonly LedgerService $ledger,
        private readonly FinanceSettings $settings,
        private readonly DocumentService $documents,
    ) {}

    // ── Acceso ──

    public function canSee(User $user, Student $student): bool
    {
        if (! InstitutionContext::sameInstitution($user, $student->institution_id)) {
            return false;
        }
        if ($user->can('finance.view')) {
            return true;
        }

        return $user->can('finance.view_own') && $user->person_id && $student->guardians()->where('guardians.person_id', $user->person_id)->exists();
    }

    public static function bucket(?Carbon $dueOn, Carbon $today): string
    {
        if (! $dueOn || $dueOn->gte($today)) {
            return 'current';
        }
        $days = (int) $dueOn->diffInDays($today);

        return $days <= 30 ? 'd30' : ($days <= 60 ? 'd60' : ($days <= 90 ? 'd90' : 'd90plus'));
    }

    // ── Estado de cuenta ──

    public function statement(User $user, Student $student, bool $family = false): array
    {
        abort_unless($this->canSee($user, $student), 403);
        $student->loadMissing(['person']);
        $today = now()->startOfDay();
        $charges = Charge::with('concept')->where('student_id', $student->id)->where('status', '!=', 'void')->orderBy('due_on')->orderBy('id')->get();
        $payments = Payment::with(['allocations.charge:id,description', 'receiver:id,name'])->where('student_id', $student->id)->latest('paid_on')->latest('id')->get();
        $open = $charges->filter(fn (Charge $c) => $c->balance() > 0);
        $overdue = $open->filter(fn (Charge $c) => $c->due_on->lt($today));
        $periods = AcademicPeriod::whereIn('id', $charges->pluck('academic_period_id')->push(AcademicPeriod::currentFor($student->institution_id)?->id)->filter()->unique())
            ->orderBy('starts_on')->get(['id', 'name']);
        $current = AcademicPeriod::currentFor($student->institution_id);
        $enrollment = Enrollment::with('group:id,code')->where('student_id', $student->id)->where('status', 'enrolled')->latest('academic_period_id')->first();
        $s = $this->settings->get($student->institution_id);
        $clearance = IssuedDocument::where('student_id', $student->id)->where('type', 'clearance')->whereNull('revoked_at')->latest('issued_at')->first();

        $out = [
            'student' => ['id' => $student->id, 'name' => $student->person->full_name, 'code' => $student->student_code, 'group' => $enrollment?->group?->code],
            'reference' => $student->student_code,
            'bank' => ['name' => $s['bank_name'], 'account' => $s['bank_account'], 'type' => $s['bank_account_type'], 'instructions' => $s['instructions']],
            'totals' => [
                'balance' => $open->sum(fn ($c) => $c->balance()),
                'overdue' => $overdue->sum(fn ($c) => $c->balance()),
                'late_fees' => $open->sum('late_fee'),
                'paid_year' => $payments->where('status', 'valid')->filter(fn ($p) => $p->paid_on->year === $today->year)->sum('amount'),
            ],
            'next_due' => ($n = $open->first(fn ($c) => $c->due_on->gte($today))) ? ['description' => $n->description, 'due_on' => $n->due_on->toDateString(), 'amount' => $n->balance()] : null,
            'charges' => $charges->map(fn (Charge $c) => $this->chargeRow($c, $today))->values(),
            'payments' => $payments->when($family, fn ($p) => $p->where('status', 'valid'))->map(fn (Payment $p) => [
                'id' => $p->id, 'number' => $p->number, 'paid_on' => $p->paid_on->toDateString(), 'amount' => $p->amount, 'method' => $p->method,
                'method_label' => Payment::METHODS[$p->method], 'bank_reference' => $family ? null : $p->bank_reference, 'status' => $p->status,
                'void_reason' => $p->void_reason, 'received_by' => $family ? null : $p->receiver?->name,
                'applied_to' => $p->allocations->map(fn ($a) => ['description' => $a->charge?->description, 'amount' => $a->amount])->values(),
            ])->values(),
            'plans' => PaymentPlan::where('student_id', $student->id)->latest()->get()->map(fn (PaymentPlan $p) => [
                'id' => $p->id, 'total' => $p->total, 'installments' => $p->installments, 'status' => $p->status, 'status_label' => PaymentPlan::STATUSES[$p->status],
                'created_at' => $p->created_at->toDateString(), 'notes' => $family ? null : $p->notes,
            ])->values(),
            'clearance' => $clearance ? ['id' => $clearance->id, 'number' => $clearance->number, 'issued_at' => $clearance->issued_at->toIso8601String()] : null,
            'can_clear' => $overdue->isEmpty() && ! PaymentPlan::where('student_id', $student->id)->where('status', 'active')->exists(),
            'periods' => $periods,
            'current_period_id' => $current?->id,
        ];
        if (! $family) {
            $out['benefits'] = StudentBenefit::with(['concept:id,name', 'creator:id,name'])->where('student_id', $student->id)->latest()->get()->map(fn (StudentBenefit $b) => [
                'id' => $b->id, 'academic_period_id' => $b->academic_period_id, 'concept' => $b->concept?->name ?? 'Todos los conceptos', 'fee_concept_id' => $b->fee_concept_id,
                'kind' => $b->kind, 'value' => $b->value, 'reason' => $b->reason, 'by' => $b->creator?->name,
            ])->values();
            $out['subscriptions'] = FeeSubscription::where('student_id', $student->id)->get(['academic_period_id', 'fee_concept_id']);
            $out['optional_concepts'] = FeeConcept::where('institution_id', $student->institution_id)->where('is_optional', true)->where('is_active', true)->orderBy('sort')->get(['id', 'name']);
            $out['concepts'] = FeeConcept::where('institution_id', $student->institution_id)->where('is_active', true)->orderBy('sort')->get(['id', 'name', 'kind']);
            $out['can'] = ['collect' => $user->can('finance.collect'), 'void' => $user->can('finance.void'), 'manage' => $user->can('finance.manage')];
        }

        return $out;
    }

    public function chargeRow(Charge $c, Carbon $today): array
    {
        return [
            'id' => $c->id, 'academic_period_id' => $c->academic_period_id, 'description' => $c->description, 'concept' => $c->concept?->name,
            'kind' => $c->concept?->kind, 'due_on' => $c->due_on->toDateString(), 'amount' => $c->amount, 'discount' => $c->discount, 'late_fee' => $c->late_fee,
            'total' => $c->total(), 'paid' => $c->paid, 'balance' => $c->balance(), 'status' => $c->status, 'status_label' => Charge::STATUSES[$c->status],
            'overdue' => $c->balance() > 0 && $c->due_on->lt($today), 'in_plan' => $c->payment_plan_id !== null,
        ];
    }

    /** Estados de cuenta de los hijos del acudiente. */
    public function family(User $user): array
    {
        abort_unless($user->can('finance.view_own'), 403);
        if (! $user->person_id) {
            return ['children' => []];
        }
        $students = Student::with('person')->whereHas('guardians', fn ($q) => $q->where('guardians.person_id', $user->person_id))->get()
            ->sortBy(fn ($s) => $s->person->first_name);

        return ['children' => $students->map(fn ($s) => $this->statement($user, $s, true))->values()];
    }

    // ── Cartera y recaudo ──

    /** Estudiantes con saldo, por edades de la deuda. */
    public function portfolio(User $user, array $f): array
    {
        abort_unless($user->can('finance.view'), 403);
        $inst = $user->institution_id;
        $today = now()->startOfDay();
        $period = AcademicPeriod::currentFor($inst);
        // Cartera = lo vencido + lo que vence en los próximos 30 días (no las cuotas futuras del año).
        $charges = Charge::where('institution_id', $inst)->whereIn('status', Charge::OPEN)->where('due_on', '<=', $today->copy()->addDays(30)->toDateString())->get(['id', 'student_id', 'amount', 'discount', 'late_fee', 'paid', 'due_on', 'status', 'payment_plan_id']);
        $byStudent = $charges->groupBy('student_id');
        $students = Student::with(['person', 'enrollments' => fn ($q) => $q->where('status', 'enrolled')->with('group:id,code,academic_level_id')->latest('academic_period_id')])
            ->whereIn('id', $byStudent->keys())->get()->keyBy('id');
        $rows = $byStudent->map(function (Collection $cs, $sid) use ($students, $today) {
            $s = $students[$sid] ?? null;
            $buckets = array_fill_keys(array_keys(self::BUCKETS), 0);
            $oldest = null;
            foreach ($cs as $c) {
                $b = $c->balance();
                if ($b <= 0) {
                    continue;
                }
                $k = self::bucket($c->due_on, $today);
                $buckets[$k] += $b;
                if ($k !== 'current' && (! $oldest || $c->due_on->lt($oldest))) {
                    $oldest = $c->due_on;
                }
            }
            $g = $s?->enrollments->first()?->group;

            return [
                'student_id' => (int) $sid, 'name' => $s ? trim($s->person->last_name.' '.($s->person->second_last_name ?? '')).', '.$s->person->first_name : null, 'code' => $s?->student_code, 'group' => $g?->code, 'level_id' => $g?->academic_level_id,
                'balance' => array_sum($buckets), 'overdue' => array_sum($buckets) - $buckets['current'], 'buckets' => $buckets,
                'days' => $oldest ? (int) $oldest->diffInDays($today) : 0, 'bucket' => $oldest ? self::bucket($oldest, $today) : 'current',
                'in_plan' => $cs->contains(fn ($c) => $c->payment_plan_id !== null),
            ];
        })->filter(fn ($r) => $r['balance'] > 0)->values();

        $filtered = $rows
            ->when(! empty($f['level_id']), fn ($c) => $c->where('level_id', (int) $f['level_id']))
            ->when(($f['bucket'] ?? null) === 'overdue', fn ($c) => $c->where('overdue', '>', 0))
            ->when(! empty($f['bucket']) && $f['bucket'] !== 'overdue', fn ($c) => $c->where('bucket', $f['bucket']));
        if ($q = Str::lower(Str::ascii(trim($f['search'] ?? '')))) {
            $filtered = $filtered->filter(fn ($r) => str_contains(Str::lower(Str::ascii($r['name'].' '.$r['code'])), $q));
        }
        $totals = array_fill_keys(array_keys(self::BUCKETS), 0);
        foreach ($rows as $r) {
            foreach ($r['buckets'] as $k => $v) {
                $totals[$k] += $v;
            }
        }

        return [
            'academic_period' => $period?->only(['id', 'name']),
            'totals' => ['balance' => array_sum($totals), 'overdue' => array_sum($totals) - $totals['current'], 'buckets' => $totals,
                'students' => $rows->count(), 'overdue_students' => $rows->where('overdue', '>', 0)->count()],
            'buckets' => collect(self::BUCKETS)->map(fn ($l, $k) => ['key' => $k, 'label' => $l])->values(),
            'rows' => $filtered->sortByDesc('overdue')->values(),
        ];
    }

    /** Tablero de tesorería: recaudo del mes, cartera y recaudo por grado. */
    public function overview(User $user, ?int $periodId): array
    {
        abort_unless($user->can('finance.view'), 403);
        $inst = $user->institution_id;
        $period = $periodId ? AcademicPeriod::where('institution_id', $inst)->findOrFail($periodId) : AcademicPeriod::currentFor($inst);
        $today = now()->startOfDay();
        $monthStart = $today->copy()->startOfMonth();
        $valid = Payment::where('institution_id', $inst)->where('status', 'valid');
        $charges = $period ? Charge::with('student.enrollments.group')->where('academic_period_id', $period->id)->whereNotIn('status', ['void'])->get() : collect();
        $dueToDate = $charges->filter(fn ($c) => $c->due_on->lte($today) && $c->status !== 'agreement');
        $billed = $dueToDate->sum(fn ($c) => $c->total());
        $collected = $dueToDate->sum('paid');
        $levels = AcademicLevel::whereIn('id', $charges->map(fn ($c) => $c->student?->enrollments->firstWhere('academic_period_id', $period?->id)?->group?->academic_level_id)->filter()->unique())
            ->orderBy('sequence')->get(['id', 'name']);
        $byLevel = $levels->map(function ($l) use ($dueToDate, $period, $today) {
            $cs = $dueToDate->filter(fn ($c) => $c->student?->enrollments->firstWhere('academic_period_id', $period->id)?->group?->academic_level_id === $l->id);
            $billed = $cs->sum(fn ($c) => $c->total());

            return ['level' => $l->name, 'billed' => $billed, 'collected' => $cs->sum('paid'),
                'overdue' => $cs->sum(fn ($c) => $c->due_on->lt($today) ? $c->balance() : 0), 'rate' => $billed ? round($cs->sum('paid') / $billed * 100, 1) : null];
        })->values();
        $months = collect(range(5, 0))->map(function ($i) use ($inst, $today) {
            $m = $today->copy()->startOfMonth()->subMonths($i);

            return ['month' => $m->format('Y-m'), 'label' => Str::ucfirst($m->locale('es')->translatedFormat('M Y')),
                'collected' => (int) Payment::where('institution_id', $inst)->where('status', 'valid')->whereBetween('paid_on', [$m->toDateString(), $m->copy()->endOfMonth()->toDateString()])->sum('amount')];
        })->values();
        $p = $this->portfolio($user, []);

        return [
            'academic_period' => $period?->only(['id', 'name']),
            'month' => ['collected' => (int) (clone $valid)->where('paid_on', '>=', $monthStart->toDateString())->sum('amount'),
                'payments' => (clone $valid)->where('paid_on', '>=', $monthStart->toDateString())->count(),
                'by_method' => (clone $valid)->where('paid_on', '>=', $monthStart->toDateString())->selectRaw('method, sum(amount) total')->groupBy('method')->pluck('total', 'method')->map(fn ($v) => (int) $v)],
            'billed_to_date' => $billed, 'collected_to_date' => $collected, 'rate' => $billed ? round($collected / $billed * 100, 1) : null,
            'portfolio' => $p['totals'],
            'by_level' => $byLevel,
            'months' => $months,
            'periods' => AcademicPeriod::where('institution_id', $inst)->where('status', '!=', 'closed')->orderBy('starts_on')->get(['id', 'name']),
            'settings' => $this->settings->get($inst),
            'can' => ['manage' => $user->can('finance.manage'), 'collect' => $user->can('finance.collect'), 'void' => $user->can('finance.void'), 'reports' => $user->can('finance.reports')],
        ];
    }

    /** Pagos registrados en un rango (para la lista y la exportación contable). */
    public function payments(User $user, array $f): Collection
    {
        abort_unless($user->can('finance.view'), 403);

        return Payment::with(['student.person', 'allocations.charge.concept', 'receiver:id,name'])->where('institution_id', $user->institution_id)
            ->when(! empty($f['from']), fn ($q) => $q->where('paid_on', '>=', $f['from']))
            ->when(! empty($f['to']), fn ($q) => $q->where('paid_on', '<=', $f['to']))
            ->when(! empty($f['method']), fn ($q) => $q->where('method', $f['method']))
            ->when(! empty($f['status']), fn ($q) => $q->where('status', $f['status']))
            ->when(! empty($f['search']), function ($q) use ($f) {
                $s = trim($f['search']);
                $q->where(fn ($w) => $w->where('number', 'like', "%{$s}%")->orWhereHas('student', fn ($st) => $st->where('student_code', 'like', "%{$s}%")
                    ->orWhereHas('person', fn ($p) => $p->where(DB::raw("CONCAT(first_name,' ',last_name)"), 'like', "%{$s}%"))));
            })
            ->orderByDesc('paid_on')->orderByDesc('id')->limit(500)->get();
    }

    public function paymentRow(Payment $p): array
    {
        return [
            'id' => $p->id, 'number' => $p->number, 'paid_on' => $p->paid_on->toDateString(), 'amount' => $p->amount, 'method' => $p->method,
            'method_label' => Payment::METHODS[$p->method], 'bank_reference' => $p->bank_reference, 'status' => $p->status, 'void_reason' => $p->void_reason,
            'student_id' => $p->student_id, 'student' => $p->student?->person->full_name, 'code' => $p->student?->student_code, 'received_by' => $p->receiver?->name,
            'applied_to' => $p->allocations->map(fn ($a) => ['description' => $a->charge?->description, 'amount' => $a->amount])->values(),
        ];
    }

    // ── Recordatorios y paz y salvo ──

    /** Avisa en la campana a las familias con saldo vencido (una vez por semana por estudiante). */
    public function remind(User $user, ?array $studentIds = null): int
    {
        abort_unless($user->can('finance.collect'), 403);
        $today = now()->startOfDay();
        $rows = collect($this->portfolio($user, ['bucket' => 'overdue'])['rows'])
            ->when($studentIds, fn ($c) => $c->whereIn('student_id', $studentIds));
        $week = $today->format('o-W');
        foreach ($rows as $r) {
            $student = Student::find($r['student_id']);
            $this->ledger->notifyGuardians($student, 'Saldo vencido: $ '.number_format($r['overdue'], 0, ',', '.'),
                'Consulte el estado de cuenta y la referencia de pago. Si ya pagó, ignore este aviso.', "finance-reminder-{$student->id}-{$week}");
        }

        return $rows->count();
    }

    /** Saldo vencido del estudiante a hoy (cuotas abiertas con vencimiento pasado). */
    public function overdueBalance(int $studentId): int
    {
        return Charge::where('student_id', $studentId)->whereIn('status', Charge::OPEN)->where('due_on', '<', now()->toDateString())->get()->sum(fn ($c) => $c->balance());
    }

    public function issueClearance(User $user, Student $student): IssuedDocument
    {
        $this->ledger->assertStaff($user, $student->institution_id, 'finance.collect');
        $overdue = $this->overdueBalance($student->id);
        if ($overdue > 0) {
            throw new BusinessRuleException('No se puede expedir: tiene saldo vencido de $ '.number_format($overdue, 0, ',', '.').'.', 'has_debt');
        }
        if (PaymentPlan::where('student_id', $student->id)->where('status', 'active')->exists()) {
            throw new BusinessRuleException('No se puede expedir: tiene un acuerdo de pago vigente.', 'active_plan');
        }
        $period = AcademicPeriod::currentFor($student->institution_id);
        $upcoming = Charge::where('student_id', $student->id)->whereIn('status', Charge::OPEN)->where('due_on', '>=', now()->toDateString())->exists();

        return $this->documents->issueClearance($user, $student, $period->id, ['cut_off' => now()->toDateString(), 'upcoming' => $upcoming]);
    }
}
