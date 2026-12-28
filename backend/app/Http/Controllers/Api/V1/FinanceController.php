<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\BankLine;
use App\Models\BankStatement;
use App\Models\Charge;
use App\Models\FeeConcept;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\PaymentPlan;
use App\Models\Student;
use App\Models\StudentBenefit;
use App\Services\Analytics\SpreadsheetExporter;
use App\Services\AuditLogger;
use App\Services\Finance\ChargeGenerator;
use App\Services\Finance\FinanceConfigService;
use App\Services\Finance\FinanceService;
use App\Services\Finance\FinanceSettings;
use App\Services\Finance\LedgerService;
use App\Services\Finance\ReconciliationService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Finanzas y cartera: tarifas, cuotas, pagos, conciliación, cartera, acuerdos y paz y salvo. */
class FinanceController extends Controller
{
    public function __construct(
        private readonly FinanceService $finance,
        private readonly LedgerService $ledger,
        private readonly FinanceConfigService $config,
        private readonly FinanceSettings $settings,
        private readonly ChargeGenerator $generator,
        private readonly ReconciliationService $reconciliation,
        private readonly SpreadsheetExporter $sheets,
        private readonly AuditLogger $audit,
    ) {}

    // ── Tablero, cartera y pagos ──────────────────────────────────────────

