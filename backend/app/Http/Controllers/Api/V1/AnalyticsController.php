<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\AssessmentPeriod;
use App\Models\RiskFollowup;
use App\Models\Student;
use App\Services\Analytics\AnalyticsRules;
use App\Services\Analytics\AnalyticsScope;
use App\Services\Analytics\CommissionService;
use App\Services\Analytics\DaneReport;
use App\Services\Analytics\FollowupService;
use App\Services\Analytics\OverviewService;
use App\Services\Analytics\RiskService;
use App\Services\Analytics\SpreadsheetExporter;
use App\Services\AuditLogger;
use App\Support\InstitutionContext;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Analítica y alerta temprana: tableros, semáforo de riesgo, consolidados de comisión y reporte DANE. */
class AnalyticsController extends Controller
{
    private const DASHBOARD = ['analytics.view'];

    private const ALERTS = ['analytics.view', 'analytics.alerts'];

    private const REPORTS = ['analytics.reports', 'analytics.view'];

    public function __construct(
        private readonly OverviewService $overview,
        private readonly RiskService $risk,
        private readonly FollowupService $followups,
        private readonly CommissionService $commission,
        private readonly DaneReport $dane,
        private readonly AnalyticsRules $rules,
        private readonly SpreadsheetExporter $sheets,
        private readonly AuditLogger $audit,
    ) {}

