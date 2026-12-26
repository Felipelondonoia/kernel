<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\AssessmentPeriod;
use App\Models\LessonPlan;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\Planning\LessonPlanService;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlanningController extends Controller
{
    public function __construct(private readonly LessonPlanService $plans) {}

    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canAny(['planning.view', 'planning.create']), 403);
        $inst = InstitutionContext::idFor($user);
        $filters = $request->validate([
            'academic_period_id' => ['nullable', 'integer', Rule::exists('academic_periods', 'id')->where('institution_id', $inst)],
            'assessment_period_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['none', 'draft', 'submitted', 'approved', 'returned'])],
            'group_id' => ['nullable', 'integer'],
            'teacher_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $periodId = $filters['academic_period_id'] ?? AcademicPeriod::currentFor($inst)?->id;
        abort_if($periodId === null, 404, 'No hay un periodo académico vigente.');

        return response()->json(['data' => $this->plans->overview($user, $periodId, $filters)]);
    }

    public function show(Request $request, SubjectOffering $offering, AssessmentPeriod $assessmentPeriod): JsonResponse
    {
        return response()->json(['data' => $this->plans->show($request->user(), $offering, $assessmentPeriod)]);
    }

    public function store(Request $request, SubjectOffering $offering, AssessmentPeriod $assessmentPeriod): JsonResponse
    {
        $data = $request->validate([
            'copy_from_id' => ['nullable', 'integer', Rule::exists('lesson_plans', 'id')->where('institution_id', $offering->institution_id)],
            'with_activities' => ['boolean'],
        ]);
        $user = $request->user();
        $plan = empty($data['copy_from_id'])
            ? $this->plans->create($user, $offering, $assessmentPeriod)
            : $this->plans->copy($user, $offering, $assessmentPeriod, LessonPlan::findOrFail($data['copy_from_id']), (bool) ($data['with_activities'] ?? true));

        return response()->json(['data' => $this->plans->show($user, $offering, $assessmentPeriod), 'message' => empty($data['copy_from_id']) ? 'Plan creado.' : 'Plan copiado.'], 201);
    }

    public function sources(Request $request, SubjectOffering $offering, AssessmentPeriod $assessmentPeriod): JsonResponse
    {
        return response()->json(['data' => $this->plans->copySources($request->user(), $offering, $assessmentPeriod)]);
    }

    public function update(Request $request, LessonPlan $plan): JsonResponse
    {
        $data = $request->validate([
            'competencies' => ['nullable', 'string', 'max:5000'],
            'standards' => ['nullable', 'string', 'max:5000'],
            'dba' => ['nullable', 'string', 'max:5000'],
            'criteria' => ['nullable', 'string', 'max:5000'],
            'evidences' => ['nullable', 'string', 'max:5000'],
            'methodology' => ['nullable', 'string', 'max:5000'],
            'resources' => ['nullable', 'string', 'max:3000'],
            'performance_levels' => ['sometimes', 'array'],
            'performance_levels.*' => ['nullable', 'string', 'max:1000'],
            'units' => ['sometimes', 'array', 'max:30'],
            'units.*.id' => ['nullable', 'integer'],
            'units.*.title' => ['required', 'string', 'max:150'],
            'units.*.topics' => ['nullable', 'string', 'max:3000'],
            'units.*.starts_on' => ['required', 'date'],
            'units.*.ends_on' => ['required', 'date', 'after_or_equal:units.*.starts_on'],
        ], [], [
            'units.*.title' => 'el nombre de la unidad', 'units.*.starts_on' => 'la fecha de inicio', 'units.*.ends_on' => 'la fecha de fin',
        ]);

        return $this->respond($request->user(), $this->plans->update($request->user(), $plan, $data), 'Plan guardado.');
    }

    public function submit(Request $request, LessonPlan $plan): JsonResponse
    {
        return $this->respond($request->user(), $this->plans->submit($request->user(), $plan), 'Plan enviado a coordinación.');
    }

    public function withdraw(Request $request, LessonPlan $plan): JsonResponse
    {
        return $this->respond($request->user(), $this->plans->withdraw($request->user(), $plan), 'Plan retirado de revisión.');
    }

    public function review(Request $request, LessonPlan $plan): JsonResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $plan = $this->plans->review($request->user(), $plan, $data['approve'], $data['comment'] ?? null);

        return $this->respond($request->user(), $plan, $data['approve'] ? 'Plan aprobado.' : 'Plan devuelto al docente.');
    }

    private function respond(User $user, LessonPlan $plan, string $message): JsonResponse
    {
        $plan->loadMissing(['offering', 'assessmentPeriod']);

        return response()->json(['data' => $this->plans->show($user, $plan->offering, $plan->assessmentPeriod), 'message' => $message]);
    }
}