    public function overview(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->finance->overview($request->user(), $request->integer('academic_period_id') ?: null)]);
    }

    public function portfolio(Request $request): JsonResponse
    {
        $f = $request->validate(['bucket' => ['nullable', Rule::in(['overdue', ...array_keys(FinanceService::BUCKETS)])], 'level_id' => ['nullable', 'integer'], 'search' => ['nullable', 'string', 'max:80']]);
        $data = $this->finance->portfolio($request->user(), $f);
        $data['levels'] = AcademicLevel::whereHas('program', fn ($q) => $q->where('institution_id', $request->user()->institution_id))->where('is_active', true)->orderBy('sequence')->get(['id', 'name']);

        return response()->json(['data' => $data]);
    }

    public function portfolioExcel(Request $request): Response
    {
        abort_unless($request->user()->can('finance.reports'), 403);
        $d = $this->finance->portfolio($request->user(), []);
        $labels = FinanceService::BUCKETS;
        $rows = collect($d['rows'])->map(fn ($r) => [$r['code'], $r['name'], $r['group'], ...array_values($r['buckets']), $r['balance'], $r['days'], $r['in_plan'] ? 'Sí' : 'No'])->all();
        $rows[] = ['', 'Total', '', ...array_values($d['totals']['buckets']), $d['totals']['balance'], '', ''];
        $this->audit->log('finance.portfolio_exported', null, [], ['rows' => count($d['rows'])]);

        return $this->xlsx($this->sheets->xlsx([[
            'name' => 'Cartera', 'title' => 'Cartera por edades · corte '.now()->format('d/m/Y'), 'notes' => ['Valores en pesos colombianos. Documento con datos personales (Ley 1581): no compartir.'],
            'header' => ['Código', 'Estudiante', 'Grupo', ...array_values($labels), 'Saldo total', 'Días de mora', 'Acuerdo de pago'], 'rows' => $rows,
        ]]), 'cartera-'.now()->format('Y-m-d'));
    }

    public function payments(Request $request): JsonResponse
    {
        $f = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'method' => ['nullable', Rule::in(array_keys(Payment::METHODS))],
            'status' => ['nullable', Rule::in(['valid', 'void'])], 'search' => ['nullable', 'string', 'max:80']]);
        $rows = $this->finance->payments($request->user(), $f);

        return response()->json(['data' => $rows->map(fn ($p) => $this->finance->paymentRow($p))->values(),
            'meta' => ['total' => $rows->where('status', 'valid')->sum('amount'), 'count' => $rows->count(), 'methods' => Payment::METHODS]]);
    }

    /** Exportación contable: un renglón por aplicación de pago a concepto, para el programa contable. */
    public function paymentsExcel(Request $request): Response
    {
        abort_unless($request->user()->can('finance.reports'), 403);
        $f = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);
        $rows = [];
        foreach ($this->finance->payments($request->user(), [...$f, 'status' => 'valid']) as $p) {
            foreach ($p->allocations as $a) {
                $rows[] = [$p->paid_on->format('Y-m-d'), $p->number, $p->student?->student_code, $p->student?->person->full_name, $a->charge?->concept?->name ?? 'Otro cobro',
                    $a->charge?->description, Payment::METHODS[$p->method], $p->bank_reference, $a->amount];
            }
        }
        $this->audit->log('finance.payments_exported', null, [], ['from' => $f['from'], 'to' => $f['to'], 'rows' => count($rows)]);

        return $this->xlsx($this->sheets->xlsx([[
            'name' => 'Recaudo', 'title' => "Recaudo del {$f['from']} al {$f['to']}", 'notes' => ['Un renglón por cada concepto pagado. Pagos anulados excluidos.'],
            'header' => ['Fecha', 'Recibo', 'Código', 'Estudiante', 'Concepto', 'Cuota', 'Medio de pago', 'Referencia', 'Valor'], 'rows' => $rows,
        ]]), "recaudo-{$f['from']}-{$f['to']}");
    }

    // ── Cuenta del estudiante ─────────────────────────────────────────────

    public function search(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('finance.view'), 403);
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }
        $students = Student::with(['person', 'enrollments' => fn ($e) => $e->where('status', 'enrolled')->with('group:id,code')->latest('academic_period_id')])
            ->where('institution_id', $request->user()->institution_id)
            ->where(fn ($w) => $w->where('student_code', 'like', "%{$q}%")->orWhereHas('person', fn ($p) => $p->where('document_number', 'like', "%{$q}%")
                ->orWhere(\DB::raw("CONCAT(first_name,' ',last_name)"), 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%")))
            ->limit(10)->get();

        return response()->json(['data' => $students->map(fn ($s) => ['id' => $s->id, 'name' => $s->person->full_name, 'code' => $s->student_code,
            'group' => $s->enrollments->first()?->group?->code])->values()]);
    }

    public function account(Request $request, Student $student): JsonResponse
    {
        abort_unless($request->user()->can('finance.view'), 403);

        return response()->json(['data' => $this->finance->statement($request->user(), $student)]);
    }

    public function family(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->finance->family($request->user())]);
    }

    public function pay(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'paid_on' => ['required', 'date', 'before_or_equal:today'], 'amount' => ['required', 'integer', 'min:1', 'max:999999999'],
            'method' => ['required', Rule::in(array_keys(Payment::METHODS))], 'bank_reference' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:500'], 'charge_ids' => ['nullable', 'array'], 'charge_ids.*' => ['integer'],
        ], [], ['paid_on' => 'la fecha', 'amount' => 'el valor', 'method' => 'el medio de pago']);
        $p = $this->ledger->pay($request->user(), $student, $data);

        return response()->json(['data' => ['id' => $p->id, 'number' => $p->number], 'message' => "Pago registrado. Recibo {$p->number}."], 201);
    }

    public function voidPayment(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']], [], ['reason' => 'el motivo']);
        $p = $this->ledger->voidPayment($request->user(), $payment, $data['reason']);

        return response()->json(['message' => "Recibo {$p->number} anulado."]);
    }

    public function receipt(Request $request, Payment $payment): Response
    {
        $student = $payment->student()->with('person')->firstOrFail();
        abort_unless($this->finance->canSee($request->user(), $student) && ($request->user()->can('finance.view') || $payment->status === 'valid'), 403);
        $payment->load(['allocations.charge', 'receiver:id,name']);
        $institution = Institution::findOrFail($payment->institution_id);
        $balance = Charge::where('student_id', $student->id)->whereIn('status', Charge::OPEN)->get()->sum(fn ($c) => $c->balance());
        $this->audit->log('finance.receipt_downloaded', $payment, [], ['number' => $payment->number]);
        $pdf = Pdf::loadView('finance.receipt', ['p' => $payment, 's' => $student, 'institution' => $institution, 'balance' => $balance, 'methods' => Payment::METHODS])
            ->setPaper('letter')->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])->output();

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="recibo-'.Str::slug($payment->number).'.pdf"']);
    }

    public function addCharge(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'academic_period_id' => ['required', Rule::exists('academic_periods', 'id')->where('institution_id', $student->institution_id)],
            'fee_concept_id' => ['nullable', 'integer'], 'description' => ['required', 'string', 'min:3', 'max:150'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999'], 'due_on' => ['required', 'date'],
        ], [], ['description' => 'la descripción', 'amount' => 'el valor', 'due_on' => 'el vencimiento']);
        $this->ledger->addCharge($request->user(), $student, $data);

        return response()->json(['message' => 'Cobro agregado.'], 201);
    }

    public function voidCharge(Request $request, Charge $charge): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:300']], [], ['reason' => 'el motivo']);
        $this->ledger->voidCharge($request->user(), $charge, $data['reason']);

        return response()->json(['message' => 'Cuota anulada.']);
    }

    public function addBenefit(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'academic_period_id' => ['required', Rule::exists('academic_periods', 'id')->where('institution_id', $student->institution_id)],
            'fee_concept_id' => ['nullable', Rule::exists('fee_concepts', 'id')->where('institution_id', $student->institution_id)],
            'kind' => ['required', Rule::in(array_keys(StudentBenefit::KINDS))], 'value' => ['required', 'integer', 'min:1', 'max:999999999'],
            'reason' => ['required', 'string', 'min:3', 'max:150'],
        ], [], ['value' => 'el valor', 'reason' => 'el motivo']);
        $this->ledger->addBenefit($request->user(), $student, $data);

        return response()->json(['message' => 'Descuento registrado. Las cuotas sin pagos se recalcularon.'], 201);
    }

    public function removeBenefit(Request $request, StudentBenefit $benefit): JsonResponse
    {
        $this->ledger->removeBenefit($request->user(), $benefit);

        return response()->json(['message' => 'Descuento retirado.']);
    }

    public function subscriptions(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'academic_period_id' => ['required', Rule::exists('academic_periods', 'id')->where('institution_id', $student->institution_id)],
            'fee_concept_ids' => ['present', 'array'], 'fee_concept_ids.*' => ['integer'],
        ]);
        $this->ledger->setSubscriptions($request->user(), $student, $data['academic_period_id'], $data['fee_concept_ids']);

        return response()->json(['message' => 'Servicios actualizados.']);
    }

    public function createPlan(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'charge_ids' => ['required', 'array', 'min:1'], 'charge_ids.*' => ['integer'], 'installments' => ['required', 'integer', 'min:2', 'max:12'],
            'first_due_on' => ['required', 'date', 'after_or_equal:today'], 'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['charge_ids' => 'las cuotas', 'installments' => 'el número de cuotas', 'first_due_on' => 'la primera fecha']);
        $plan = $this->ledger->createPlan($request->user(), $student, $data);

        return response()->json(['data' => ['id' => $plan->id], 'message' => "Acuerdo de pago creado en {$plan->installments} cuotas."], 201);
    }

    public function cancelPlan(Request $request, PaymentPlan $plan): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:300']], [], ['reason' => 'el motivo']);
        $this->ledger->cancelPlan($request->user(), $plan, $data['reason']);

        return response()->json(['message' => 'Acuerdo anulado. Las cuotas originales volvieron a quedar pendientes.']);
    }

    public function clearance(Request $request, Student $student): JsonResponse
    {
        $doc = $this->finance->issueClearance($request->user(), $student);

        return response()->json(['data' => ['id' => $doc->id, 'number' => $doc->number], 'message' => "Paz y salvo {$doc->number} expedido."], 201);
    }

    public function remind(Request $request): JsonResponse
    {
        $data = $request->validate(['student_ids' => ['nullable', 'array'], 'student_ids.*' => ['integer']]);
        $n = $this->finance->remind($request->user(), $data['student_ids'] ?? null);
        $this->audit->log('finance.reminders_sent', null, [], ['students' => $n]);

        return response()->json(['data' => ['students' => $n], 'message' => $n ? "Recordatorio enviado a las familias de {$n} estudiante(s)." : 'No hay saldos vencidos para recordar.']);
    }

    // ── Conciliación bancaria ─────────────────────────────────────────────

    public function statements(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('finance.collect'), 403);
        $list = BankStatement::with('uploader:id,name')->withCount(['bankLines as pending' => fn ($q) => $q->where('status', 'unmatched')])
            ->where('institution_id', $request->user()->institution_id)->latest()->limit(30)->get();

        return response()->json(['data' => $list->map(fn ($s) => ['id' => $s->id, 'file_name' => $s->file_name, 'lines' => $s->lines, 'pending' => $s->pending,
            'uploaded_by' => $s->uploader?->name, 'created_at' => $s->created_at->toIso8601String()])->values()]);
    }

    public function importStatement(Request $request): JsonResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx']], [], ['file' => 'el extracto']);
        $st = $this->reconciliation->import($request->user(), $request->file('file'));

        return response()->json(['data' => ['id' => $st->id], 'message' => "Extracto cargado: {$st->lines} abono(s) por conciliar."], 201);
    }

    public function statement(Request $request, BankStatement $statement): JsonResponse
    {
        abort_unless($request->user()->can('finance.collect') && $statement->institution_id === $request->user()->institution_id, 403);
        $lines = $statement->bankLines()->with(['suggestedStudent.person', 'payment:id,number'])->orderBy('posted_on')->orderBy('id')->get();
        $balances = Charge::whereIn('student_id', $lines->pluck('suggested_student_id')->filter()->unique())->whereIn('status', Charge::OPEN)->get()
            ->groupBy('student_id')->map(fn ($cs) => $cs->sum(fn ($c) => $c->balance()));

        return response()->json(['data' => [
            'id' => $statement->id, 'file_name' => $statement->file_name, 'created_at' => $statement->created_at->toIso8601String(),
            'lines' => $lines->map(fn (BankLine $l) => [
                'id' => $l->id, 'posted_on' => $l->posted_on->toDateString(), 'description' => $l->description, 'reference' => $l->reference, 'amount' => $l->amount,
                'status' => $l->status, 'status_label' => BankLine::STATUSES[$l->status], 'payment' => $l->payment?->number,
                'student' => $l->suggestedStudent ? ['id' => $l->suggestedStudent->id, 'name' => $l->suggestedStudent->person->full_name, 'code' => $l->suggestedStudent->student_code,
                    'balance' => $balances[$l->suggested_student_id] ?? 0] : null,
            ])->values(),
        ]]);
    }

    public function matchLine(Request $request, BankLine $line): JsonResponse
    {
        $data = $request->validate(['student_id' => ['required', 'integer']]);
        $line = $this->reconciliation->match($request->user(), $line, $data['student_id']);

        return response()->json(['message' => 'Conciliado. Recibo '.$line->payment->number.'.']);
    }

    public function ignoreLine(Request $request, BankLine $line): JsonResponse
    {
        $data = $request->validate(['ignore' => ['required', 'boolean']]);
        $this->reconciliation->ignore($request->user(), $line, $data['ignore']);

        return response()->json(['message' => $data['ignore'] ? 'Línea marcada como «No corresponde».' : 'Línea pendiente de nuevo.']);
    }

    public function matchSuggested(Request $request, BankStatement $statement): JsonResponse
    {
        $r = $this->reconciliation->matchSuggested($request->user(), $statement);

        return response()->json(['data' => $r, 'message' => "{$r['matched']} línea(s) conciliada(s)".($r['errors'] ? ', '.count($r['errors']).' con error' : '').'.']);
    }

    // ── Configuración ─────────────────────────────────────────────────────

    public function configuration(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('finance.view'), 403);
        $periodId = $request->integer('academic_period_id') ?: AcademicPeriod::currentFor($user->institution_id)?->id;

        return response()->json(['data' => [
            'academic_period_id' => $periodId,
            'periods' => AcademicPeriod::where('institution_id', $user->institution_id)->where('status', '!=', 'closed')->orderBy('starts_on')->get(['id', 'name']),
            'concepts' => $this->config->concepts($user->institution_id),
            'kinds' => FeeConcept::KINDS,
            'schedules' => $periodId ? $this->config->schedules($user->institution_id, $periodId) : [],
            'levels' => AcademicLevel::whereHas('program', fn ($q) => $q->where('institution_id', $user->institution_id))->where('is_active', true)->orderBy('sequence')->get(['id', 'name']),
            'settings' => $this->settings->get($user->institution_id),
            'can_manage' => $user->can('finance.manage'),
        ]]);
    }

    public function saveConcepts(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('finance.manage'), 403);
        $data = $request->validate([
            'concepts' => ['required', 'array', 'min:1', 'max:30'], 'concepts.*.id' => ['nullable', 'integer'], 'concepts.*.name' => ['required', 'string', 'min:3', 'max:80', 'distinct'],
            'concepts.*.kind' => ['required', Rule::in(array_keys(FeeConcept::KINDS))], 'concepts.*.is_optional' => ['boolean'], 'concepts.*.late_fee' => ['boolean'], 'concepts.*.is_active' => ['boolean'],
        ], [], ['concepts.*.name' => 'el nombre']);

        return response()->json(['data' => $this->config->saveConcepts($request->user(), array_map(fn ($c) => $c + ['is_optional' => false, 'late_fee' => true, 'is_active' => true], $data['concepts'])), 'message' => 'Conceptos guardados.']);
    }

    public function saveSchedules(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('finance.manage'), 403);
        $data = $request->validate([
            'academic_period_id' => ['required', Rule::exists('academic_periods', 'id')->where('institution_id', $request->user()->institution_id)],
            'schedules' => ['present', 'array', 'max:200'], 'schedules.*.id' => ['nullable', 'integer'], 'schedules.*.fee_concept_id' => ['required', 'integer'],
            'schedules.*.academic_level_id' => ['nullable', 'integer'], 'schedules.*.amount' => ['required', 'integer', 'min:0', 'max:999999999'],
            'schedules.*.installments' => ['required', 'integer', 'min:1', 'max:12'], 'schedules.*.first_due_on' => ['required', 'date'],
        ], [], ['schedules.*.amount' => 'el valor', 'schedules.*.installments' => 'las cuotas', 'schedules.*.first_due_on' => 'el primer vencimiento']);
        $keys = collect($data['schedules'])->map(fn ($s) => $s['fee_concept_id'].'-'.($s['academic_level_id'] ?? 0));
        if ($keys->duplicates()->isNotEmpty()) {
            return response()->json(['message' => 'Hay dos tarifas para el mismo concepto y grado.', 'code' => 'duplicate_schedule'], 422);
        }

        return response()->json(['data' => $this->config->saveSchedules($request->user(), $data['academic_period_id'], $data['schedules']), 'message' => 'Tarifas guardadas.']);
    }

    public function generate(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('finance.manage'), 403);
        $data = $request->validate(['academic_period_id' => ['required', Rule::exists('academic_periods', 'id')->where('institution_id', $request->user()->institution_id)]]);
        $r = $this->generator->forPeriod($request->user()->institution_id, $data['academic_period_id'], $request->user()->id);
        $this->audit->log('finance.charges_generated', null, [], $r + ['academic_period_id' => $data['academic_period_id']]);

        return response()->json(['data' => $r, 'message' => "{$r['created']} cuota(s) nueva(s) para {$r['students']} estudiante(s) matriculado(s)."]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('finance.manage'), 403);
        $data = $request->validate([
            'late_fee_percent' => ['required', 'numeric', 'min:0', 'max:5'], 'grace_days' => ['required', 'integer', 'min:0', 'max:60'],
            'require_clearance' => ['required', 'boolean'], 'bank_name' => ['nullable', 'string', 'max:80'], 'bank_account' => ['nullable', 'string', 'max:40'],
            'bank_account_type' => ['nullable', 'string', 'max:30'], 'instructions' => ['nullable', 'string', 'max:500'],
        ], [], ['late_fee_percent' => 'el recargo', 'grace_days' => 'los días de gracia']);
        $s = $this->settings->save($request->user()->institution_id, $data, $request->user()->id);
        $this->audit->log('finance.settings_saved', null, [], ['late_fee_percent' => $s['late_fee_percent'], 'require_clearance' => $s['require_clearance']]);

        return response()->json(['data' => $s, 'message' => 'Reglas guardadas.']);
    }

    public function applyLateFees(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('finance.manage'), 403);
        $n = $this->ledger->applyLateFees($request->user()->institution_id);

        return response()->json(['data' => ['updated' => $n], 'message' => $n ? "Recargo actualizado en {$n} cuota(s)." : 'No hay recargos nuevos por aplicar.']);
    }

    private function xlsx(string $bytes, string $name): Response
    {
        return response($bytes, 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'.xlsx"', 'Cache-Control' => 'private, no-store']);
    }
}
