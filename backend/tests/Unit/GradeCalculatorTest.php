<?php

namespace Tests\Unit;

use App\Models\GradingScale;
use App\Models\GradingScaleLevel;
use App\Services\Grading\GradeCalculator;
use PHPUnit\Framework\TestCase;

class GradeCalculatorTest extends TestCase
{
    private function calc(string $mode = 'half_up', int $decimals = 1): GradeCalculator
    {
        $scale = new GradingScale(['min_score' => 1.0, 'max_score' => 5.0, 'passing_score' => 3.0, 'decimals' => $decimals, 'rounding_mode' => $mode]);
        $scale->setRelation('levels', collect([
            new GradingScaleLevel(['name' => 'Bajo', 'min_score' => 1.0, 'max_score' => 2.9]),
            new GradingScaleLevel(['name' => 'Básico', 'min_score' => 3.0, 'max_score' => 3.9]),
            new GradingScaleLevel(['name' => 'Alto', 'min_score' => 4.0, 'max_score' => 4.5]),
            new GradingScaleLevel(['name' => 'Superior', 'min_score' => 4.6, 'max_score' => 5.0]),
        ]));

        return new GradeCalculator($scale);
    }

    public function test_rounding_modes(): void
    {
        $this->assertSame(3.0, $this->calc()->round(2.95));
        $this->assertSame(3.5, $this->calc()->round(3.45));
        $this->assertSame(2.9, $this->calc('truncate')->round(2.99));
        $this->assertSame(4.0, $this->calc('truncate')->round(3.9999999999));
        $this->assertSame(3.2, $this->calc('half_even')->round(3.25));
        $this->assertSame(3.8, $this->calc('half_even')->round(3.75));
        $this->assertNull($this->calc()->round(null));
    }

    public function test_performance_levels_and_passing_at_boundaries(): void
    {
        $c = $this->calc();
        $this->assertSame('Bajo', $c->level(2.9));
        $this->assertSame('Básico', $c->level(3.0));
        $this->assertSame('Alto', $c->level(4.5));
        $this->assertSame('Superior', $c->level(4.6));
        $this->assertFalse($c->passes(2.9));
        $this->assertTrue($c->passes(3.0));
    }

    public function test_period_score_is_weighted_and_partial_until_all_graded(): void
    {
        $c = $this->calc();
        $weights = [1 => 20, 2 => 20, 3 => 25, 4 => 25, 5 => 10];

        $partial = $c->periodScore($weights, [1 => 4.0, 2 => 3.0, 3 => null]);
        $this->assertSame(3.5, $partial['score']);          // (4*20 + 3*20) / 40
        $this->assertFalse($partial['complete']);
        $this->assertSame(40.0, $partial['graded_weight']);

        $full = $c->periodScore($weights, [1 => 4.0, 2 => 3.0, 3 => 2.0, 4 => 5.0, 5 => 4.5]);
        $this->assertSame(3.6, $full['score']);             // 80+60+50+125+45 = 360 / 100 = 3.6
        $this->assertTrue($full['complete']);

        $this->assertNull($c->periodScore($weights, [])['score']);
    }

    public function test_activities_weighing_less_than_100_never_count_as_complete(): void
    {
        $r = $this->calc()->periodScore([1 => 50, 2 => 30], [1 => 4.0, 2 => 4.0]);
        $this->assertSame(4.0, $r['score']);
        $this->assertFalse($r['complete']);
    }

    public function test_final_score_uses_rounded_period_scores_and_projects_while_incomplete(): void
    {
        $c = $this->calc();
        $final = $c->finalScore([
            ['weight' => 25, 'score' => 3.0], ['weight' => 25, 'score' => 3.5],
            ['weight' => 25, 'score' => 4.0], ['weight' => 25, 'score' => 4.4],
        ]);
        $this->assertSame(3.7, $final['score']);            // 14.9 / 4 = 3.725 → 3.7
        $this->assertTrue($final['complete']);

        $projection = $c->finalScore([['weight' => 25, 'score' => 3.0], ['weight' => 25, 'score' => 4.0], ['weight' => 25, 'score' => null], ['weight' => 25, 'score' => null]]);
        $this->assertSame(3.5, $projection['score']);
        $this->assertFalse($projection['complete']);

        $partialLast = $c->finalScore([['weight' => 50, 'score' => 3.0, 'complete' => true], ['weight' => 50, 'score' => 4.0, 'complete' => false]]);
        $this->assertFalse($partialLast['complete']);
    }

    public function test_validation_of_scores_against_scale(): void
    {
        $c = $this->calc();
        $this->assertNull($c->validationError(3.5));
        $this->assertNull($c->validationError(1.0));
        $this->assertSame('La nota debe estar entre 1,0 y 5,0.', $c->validationError(5.1));
        $this->assertSame('La nota debe estar entre 1,0 y 5,0.', $c->validationError(0.5));
        $this->assertSame('Use máximo 1 decimal(es).', $c->validationError(3.45));
    }
}
