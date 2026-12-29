<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AdmissionInvitation;
use App\Models\Applicant;
use App\Models\ApplicantDocument;
use App\Models\ApplicantPayment;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Renewal;
use App\Services\Admissions\AdmissionContext;
use App\Services\Admissions\AdmissionRouteService;
use App\Services\Admissions\ApplicantService;
use App\Services\Admissions\RenewalService;
use App\Services\Admissions\YearSetupService;
use App\Services\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Admisiones y matrícula: año siguiente, renovación de antiguos y aspirantes nuevos. */
class AdmissionController extends Controller
{
    public function __construct(
        private readonly AdmissionContext $ctx,
        private readonly YearSetupService $setup,
        private readonly RenewalService $renewals,
        private readonly ApplicantService $applicants,
        private readonly AuditLogger $audit,
        private readonly AdmissionRouteService $route,
    ) {}

    // ── Tablero y configuración ───────────────────────────────────────────

    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('admissions.view'), 403);
        $inst = $user->institution_id;
        $target = $this->ctx->target($inst);
        $institution = Institution::findOrFail($inst);

        return response()->json(['data' => [
            'setup' => $this->setup->status($inst),
            'settings' => $this->ctx->settings($inst),
            'public_url' => rtrim((string) config('app.frontend_url'), '/').'/inscripciones/'.$institution->code,
            'seats' => $target ? $this->ctx->seats($inst, $target) : [],
            'renewals' => $target ? Renewal::where('academic_period_id', $target->id)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status') : [],
            'applicants' => $target ? Applicant::where('academic_period_id', $target->id)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status') : [],
            'requirements' => $this->applicants->requirements($inst)->map(fn ($r) => $this->applicants->requirementInfo($r))->values(),
            'groups' => $target ? AcademicGroup::where('academic_period_id', $target->id)->where('is_active', true)->withCount(['enrollments as enrolled' => fn ($q) => $q->where('status', 'enrolled')])
                ->orderBy('academic_level_id')->orderBy('code')->get()
                ->map(fn ($g) => ['id' => $g->id, 'code' => $g->code, 'level_id' => $g->academic_level_id, 'capacity' => $g->capacity, 'free' => max(0, $g->capacity - $g->enrolled)])->values() : [],
            'levels' => AcademicLevel::whereHas('program', fn ($q) => $q->where('institution_id', $inst))->where('is_active', true)->orderBy('sequence')->get(['id', 'name']),
            'interview_test' => $user->canAny(['admissions.interview', 'admissions.setup']) ? $this->route->testTemplate($inst) : null,
            'can' => ['manage' => $user->can('admissions.manage'), 'decide' => $user->can('admissions.decide'), 'setup' => $user->can('admissions.setup'), 'interview' => $user->can('admissions.interview')],
        ]]);
    }

    public function prepareYear(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('admissions.setup'), 403);
        $data = $request->validate(['with_teachers' => ['boolean']]);

        return response()->json(['data' => $this->setup->copy($request->user(), (bool) ($data['with_teachers'] ?? false))]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('admissions.setup'), 403);
        $data = $request->validate(['open' => ['required', 'boolean'], 'message' => ['nullable', 'string', 'max:500'],
            'access' => ['nullable', Rule::in(['invitation', 'open'])], 'payment_instructions' => ['nullable', 'string', 'max:600']]);
        $saved = $this->ctx->saveSettings($request->user()->institution_id, $data, $request->user()->id);
        $this->audit->log('admissions.settings_updated', null, [], ['open' => $saved['open'], 'access' => $saved['access']]);

        return response()->json(['data' => $saved]);
    }

    public function saveRequirements(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('admissions.setup'), 403);
        $data = $request->validate([
            'items' => ['present', 'array', 'max:30'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.name' => ['required', 'string', 'max:150'],
            'items.*.description' => ['nullable', 'string', 'max:300'],
            'items.*.level_ids' => ['nullable', 'array'],
            'items.*.level_ids.*' => ['integer'],
            'items.*.is_required' => ['required', 'boolean'],
        ], [], ['items.*.name' => 'el nombre del documento']);
        $list = $this->applicants->saveRequirements($request->user(), $data['items']);

        return response()->json(['data' => $list->map(fn ($r) => $this->applicants->requirementInfo($r))->values()]);
    }

    public function saveInterviewTest(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['admissions.interview', 'admissions.setup']), 403);
        $data = $request->validate([
            'questions' => ['required', 'array', 'min:1', 'max:40'],
            'questions.*.key' => ['nullable', 'string', 'max:40'],
            'questions.*.text' => ['required', 'string', 'max:250'],
            'questions.*.type' => ['required', Rule::in(['text', 'scale'])],
        ], [], ['questions.*.text' => 'el texto de la pregunta']);

        return response()->json(['data' => $this->route->saveTestTemplate($request->user(), $data['questions'])]);
    }

    // ── Invitaciones ──────────────────────────────────────────────────────

    public function invitations(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('admissions.manage'), 403);

        return response()->json(['data' => $this->route->invitations($request->user())]);
    }

    public function invite(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('admissions.manage'), 403);
        $data = $request->validate(['guardian_name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:150'],
            'academic_level_id' => ['nullable', 'integer']], [], ['guardian_name' => 'el nombre del acudiente', 'email' => 'el correo']);

        return response()->json(['data' => $this->route->invite($request->user(), $data)], 201);
    }

    public function resendInvitation(Request $request, AdmissionInvitation $invitation): JsonResponse
    {
        abort_unless($request->user()->can('admissions.manage'), 403);

        return response()->json(['data' => $this->route->resend($request->user(), $invitation)]);
    }

    // ── Renovaciones ──────────────────────────────────────────────────────

    public function renewals(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('admissions.view'), 403);
        $f = $request->validate(['level_id' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(array_keys(Renewal::STATUSES))],
            'promotion' => ['nullable', Rule::in(array_keys(Renewal::PROMOTIONS))], 'search' => ['nullable', 'string', 'max:100']]);

        return response()->json(['data' => $this->renewals->index($request->user(), $f)]);
    }

    public function generateRenewals(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('admissions.manage'), 403);

        return response()->json(['data' => $this->renewals->generate($request->user())]);
    }

    public function updateRenewal(Request $request, Renewal $renewal): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['promotion' => ['nullable', Rule::in(['promoted', 'not_promoted'])], 'status' => ['nullable', Rule::in(['pending', 'confirmed', 'declined'])],
            'reason' => ['nullable', 'string', 'max:300']]);
        if (! empty($data['promotion'])) {
            abort_unless($user->can('admissions.decide'), 403);
            $this->renewals->resolve($user, $renewal, $data['promotion']);
        }
        if (! empty($data['status'])) {
            abort_unless($user->can('admissions.manage'), 403);
            $this->renewals->setStatus($user, $renewal, $data['status'], $data['reason'] ?? null);
        }

        return response()->json(['data' => $this->renewals->row($renewal->fresh(['student.person', 'fromEnrollment.group', 'fromLevel', 'proposedLevel', 'enrollment.group', 'confirmer']))]);
    }

    public function enrollRenewals(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('admissions.manage'), 403);
        $data = $request->validate(['renewal_ids' => ['required', 'array', 'min:1', 'max:500'], 'renewal_ids.*' => ['integer'], 'group_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->renewals->enroll($request->user(), $data['renewal_ids'], $data['group_id'] ?? null)]);
    }

    public function family(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('admissions.renew'), 403);

        return response()->json(['data' => $this->renewals->family($request->user())]);
    }

    public function answerRenewal(Request $request, Renewal $renewal): JsonResponse
    {
        $data = $request->validate([
            'continue' => ['required', 'boolean'],
            'reason' => ['nullable', 'required_if:continue,false', 'string', 'max:300'],
            'address' => ['nullable', 'string', 'max:200'],
            'health_insurer' => ['nullable', 'string', 'max:100'],
            'guardian_mobile' => ['nullable', 'string', 'max:30'],
            'guardian_email' => ['nullable', 'email', 'max:150'],
        ], [], ['reason' => 'el motivo', 'guardian_email' => 'el correo']);
        $this->renewals->answer($request->user(), $renewal, $data);

        return response()->json(['data' => $this->renewals->family($request->user())]);
    }

    // ── Aspirantes (personal) ─────────────────────────────────────────────

    public function applicants(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('admissions.view'), 403);
        $f = $request->validate(['status' => ['nullable', Rule::in(array_keys(Applicant::STATUSES))], 'level_id' => ['nullable', 'integer'], 'search' => ['nullable', 'string', 'max:100']]);

        return response()->json(['data' => $this->applicants->index($request->user(), $f)]);
    }

    public function applicant(Request $request, Applicant $applicant): JsonResponse
    {
        abort_unless($request->user()->can('admissions.view'), 403);

        return response()->json(['data' => $this->applicants->show($request->user(), $applicant)]);
    }

    public function applicantDocument(Request $request, Applicant $applicant, ApplicantDocument $document): Response
    {
        abort_unless($request->user()->can('admissions.view'), 403);

        return $this->applicants->download($request->user(), $applicant, $document);
    }

    public function staffUpload(Request $request, Applicant $applicant): JsonResponse
    {
        abort_unless($request->user()->can('admissions.manage') && $applicant->institution_id === $request->user()->institution_id, 403);
        $data = $request->validate(['requirement_id' => ['required', 'integer'], 'file' => ['required', 'file', 'mimes:'.implode(',', ApplicantService::MIMES), 'max:'.ApplicantService::MAX_KB]]);
        $this->applicants->upload($applicant, (int) $data['requirement_id'], $data['file'], $request->user());

        return response()->json(['data' => $this->applicants->show($request->user(), $applicant->fresh())]);
    }

    public function reviewDocument(Request $request, Applicant $applicant, ApplicantDocument $document): JsonResponse
    {
        abort_unless($request->user()->can('admissions.manage'), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected'])], 'comment' => ['nullable', 'string', 'max:300']]);
        $this->applicants->reviewDocument($request->user(), $applicant, $document, $data['status'], $data['comment'] ?? null);

        return response()->json(['data' => $this->applicants->show($request->user(), $applicant->fresh())]);
    }

    public function appointments(Request $request, Applicant $applicant): JsonResponse
    {
        abort_unless($request->user()->can('admissions.manage'), 403);
        $data = $request->validate([
            'interview_at' => ['nullable', 'date', 'after:now'], 'interview_place' => ['nullable', 'string', 'max:150'], 'interviewer_id' => ['nullable', 'integer'],
            'coord_at' => ['nullable', 'date', 'after:now'], 'coord_place' => ['nullable', 'string', 'max:150'], 'coordinator_id' => ['nullable', 'integer'],
        ], [], ['interview_at' => 'la fecha de la entrevista con psicología', 'coord_at' => 'la fecha de la cita con coordinación']);
        abort_if(empty($data['interview_at']) && empty($data['coord_at']) && empty($data['interviewer_id']) && empty($data['coordinator_id']), 422, 'Indique al menos una cita.');
        $this->route->scheduleAppointments($request->user(), $applicant, $data);

        return response()->json(['data' => $this->applicants->show($request->user(), $applicant->fresh())]);
    }

    public function interview(Request $request, Applicant $applicant): JsonResponse
    {
        abort_unless($request->user()->can('admissions.interview'), 403);
        $data = $request->validate([
            'answers' => ['required', 'array'], 'answers.*' => ['nullable'],
            'concept' => ['required', Rule::in(array_keys(Applicant::CONCEPTS))],
            'recommendations' => ['nullable', 'string', 'max:2000'], 'notes' => ['nullable', 'string', 'max:3000'],
        ], [], ['concept' => 'el concepto']);
        $this->route->saveInterview($request->user(), $applicant, $data['answers'], $data['concept'], $data['recommendations'] ?? null, $data['notes'] ?? null);

        return response()->json(['data' => $this->applicants->show($request->user(), $applicant->fresh())]);
    }

    public function validation(Request $request, Applicant $applicant): JsonResponse
    {
        abort_unless($request->user()->can('admissions.decide'), 403);
        $data = $request->validate([
            'result' => ['required', Rule::in(array_keys(Applicant::VALIDATIONS))], 'notes' => ['nullable', 'string', 'max:2000'],
            'commitments' => ['present', 'array', 'max:15'], 'commitments.*' => ['nullable', 'string', 'max:300'], 'accepted' => ['boolean'],
        ], [], ['result' => 'el resultado']);
        $this->route->validate($request->user(), $applicant, $data['result'], $data['notes'] ?? null, $data['commitments'], (bool) ($data['accepted'] ?? false));

        return response()->json(['data' => $this->applicants->show($request->user(), $applicant->fresh())]);
    }

    public function staffPayment(Request $request, Applicant $applicant): JsonResponse
    {
        abort_unless($request->user()->can('admissions.manage') && $applicant->institution_id === $request->user()->institution_id, 403);
        $data = $this->validatePayment($request);
        $this->route->uploadPayment($applicant, $data['file'], (int) $data['amount'], $data['paid_on'], $data['reference'] ?? null, $request->user());

        return response()->json(['data' => $this->applicants->show($request->user(), $applicant->fresh())]);
    }

    public function applicantPayment(Request $request, Applicant $applicant, ApplicantPayment $payment): Response
    {
        abort_unless($request->user()->canAny(['admissions.manage', 'admissions.decide']), 403);

        return $this->route->downloadPayment($request->user(), $applicant, $payment);
    }

    public function reviewPayment(Request $request, Applicant $applicant, ApplicantPayment $payment): JsonResponse
    {
        abort_unless($request->user()->can('admissions.manage'), 403);
        $data = $request->validate(['status' => ['required', Rule::in(['verified', 'rejected'])], 'comment' => ['nullable', 'string', 'max:300']]);
        $this->route->reviewPayment($request->user(), $applicant, $payment, $data['status'], $data['comment'] ?? null);

        return response()->json(['data' => $this->applicants->show($request->user(), $applicant->fresh())]);
    }

    /** @return array{file: UploadedFile, amount: int, paid_on: string, reference?: ?string} */
    private function validatePayment(Request $request): array
    {
        return $request->validate([
            'file' => ['required', 'file', 'mimes:'.implode(',', ApplicantService::MIMES), 'max:'.ApplicantService::MAX_KB],
            'amount' => ['required', 'integer', 'min:1000', 'max:100000000'], 'paid_on' => ['required', 'date', 'before_or_equal:today', 'after:-1 year'],
            'reference' => ['nullable', 'string', 'max:80'],
        ], [], ['file' => 'el soporte', 'amount' => 'el valor pagado', 'paid_on' => 'la fecha del pago', 'reference' => 'la referencia']);
    }

    public function decide(Request $request, Applicant $applicant): JsonResponse
    {
        abort_unless($request->user()->can('admissions.decide'), 403);
        $data = $request->validate(['decision' => ['required', Rule::in(['in_process', 'admitted', 'waitlisted', 'rejected'])], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->applicants->decide($request->user(), $applicant, $data['decision'], $data['note'] ?? null);

        return response()->json(['data' => $this->applicants->show($request->user(), $applicant->fresh())]);
    }

    public function withdrawApplicant(Request $request, Applicant $applicant): JsonResponse
    {
        abort_unless($request->user()->can('admissions.manage'), 403);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $this->applicants->withdraw($request->user(), $applicant, $data['reason'] ?? null);

        return response()->json(['data' => $this->applicants->show($request->user(), $applicant->fresh())]);
    }

    public function enrollApplicant(Request $request, Applicant $applicant): JsonResponse
    {
        // La matrícula del aspirante la formaliza coordinación académica.
        abort_unless($request->user()->can('admissions.decide'), 403);
        $data = $request->validate(['group_id' => ['required', 'integer']]);
        $result = $this->applicants->enroll($request->user(), $applicant, (int) $data['group_id']);

        return response()->json(['data' => [...$result, 'applicant' => $this->applicants->show($request->user(), $applicant->fresh())]]);
    }

    /** Hoja de matrícula en PDF (personal de admisiones o la familia del estudiante). */
    public function sheet(Request $request, Enrollment $enrollment): Response
    {
        $user = $request->user();
        $enrollment->load(['student.person', 'student.profile', 'student.guardians.person', 'group.level', 'group.campus', 'group.shift', 'group.homeroomTeacher.person', 'period']);
        $own = $user->person_id && $enrollment->student->guardians->contains('person_id', $user->person_id);
        abort_unless($enrollment->institution_id === $user->institution_id && ($user->can('admissions.view') || $own), 403);
        $this->audit->log('admissions.sheet_downloaded', $enrollment, [], ['student_id' => $enrollment->student_id]);
        $institution = Institution::findOrFail($enrollment->institution_id);
        $pdf = Pdf::loadView('admissions.sheet', ['e' => $enrollment, 'institution' => $institution, 'relationships' => Guardian::RELATIONSHIPS])
            ->setPaper('letter')->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])->output();

        return response($pdf, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.Str::slug('hoja de matricula '.$enrollment->student->person->full_name).'.pdf"']);
    }

    // ── Público (sin sesión) ──────────────────────────────────────────────

    public function publicOptions(Request $request, Institution $institution): JsonResponse
    {
        abort_unless($institution->is_active, 404);
        $token = $request->query('invitacion');

        return response()->json(['data' => [...$this->applicants->publicOptions($institution, is_string($token) ? $token : null),
            'document_types' => collect(DocumentType::cases())->reject(fn ($t) => $t === DocumentType::NIT)->map(fn ($t) => $t->value)->values()]]);
    }

    public function publicSubmit(Request $request, Institution $institution): JsonResponse
    {
        abort_unless($institution->is_active, 404);
        // Campo trampa para bots: una persona no lo ve ni lo llena.
        abort_if(filled($request->input('website')), 422, 'Solicitud no válida.');
        $docs = Rule::enum(DocumentType::class)->except([DocumentType::NIT]);
        $data = $request->validate([
            'academic_level_id' => ['required', 'integer'],
            'document_type' => ['required', $docs],
            'document_number' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/'],
            'first_name' => ['required', 'string', 'max:80'], 'middle_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'], 'second_last_name' => ['nullable', 'string', 'max:80'],
            'birth_date' => ['required', 'date', 'before:-3 years', 'after:-25 years'],
            'sex' => ['nullable', Rule::in(['F', 'M', 'X'])],
            'address' => ['nullable', 'string', 'max:200'], 'previous_school' => ['nullable', 'string', 'max:150'],
            'health_insurer' => ['nullable', 'string', 'max:100'], 'has_disability' => ['boolean'], 'family_notes' => ['nullable', 'string', 'max:1000'],
            'guardian_document_type' => ['required', Rule::enum(DocumentType::class)->except([DocumentType::NIT, DocumentType::RC])],
            'guardian_document_number' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/'],
            'guardian_first_name' => ['required', 'string', 'max:80'], 'guardian_last_name' => ['required', 'string', 'max:80'],
            'guardian_relationship' => ['required', Rule::in(array_keys(Guardian::RELATIONSHIPS))],
            'guardian_email' => ['required', 'email', 'max:150'], 'guardian_mobile' => ['required', 'string', 'max:30'],
            'consent' => ['accepted'],
            'invitation' => ['nullable', 'string', 'max:80'],
        ], ['consent.accepted' => 'Debe autorizar el tratamiento de los datos personales para continuar.'], [
            'academic_level_id' => 'el grado', 'document_number' => 'el número de documento', 'first_name' => 'el nombre', 'last_name' => 'el apellido',
            'birth_date' => 'la fecha de nacimiento', 'guardian_document_number' => 'el documento del acudiente', 'guardian_first_name' => 'el nombre del acudiente',
            'guardian_last_name' => 'el apellido del acudiente', 'guardian_email' => 'el correo del acudiente', 'guardian_mobile' => 'el celular del acudiente',
            'guardian_relationship' => 'el parentesco',
        ]);
        $invitation = $data['invitation'] ?? null;
        unset($data['consent'], $data['invitation']);

        return response()->json(['data' => $this->applicants->submit($institution, $data, $invitation)], 201);
    }

    public function publicTrack(Request $request, Institution $institution, string $code): JsonResponse
    {
        $token = (string) $request->validate(['token' => ['required', 'string', 'max:80']])['token'];

        return response()->json(['data' => $this->applicants->track($this->applicants->findByToken($institution, $code, $token))]);
    }

    public function publicUpload(Request $request, Institution $institution, string $code): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:80'], 'requirement_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'mimes:'.implode(',', ApplicantService::MIMES), 'max:'.ApplicantService::MAX_KB]],
            [], ['file' => 'el archivo']);
        $a = $this->applicants->findByToken($institution, $code, $data['token']);
        $this->applicants->upload($a, (int) $data['requirement_id'], $data['file']);

        return response()->json(['data' => $this->applicants->track($a->fresh())]);
    }

    public function publicPayment(Request $request, Institution $institution, string $code): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'max:80']]);
        $a = $this->applicants->findByToken($institution, $code, (string) $request->input('token'));
        $data = $this->validatePayment($request);
        $this->route->uploadPayment($a, $data['file'], (int) $data['amount'], $data['paid_on'], $data['reference'] ?? null);

        return response()->json(['data' => $this->applicants->track($a->fresh())]);
    }
}
