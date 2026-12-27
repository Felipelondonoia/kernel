<?php

namespace App\Services\Analytics;

use App\Models\AssessmentPeriod;
use App\Models\GradingScale;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tableros: indicadores del corte, evolución por corte, distribución por desempeño y consolidados por grupo,
 * asignatura y docente. La «mortalidad académica» es el porcentaje de estudiantes con al menos una
 * asignatura en desempeño Bajo.
 */
class OverviewService
{
    public function __construct(private readonly ScoreMatrix $matrix, private readonly RiskService $risk) {}

    /** @return array<string, mixed> */
    public function overview(AnalyticsScope $scope, AssessmentPeriod $corte): array
    {
        $cortes = $scope->cortes();
        $rows = $this->matrix->build($scope, $cortes);
        $scale = GradingScale::defaultFor($scope->institutionId);
        $calc = $this->matrix->calculator($scope->institutionId);
        $passing = (float) $scale->passing_score;
        $cid = $corte->id;
        $scored = $rows->filter(fn ($r) => $r['scores'][$cid] !== null);

        $stats = function (Collection $set) use ($cid, $passing) {
            $s = $set->filter(fn ($r) => $r['scores'][$cid] !== null);
            $students = $set->pluck('student_id')->unique()->count();
            $failingStudents = $s->filter(fn ($r) => $r['scores'][$cid] < $passing)->pluck('student_id')->unique()->count();
            $failing = $s->filter(fn ($r) => $r['scores'][$cid] < $passing)->count();

            return [
                'students' => $students,
                'average' => $s->isEmpty() ? null : round($s->avg(fn ($r) => $r['scores'][$cid]), 2),
                'graded' => $s->count(), 'failing' => $failing,
                'failing_pct' => $s->isEmpty() ? null : round($failing * 100 / $s->count(), 1),
                'failing_students' => $failingStudents,
                'failing_students_pct' => $students ? round($failingStudents * 100 / $students, 1) : null,
            ];
        };

        $risk = $this->risk->forScope($scope, $corte, $rows);
        $attendance = $this->attendance($rows, $corte);

        $levels = collect($scale->levels()->orderBy('min_score')->get())->map(fn ($l) => [
            'name' => $l->name,
            'count' => $scored->filter(fn ($r) => $calc->level($r['scores'][$cid]) === $l->name)->count(),
        ])->values();

        $trend = $cortes->map(function ($c) use ($rows, $passing) {
            $s = $rows->filter(fn ($r) => $r['scores'][$c->id] !== null);
            if ($s->isEmpty()) {
                return null;
            }
            $students = $rows->pluck('student_id')->unique()->count();

            return [
                'id' => $c->id, 'name' => $c->name, 'status' => $c->status,
                'average' => round($s->avg(fn ($r) => $r['scores'][$c->id]), 2),
                'failing_students_pct' => $students ? round($s->filter(fn ($r) => $r['scores'][$c->id] < $passing)->pluck('student_id')->unique()->count() * 100 / $students, 1) : null,
            ];
        })->filter()->values();

        $byGroup = $rows->groupBy('group_id')->map(fn ($g) => ['id' => $g->first()['group_id'], 'name' => $g->first()['group'], 'level' => $g->first()['level'],
            'level_sequence' => $g->first()['level_sequence'],
            'risk_red' => $risk['students']->where('group_id', $g->first()['group_id'])->where('risk', 'red')->count(), ...$stats($g)])
            ->sortBy([['level_sequence', 'asc'], ['name', 'asc']])->values();
        $bySubject = $rows->groupBy('subject_id')->map(fn ($g) => ['id' => $g->first()['subject_id'], 'name' => $g->first()['subject'], ...$stats($g)])
            ->sortByDesc('failing_pct')->values();
        $critical = $rows->groupBy('offering_id')->map(fn ($g) => ['id' => $g->first()['offering_id'], 'subject' => $g->first()['subject'], 'group' => $g->first()['group'],
            'teacher' => $g->first()['teacher'], ...$stats($g)])
            ->filter(fn ($x) => $x['failing'] > 0)->sortByDesc('failing_pct')->take(8)->values();
        $byTeacher = $scope->all
            ? $rows->whereNotNull('teacher_id')->groupBy('teacher_id')->map(fn ($g) => ['id' => $g->first()['teacher_id'], 'name' => $g->first()['teacher'],
                'offerings' => $g->pluck('offering_id')->unique()->count(), ...$stats($g)])->sortBy('name')->values()
            : null;

        return [
            'scope' => ['all' => $scope->all, 'homeroom_groups' => $scope->homeroomGroupIds],
            'assessment_period' => ['id' => $corte->id, 'name' => $corte->name, 'status' => $corte->status],
            'partial' => ! $corte->isClosed(),
            'kpis' => [
                ...$stats($rows),
                'attendance_pct' => $attendance['pct'], 'absences' => $attendance['absent'], 'classes' => $attendance['total'],
                'cases' => $scope->all ? $this->cases($scope, $corte) : null,
                'risk' => $risk['counts'],
            ],
            'levels' => $levels,
            'trend' => $trend,
            'by_group' => $byGroup,
            'by_subject' => $bySubject,
            'by_teacher' => $byTeacher,
            'critical' => $critical,
            'scale' => ['min_score' => (float) $scale->min_score, 'max_score' => (float) $scale->max_score, 'passing_score' => $passing, 'decimals' => (int) $scale->decimals],
        ];
    }

    /** Asistencia del corte: clases con registro y fallas sin excusa. */
    private function attendance(Collection $rows, AssessmentPeriod $corte): array
    {
        $sses = $rows->pluck('sse_id');
        if ($sses->isEmpty()) {
            return ['total' => 0, 'absent' => 0, 'pct' => null];
        }
        $r = DB::table('attendance_records as r')->join('class_sessions as cs', 'cs.id', '=', 'r.class_session_id')
            ->whereIn('cs.subject_offering_id', $rows->pluck('offering_id')->unique())
            ->whereBetween('cs.session_date', [$corte->starts_on->toDateString(), $corte->ends_on->toDateString()])
            ->selectRaw("count(*) as total, sum(case when r.status = 'absent' then 1 else 0 end) as absent")->first();
        $total = (int) $r->total;

        return ['total' => $total, 'absent' => (int) $r->absent, 'pct' => $total ? round(100 - $r->absent * 100 / $total, 1) : null];
    }

    /** Situaciones de convivencia del corte por tipo (solo alcance institucional). */
    private function cases(AnalyticsScope $scope, AssessmentPeriod $corte): array
    {
        $byType = DB::table('coexistence_cases')->where('institution_id', $scope->institutionId)
            ->whereBetween('occurred_on', [$corte->starts_on->toDateString(), $corte->ends_on->toDateString()])
            ->groupBy('situation_type')->selectRaw('situation_type, count(*) as n')->pluck('n', 'situation_type');

        return ['total' => (int) $byType->sum(), 'type_1' => (int) ($byType[1] ?? 0), 'type_2' => (int) ($byType[2] ?? 0), 'type_3' => (int) ($byType[3] ?? 0)];
    }
}
