<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AiGeneration;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\Enrollment;
use App\Models\LessonPlan;
use App\Models\Piar;
use App\Models\Submission;
use App\Services\Ai\AiDraftService;
use App\Services\Ai\AiEngine;
use App\Services\Ai\AiSettings;
use App\Services\Ai\Templates\Registry;
use App\Services\Analytics\AnalyticsScope;
use App\Services\AuditLogger;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class AiController extends Controller
{
    public function __construct(
        private readonly AiEngine $engine,
        private readonly AiDraftService $drafts,
        private readonly AiSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    public function status(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->engine->status(InstitutionContext::idFor($request->user()))]);
    }

    public function planDraft(Request $request, LessonPlan $plan): JsonResponse
    {
        $f = $request->validate(['focus' => ['nullable', 'string', 'max:1000']], [], ['focus' => 'indicaciones']);

        return response()->json(['data' => $this->drafts->planDraft($request->user(), $plan, $f['focus'] ?? null)]);
    }

    public function quizQuestions(Request $request, Assessment $assessment): JsonResponse
    {
        $f = $request->validate([
            'topic' => ['required', 'string', 'min:3', 'max:500'],
            'count' => ['required', 'integer', 'min:1', 'max:15'],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => [Rule::in(['single', 'true_false', 'short'])],
            'difficulty' => ['required', Rule::in(['basic', 'medium', 'advanced'])],
        ], [], ['topic' => 'tema', 'count' => 'número de preguntas', 'types' => 'tipos de pregunta', 'difficulty' => 'dificultad']);

        return response()->json(['data' => $this->drafts->quizQuestions($request->user(), $assessment, $f)]);
    }

    public function submissionFeedback(Request $request, Submission $submission): JsonResponse
    {
        return response()->json(['data' => $this->drafts->submissionFeedback($request->user(), $submission)]);
    }

    public function reportComment(Request $request): JsonResponse
    {
        $f = $request->validate([
            'enrollment_id' => ['required', 'integer'], 'assessment_period_id' => ['required', 'integer'], 'notes' => ['nullable', 'string', 'max:500'],
        ], [], ['notes' => 'notas']);
        $inst = InstitutionContext::idFor($request->user());
        $enrollment = Enrollment::where('institution_id', $inst)->findOrFail($f['enrollment_id']);
        $period = AssessmentPeriod::where('institution_id', $inst)->findOrFail($f['assessment_period_id']);

        return response()->json(['data' => $this->drafts->reportComment($request->user(), $enrollment, $period, $f['notes'] ?? null)]);
    }

    public function commissionMinutes(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['analytics.reports', 'analytics.view']), 403, 'No tiene acceso a la comisión de evaluación.');
        $f = $request->validate(['group_id' => ['required', 'integer'], 'assessment_period_id' => ['nullable', 'string'], 'academic_period_id' => ['nullable', 'integer']]);
        $scope = AnalyticsScope::for($request->user(), isset($f['academic_period_id']) ? (int) $f['academic_period_id'] : null, ['analytics.reports', 'analytics.view']);
        $final = ($f['assessment_period_id'] ?? 'final') === 'final';

        return response()->json(['data' => $this->drafts->commissionMinutes($request->user(), $scope, (int) $f['group_id'], $final ? null : $scope->corte((int) $f['assessment_period_id']))]);
    }

    public function piarEasyRead(Request $request, Piar $piar): JsonResponse
    {
        return response()->json(['data' => $this->drafts->piarEasyRead($request->user(), $piar)]);
    }

    public function savePiarEasyRead(Request $request, Piar $piar): JsonResponse
    {
        $f = $request->validate([
            'generation_id' => ['nullable', 'integer'],
            'summary' => ['required', 'string', 'max:2000'],
            'school_actions' => ['required', 'array', 'min:1', 'max:15'], 'school_actions.*' => ['string', 'max:400'],
            'family_actions' => ['required', 'array', 'min:1', 'max:15'], 'family_actions.*' => ['string', 'max:400'],
            'student_actions' => ['nullable', 'array', 'max:10'], 'student_actions.*' => ['string', 'max:400'],
        ], [], ['summary' => 'resumen', 'school_actions' => 'lo que hará el colegio', 'family_actions' => 'lo que puede hacer la familia']);
        $this->drafts->acceptPiarEasyRead($request->user(), $piar, $f);
        if (! empty($f['generation_id'])) {
            $g = AiGeneration::where('institution_id', $piar->institution_id)->find($f['generation_id']);
            $g && $g->user_id === $request->user()->id && $this->engine->decide($request->user(), $g, 'accepted');
        }

        return response()->json(['message' => 'Lectura fácil guardada en el PIAR. La familia ya puede verla.', 'data' => ['easy_read' => $piar->fresh()->content['easy_read']]]);
    }

    public function decide(Request $request, AiGeneration $generation): JsonResponse
    {
        abort_unless(InstitutionContext::sameInstitution($request->user(), $generation->institution_id), 404);
        $f = $request->validate(['decision' => ['required', Rule::in(['accepted', 'discarded'])]]);
        $g = $this->engine->decide($request->user(), $generation, $f['decision']);

        return response()->json(['data' => ['id' => $g->id, 'decision' => $g->decision]]);
    }

    public function usage(Request $request): JsonResponse
    {
        $f = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'feature' => ['nullable', Rule::in(Registry::keys())], 'page' => ['nullable', 'integer']]);
        $inst = InstitutionContext::idFor($request->user());
        $from = isset($f['month']) ? Carbon::createFromFormat('Y-m', $f['month'])->startOfMonth() : now()->startOfMonth();
        $to = $from->copy()->endOfMonth();
        $base = AiGeneration::where('institution_id', $inst)->whereBetween('created_at', [$from, $to]);
        $labels = collect(Registry::all())->map(fn ($t) => $t::LABEL);
        $byFeature = (clone $base)->selectRaw("feature, count(*) as total, sum(status = 'completed') as completed, sum(status = 'failed') as failed,
            sum(decision = 'accepted') as accepted, sum(decision = 'discarded') as discarded, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens, sum(cost_usd) as cost_usd")
            ->groupBy('feature')->get()->map(fn ($r) => [
                'feature' => $r->feature, 'label' => $labels[$r->feature] ?? $r->feature, 'total' => (int) $r->total, 'completed' => (int) $r->completed,
                'failed' => (int) $r->failed, 'accepted' => (int) $r->accepted, 'discarded' => (int) $r->discarded,
                'tokens' => (int) $r->input_tokens + (int) $r->output_tokens, 'cost_usd' => round((float) $r->cost_usd, 4),
            ])->sortByDesc('total')->values();
        $page = (clone $base)->with('user:id,name')->when($f['feature'] ?? null, fn ($q, $v) => $q->where('feature', $v))->latest('id')->paginate(25);
        $s = $this->settings->get($inst);

        return response()->json(['data' => [
            'month' => $from->format('Y-m'),
            'summary' => [
                'total' => $byFeature->sum('total'), 'completed' => $byFeature->sum('completed'), 'failed' => $byFeature->sum('failed'),
                'accepted' => $byFeature->sum('accepted'), 'discarded' => $byFeature->sum('discarded'), 'tokens' => $byFeature->sum('tokens'),
                'cost_usd' => round($byFeature->sum('cost_usd'), 4), 'cost_cop' => (int) round($byFeature->sum('cost_usd') * (float) config('ai.cop_per_usd')),
                'budget_usd' => $s['monthly_budget_usd'], 'cop_per_usd' => (float) config('ai.cop_per_usd'),
            ],
            'by_feature' => $byFeature,
            'generations' => collect($page->items())->map(fn (AiGeneration $g) => [
                'id' => $g->id, 'created_at' => $g->created_at->toIso8601String(), 'user' => $g->user?->name, 'feature' => $g->feature,
                'label' => $labels[$g->feature] ?? $g->feature, 'template_version' => $g->template_version, 'model' => $g->model, 'status' => $g->status,
                'error_code' => $g->error_code, 'tokens' => $g->input_tokens + $g->output_tokens, 'cost_usd' => $g->cost_usd, 'duration_ms' => $g->duration_ms,
                'anonymized_count' => $g->anonymized_count, 'decision' => $g->decision,
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]]);
    }

    public function settings(Request $request): JsonResponse
    {
        $inst = InstitutionContext::idFor($request->user());

        return response()->json(['data' => [
            'settings' => $this->settings->get($inst),
            'templates' => collect(Registry::all())->map(fn ($t) => $t->info())->values(),
            'status' => $this->engine->status($inst),
            'can_manage' => $request->user()->can('ai.manage'),
        ]]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $f = $request->validate([
            'enabled' => ['required', 'boolean'],
            'features' => ['present', 'array'], 'features.*' => ['boolean'],
            'monthly_budget_usd' => ['required', 'numeric', 'min:0', 'max:10000'],
        ], [], ['monthly_budget_usd' => 'presupuesto mensual']);
        $inst = InstitutionContext::idFor($request->user());
        $old = $this->settings->get($inst);
        $new = $this->settings->save($inst, $f, $request->user()->id);
        $this->audit->log('ai.settings_updated', null, $old, $new);

        return response()->json(['message' => 'Ajustes de IA guardados.', 'data' => ['settings' => $new, 'status' => $this->engine->status($inst)]]);
    }
}
