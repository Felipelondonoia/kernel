<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\AssessmentPeriod;
use App\Models\Enrollment;
use App\Models\IssuedDocument;
use App\Models\Student;
use App\Services\AuditLogger;
use App\Services\Documents\DocumentRenderer;
use App\Services\Documents\DocumentService;
use App\Support\InstitutionContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Documentos y certificados: boletines, constancias, certificados, registro y verificación pública. */
class DocumentController extends Controller
{
    public function __construct(private readonly DocumentService $service, private readonly DocumentRenderer $renderer, private readonly AuditLogger $audit) {}

    /** Catálogos de la pantalla de boletines: años, cortes y grupos visibles. */
    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canAny(['documents.view', 'documents.issue', 'documents.comment']), 403);
        $inst = InstitutionContext::idFor($user);
        $current = AcademicPeriod::currentFor($inst);
        $periodId = (int) ($request->integer('academic_period_id') ?: $current?->id);
        $years = AcademicPeriod::where('institution_id', $inst)->orderByDesc('starts_on')->get(['id', 'name', 'status']);

        return response()->json(['data' => [
            'academic_period_id' => $periodId,
            'years' => $years,
            'assessment_periods' => AssessmentPeriod::where('academic_period_id', $periodId)->orderBy('sequence')->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sequence' => $p->sequence, 'status' => $p->status, 'closed' => $p->isClosed()]),
            'groups' => $this->service->groupsFor($user, $periodId)->map(fn (AcademicGroup $g) => [
                'id' => $g->id, 'code' => $g->code, 'name' => $g->name, 'level' => $g->level?->name, 'director' => $g->homeroomTeacher?->person->full_name,
            ])->values(),
            'types' => collect(IssuedDocument::TYPES)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
            'permissions' => ['view' => $user->can('documents.view'), 'issue' => $user->can('documents.issue'), 'revoke' => $user->can('documents.revoke'), 'comment' => $user->can('documents.comment')],
        ]]);
    }

    public function reportCards(Request $request): JsonResponse
    {
        $data = $request->validate(['group_id' => ['required', 'integer'], 'assessment_period_id' => ['required', 'integer']]);
        [$group, $period] = $this->groupAndPeriod($request, $data);

        return response()->json(['data' => $this->service->reportCardStatus($request->user(), $group, $period)]);
    }

    public function saveComment(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enrollment_id' => ['required', 'integer'],
            'assessment_period_id' => ['required', 'integer'],
            'comment' => ['nullable', 'string', 'max:800'],
        ], [], ['comment' => 'la observación']);
        $inst = InstitutionContext::idFor($request->user());
        $enrollment = Enrollment::where('institution_id', $inst)->findOrFail($data['enrollment_id']);
        $period = AssessmentPeriod::where('institution_id', $inst)->findOrFail($data['assessment_period_id']);
        $row = $this->service->saveComment($request->user(), $enrollment, $period, $data['comment'] ?? null);

        return response()->json(['data' => ['comment' => $row?->comment, 'updated_at' => $row?->updated_at?->toIso8601String()], 'message' => 'Observación guardada.']);
    }

    public function issueReportCards(Request $request): JsonResponse
    {
        $data = $request->validate([
            'group_id' => ['required', 'integer'], 'assessment_period_id' => ['required', 'integer'],
            'student_ids' => ['nullable', 'array', 'max:100'], 'student_ids.*' => ['integer'],
        ]);
        [$group, $period] = $this->groupAndPeriod($request, $data);
        $r = $this->service->issueReportCards($request->user(), $group, $period, $data['student_ids'] ?? null);
        $n = $r['documents']->count();

        return response()->json([
            'data' => ['batch_id' => $r['batch_id'], 'count' => $n, 'numbers' => $r['documents']->pluck('number')],
            'message' => $n === 1 ? 'Se emitió 1 boletín.' : "Se emitieron {$n} boletines.",
        ], 201);
    }

    /** Vista previa en PDF del boletín de un estudiante (sin registro ni validez). */
    public function preview(Request $request): Response
    {
        $data = $request->validate(['enrollment_id' => ['required', 'integer'], 'assessment_period_id' => ['required', 'integer']]);
        $user = $request->user();
        $inst = InstitutionContext::idFor($user);
        $enrollment = Enrollment::with('group')->where('institution_id', $inst)->findOrFail($data['enrollment_id']);
        $period = AssessmentPeriod::where('institution_id', $inst)->findOrFail($data['assessment_period_id']);
        if (! $user->can('documents.issue') && ! $this->service->canComment($user, $enrollment->group)) {
            throw new AuthorizationException('No tiene acceso a la vista previa de este boletín.');
        }

        return $this->pdfResponse($this->renderer->preview($this->service->reportCardSnapshot($user, $enrollment, $period)), 'vista-previa-boletin.pdf');
    }

    public function batchPdf(Request $request, string $batch): Response
    {
        abort_unless($request->user()->can('documents.view') && Str::isUuid($batch), 403);
        $docs = IssuedDocument::with('student.person')->where('institution_id', InstitutionContext::idFor($request->user()))->where('batch_id', $batch)->get()
            ->sortBy(fn ($d) => Str::ascii($d->snapshot['student']['sort_name'] ?? ''))->values();
        abort_if($docs->isEmpty(), 404);
        $this->audit->log('documents.batch_downloaded', null, [], ['batch_id' => $batch, 'count' => $docs->count()]);

        return $this->pdfResponse($this->renderer->many($docs), 'boletines-'.Str::slug($docs->first()->title).'.pdf');
    }

    /** Boletines vigentes del grupo para un corte, en un solo PDF (una hoja por estudiante). */
    public function groupPdf(Request $request): Response
    {
        $data = $request->validate(['group_id' => ['required', 'integer'], 'assessment_period_id' => ['required', 'integer']]);
        abort_unless($request->user()->can('documents.view'), 403);
        [$group, $period] = $this->groupAndPeriod($request, $data);
        $docs = IssuedDocument::where('type', 'report_card')->where('assessment_period_id', $period->id)->whereNull('revoked_at')
            ->whereHas('student.enrollments', fn ($e) => $e->where('academic_group_id', $group->id)->where('status', 'enrolled'))->get()
            ->sortBy(fn ($d) => Str::ascii($d->snapshot['student']['sort_name'] ?? ''))->values();
        if ($docs->isEmpty()) {
            throw new BusinessRuleException('Aún no hay boletines emitidos de este grupo para el corte.', 'no_documents');
        }
        $this->audit->log('documents.group_downloaded', $group, [], ['assessment_period_id' => $period->id, 'count' => $docs->count()]);

        return $this->pdfResponse($this->renderer->many($docs), 'boletines-'.Str::slug($group->code.' '.$period->name).'.pdf');
    }

    /** Registro de documentos emitidos. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('documents.view'), 403);
        $data = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(IssuedDocument::TYPES))],
            'status' => ['nullable', Rule::in(['valid', 'revoked'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $page = IssuedDocument::with(['student.person', 'issuer:id,name'])->where('institution_id', InstitutionContext::idFor($user))
            ->when($data['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->when(($data['status'] ?? null) === 'valid', fn ($q) => $q->whereNull('revoked_at'))
            ->when(($data['status'] ?? null) === 'revoked', fn ($q) => $q->whereNotNull('revoked_at'))
            ->when($data['search'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('number', 'like', "%{$term}%")->orWhere('verification_code', 'like', "%{$term}%")
                ->orWhereHas('student', fn ($s) => $s->where('student_code', 'like', "%{$term}%")
                    ->orWhereHas('person', fn ($p) => $p->whereRaw("CONCAT_WS(' ', first_name, middle_name, last_name, second_last_name) like ?", ["%{$term}%"])->orWhere('document_number', 'like', "%{$term}%")))))
            ->latest('issued_at')->latest('id')->paginate(25);

        return response()->json([
            'data' => $page->getCollection()->map(fn (IssuedDocument $d) => $this->row($d, $user->can('documents.revoke')))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    public function issueCertificate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(['study_certificate', 'grades_certificate'])],
            'academic_period_id' => ['nullable', 'integer'],
            'purpose' => ['nullable', 'string', 'max:200'],
        ], [], ['purpose' => 'el destino', 'type' => 'el tipo de documento']);
        $student = Student::where('institution_id', InstitutionContext::idFor($request->user()))->findOrFail($data['student_id']);
        $doc = $this->service->issueCertificate($request->user(), $student, $data);

        return response()->json(['data' => $this->row($doc->load(['student.person', 'issuer:id,name']), $request->user()->can('documents.revoke')), 'message' => "Documento {$doc->number} emitido."], 201);
    }

    public function pdf(Request $request, IssuedDocument $issuedDocument): Response
    {
        if (! $this->service->canView($request->user(), $issuedDocument)) {
            throw new AuthorizationException('No tiene acceso a este documento.');
        }
        $this->audit->log('documents.downloaded', $issuedDocument, [], ['number' => $issuedDocument->number]);

        return $this->pdfResponse($this->renderer->single($issuedDocument), Str::slug($issuedDocument->number).'.pdf');
    }

    public function revoke(Request $request, IssuedDocument $issuedDocument): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:500']], [], ['reason' => 'el motivo']);
        $doc = $this->service->revoke($request->user(), $issuedDocument, $data['reason']);

        return response()->json(['data' => $this->row($doc->fresh(['student.person', 'issuer:id,name']), true), 'message' => "Documento {$doc->number} anulado."]);
    }

    /** Documentos del estudiante (pestaña de la ficha). El acudiente solo ve los vigentes. */
    public function student(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('view', $student);
        $staff = $user->can('documents.view');
        if (! $staff && ! ($user->can('documents.view_own') && $this->service->isOwnStudent($user, $student))) {
            throw new AuthorizationException('No tiene acceso a los documentos de este estudiante.');
        }
        $docs = IssuedDocument::with(['student.person', 'issuer:id,name'])->where('student_id', $student->id)
            ->when(! $staff, fn ($q) => $q->whereNull('revoked_at'))->latest('issued_at')->latest('id')->get();

        return response()->json(['data' => $docs->map(fn ($d) => $this->row($d, $user->can('documents.revoke'), $staff))->values()]);
    }

    /** Verificación pública (sin sesión): confirma autenticidad y vigencia sin exponer notas ni datos sensibles. */
    public function verify(string $code): JsonResponse
    {
        $info = $this->service->verify($code);

        return $info
            ? response()->json(['data' => $info])
            : response()->json(['message' => 'No existe un documento con ese código de verificación.', 'code' => 'not_found'], 404);
    }

    private function row(IssuedDocument $d, bool $canRevoke, bool $staff = true): array
    {
        return [
            'id' => $d->id, 'type' => $d->type, 'type_label' => IssuedDocument::TYPES[$d->type], 'number' => $d->number, 'title' => $d->title,
            'verification_code' => $d->verification_code,
            'student' => ['id' => $d->student->id, 'name' => $d->student->person->full_name, 'code' => $d->student->student_code],
            'issued_at' => $d->issued_at->toIso8601String(), 'issued_by' => $staff ? $d->issuer?->name : null,
            'status' => $d->isRevoked() ? 'revoked' : 'valid',
            'revoked_at' => $d->revoked_at?->toIso8601String(), 'revoke_reason' => $staff ? $d->revoke_reason : null,
            'batch_id' => $staff ? $d->batch_id : null,
            'can_revoke' => $canRevoke && ! $d->isRevoked(),
        ];
    }

    /** @return array{0: AcademicGroup, 1: AssessmentPeriod} */
    private function groupAndPeriod(Request $request, array $data): array
    {
        $inst = InstitutionContext::idFor($request->user());

        return [
            AcademicGroup::with('homeroomTeacher.person')->where('institution_id', $inst)->findOrFail($data['group_id']),
            AssessmentPeriod::where('institution_id', $inst)->findOrFail($data['assessment_period_id']),
        ];
    }

    private function pdfResponse(string $pdf, string $filename): Response
    {
        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
