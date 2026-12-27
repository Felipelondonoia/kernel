<?php

namespace App\Services\Analytics;

use App\Models\AssessmentPeriod;
use App\Models\GradingScale;
use App\Models\RiskFollowup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Semáforo de alerta temprana por estudiante en un corte. Cada color se explica con sus causas y una acción
 * sugerida. Fuentes: notas del corte (con recuperaciones y homologaciones), fallas sin excusa, situaciones de
 * convivencia, caída frente al corte anterior y entregas o pruebas vencidas sin presentar.
 */
class RiskService
{
    public const ACTIONS = [
        'plan_apoyo' => 'Acordar un plan de apoyo académico con los docentes',
        'citacion_acudiente' => 'Citar al acudiente',
        'remision_orientacion' => 'Remitir a orientación',
        'seguimiento_docente' => 'Conversar con el estudiante y hacer seguimiento',
    ];

    public function __construct(private readonly ScoreMatrix $matrix, private readonly AnalyticsRules $rules) {}

    /**
     * Semáforo de los estudiantes del alcance. Para un docente, los estudiantes son los de sus asignaturas y
     * grupos, pero cada alerta se calcula con todas las asignaturas del estudiante, para que el color sea el
     * mismo para todos los que lo consultan.
     *
     * @param  Collection<int, array<string, mixed>>|null  $scopeRows  matriz del alcance ya calculada
     */
    public function forScope(AnalyticsScope $scope, AssessmentPeriod $corte, ?Collection $scopeRows = null): array
    {
        $scopeRows ??= $this->matrix->build($scope, $scope->cortes());
        if ($scope->all) {
            return $this->evaluate($scope, $corte, $scopeRows);
        }
        $ids = $scopeRows->pluck('student_id')->unique()->flip();
        $wide = new AnalyticsScope($scope->user, $scope->institutionId, $scope->period, false, null, $scope->homeroomGroupIds);
        $rows = $this->matrix->build($wide, $scope->cortes())->filter(fn ($r) => isset($ids[$r['student_id']]))->values();

        return $this->evaluate($scope, $corte, $rows);
    }

