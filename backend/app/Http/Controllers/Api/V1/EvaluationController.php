<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\GradingScale;
use App\Models\QuizAttempt;
use App\Models\Rubric;
use App\Models\Submission;
use App\Services\Evaluation\EvaluationGuard;
use App\Services\Evaluation\QuizService;
use App\Services\Evaluation\RubricService;
use App\Services\Evaluation\SubmissionService;
use App\Services\Grading\GradebookService;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Evaluar (docente): rúbricas, bandeja de entregas y pruebas en línea de cada actividad de la planilla. */
class EvaluationController extends Controller
{
    public function __construct(
        private readonly EvaluationGuard $guard,
        private readonly GradebookService $gradebook,
        private readonly RubricService $rubrics,
        private readonly SubmissionService $submissions,
        private readonly QuizService $quizzes,
    ) {}

    public function inbox(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->submissions->teacherInbox($request->user())]);
    }

    /** Encabezado de la actividad: asignatura, corte y qué herramientas tiene. */
    public function show(Request $request, Assessment $assessment): JsonResponse
    {
        $assessment->loadMissing(['offering.subject', 'offering.group.level', 'offering.leadAssignment.teacher.person', 'offering.period', 'assessmentPeriod', 'rubric', 'quiz']);
        $this->guard->assertView($request->user(), $assessment->offering);
        $closed = $assessment->assessmentPeriod->isClosed() || $assessment->offering->period->isClosed();

        return response()->json(['data' => [
            'assessment' => ['id' => $assessment->id, 'title' => $assessment->title, 'description' => $assessment->description, 'category' => $assessment->category,
                'weight' => $assessment->weight, 'due_date' => $assessment->due_date?->toDateString(), 'accepts_submissions' => $assessment->accepts_submissions,
                'has_rubric' => $assessment->rubric !== null, 'quiz' => $assessment->quiz ? ['published' => $assessment->quiz->published_at !== null] : null],
            'offering' => $this->gradebook->offeringInfo($assessment->offering),
            'assessment_period' => $this->gradebook->periodInfo($assessment->assessmentPeriod),
            'scale' => $this->gradebook->scaleInfo(GradingScale::defaultFor($assessment->institution_id)),
            'can_manage' => $this->guard->canManage($request->user(), $assessment->offering), 'closed' => $closed,
        ]]);
    }

    // ── Rúbricas ────────────────────────────────────────────────────────

    public function rubric(Request $request, Assessment $assessment): JsonResponse
    {
        return response()->json(['data' => $this->rubrics->forAssessment($request->user(), $assessment)]);
    }

    public function attachRubric(Request $request, Assessment $assessment): JsonResponse
    {
        $data = $request->validate(['from_rubric_id' => ['nullable', 'integer'], ...$this->rubricRules('required_without:from_rubric_id')], [], $this->rubricAttributes());
        $this->rubrics->attach($request->user(), $assessment, $data);

        return response()->json(['data' => $this->rubrics->forAssessment($request->user(), $assessment->fresh())]);
    }

    public function detachRubric(Request $request, Assessment $assessment): JsonResponse
    {
        $this->rubrics->detach($request->user(), $assessment);

        return response()->json(['data' => $this->rubrics->forAssessment($request->user(), $assessment->fresh())]);
    }

    public function rubricToLibrary(Request $request, Assessment $assessment): JsonResponse
    {
        return response()->json(['data' => $this->rubrics->info($this->rubrics->saveToLibrary($request->user(), $assessment))], 201);
    }

    public function scoreRubric(Request $request, Assessment $assessment, int $sse): JsonResponse
    {
        $data = $request->validate(['levels' => ['required', 'array'], 'levels.*' => ['integer', 'min:0', 'max:9']]);
        $score = $this->rubrics->score($request->user(), $assessment, $sse, array_map('intval', $data['levels']));

        return response()->json(['data' => ['sse_id' => $sse, 'score' => $score]]);
    }

    public function library(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->rubrics->library($request->user()), 'meta' => ['default_levels' => $this->rubrics->defaultLevels(InstitutionContext::idFor($request->user()))]]);
    }

    public function storeRubric(Request $request): JsonResponse
    {
        $data = $request->validate($this->rubricRules('required'), [], $this->rubricAttributes());

        return response()->json(['data' => $this->rubrics->info($this->rubrics->saveLibrary($request->user(), null, $data))], 201);
    }

    public function updateRubric(Request $request, Rubric $rubric): JsonResponse
    {
        $data = $request->validate($this->rubricRules('required'), [], $this->rubricAttributes());

        return response()->json(['data' => $this->rubrics->info($this->rubrics->saveLibrary($request->user(), $rubric, $data))]);
    }

    public function destroyRubric(Request $request, Rubric $rubric): JsonResponse
    {
        $this->rubrics->deleteLibrary($request->user(), $rubric);

        return response()->json(['data' => ['message' => 'Rúbrica eliminada.']]);
    }

    // ── Entregas ────────────────────────────────────────────────────────

    public function submissions(Request $request, Assessment $assessment): JsonResponse
    {
        return response()->json(['data' => $this->submissions->inbox($request->user(), $assessment)]);
    }

    public function review(Request $request, Submission $submission): JsonResponse
    {
        $data = $request->validate(['feedback' => ['nullable', 'string', 'max:3000'], 'score' => ['nullable', 'numeric']], [], ['feedback' => 'la retroalimentación', 'score' => 'la nota']);
        $s = $this->submissions->review($request->user(), $submission, $data['feedback'] ?? null, isset($data['score']) ? (float) $data['score'] : null, $request->has('score'));

        return response()->json(['data' => $this->submissions->info($s)]);
    }

    public function file(Request $request, Submission $submission): StreamedResponse
    {
        return $this->submissions->download($request->user(), $submission);
    }

    // ── Pruebas en línea ────────────────────────────────────────────────

    public function quiz(Request $request, Assessment $assessment): JsonResponse
    {
        return response()->json(['data' => $this->quizzes->forTeacher($request->user(), $assessment)]);
    }

    public function saveQuiz(Request $request, Assessment $assessment): JsonResponse
    {
        $data = $request->validate([
            'instructions' => ['nullable', 'string', 'max:1000'],
            'time_limit_minutes' => ['nullable', 'integer', 'min:1', 'max:300'],
            'opens_at' => ['nullable', 'date'], 'closes_at' => ['nullable', 'date'],
            'shuffle_questions' => ['boolean'], 'shuffle_options' => ['boolean'], 'show_results' => ['boolean'],
            'questions' => ['present', 'array', 'max:60'],
            'questions.*.type' => ['required', Rule::in(['single', 'true_false', 'short'])],
            'questions.*.prompt' => ['required', 'string', 'max:2000'],
            'questions.*.points' => ['required', 'numeric', 'min:0.5', 'max:100'],
            'questions.*.options' => ['nullable', 'array', 'max:6'],
            'questions.*.options.*.text' => ['nullable', 'string', 'max:500'],
            'questions.*.options.*.correct' => ['boolean'],
            'questions.*.accepted_answers' => ['nullable', 'array', 'max:5'],
            'questions.*.accepted_answers.*' => ['nullable', 'string', 'max:200'],
        ], [], ['time_limit_minutes' => 'el tiempo límite', 'opens_at' => 'la apertura', 'closes_at' => 'el cierre', 'questions.*.prompt' => 'el enunciado', 'questions.*.points' => 'los puntos']);
        $this->quizzes->save($request->user(), $assessment, $data);

        return response()->json(['data' => $this->quizzes->forTeacher($request->user(), $assessment->fresh())]);
    }

    public function publishQuiz(Request $request, Assessment $assessment): JsonResponse
    {
        $data = $request->validate(['publish' => ['required', 'boolean']]);
        $this->quizzes->publish($request->user(), $assessment, $data['publish']);

        return response()->json(['data' => $this->quizzes->forTeacher($request->user(), $assessment->fresh())]);
    }

    public function destroyQuiz(Request $request, Assessment $assessment): JsonResponse
    {
        $this->quizzes->delete($request->user(), $assessment);

        return response()->json(['data' => $this->quizzes->forTeacher($request->user(), $assessment->fresh())]);
    }

    public function attempt(Request $request, QuizAttempt $attempt): JsonResponse
    {
        return response()->json(['data' => $this->quizzes->attemptForTeacher($request->user(), $attempt)]);
    }

    public function adjustAttempt(Request $request, QuizAttempt $attempt): JsonResponse
    {
        $data = $request->validate(['points' => ['required', 'array'], 'points.*' => ['numeric', 'min:0']]);
        $this->quizzes->adjust($request->user(), $attempt, $data['points']);

        return response()->json(['data' => $this->quizzes->attemptForTeacher($request->user(), $attempt->fresh())]);
    }

    private function rubricRules(string $req): array
    {
        return [
            'title' => [$req, 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'levels' => [$req, 'array', 'min:2', 'max:6'],
            'levels.*.name' => ['required', 'string', 'max:40'],
            'levels.*.score' => ['required', 'numeric'],
            'criteria' => [$req, 'array', 'min:1', 'max:12'],
            'criteria.*.title' => ['required', 'string', 'max:150'],
            'criteria.*.weight' => ['required', 'numeric', 'min:1', 'max:100'],
            'criteria.*.descriptors' => ['required', 'array'],
            'criteria.*.descriptors.*' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function rubricAttributes(): array
    {
        return ['title' => 'el nombre de la rúbrica', 'levels' => 'los niveles', 'criteria' => 'los criterios', 'criteria.*.title' => 'el criterio',
            'criteria.*.weight' => 'el peso', 'levels.*.name' => 'el nombre del nivel', 'levels.*.score' => 'la nota del nivel'];
    }
}
