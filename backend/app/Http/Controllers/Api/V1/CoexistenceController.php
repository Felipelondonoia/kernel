<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CoexistenceCase;
use App\Models\CoexistenceCaseStep;
use App\Models\CoexistenceCitation;
use App\Models\CoexistenceCommitment;
use App\Models\CoexistenceReferral;
use App\Models\Student;
use App\Services\Coexistence\CoexistencePresenter;
use App\Services\Coexistence\CoexistenceService;
use App\Support\InstitutionContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Convivencia escolar: casos, ruta de atención, bitácora, citaciones, compromisos y remisiones. */
class CoexistenceController extends Controller
{
    public function __construct(private readonly CoexistenceService $service, private readonly CoexistencePresenter $presenter) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'status' => ['nullable', Rule::in([...array_keys(CoexistenceCase::STATUSES), 'active'])],
            'situation_type' => ['nullable', 'integer', 'in:1,2,3'],
            'search' => ['nullable', 'string', 'max:100'],
            'mine' => ['nullable', 'boolean'],
            'overdue' => ['nullable', 'boolean'],
        ]);
        $inst = InstitutionContext::idFor($user);
        $today = $this->service->today($inst)->toDateString();
        $q = $this->service->visibleQuery($user)
            ->when($data['status'] ?? null, fn ($q, $s) => $s === 'active' ? $q->where('status', '!=', 'closed') : $q->where('status', $s))
            ->when($data['situation_type'] ?? null, fn ($q, $t) => $q->where('situation_type', $t))
            ->when($request->boolean('mine'), fn ($q) => $q->where('responsible_id', $user->id))
            ->when($request->boolean('overdue'), fn ($q) => $q->where('status', '!=', 'closed')
                ->whereHas('steps', fn ($s) => $s->where('status', 'pending')->whereDate('due_on', '<', $today)))
            ->when($data['search'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('code', 'like', "%{$term}%")->orWhere('title', 'like', "%{$term}%")
                ->orWhereHas('students.person', fn ($p) => $p->whereRaw("CONCAT_WS(' ', first_name, middle_name, last_name, second_last_name) like ?", ["%{$term}%"]))))
            ->latest('occurred_on')->latest('id');
        $page = $q->paginate(25);
        $base = $this->service->visibleQuery($user);

        return response()->json([
            'data' => $this->presenter->list($user, $page->getCollection()),
            'meta' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'from' => $page->firstItem(), 'to' => $page->lastItem(),
                'counts' => [
                    'open' => (clone $base)->where('status', '!=', 'closed')->count(),
                    'overdue' => (clone $base)->where('status', '!=', 'closed')->whereHas('steps', fn ($s) => $s->where('status', 'pending')->whereDate('due_on', '<', $today))->count(),
                    'mine' => (clone $base)->where('status', '!=', 'closed')->where('responsible_id', $user->id)->count(),
                    'referrals' => $user->can('coexistence.referrals')
                        ? CoexistenceReferral::where('destination', 'orientacion')->whereIn('status', ['sent', 'received'])->whereHas('case', fn ($c) => $c->where('institution_id', $inst))->count() : 0,
                ],
                'can_create' => $user->can('coexistence.create'),
                'can_manage' => $user->can('coexistence.manage'),
                'can_attend_referrals' => $user->can('coexistence.referrals'),
            ],
        ]);
    }

    /** Catálogos del formulario de apertura. */
    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canAny(['coexistence.create', 'coexistence.view']), 403);
        $label = fn (array $map) => collect($map)->map(fn ($l, $k) => ['value' => (string) $k, 'label' => $l])->values();

        return response()->json(['data' => [
            'types' => $label(CoexistenceCase::TYPES),
            'categories' => $label(CoexistenceCase::CATEGORIES),
            'roles' => $label(CoexistenceCase::STUDENT_ROLES),
            'destinations' => $label(CoexistenceReferral::DESTINATIONS),
            'parties' => $label(CoexistenceCommitment::PARTIES),
            'managers' => $user->can('coexistence.manage') ? $this->service->managers(InstitutionContext::idFor($user)) : [],
            'today' => $this->service->today(InstitutionContext::idFor($user))->toDateString(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'situation_type' => ['required', 'integer', 'in:1,2,3'],
            'category' => ['required', Rule::in(array_keys(CoexistenceCase::CATEGORIES))],
            'title' => ['required', 'string', 'min:5', 'max:150'],
            'description' => ['required', 'string', 'min:20', 'max:5000'],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'place' => ['nullable', 'string', 'max:150'],
            'students' => ['required', 'array', 'min:1', 'max:20'],
            'students.*.student_id' => ['required', 'integer', 'distinct'],
            'students.*.role' => ['required', Rule::in(array_keys(CoexistenceCase::STUDENT_ROLES))],
            'responsible_id' => ['nullable', 'integer'],
            'class_session_note_id' => ['nullable', 'integer'],
        ], [
            'description.min' => 'Describa los hechos con al menos 20 caracteres: qué pasó, cuándo y dónde, sin juicios.',
            'occurred_on.before_or_equal' => 'La fecha de los hechos no puede ser futura.',
            'students.required' => 'Indique al menos un estudiante involucrado.',
        ], $this->attributes());
        $case = $this->service->open($request->user(), $data);

        return response()->json(['data' => $this->presenter->detail($request->user(), $case->fresh()), 'message' => "Caso {$case->code} abierto."], 201);
    }

    public function show(Request $request, CoexistenceCase $coexistenceCase): JsonResponse
    {
        return response()->json(['data' => $this->presenter->detail($request->user(), $coexistenceCase)]);
    }

    public function update(Request $request, CoexistenceCase $coexistenceCase): JsonResponse
    {
        $data = $request->validate([
            'situation_type' => ['sometimes', 'integer', 'in:1,2,3'],
            'category' => ['sometimes', Rule::in(array_keys(CoexistenceCase::CATEGORIES))],
            'title' => ['sometimes', 'string', 'min:5', 'max:150'],
            'description' => ['sometimes', 'string', 'min:20', 'max:5000'],
            'occurred_on' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
            'place' => ['sometimes', 'nullable', 'string', 'max:150'],
            'responsible_id' => ['sometimes', 'nullable', 'integer'],
            'students' => ['sometimes', 'array', 'min:1', 'max:20'],
            'students.*.student_id' => ['required', 'integer', 'distinct'],
            'students.*.role' => ['required', Rule::in(array_keys(CoexistenceCase::STUDENT_ROLES))],
        ], [], $this->attributes());
        $this->service->update($request->user(), $coexistenceCase, $data);

        return $this->fresh($request, $coexistenceCase, 'Caso actualizado.');
    }

    public function updateStep(Request $request, CoexistenceCaseStep $coexistenceCaseStep): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(array_keys(CoexistenceCaseStep::STATUSES))],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'due_on' => ['sometimes', 'date_format:Y-m-d'],
            'responsible_id' => ['sometimes', 'nullable', 'integer'],
        ], [], ['notes' => 'la constancia', 'due_on' => 'la fecha límite']);
        $this->service->updateStep($request->user(), $coexistenceCaseStep, $data);

        return $this->fresh($request, $coexistenceCaseStep->case, 'Ruta actualizada.');
    }

    public function storeEntry(Request $request, CoexistenceCase $coexistenceCase): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['note', 'statement'])],
            'body' => ['required', 'string', 'min:10', 'max:5000'],
            'student_id' => ['nullable', 'integer', 'required_if:type,statement'],
        ], ['student_id.required_if' => 'Indique el estudiante que presenta los descargos.'], ['body' => 'el texto']);
        $this->service->addEntry($request->user(), $coexistenceCase, $data['type'], $data['body'], $data['student_id'] ?? null);

        return $this->fresh($request, $coexistenceCase, $data['type'] === 'statement' ? 'Descargos registrados.' : 'Nota registrada.', 201);
    }

    public function storeCitation(Request $request, CoexistenceCase $coexistenceCase): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'guardian_id' => ['nullable', 'integer'],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'place' => ['required', 'string', 'max:150'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
        ], ['scheduled_at.after' => 'La citación debe ser en una fecha y hora futuras.'], ['scheduled_at' => 'la fecha y hora', 'place' => 'el lugar', 'reason' => 'el motivo']);
        $this->service->addCitation($request->user(), $coexistenceCase, $data);

        return $this->fresh($request, $coexistenceCase, 'Citación programada.', 201);
    }

    public function updateCitation(Request $request, CoexistenceCitation $coexistenceCitation): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(CoexistenceCitation::STATUSES))],
            'outcome' => ['nullable', 'string', 'max:3000'],
            'scheduled_at' => ['sometimes', 'date'],
            'place' => ['sometimes', 'string', 'max:150'],
        ], [], ['outcome' => 'el resultado']);
        $this->service->updateCitation($request->user(), $coexistenceCitation, $data);

        return $this->fresh($request, $coexistenceCitation->case, 'Citación actualizada.');
    }

    public function storeCommitment(Request $request, CoexistenceCase $coexistenceCase): JsonResponse
    {
        $data = $request->validate([
            'party' => ['required', Rule::in(array_keys(CoexistenceCommitment::PARTIES))],
            'student_id' => ['nullable', 'integer'],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
            'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], [], ['description' => 'el compromiso', 'due_on' => 'la fecha de revisión', 'party' => 'quién se compromete']);
        $this->service->addCommitment($request->user(), $coexistenceCase, $data);

        return $this->fresh($request, $coexistenceCase, 'Compromiso registrado.', 201);
    }

    public function reviewCommitment(Request $request, CoexistenceCommitment $coexistenceCommitment): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(CoexistenceCommitment::STATUSES))],
            'review_notes' => ['nullable', 'string', 'max:1000', 'required_if:status,unfulfilled'],
        ], ['review_notes.required_if' => 'Explique en qué se incumplió el compromiso.'], ['review_notes' => 'la observación']);
        $this->service->reviewCommitment($request->user(), $coexistenceCommitment, $data);

        return $this->fresh($request, $coexistenceCommitment->case, 'Compromiso revisado.');
    }

    public function storeReferral(Request $request, CoexistenceCase $coexistenceCase): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'destination' => ['required', Rule::in(array_keys(CoexistenceReferral::DESTINATIONS))],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ], [], ['reason' => 'el motivo', 'destination' => 'el destino']);
        $this->service->addReferral($request->user(), $coexistenceCase, $data);

        return $this->fresh($request, $coexistenceCase, 'Remisión enviada.', 201);
    }

    public function updateReferral(Request $request, CoexistenceReferral $coexistenceReferral): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(CoexistenceReferral::STATUSES))],
            'response' => ['nullable', 'string', 'max:5000'],
        ], [], ['response' => 'la respuesta']);
        $this->service->respondReferral($request->user(), $coexistenceReferral, $data);

        return response()->json(['data' => $this->presenter->referral($coexistenceReferral->fresh(['student.person', 'sender']), $request->user()->can('coexistence.referrals')), 'message' => 'Remisión actualizada.']);
    }

    /** Bandeja de orientación escolar: remisiones internas. */
    public function referrals(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('coexistence.referrals'), 403);
        $inst = InstitutionContext::idFor($user);
        $rows = CoexistenceReferral::with(['student.person', 'sender:id,name', 'case:id,code,situation_type,institution_id,status'])
            ->where('destination', 'orientacion')->whereHas('case', fn ($c) => $c->where('institution_id', $inst))
            ->when($request->string('status')->toString() === 'open', fn ($q) => $q->whereIn('status', ['sent', 'received']))
            ->orderByRaw("FIELD(status, 'sent', 'received', 'attended', 'closed')")->latest('id')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn (CoexistenceReferral $r) => [
            ...$this->presenter->referral($r, true),
            'case' => ['id' => $r->case->id, 'code' => $r->case->code, 'situation_type' => $r->case->situation_type],
            'can_respond' => $this->service->canRespondReferral($user, $r),
        ])->values()]);
    }

    public function close(Request $request, CoexistenceCase $coexistenceCase): JsonResponse
    {
        $data = $request->validate(['summary' => ['required', 'string', 'min:20', 'max:3000']],
            ['summary.min' => 'Resuma cómo se resolvió el caso (mínimo 20 caracteres).'], ['summary' => 'el resumen de cierre']);
        $this->service->close($request->user(), $coexistenceCase, $data['summary']);

        return $this->fresh($request, $coexistenceCase, 'Caso cerrado.');
    }

    public function reopen(Request $request, CoexistenceCase $coexistenceCase): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']], [], ['reason' => 'el motivo']);
        $this->service->reopen($request->user(), $coexistenceCase, $data['reason']);

        return $this->fresh($request, $coexistenceCase, 'Caso reabierto.');
    }

    /** Casos del estudiante (pestaña de la ficha). */
    public function student(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('view', $student);
        if (! $user->canAny(['coexistence.view', 'coexistence.view_own'])) {
            throw new AuthorizationException('No tiene permiso para consultar convivencia.');
        }
        $cases = $this->service->visibleQuery($user)->whereHas('students', fn ($q) => $q->whereKey($student->id))->latest('occurred_on')->get();
        // Un docente con coexistence.view_own solo ve los casos que él reportó; el acudiente, los de sus hijos.
        $cases = $cases->filter(fn ($c) => $this->service->access($user, $c) !== null)->values();

        return response()->json(['data' => $this->presenter->list($user, $cases)]);
    }

    private function fresh(Request $request, CoexistenceCase $case, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->presenter->detail($request->user(), $case->fresh()), 'message' => $message], $status);
    }

    private function attributes(): array
    {
        return ['situation_type' => 'el tipo de situación', 'category' => 'la categoría', 'title' => 'el título', 'description' => 'la descripción',
            'occurred_on' => 'la fecha de los hechos', 'place' => 'el lugar', 'students' => 'los estudiantes', 'responsible_id' => 'el responsable'];
    }
}
