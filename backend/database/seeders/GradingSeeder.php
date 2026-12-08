<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\AssessmentPeriod;
use App\Models\GradingScale;
use App\Models\GradingScaleLevel;
use App\Models\Institution;
use Illuminate\Database\Seeder;

/**
 * Escala nacional (Decreto 1290 de 2009): 1,0 a 5,0, aprobación en 3,0, un decimal,
 * con desempeños Bajo, Básico, Alto y Superior; y cuatro cortes de 25 % por año lectivo.
 */
class GradingSeeder extends Seeder
{
    public const LEVELS = [['Bajo', 1.0, 2.9], ['Básico', 3.0, 3.9], ['Alto', 4.0, 4.5], ['Superior', 4.6, 5.0]];

    public function run(): void
    {
        $inst = Institution::where('code', 'DEMO')->firstOrFail()->id;
        $scale = GradingScale::updateOrCreate(['institution_id' => $inst, 'name' => 'Escala nacional 1,0 – 5,0'], [
            'min_score' => 1.0, 'max_score' => 5.0, 'passing_score' => 3.0, 'decimals' => 1, 'rounding_mode' => 'half_up', 'is_default' => true,
        ]);
        foreach (self::LEVELS as $i => [$name, $min, $max]) {
            GradingScaleLevel::updateOrCreate(['grading_scale_id' => $scale->id, 'name' => $name], ['min_score' => $min, 'max_score' => $max, 'sort_order' => $i + 1]);
        }

        $cortes = [
            ['Primer periodo', '01-19', '04-03'], ['Segundo periodo', '04-06', '06-19'],
            ['Tercer periodo', '07-06', '09-11'], ['Cuarto periodo', '09-14', '11-27'],
        ];
        foreach (AcademicPeriod::with('year')->where('institution_id', $inst)->get() as $period) {
            if (AssessmentPeriod::where('academic_period_id', $period->id)->exists()) {
                continue;
            }
            foreach ($cortes as $i => [$name, $from, $to]) {
                AssessmentPeriod::create([
                    'institution_id' => $inst, 'academic_period_id' => $period->id, 'name' => $name, 'sequence' => $i + 1, 'weight' => 25,
                    'starts_on' => $period->year->name.'-'.$from, 'ends_on' => $period->year->name.'-'.$to, 'status' => 'open',
                ]);
            }
        }
    }
}
