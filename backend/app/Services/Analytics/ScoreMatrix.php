<?php

namespace App\Services\Analytics;

use App\Models\AssessmentPeriod;
use App\Models\GradingScale;
use App\Services\Evaluation\PeriodOverrides;
use App\Services\Grading\GradeCalculator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Notas de todo un alcance en bloque: una fila por estudiante y asignatura con la nota de cada corte
 * (con recuperaciones y homologaciones) y la definitiva. Usa la misma fórmula que la planilla.
 */
class ScoreMatrix
{
    public function __construct(private readonly PeriodOverrides $overrides) {}

    public function calculator(int $institutionId): GradeCalculator
    {
        return new GradeCalculator(GradingScale::defaultFor($institutionId));
    }

    /**
     * @param  Collection<int, AssessmentPeriod>  $cortes
     * @return Collection<int, array<string, mixed>>
     */
    public function build(AnalyticsScope $scope, Collection $cortes): Collection
    {
        $rows = $this->enrollments($scope);
        if ($rows->isEmpty()) {
            return collect();
        }
        $offeringIds = $rows->pluck('offering_id')->unique()->values();
        $assessments = DB::table('assessments')->whereIn('subject_offering_id', $offeringIds)
            ->get(['id', 'subject_offering_id', 'assessment_period_id', 'weight']);
        $weights = [];
        foreach ($assessments as $a) {
            $weights[$a->subject_offering_id][$a->assessment_period_id][$a->id] = (float) $a->weight;
        }
        $grades = [];
        foreach (DB::table('grades')->whereIn('assessment_id', $assessments->pluck('id'))->whereNotNull('score')->get(['assessment_id', 'student_subject_enrollment_id', 'score']) as $g) {
            $grades[$g->student_subject_enrollment_id][$g->assessment_id] = (float) $g->score;
        }
        $overrides = $this->overrides->forSses($rows->pluck('sse_id'));
        $calc = $this->calculator($scope->institutionId);

        return $rows->map(function ($r) use ($cortes, $weights, $grades, $overrides, $calc) {
            $scores = [];
            $complete = [];
            $kinds = [];
            $perPeriod = [];
            foreach ($cortes as $c) {
                $res = PeriodOverrides::apply(
                    $calc->periodScore($weights[$r->offering_id][$c->id] ?? [], $grades[$r->sse_id] ?? []),
                    $overrides[$r->sse_id][$c->id] ?? null,
                );
                $scores[$c->id] = $res['score'];
                $complete[$c->id] = $res['complete'];
                $kinds[$c->id] = $res['override']['kind'] ?? null;
                $perPeriod[] = ['weight' => (float) $c->weight, 'score' => $res['score'], 'complete' => $res['complete']];
            }
            $final = $calc->finalScore($perPeriod);

            return [
                'sse_id' => $r->sse_id, 'student_id' => $r->student_id, 'student' => $r->student, 'sort' => $r->sort,
                'student_code' => $r->student_code, 'sex' => $r->sex, 'birth_date' => $r->birth_date,
                'group_id' => $r->group_id, 'group' => $r->group_code, 'level_id' => $r->level_id, 'level' => $r->level_name, 'level_sequence' => (int) $r->level_sequence,
                'offering_id' => $r->offering_id, 'subject_id' => $r->subject_id, 'subject' => $r->subject_name,
                'teacher_id' => $r->teacher_id, 'teacher' => $r->teacher,
                'scores' => $scores, 'complete' => $complete, 'overrides' => $kinds,
                'final' => $final['score'], 'final_complete' => $final['complete'],
            ];
        })->values();
    }

    /** Estudiantes matriculados y sus asignaturas activas dentro del alcance. */
    private function enrollments(AnalyticsScope $scope): Collection
    {
        $name = "TRIM(CONCAT_WS(' ', p.first_name, p.middle_name, p.last_name, p.second_last_name))";
        $sort = "TRIM(CONCAT_WS(' ', p.last_name, p.second_last_name, p.first_name, p.middle_name))";
        $teacher = "TRIM(CONCAT_WS(' ', tp.first_name, tp.last_name, tp.second_last_name))";

        return DB::table('student_subject_enrollments as sse')
            ->join('enrollments as e', 'e.id', '=', 'sse.enrollment_id')
            ->join('subject_offerings as o', 'o.id', '=', 'sse.subject_offering_id')
            ->join('subjects as sub', 'sub.id', '=', 'o.subject_id')
            ->join('academic_groups as g', 'g.id', '=', 'o.academic_group_id')
            ->join('academic_levels as l', 'l.id', '=', 'g.academic_level_id')
            ->join('students as st', 'st.id', '=', 'e.student_id')
            ->join('people as p', 'p.id', '=', 'st.person_id')
            ->leftJoin('teaching_assignments as ta', fn ($j) => $j->on('ta.subject_offering_id', '=', 'o.id')->where('ta.role', 'lead')->where('ta.status', 'active'))
            ->leftJoin('teachers as t', 't.id', '=', 'ta.teacher_id')
            ->leftJoin('people as tp', 'tp.id', '=', 't.person_id')
            ->where('o.institution_id', $scope->institutionId)
            ->where('o.academic_period_id', $scope->period->id)
            ->where('sse.status', 'active')->where('e.status', 'enrolled')
            ->whereNull('st.deleted_at')
            ->when($scope->offeringIds !== null, fn ($q) => $q->whereIn('o.id', $scope->offeringIds))
            ->when($scope->levelId, fn ($q, $v) => $q->where('g.academic_level_id', $v))
            ->when($scope->groupId, fn ($q, $v) => $q->where('g.id', $v))
            ->orderBy('l.sequence')->orderBy('g.code')->orderByRaw($sort)->orderBy('sub.name')
            ->selectRaw("sse.id as sse_id, e.student_id, {$name} as student, {$sort} as sort, st.student_code, p.sex, p.birth_date,
                g.id as group_id, g.code as group_code, l.id as level_id, l.name as level_name, l.sequence as level_sequence,
                o.id as offering_id, sub.id as subject_id, sub.name as subject_name, t.id as teacher_id, {$teacher} as teacher")
            ->get();
    }
}