    /** Filtros disponibles y lo que el usuario puede ver. */
    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->canAny(['analytics.view', 'analytics.view_own', 'analytics.alerts', 'analytics.reports']), 403);
        $scope = AnalyticsScope::for($user, $request->integer('academic_period_id') ?: null, ['analytics.view', 'analytics.alerts', 'analytics.reports']);
        $groups = AcademicGroup::with('level:id,name,sequence')->where('academic_period_id', $scope->period->id)
            ->when(! $scope->all, fn ($q) => $q->whereIn('id', DB::table('subject_offerings')->whereIn('id', $scope->offeringIds ?? [])->pluck('academic_group_id')))
            ->get()->sortBy(fn ($g) => [$g->level?->sequence, $g->code])->values();
        $corte = $scope->corte(null);

        return response()->json(['data' => [
            'academic_periods' => AcademicPeriod::where('institution_id', $scope->institutionId)
                ->whereExists(fn ($q) => $q->from('enrollments')->whereColumn('enrollments.academic_period_id', 'academic_periods.id'))
                ->orderByDesc('starts_on')->get(['id', 'name', 'status']),
            'academic_period_id' => $scope->period->id,
            'assessment_periods' => $scope->cortes()->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'status' => $c->status, 'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on->toDateString()])->values(),
            'assessment_period_id' => $corte?->id,
            'levels' => AcademicLevel::whereIn('id', $groups->pluck('academic_level_id')->unique())->orderBy('sequence')->get(['id', 'name']),
            'groups' => $groups->map(fn ($g) => ['id' => $g->id, 'code' => $g->code, 'name' => $g->name, 'level_id' => $g->academic_level_id, 'homeroom' => in_array($g->id, $scope->homeroomGroupIds, true)])->values(),
            'scope' => ['all' => $scope->all],
            'can' => [
                'dashboard' => $user->canAny(['analytics.view', 'analytics.view_own']),
                'alerts' => $user->canAny(['analytics.view', 'analytics.alerts', 'analytics.view_own']),
                'followup' => $user->can('analytics.followup'),
                'configure' => $user->can('analytics.configure'),
                'commission' => $user->canAny(['analytics.reports', 'analytics.view', 'analytics.view_own']),
                'dane' => $user->can('analytics.reports'),
            ],
            'followup_actions' => collect(RiskFollowup::ACTIONS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
        ]]);
    }

    public function overview(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['analytics.view', 'analytics.view_own']), 403);
        $scope = $this->scope($request, self::DASHBOARD);
        $corte = $scope->corte($request->integer('assessment_period_id') ?: null);
        abort_if($corte === null, 404, 'El año lectivo no tiene cortes configurados.');

        return response()->json(['data' => $this->overview->overview($scope, $corte)]);
    }

    public function alerts(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['analytics.view', 'analytics.alerts', 'analytics.view_own']), 403);
        $f = $request->validate(['risk' => ['nullable', Rule::in(['red', 'yellow', 'green', 'pending'])], 'search' => ['nullable', 'string', 'max:100']]);
        $scope = $this->scope($request, self::ALERTS);
        $corte = $scope->corte($request->integer('assessment_period_id') ?: null);
        abort_if($corte === null, 404, 'El año lectivo no tiene cortes configurados.');
        $result = $this->risk->forScope($scope, $corte);
        $students = $result['students'];
        if ($search = Str::lower(Str::ascii(trim($f['search'] ?? '')))) {
            $students = $students->filter(fn ($s) => str_contains(Str::lower(Str::ascii($s['student'].' '.$s['student_code'].' '.$s['group'])), $search));
        }
        $students = match ($f['risk'] ?? null) {
            'pending' => $students->filter(fn ($s) => $s['risk'] !== 'green' && $s['followups']['count'] === 0),
            null => $students->where('risk', '!=', 'green'),
            default => $students->where('risk', $f['risk']),
        };

        return response()->json(['data' => [...$result, 'students' => $students->values(), 'can_followup' => $request->user()->can('analytics.followup')]]);
    }

    public function studentAlert(Request $request, Student $student): JsonResponse
    {
        abort_unless($request->user()->canAny(['analytics.view', 'analytics.alerts', 'analytics.view_own']), 403);
        $scope = AnalyticsScope::for($request->user(), null, self::ALERTS);

        return response()->json(['data' => $this->followups->forStudent($scope, $student, $request->integer('assessment_period_id') ?: null)]);
    }

    public function storeFollowup(Request $request, Student $student): JsonResponse
    {
        abort_unless($request->user()->can('analytics.followup'), 403);
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(RiskFollowup::ACTIONS))],
            'notes' => ['required', 'string', 'min:10', 'max:2000'],
            'due_on' => ['nullable', 'date'],
            'assessment_period_id' => ['nullable', 'integer'],
        ], [], ['action' => 'la acción', 'notes' => 'la descripción del seguimiento', 'due_on' => 'la fecha de revisión']);
        $scope = AnalyticsScope::for($request->user(), null, self::ALERTS);

        return response()->json(['data' => $this->followups->info($this->followups->store($scope, $student, $data))], 201);
    }

    public function rules(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['analytics.view', 'analytics.view_own', 'analytics.alerts', 'analytics.reports']), 403);
        $scope = AnalyticsScope::for($request->user(), null, ['analytics.view', 'analytics.alerts', 'analytics.reports']);

        return response()->json(['data' => ['rules' => $this->rules->for($scope->institutionId), 'labels' => AnalyticsRules::LABELS, 'defaults' => AnalyticsRules::DEFAULTS]]);
    }

    public function saveRules(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('analytics.configure'), 403);
        $data = $request->validate([
            'red_failing_subjects' => ['required', 'integer', 'min:1', 'max:20', 'gte:yellow_failing_subjects'],
            'yellow_failing_subjects' => ['required', 'integer', 'min:1', 'max:20'],
            'red_absence_pct' => ['required', 'numeric', 'min:1', 'max:100', 'gte:yellow_absence_pct'],
            'yellow_absence_pct' => ['required', 'numeric', 'min:1', 'max:100'],
            'yellow_score_drop' => ['required', 'numeric', 'min:0.1', 'max:5'],
            'yellow_missing_work' => ['required', 'integer', 'min:1', 'max:50'],
            'red_coexistence_type' => ['required', 'integer', Rule::in([1, 2, 3]), 'gte:yellow_coexistence_type'],
            'yellow_coexistence_type' => ['required', 'integer', Rule::in([1, 2, 3])],
            'fail_year_subjects' => ['required', 'integer', 'min:1', 'max:20'],
        ], [
            'red_failing_subjects.gte' => 'El umbral rojo de asignaturas debe ser mayor o igual al amarillo.',
            'red_absence_pct.gte' => 'El umbral rojo de fallas debe ser mayor o igual al amarillo.',
            'red_coexistence_type.gte' => 'El tipo de situación para rojo debe ser mayor o igual al de amarillo.',
        ]);
        $inst = InstitutionContext::idFor($request->user());
        $old = $this->rules->for($inst);
        $saved = $this->rules->save($inst, $data, $request->user()->id);
        $this->audit->log('analytics.rules_updated', null, $old, $saved);

        return response()->json(['data' => ['rules' => $saved, 'labels' => AnalyticsRules::LABELS, 'defaults' => AnalyticsRules::DEFAULTS]]);
    }

    public function commission(Request $request): JsonResponse
    {
        [$scope, $groupId, $corte] = $this->commissionArgs($request);

        return response()->json(['data' => $this->commission->consolidated($scope, $groupId, $corte)]);
    }

    public function commissionExport(Request $request): Response
    {
        $format = $request->validate(['format' => ['required', Rule::in(['xlsx', 'pdf'])]])['format'];
        [$scope, $groupId, $corte] = $this->commissionArgs($request);
        $data = $this->commission->consolidated($scope, $groupId, $corte);
        $dec = $data['scale']['decimals'];
        $fmt = fn ($v) => $v === null ? null : round((float) $v, $dec);
        $title = 'Consolidado '.$data['group']['code'].' · '.($data['final'] ? 'Definitiva' : $data['assessment_period']['name']).' · '.$data['academic_period']['name'];
        $file = Str::slug('consolidado '.$data['group']['code'].' '.($data['final'] ? 'definitiva' : $data['assessment_period']['name']));
        $this->audit->log('analytics.exported', null, [], ['report' => 'commission', 'format' => $format, 'group_id' => $groupId, 'assessment_period_id' => $corte?->id]);

        if ($format === 'pdf') {
            $pdf = Pdf::loadView('analytics.commission', ['data' => $data, 'title' => $title, 'institution' => $request->user()->institution?->name])
                ->setPaper('letter', 'landscape')->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])->output();

            return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$file.'.pdf"']);
        }
        $header = ['Puesto', 'Código', 'Estudiante', ...$data['subjects']->pluck('name')->all(), 'Promedio', 'Asignaturas en Bajo'];
        if ($data['final']) {
            $header[] = 'Estado';
        }
        $rows = $data['students']->map(fn ($s) => [
            $s['rank'], $s['code'], $s['student'], ...$data['subjects']->map(fn ($sub) => $fmt($s['scores'][$sub['offering_id']] ?? null))->all(),
            $fmt($s['average']), $s['failing'], ...($data['final'] ? [$s['status_label']] : []),
        ])->all();
        $rows[] = ['', '', 'Promedio del grupo', ...$data['by_subject']->map(fn ($x) => $fmt($x['average']))->all()];
        $rows[] = ['', '', 'Estudiantes en Bajo', ...$data['by_subject']->pluck('failing')->all()];
        $notes = ['Director de grupo: '.($data['group']['homeroom_teacher'] ?? 'sin asignar'), 'Aprueba con '.$data['rule']['passing_score'].'.'];
        if ($data['projection']) {
            $notes[] = 'Proyección: hay cortes abiertos; las notas pueden cambiar.';
        }
        if ($data['final']) {
            $notes[] = 'Regla de promoción: no es promovido quien pierde '.$data['rule']['fail_year_subjects'].' o más asignaturas.';
        }

        return $this->xlsxResponse($this->sheets->xlsx([['name' => $data['group']['code'], 'title' => $title, 'notes' => $notes, 'header' => $header, 'rows' => $rows]]), $file);
    }

    public function dane(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('analytics.reports'), 403);

        return response()->json(['data' => $this->dane->build($this->scope($request, ['analytics.reports']))]);
    }

    public function daneExport(Request $request): Response
    {
        abort_unless($request->user()->can('analytics.reports'), 403);
        $d = $this->dane->build($this->scope($request, ['analytics.reports']));
        $this->audit->log('analytics.exported', null, [], ['report' => 'dane', 'format' => 'xlsx', 'academic_period_id' => $d['academic_period']['id']]);
        $note = ['Insumo para el formulario C-600 del DANE. No reemplaza el formulario oficial.', 'Edad cumplida al '.$d['reference_date'].' (inicio del año lectivo).'];
        $results = array_map(fn ($r) => [$r['level'], $r['enrolled'], $r['promoted'], $r['pending'], $r['not_promoted'], $r['withdrawn']], $d['results']['rows']);
        $results[] = ['Total', ...array_values($d['results']['total'])];
        $sex = array_map(fn ($r) => [$r['level'], $r['female'], $r['male'], $r['unknown'], $r['total']], $d['by_sex']['rows']);
        $sex[] = ['Total', $d['by_sex']['total']['female'], $d['by_sex']['total']['male'], $d['by_sex']['total']['unknown'], $d['by_sex']['total']['total']];

        return $this->xlsxResponse($this->sheets->xlsx([
            ['name' => 'Matrícula por sexo', 'title' => 'Matrícula por grado y sexo · '.$d['academic_period']['name'], 'notes' => $note,
                'header' => ['Grado', 'Mujeres', 'Hombres', 'Sin dato', 'Total'], 'rows' => $sex],
            ['name' => 'Matrícula por edad', 'title' => 'Matrícula por grado y edad · '.$d['academic_period']['name'], 'notes' => $note,
                'header' => ['Grado', ...array_map(fn ($a) => $a.' años', $d['by_age']['ages']), 'Sin dato', 'Total'],
                'rows' => array_map(fn ($r) => [$r['level'], ...array_values($r['ages']), $r['unknown'], $r['total']], $d['by_age']['rows'])],
            ['name' => 'Resultados', 'title' => 'Resultados del año · '.$d['academic_period']['name'],
                'notes' => [...$note, $d['year_complete'] ? 'Año lectivo con todos los cortes cerrados.' : 'Proyección: hay cortes abiertos.'],
                'header' => ['Grado', 'Matriculados', 'Aprobados', 'Pendientes de nivelación', 'No aprobados', 'Retirados'], 'rows' => $results],
        ]), Str::slug('dane '.$d['academic_period']['name']));
    }

    private function scope(Request $request, array $institutional): AnalyticsScope
    {
        $f = $request->validate(['academic_period_id' => ['nullable', 'integer'], 'level_id' => ['nullable', 'integer'], 'group_id' => ['nullable', 'integer'], 'assessment_period_id' => ['nullable', 'integer']]);
        $scope = AnalyticsScope::for($request->user(), isset($f['academic_period_id']) ? (int) $f['academic_period_id'] : null, $institutional,
            isset($f['level_id']) ? (int) $f['level_id'] : null, isset($f['group_id']) ? (int) $f['group_id'] : null);
        abort_if(isset($f['group_id']) && ! $scope->canSeeGroup((int) $f['group_id']), 403, 'No tiene acceso a este grupo.');

        return $scope;
    }

    /** @return array{0: AnalyticsScope, 1: int, 2: ?AssessmentPeriod} */
    private function commissionArgs(Request $request): array
    {
        abort_unless($request->user()->canAny(['analytics.reports', 'analytics.view', 'analytics.view_own']), 403);
        $f = $request->validate(['group_id' => ['required', 'integer'], 'assessment_period_id' => ['nullable', 'string'], 'academic_period_id' => ['nullable', 'integer']]);
        $scope = AnalyticsScope::for($request->user(), isset($f['academic_period_id']) ? (int) $f['academic_period_id'] : null, self::REPORTS);
        $final = ($f['assessment_period_id'] ?? 'final') === 'final';

        return [$scope, (int) $f['group_id'], $final ? null : $scope->corte((int) $f['assessment_period_id'])];
    }

    private function xlsxResponse(string $bytes, string $name): Response
    {
        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'.xlsx"',
        ]);
    }
}
