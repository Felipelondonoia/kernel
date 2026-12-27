<?php

namespace App\Services\Evaluation;

use App\Models\GradeHomologation;
use App\Models\Recovery;

/**
 * Notas de corte que reemplazan el cálculo por actividades: la homologación (estudiante trasladado)
 * y la recuperación calificada. Las notas originales no se borran; solo cambia la nota que cuenta.
 */
class PeriodOverrides
{
    /**
     * @param  iterable<int>  $sseIds
     * @return array<int, array<int, array{kind: string, score: float, original: ?float, detail: ?string}>> sse_id => corte => reemplazo
     */
    public function forSses(iterable $sseIds): array
    {
        $ids = collect($sseIds)->unique()->values()->all();
        if (! $ids) {
            return [];
        }
        $out = [];
        foreach (GradeHomologation::whereIn('student_subject_enrollment_id', $ids)->get() as $h) {
            $out[$h->student_subject_enrollment_id][$h->assessment_period_id] = ['kind' => 'homologation', 'score' => $h->score, 'original' => null, 'detail' => $h->origin_institution];
        }
        foreach (Recovery::whereIn('student_subject_enrollment_id', $ids)->where('status', 'graded')->get() as $r) {
            $out[$r->student_subject_enrollment_id][$r->assessment_period_id] ??= ['kind' => 'recovery', 'score' => $r->result_score, 'original' => $r->original_score, 'detail' => null];
        }

        return $out;
    }

    /**
     * Aplica el reemplazo (si existe) al resultado de GradeCalculator::periodScore.
     *
     * @param  array<string, mixed>  $result
     * @param  array<string, mixed>|null  $override
     * @return array<string, mixed>
     */
    public static function apply(array $result, ?array $override): array
    {
        if ($override === null) {
            return [...$result, 'override' => null];
        }

        return [...$result, 'score' => $override['score'], 'complete' => true, 'graded_weight' => 100.0, 'override' => $override];
    }
}
