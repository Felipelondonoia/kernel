<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\Grade;
use App\Models\GradeChangeRequest;
use App\Models\GradingScale;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Services\Grading\AssessmentPeriodService;
use App\Services\Grading\AssessmentService;
use App\Services\Grading\GradebookService;
use App\Services\Grading\GradeChangeRequestService;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Calificaciones: configuración de cortes, planilla, actividades, cierre y solicitudes de cambio. */
class GradingController extends Controller
{
    public function __construct(
        private readonly GradebookService $gradebook,
        private readonly AssessmentService $assessments,
        private readonly AssessmentPeriodService $periods,
        private readonly GradeChangeRequestService $changes,
    ) {}

    /** Escala, cortes del periodo y capacidades del usuario. */
    public function config(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canAny(['grades.view', 'grades.create', 'grades.close', 'academic_structure.update']), 403);
        $inst = InstitutionContext::idFor($user);
        $period = $this->academicPeriod($request, $inst);
        $cortes = AssessmentPeriod::where('academic_period_id', $period->id)->orderBy('sequence')->get();

        return response()->json(['data' => [
            'academic_period' => ['id' => $period->id, 'name' => $period->name, 'is_closed' => $period->isClosed()],
            'scale' => $this->gradebook->scaleInfo(GradingScale::defaultFor($inst)),
            'assessment_periods' => $cortes->map(fn ($p) => $this->gradebook->periodInfo($p))->values(),
            'weight_total' => round((float) $cortes->sum('weight'), 2),
            'can_configure' => $user->canAny(['academic_structure.update', 'grades.close']),
            'can_close' => $user->can('grades.close'),
            'can_approve' => $user->can('grades.approve'),
            'pending_change_requests' => $user->can('grades.approve') ? GradeChangeRequest::where('institution_id', $inst)->where('status', 'pending')->count() : 0,
        ]]);
    }

    public function configurePeriods(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['academic_structure.update', 'grades.close']), 403);
        $inst = InstitutionContext::idFor($request->user());
        $data = $request->validate([
            'academic_period_id' => ['required', 'integer', Rule::exists('academic_periods', 'id')->where('institution_id', $inst)],
            'periods' => ['required', 'array', 'min:1', 'max:8'],
            'periods.*.id' => ['nullable', 'integer'],
            'periods.*.name' => ['required', 'string', 'max:80'],
            'periods.*.weight' => ['required', 'numeric', 'min:1', 'max:100'],
            'periods.*.starts_on' => ['required', 'date'],
            'periods.*.ends_on' => ['required', 'date'],
        ], [], ['periods.*.name' => 'el nombre del corte', 'periods.*.weight' => 'el porcentaje', 'periods.*.starts_on' => 'la fecha inicial', 'periods.*.ends_on' => 'la fecha final']);
        $this->periods->configure(AcademicPeriod::findOrFail($data['academic_period_id']), $data['periods']);

        return $this->config($request->merge(['academic_period_id' => $data['academic_period_id']]));
    }

    public function closingIssues(Request $request, AssessmentPeriod $assessmentPeriod): JsonResponse
    {
        abort_unless($request->user()->canAny(['grades.close', 'grades.view']), 403);
        $this->sameInstitution($request, $assessmentPeriod->institution_id);

        return response()->json(['data' => ['issues' => $this->periods->closingIssues($assessmentPeriod)]]);
    }

    public function close(Request $request, AssessmentPeriod $assessmentPeriod): JsonResponse
    {
        abort_unless($request->user()->can('grades.close'), 403, 'Cerrar cortes requiere el permiso correspondiente.');
        $this->sameInstitution($request, $assessmentPeriod->institution_id);
        $p = $this->periods->close($request->user(), $assessmentPeriod);

        return response()->json(['data' => $this->gradebook->periodInfo($p)]);
    }

    /** Asignaturas que el usuario puede consultar, con avance de notas por corte. */
    public function offerings(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canAny(['grades.view', 'grades.create']), 403);
        $inst = InstitutionContext::idFor($user);
        $period = $this->academicPeriod($request, $inst);
        $teacher = $user->teacherProfile();
        $onlyOwn = ! $user->can('grades.view');

        $offerings = SubjectOffering::with(['subject:id,code,name', 'group:id,code,name,academic_level_id', 'group.level:id,name', 'leadAssignment.teacher.person'])
            ->where('institution_id', $inst)->where('academic_period_id', $period->id)->where('status', 'active')->whereNotNull('academic_group_id')
            ->when($onlyOwn, fn ($q) => $q->whereHas('leadAssignment', fn ($a) => $a->where('teacher_id', $teacher?->id ?? 0)))
            ->when($request->integer('group_id'), fn ($q, $g) => $q->where('academic_group_id', $g))
            ->get()
            ->sortBy(fn ($o) => [strlen($o->group->code), $o->group->code, $o->subject->name])->values();

        $cortes = AssessmentPeriod::where('academic_period_id', $period->id)->orderBy('sequence')->get();
        $ids = $offerings->pluck('id');
        $acts = Assessment::whereIn('subject_offering_id', $ids)->groupBy('subject_offering_id', 'assessment_period_id')
            ->selectRaw('subject_offering_id, assessment_period_id, SUM(weight) w, COUNT(*) n')->get()
            ->keyBy(fn ($r) => $r->subject_offering_id.':'.$r->assessment_period_id);
        $students = StudentSubjectEnrollment::whereIn('subject_offering_id', $ids)->where('status', 'active')
            ->whereHas('enrollment', fn ($q) => $q->where('status', 'enrolled'))
            ->groupBy('subject_offering_id')->selectRaw('subject_offering_id, COUNT(*) n')->pluck('n', 'subject_offering_id');
        $graded = Grade::join('assessments', 'assessments.id', '=', 'grades.assessment_id')
            ->whereIn('assessments.subject_offering_id', $ids)->whereNull('assessments.deleted_at')->whereNotNull('grades.score')
            ->groupBy('assessments.subject_offering_id', 'assessments.assessment_period_id')
            ->selectRaw('assessments.subject_offering_id, assessments.assessment_period_id, COUNT(*) n')->get()
            ->keyBy(fn ($r) => $r->subject_offering_id.':'.$r->assessment_period_id);

        return response()->json(['data' => [
            'academic_period' => ['id' => $period->id, 'name' => $period->name],
            'assessment_periods' => $cortes->map(fn ($p) => $this->gradebook->periodInfo($p))->values(),
            'offerings' => $offerings->map(function (SubjectOffering $o) use ($cortes, $acts, $students, $graded, $teacher) {
                $n = (int) ($students[$o->id] ?? 0);

                return [
                    ...$this->gradebook->offeringInfo($o),
                    'students_count' => $n,
                    'is_mine' => $teacher !== null && $o->leadAssignment?->teacher_id === $teacher->id,
                    'progress' => $cortes->map(function ($p) use ($o, $acts, $graded, $n) {
                        $a = $acts[$o->id.':'.$p->id] ?? null;
                        $expected = $n * (int) ($a->n ?? 0);

                        return [
                            'assessment_period_id' => $p->id,
                            'weight_total' => round((float) ($a->w ?? 0), 2),
                            'assessments' => (int) ($a->n ?? 0),
                            'graded' => (int) ($graded[$o->id.':'.$p->id]->n ?? 0),
                            'expected' => $expected,
                        ];
                    })->values(),
                ];
            })->values(),
        ]]);
    }

    public function show(Request $request, SubjectOffering $offering): JsonResponse
    {
        $period = $this->assessmentPeriodFor($request, $offering);

        return response()->json(['data' => $this->gradebook->gradebook($request->user(), $offering, $period)]);
    }

    public function saveGrades(Request $request, SubjectOffering $offering): JsonResponse
    {
        $data = $request->validate([
            'assessment_period_id' => ['required', 'integer'],
            'grades' => ['required', 'array', 'max:2000'],
            'grades.*.assessment_id' => ['required', 'integer'],
            'grades.*.student_subject_enrollment_id' => ['required', 'integer'],
            'grades.*.score' => ['present', 'nullable', 'numeric'],
            'grades.*.comment' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $period = AssessmentPeriod::findOrFail($data['assessment_period_id']);
        $changed = $this->gradebook->save($request->user(), $offering, $period, $data['grades']);

        return response()->json(['data' => [...$this->gradebook->gradebook($request->user(), $offering, $period), 'changed' => $changed]]);
    }

    public function summary(Request $request, SubjectOffering $offering): JsonResponse
    {
        return response()->json(['data' => $this->gradebook->summary($request->user(), $offering)]);
    }

    public function storeAssessment(Request $request): JsonResponse
    {
        $inst = InstitutionContext::idFor($request->user());
        $data = $request->validate([
            'subject_offering_id' => ['required', 'integer', Rule::exists('subject_offerings', 'id')->where('institution_id', $inst)],
            'assessment_period_id' => ['required', 'integer', Rule::exists('assessment_periods', 'id')->where('institution_id', $inst)],
            ...$this->assessmentRules('required'),
        ], [], $this->assessmentAttributes());
        $a = $this->assessments->create($request->user(), SubjectOffering::findOrFail($data['subject_offering_id']), AssessmentPeriod::findOrFail($data['assessment_period_id']), $data);

        return response()->json(['data' => $this->assessmentInfo($a)], 201);
    }

    public function updateAssessment(Request $request, Assessment $assessment): JsonResponse
    {
        $data = $request->validate($this->assessmentRules('sometimes'), [], $this->assessmentAttributes());

        return response()->json(['data' => $this->assessmentInfo($this->assessments->update($request->user(), $assessment, $data))]);
    }

    public function destroyAssessment(Request $request, Assessment $assessment): JsonResponse
    {
        $this->assessments->delete($request->user(), $assessment);

        return response()->json(['data' => ['message' => 'Actividad eliminada.']]);
    }

    /** Coordinación ve todas; un docente, las suyas. */
    public function changeRequests(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canAny(['grades.approve', 'grades.create']), 403);
        $inst = InstitutionContext::idFor($user);
        $status = $request->input('status', 'pending');

        $rows = GradeChangeRequest::with(['assessment.offering.subject:id,code,name', 'assessment.offering.group:id,code', 'assessment.assessmentPeriod:id,name',
            'studentSubject.enrollment.student.person', 'requester:id,name', 'reviewer:id,name'])
            ->where('institution_id', $inst)
            ->when(! $user->can('grades.approve'), fn ($q) => $q->where('requested_by', $user->id))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('id')->limit(200)->get();

        return response()->json(['data' => $rows->map(fn (GradeChangeRequest $r) => [
            'id' => $r->id,
            'status' => $r->status,
            'subject' => $r->assessment->offering->subject->name,
            'group' => $r->assessment->offering->group?->code,
            'offering_id' => $r->assessment->subject_offering_id,
            'assessment' => $r->assessment->title,
            'assessment_period' => $r->assessment->assessmentPeriod->name,
            'student' => $r->studentSubject->enrollment->student->person->full_name,
            'current_score' => $r->current_score,
            'requested_score' => $r->requested_score,
            'reason' => $r->reason,
            'requested_by' => $r->requester->name,
            'requested_at' => $r->created_at->toIso8601String(),
            'reviewed_by' => $r->reviewer?->name,
            'reviewed_at' => $r->reviewed_at?->toIso8601String(),
            'review_notes' => $r->review_notes,
            'can_review' => $r->status === 'pending' && $user->can('grades.approve') && $r->requested_by !== $user->id,
        ])]);
    }

    public function storeChangeRequest(Request $request): JsonResponse
    {
        $inst = InstitutionContext::idFor($request->user());
        $data = $request->validate([
            'assessment_id' => ['required', 'integer', Rule::exists('assessments', 'id')->where('institution_id', $inst)],
            'student_subject_enrollment_id' => ['required', 'integer', 'exists:student_subject_enrollments,id'],
            'requested_score' => ['required', 'numeric'],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ], [], ['requested_score' => 'la nota solicitada', 'reason' => 'el motivo']);
        $req = $this->changes->request($request->user(), Assessment::findOrFail($data['assessment_id']),
            StudentSubjectEnrollment::findOrFail($data['student_subject_enrollment_id']), (float) $data['requested_score'], $data['reason']);

        return response()->json(['data' => ['id' => $req->id, 'status' => $req->status]], 201);
    }

    public function reviewChangeRequest(Request $request, GradeChangeRequest $gradeChangeRequest, string $decision): JsonResponse
    {
        $this->sameInstitution($request, $gradeChangeRequest->institution_id);
        $data = $request->validate(['notes' => [$decision === 'reject' ? 'required' : 'nullable', 'string', 'max:1000']], [], ['notes' => 'la observación']);
        $req = $this->changes->review($request->user(), $gradeChangeRequest, $decision === 'approve', $data['notes'] ?? null);

        return response()->json(['data' => ['id' => $req->id, 'status' => $req->status]]);
    }

    private function academicPeriod(Request $request, int $inst): AcademicPeriod
    {
        $id = $request->integer('academic_period_id');
        $period = $id ? AcademicPeriod::where('institution_id', $inst)->find($id) : AcademicPeriod::currentFor($inst);
        abort_if(! $period, 404, 'No hay periodo académico vigente.');

        return $period;
    }

    /** Corte pedido o, por defecto, el primero abierto (o el último si todos están cerrados). */
    private function assessmentPeriodFor(Request $request, SubjectOffering $offering): AssessmentPeriod
    {
        $query = AssessmentPeriod::where('academic_period_id', $offering->academic_period_id);
        if ($id = $request->integer('assessment_period_id')) {
            return (clone $query)->findOrFail($id);
        }

        return (clone $query)->where('status', 'open')->orderBy('sequence')->first()
            ?? $query->orderByDesc('sequence')->firstOrFail();
    }

    private function sameInstitution(Request $request, int $institutionId): void
    {
        abort_unless(InstitutionContext::sameInstitution($request->user(), $institutionId), 403);
    }

    private function assessmentRules(string $req): array
    {
        return [
            'title' => [$req, 'string', 'max:150'],
            'category' => ['nullable', Rule::in(array_keys(Assessment::CATEGORIES))],
            'weight' => [$req, 'numeric', 'min:1', 'max:100'],
            'due_date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:1000'],
            'accepts_submissions' => ['sometimes', 'boolean'],
            'lesson_plan_unit_id' => ['nullable', 'integer'],
        ];
    }

    private function assessmentAttributes(): array
    {
        return ['title' => 'el nombre de la actividad', 'weight' => 'el porcentaje', 'category' => 'la categoría', 'due_date' => 'la fecha', 'description' => 'la descripción', 'lesson_plan_unit_id' => 'la unidad'];
    }

    private function assessmentInfo(Assessment $a): array
    {
        return ['id' => $a->id, 'title' => $a->title, 'category' => $a->category, 'weight' => (float) $a->weight, 'due_date' => $a->due_date?->toDateString(), 'position' => $a->position,
            'description' => $a->description, 'lesson_plan_unit_id' => $a->lesson_plan_unit_id, 'accepts_submissions' => (bool) $a->accepts_submissions];
    }
}