    /**
     * @param  Collection<int, array<string, mixed>>|null  $rows  matriz ya calculada (evita recalcular)
     * @return array<string, mixed>
     */
    public function evaluate(AnalyticsScope $scope, AssessmentPeriod $corte, ?Collection $rows = null, ?int $onlyStudentId = null): array
    {
        $cortes = $scope->cortes();
        $rows ??= $this->matrix->build($scope, $cortes);
        if ($onlyStudentId !== null) {
            $rows = $rows->where('student_id', $onlyStudentId)->values();
        }
        $rules = $this->rules->for($scope->institutionId);
        $scale = GradingScale::defaultFor($scope->institutionId);
        $passing = (float) $scale->passing_score;
        $dec = (int) $scale->decimals;
        $fmt = fn (?float $v) => $v === null ? '—' : number_format($v, $dec, ',', '.');
        $previous = $cortes->where('sequence', '<', $corte->sequence)->sortBy('sequence')->last();
        $partial = ! $corte->isClosed();

        $byStudent = $rows->groupBy('student_id');
        $studentIds = $byStudent->keys()->all();
        $offeringIds = $rows->pluck('offering_id')->unique()->values()->all();
        $from = $corte->starts_on->toDateString();
        $to = $corte->ends_on->toDateString();

        $attendance = $this->attendance($offeringIds, $studentIds, $from, $to);
        $cases = $this->cases($scope->institutionId, $studentIds, $from, $to);
        $missing = $this->missingWork($rows, $corte);
        $followups = RiskFollowup::with('author:id,name')->where('assessment_period_id', $corte->id)->whereIn('student_id', $studentIds)
            ->latest('id')->get()->groupBy('student_id');
        $seeCases = $scope->canSeeCoexistence();

        $students = $byStudent->map(function (Collection $subjects, $studentId) use ($corte, $previous, $passing, $fmt, $rules, $partial, $attendance, $cases, $missing, $followups, $seeCases) {
            $first = $subjects->first();
            $scores = $subjects->map(fn ($r) => ['subject' => $r['subject'], 'score' => $r['scores'][$corte->id] ?? null])->filter(fn ($x) => $x['score'] !== null);
            $failing = $scores->filter(fn ($x) => $x['score'] < $passing)->sortBy('score')->values();
            $avg = $scores->isEmpty() ? null : round($scores->avg('score'), 2);
            $prevScores = $previous ? $subjects->map(fn ($r) => $r['scores'][$previous->id] ?? null)->filter(fn ($v) => $v !== null) : collect();
            $prevAvg = $prevScores->isEmpty() ? null : round($prevScores->avg(), 2);
            $att = $attendance[$studentId] ?? ['total' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'by_subject' => []];
            $absPct = $att['total'] > 0 ? round($att['absent'] * 100 / $att['total'], 1) : 0.0;
            $myCases = $cases[$studentId] ?? [];
            $maxType = collect($myCases)->max('type') ?? 0;
            $miss = $missing[$studentId] ?? 0;

            $reasons = [];
            $actions = [];
            $n = $failing->count();
            if ($n >= $rules['yellow_failing_subjects'] && $n > 0) {
                $list = $failing->take(5)->map(fn ($x) => $x['subject'].' '.$fmt($x['score']))->implode(' · ');
                $reasons[] = ['code' => 'failing', 'severity' => $n >= $rules['red_failing_subjects'] ? 'red' : 'yellow',
                    'text' => 'Desempeño Bajo en '.$n.' '.($n === 1 ? 'asignatura' : 'asignaturas').': '.$list.($n > 5 ? ' y '.($n - 5).' más' : '').($partial ? ' (acumulado parcial del corte)' : '')];
                $actions[] = 'plan_apoyo';
                if ($n >= $rules['red_failing_subjects']) {
                    $actions[] = 'citacion_acudiente';
                }
            }
            if ($att['total'] > 0 && $absPct >= $rules['yellow_absence_pct']) {
                arsort($att['by_subject']);
                $top = array_key_first($att['by_subject']);
                $reasons[] = ['code' => 'absence', 'severity' => $absPct >= $rules['red_absence_pct'] ? 'red' : 'yellow',
                    'text' => 'Fallas sin excusa: '.str_replace('.', ',', (string) $absPct).' % ('.$att['absent'].' de '.$att['total'].' clases)'
                        .($top ? ', sobre todo en '.$top.' ('.$att['by_subject'][$top].')' : '')];
                $actions[] = 'citacion_acudiente';
            }
            if ($maxType >= $rules['yellow_coexistence_type']) {
                $open = collect($myCases)->where('status', '!=', 'closed')->count();
                $reasons[] = ['code' => 'coexistence', 'severity' => $maxType >= $rules['red_coexistence_type'] ? 'red' : 'yellow',
                    'text' => $seeCases
                        ? 'Situación de convivencia tipo '.str_repeat('I', $maxType).' en el corte ('.collect($myCases)->pluck('code')->implode(', ').($open ? ', en seguimiento' : ', cerrada').')'
                        : 'Situación de convivencia en el corte (el detalle lo ven coordinación y orientación)'];
                $actions[] = 'remision_orientacion';
            }
            if ($avg !== null && $prevAvg !== null && $prevAvg - $avg >= $rules['yellow_score_drop']) {
                $reasons[] = ['code' => 'drop', 'severity' => 'yellow', 'text' => 'Su promedio bajó de '.$fmt($prevAvg).' a '.$fmt($avg).' frente al '.mb_strtolower($previous->name)];
                $actions[] = 'seguimiento_docente';
            }
            if ($miss >= $rules['yellow_missing_work'] && $miss > 0) {
                $reasons[] = ['code' => 'missing', 'severity' => 'yellow', 'text' => $miss.' entregas o pruebas en línea vencidas sin presentar'];
                $actions[] = 'seguimiento_docente';
            }
            $risk = collect($reasons)->contains('severity', 'red') ? 'red' : ($reasons ? 'yellow' : 'green');
            $mine = $followups[$studentId] ?? collect();
            $last = $mine->first();

            return [
                'student_id' => (int) $studentId, 'student' => $first['student'], 'sort' => $first['sort'], 'student_code' => $first['student_code'],
                'group_id' => $first['group_id'], 'group' => $first['group'], 'level_id' => $first['level_id'],
                'risk' => $risk, 'reasons' => $reasons,
                'actions' => collect($actions)->unique()->map(fn ($a) => ['code' => $a, 'label' => self::ACTIONS[$a]])->values()->all(),
                'metrics' => [
                    'average' => $avg, 'previous_average' => $prevAvg, 'failing' => $n, 'subjects' => $subjects->count(),
                    'absence_pct' => $absPct, 'absent' => $att['absent'], 'classes' => $att['total'], 'cases' => count($myCases), 'missing' => $miss,
                ],
                'followups' => [
                    'count' => $mine->count(),
                    'last' => $last ? ['action' => RiskFollowup::ACTIONS[$last->action] ?? $last->action, 'date' => $last->created_at->toIso8601String(), 'by' => $last->author?->name] : null,
                ],
            ];
        })->sortBy(fn ($s) => [['red' => 0, 'yellow' => 1, 'green' => 2][$s['risk']], -count($s['reasons']), $s['sort']])->values();

        return [
            'assessment_period' => ['id' => $corte->id, 'name' => $corte->name, 'status' => $corte->status, 'starts_on' => $from, 'ends_on' => $to],
            'partial' => $partial,
            'rules' => $rules,
            'counts' => [
                'red' => $students->where('risk', 'red')->count(), 'yellow' => $students->where('risk', 'yellow')->count(),
                'green' => $students->where('risk', 'green')->count(),
                'attended' => $students->where('risk', '!=', 'green')->filter(fn ($s) => $s['followups']['count'] > 0)->count(),
            ],
            'students' => $students,
        ];
    }

