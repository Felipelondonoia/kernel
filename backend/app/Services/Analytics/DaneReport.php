<?php

namespace App\Services\Analytics;

use App\Models\GradingScale;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Insumo estadístico para el formulario C-600 del DANE (Educación Formal): matrícula por grado y sexo,
 * por grado y edad, y resultados del año (aprobados, no aprobados, pendientes y retirados).
 * No reemplaza el formulario oficial; facilita diligenciarlo.
 */
class DaneReport
{
    public function __construct(private readonly ScoreMatrix $matrix, private readonly AnalyticsRules $rules) {}

    /** @return array<string, mixed> */
    public function build(AnalyticsScope $scope): array
    {
        abort_unless($scope->all, 403, 'El reporte estadístico es de todo el colegio.');
        $period = $scope->period;
        $reference = Carbon::parse($period->starts_on);
        $enrollments = DB::table('enrollments as e')
            ->join('students as st', 'st.id', '=', 'e.student_id')->join('people as p', 'p.id', '=', 'st.person_id')
            ->leftJoin('academic_groups as g', 'g.id', '=', 'e.academic_group_id')->leftJoin('academic_levels as l', 'l.id', '=', 'g.academic_level_id')
            ->where('e.academic_period_id', $period->id)->where('st.institution_id', $scope->institutionId)->whereNull('st.deleted_at')
            ->get(['e.student_id', 'e.status', 'p.sex', 'p.birth_date', 'l.id as level_id', 'l.name as level', 'l.sequence']);

        $cortes = $scope->cortes();
        $rows = $this->matrix->build($scope, $cortes);
        $passing = (float) GradingScale::defaultFor($scope->institutionId)->passing_score;
        $failYear = (int) $this->rules->for($scope->institutionId)['fail_year_subjects'];
        $outcome = $rows->groupBy('student_id')->map(function ($set) use ($passing, $failYear) {
            $failing = $set->filter(fn ($r) => $r['final'] !== null && $r['final'] < $passing)->count();

            return $failing === 0 ? 'promoted' : ($failing >= $failYear ? 'not_promoted' : 'pending');
        });

        $levels = $enrollments->whereNotNull('level_id')->unique('level_id')->sortBy('sequence')->map(fn ($e) => ['id' => $e->level_id, 'name' => $e->level])->values();
        $ages = $enrollments->where('status', 'enrolled')->map(fn ($e) => $e->birth_date ? Carbon::parse($e->birth_date)->diffInYears($reference) : null);
        $ageCols = $ages->filter(fn ($a) => $a !== null)->map(fn ($a) => (int) floor($a))->unique()->sort()->values()->all();

        $bySex = [];
        $byAge = [];
        $results = [];
        foreach ($levels as $l) {
            $set = $enrollments->where('level_id', $l['id']);
            $active = $set->where('status', 'enrolled');
            $bySex[] = ['level' => $l['name'], 'female' => $active->where('sex', 'F')->count(), 'male' => $active->where('sex', 'M')->count(),
                'unknown' => $active->whereNotIn('sex', ['F', 'M'])->count(), 'total' => $active->count()];
            $counts = array_fill_keys($ageCols, 0);
            $unknownAge = 0;
            foreach ($active as $e) {
                if (! $e->birth_date) {
                    $unknownAge++;

                    continue;
                }
                $counts[(int) floor(Carbon::parse($e->birth_date)->diffInYears($reference))]++;
            }
            $byAge[] = ['level' => $l['name'], 'ages' => $counts, 'unknown' => $unknownAge, 'total' => $active->count()];
            $ids = $active->pluck('student_id');
            $results[] = ['level' => $l['name'], 'enrolled' => $active->count(),
                'promoted' => $ids->filter(fn ($id) => ($outcome[$id] ?? null) === 'promoted')->count(),
                'pending' => $ids->filter(fn ($id) => ($outcome[$id] ?? null) === 'pending')->count(),
                'not_promoted' => $ids->filter(fn ($id) => ($outcome[$id] ?? null) === 'not_promoted')->count(),
                'withdrawn' => $set->where('status', 'withdrawn')->count()];
        }
        $sum = fn (array $list, string $k) => array_sum(array_column($list, $k));

        return [
            'academic_period' => ['id' => $period->id, 'name' => $period->name, 'starts_on' => $reference->toDateString()],
            'reference_date' => $reference->toDateString(),
            'year_complete' => $cortes->every(fn ($c) => $c->isClosed()),
            'rule' => ['fail_year_subjects' => $failYear],
            'by_sex' => ['rows' => $bySex, 'total' => ['female' => $sum($bySex, 'female'), 'male' => $sum($bySex, 'male'), 'unknown' => $sum($bySex, 'unknown'), 'total' => $sum($bySex, 'total')]],
            'by_age' => ['ages' => $ageCols, 'rows' => $byAge],
            'results' => ['rows' => $results, 'total' => collect(['enrolled', 'promoted', 'pending', 'not_promoted', 'withdrawn'])->mapWithKeys(fn ($k) => [$k => $sum($results, $k)])->all()],
        ];
    }
}
