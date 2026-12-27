<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AssessmentPeriod;
use App\Models\Recovery;
use App\Models\Student;
use App\Services\Evaluation\HomologationService;
use App\Services\Evaluation\RecoveryService;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Recuperaciones de cortes cerrados y notas homologadas de estudiantes trasladados. */
class RecoveryController extends Controller
{
    public function __construct(private readonly RecoveryService $recoveries, private readonly HomologationService $homologations) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['assessment_period_id' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(['eligible', 'pending', 'graded'])],
            'search' => ['nullable', 'string', 'max:100'], 'group_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->recoveries->overview($request->user(), isset($f['assessment_period_id']) ? (int) $f['assessment_period_id'] : null, $f)]);
    }

    public function store(Request $request): JsonResponse
    {
        $inst = InstitutionContext::idFor($request->user());
        $data = $request->validate([
            'student_subject_enrollment_id' => ['required', 'integer', 'exists:student_subject_enrollments,id'],
            'assessment_period_id' => ['required', 'integer', Rule::exists('assessment_periods', 'id')->where('institution_id', $inst)],
            'activity' => ['required', 'string', 'min:10', 'max:1000'], 'due_date' => ['nullable', 'date'],
        ], [], ['activity' => 'la actividad de recuperación', 'due_date' => 'la fecha de entrega']);
        $rec = $this->recoveries->assign($request->user(), (int) $data['student_subject_enrollment_id'], AssessmentPeriod::findOrFail($data['assessment_period_id']), $data['activity'], $data['due_date'] ?? null);

        return response()->json(['data' => $this->recoveries->info($rec)], 201);
    }

    public function update(Request $request, Recovery $recovery): JsonResponse
    {
        $data = $request->validate(['activity' => ['required', 'string', 'min:10', 'max:1000'], 'due_date' => ['nullable', 'date']], [], ['activity' => 'la actividad de recuperación']);

        return response()->json(['data' => $this->recoveries->info($this->recoveries->update($request->user(), $recovery, $data['activity'], $data['due_date'] ?? null))]);
    }

    public function destroy(Request $request, Recovery $recovery): JsonResponse
    {
        $this->recoveries->delete($request->user(), $recovery);

        return response()->json(['data' => ['message' => 'Recuperación eliminada.']]);
    }

    public function grade(Request $request, Recovery $recovery): JsonResponse
    {
        $data = $request->validate(['score' => ['required', 'numeric']], [], ['score' => 'la nota']);

        return response()->json(['data' => $this->recoveries->info($this->recoveries->grade($request->user(), $recovery, (float) $data['score']))]);
    }

    public function rule(Request $request): JsonResponse
    {
        $data = $request->validate(['recovery_cap' => ['present', 'nullable', 'numeric']], [], ['recovery_cap' => 'el tope']);
        $scale = $this->recoveries->setRule($request->user(), isset($data['recovery_cap']) ? (float) $data['recovery_cap'] : null);

        return response()->json(['data' => ['recovery_cap' => $scale->recovery_cap]]);
    }

    public function homologations(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->homologations->index($request->user(), $request->query('search'))]);
    }

    public function studentHomologations(Request $request, Student $student): JsonResponse
    {
        return response()->json(['data' => $this->homologations->forStudent($request->user(), $student)]);
    }

    public function saveHomologations(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'origin_institution' => ['required', 'string', 'min:3', 'max:200'], 'support' => ['required', 'string', 'min:3', 'max:300'],
            'items' => ['required', 'array', 'max:200'], 'items.*.sse_id' => ['required', 'integer'], 'items.*.assessment_period_id' => ['required', 'integer'],
            'items.*.score' => ['present', 'nullable', 'numeric'],
        ], [], ['origin_institution' => 'el colegio de origen', 'support' => 'el soporte']);
        $changed = $this->homologations->save($request->user(), $student, $data['items'], $data['origin_institution'], $data['support']);

        return response()->json(['data' => [...$this->homologations->forStudent($request->user(), $student), 'changed' => $changed]]);
    }
}