    /** @return array<int, array{total: int, absent: int, late: int, excused: int, by_subject: array<string, int>}> */
    private function attendance(array $offeringIds, array $studentIds, string $from, string $to): array
    {
        if (! $offeringIds || ! $studentIds) {
            return [];
        }
        $out = [];
        $records = DB::table('attendance_records as r')->join('class_sessions as cs', 'cs.id', '=', 'r.class_session_id')
            ->join('subject_offerings as o', 'o.id', '=', 'cs.subject_offering_id')->join('subjects as s', 's.id', '=', 'o.subject_id')
            ->whereIn('cs.subject_offering_id', $offeringIds)->whereIn('r.student_id', $studentIds)
            ->whereBetween('cs.session_date', [$from, $to])
            ->groupBy('r.student_id', 'r.status', 's.name')
            ->selectRaw('r.student_id, r.status, s.name as subject, count(*) as n')->get();
        foreach ($records as $r) {
            $o = &$out[$r->student_id];
            $o ??= ['total' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'by_subject' => []];
            $o['total'] += $r->n;
            if (isset($o[$r->status])) {
                $o[$r->status] += $r->n;
            }
            if ($r->status === 'absent') {
                $o['by_subject'][$r->subject] = ($o['by_subject'][$r->subject] ?? 0) + $r->n;
            }
            unset($o);
        }

        return $out;
    }

    /** Situaciones de convivencia del corte en que el estudiante participa (no como testigo). */
    private function cases(int $institutionId, array $studentIds, string $from, string $to): array
    {
        if (! $studentIds) {
            return [];
        }
        $out = [];
        $rows = DB::table('coexistence_case_students as cs')->join('coexistence_cases as c', 'c.id', '=', 'cs.coexistence_case_id')
            ->where('c.institution_id', $institutionId)->whereIn('cs.student_id', $studentIds)->where('cs.role', '!=', 'testigo')
            ->whereBetween('c.occurred_on', [$from, $to])
            ->get(['cs.student_id', 'c.code', 'c.situation_type', 'c.status']);
        foreach ($rows as $r) {
            $out[$r->student_id][] = ['code' => $r->code, 'type' => (int) $r->situation_type, 'status' => $r->status];
        }

        return $out;
    }

    /** Entregas vencidas sin enviar y pruebas en línea cerradas sin presentar, por estudiante. */
    private function missingWork(Collection $rows, AssessmentPeriod $corte): array
    {
        $sseByOffering = $rows->groupBy('offering_id')->map(fn ($g) => $g->pluck('student_id', 'sse_id'));
        $today = now()->toDateString();
        $out = [];
        $due = DB::table('assessments')->where('assessment_period_id', $corte->id)->whereIn('subject_offering_id', $sseByOffering->keys())
            ->where('accepts_submissions', true)->whereNotNull('due_date')->where('due_date', '<', $today)->get(['id', 'subject_offering_id']);
        $done = DB::table('submissions')->whereIn('assessment_id', $due->pluck('id'))->get(['assessment_id', 'student_subject_enrollment_id'])
            ->groupBy('assessment_id')->map(fn ($g) => $g->pluck('student_subject_enrollment_id')->flip());
        foreach ($due as $a) {
            foreach ($sseByOffering[$a->subject_offering_id] as $sse => $student) {
                if (! isset($done[$a->id][$sse])) {
                    $out[$student] = ($out[$student] ?? 0) + 1;
                }
            }
        }
        $quizzes = DB::table('quizzes as q')->join('assessments as a', 'a.id', '=', 'q.assessment_id')
            ->where('a.assessment_period_id', $corte->id)->whereIn('a.subject_offering_id', $sseByOffering->keys())
            ->whereNotNull('q.published_at')->whereNotNull('q.closes_at')->where('q.closes_at', '<', now())->get(['q.id', 'a.subject_offering_id']);
        $taken = DB::table('quiz_attempts')->whereIn('quiz_id', $quizzes->pluck('id'))->where('status', 'submitted')
            ->get(['quiz_id', 'student_subject_enrollment_id'])->groupBy('quiz_id')->map(fn ($g) => $g->pluck('student_subject_enrollment_id')->flip());
        foreach ($quizzes as $q) {
            foreach ($sseByOffering[$q->subject_offering_id] as $sse => $student) {
                if (! isset($taken[$q->id][$sse])) {
                    $out[$student] = ($out[$student] ?? 0) + 1;
                }
            }
        }

        return $out;
    }
}
