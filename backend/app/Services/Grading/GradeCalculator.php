<?php

namespace App\Services\Grading;

use App\Models\GradingScale;

/**
 * Reglas de cálculo (puras, sin base de datos):
 *  - Nota del corte = promedio ponderado de las actividades calificadas, redondeado según la escala.
 *    Si aún faltan actividades por calificar, es un acumulado parcial (complete = false).
 *  - Definitiva = promedio ponderado de las notas de corte ya redondeadas, redondeado al final.
 *    Con cortes sin notas es una proyección (complete = false).
 */
final class GradeCalculator
{
    public function __construct(private readonly GradingScale $scale) {}

    public function round(?float $value): ?float
    {
        if ($value === null) {
            return null;
        }
        $d = $this->scale->decimals;

        return match ($this->scale->rounding_mode) {
            'half_even' => round($value, $d, PHP_ROUND_HALF_EVEN),
            // Se suma un épsilon para que 3.9999999 (error de coma flotante) trunque a 4.0.
            'truncate' => floor($value * 10 ** $d + 1e-6) / 10 ** $d,
            default => round($value, $d, PHP_ROUND_HALF_UP),
        };
    }

    public function level(?float $score): ?string
    {
        if ($score === null) {
            return null;
        }
        foreach ($this->scale->levels as $level) {
            if ($score >= $level->min_score - 1e-9 && $score <= $level->max_score + 1e-9) {
                return $level->name;
            }
        }

        return null;
    }

    public function passes(?float $score): ?bool
    {
        return $score === null ? null : $score >= $this->scale->passing_score - 1e-9;
    }

    /**
     * @param  array<int, float>  $weights  assessment_id => porcentaje en el corte
     * @param  array<int, float|null>  $scores  assessment_id => nota
     * @return array{score: ?float, graded_weight: float, total_weight: float, complete: bool}
     */
    public function periodScore(array $weights, array $scores): array
    {
        $sum = 0.0;
        $graded = 0.0;
        foreach ($weights as $id => $w) {
            $s = $scores[$id] ?? null;
            if ($s !== null) {
                $sum += $s * $w;
                $graded += $w;
            }
        }
        $total = array_sum($weights);

        return [
            'score' => $graded > 0 ? $this->round($sum / $graded) : null,
            'graded_weight' => round($graded, 2),
            'total_weight' => round($total, 2),
            'complete' => $graded > 0 && abs($graded - 100) < 0.001 && abs($total - 100) < 0.001,
        ];
    }

    /**
     * @param  list<array{weight: float, score: ?float, complete?: bool}>  $periods
     * @return array{score: ?float, complete: bool}
     */
    public function finalScore(array $periods): array
    {
        $sum = 0.0;
        $weights = 0.0;
        $allScored = true;
        foreach ($periods as $p) {
            // Un corte con acumulado parcial (complete = false) también deja la definitiva como proyección.
            if ($p['score'] === null || ($p['complete'] ?? true) === false) {
                $allScored = false;
            }
            if ($p['score'] === null) {

                continue;
            }
            $sum += $p['score'] * $p['weight'];
            $weights += $p['weight'];
        }

        return [
            'score' => $weights > 0 ? $this->round($sum / $weights) : null,
            'complete' => $allScored && abs(array_sum(array_column($periods, 'weight')) - 100) < 0.001,
        ];
    }

    /** Valida que una nota esté dentro de la escala y no tenga más decimales de los permitidos. */
    public function validationError(float $score): ?string
    {
        $s = $this->scale;
        $fmt = fn (float $v) => number_format($v, $s->decimals, ',', '');
        if ($score < $s->min_score - 1e-9 || $score > $s->max_score + 1e-9) {
            return "La nota debe estar entre {$fmt($s->min_score)} y {$fmt($s->max_score)}.";
        }
        if (abs(round($score, $s->decimals) - $score) > 1e-9) {
            return $s->decimals === 0 ? 'Use notas enteras.' : "Use máximo {$s->decimals} decimal(es).";
        }

        return null;
    }
}
