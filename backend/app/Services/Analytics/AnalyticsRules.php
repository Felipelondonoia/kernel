<?php

namespace App\Services\Analytics;

use App\Models\InstitutionSetting;

/**
 * Reglas del semáforo de riesgo y de promoción, configurables por institución (sistema institucional de
 * evaluación, Decreto 1290 de 2009). Se guardan en institution_settings con la clave analytics.rules.
 */
class AnalyticsRules
{
    public const KEY = 'analytics.rules';

    public const DEFAULTS = [
        'red_failing_subjects' => 3,
        'yellow_failing_subjects' => 1,
        'red_absence_pct' => 20,
        'yellow_absence_pct' => 10,
        'yellow_score_drop' => 0.5,
        'yellow_missing_work' => 2,
        'red_coexistence_type' => 3,
        'yellow_coexistence_type' => 2,
        'fail_year_subjects' => 3,
    ];

    public const LABELS = [
        'red_failing_subjects' => 'Rojo: asignaturas en desempeño Bajo en el corte',
        'yellow_failing_subjects' => 'Amarillo: asignaturas en desempeño Bajo en el corte',
        'red_absence_pct' => 'Rojo: porcentaje de fallas sin excusa',
        'yellow_absence_pct' => 'Amarillo: porcentaje de fallas sin excusa',
        'yellow_score_drop' => 'Amarillo: caída del promedio frente al corte anterior',
        'yellow_missing_work' => 'Amarillo: entregas o pruebas vencidas sin presentar',
        'red_coexistence_type' => 'Rojo: situación de convivencia desde el tipo',
        'yellow_coexistence_type' => 'Amarillo: situación de convivencia desde el tipo',
        'fail_year_subjects' => 'Promoción: no es promovido quien pierde esta cantidad de asignaturas o más',
    ];

    /** @return array<string, int|float> */
    public function for(int $institutionId): array
    {
        $saved = InstitutionSetting::where('institution_id', $institutionId)->where('key', self::KEY)->value('value');

        return array_merge(self::DEFAULTS, array_intersect_key(is_array($saved) ? $saved : [], self::DEFAULTS));
    }

    /** @param array<string, int|float> $rules */
    public function save(int $institutionId, array $rules, int $userId): array
    {
        $value = array_merge($this->for($institutionId), array_intersect_key($rules, self::DEFAULTS));
        InstitutionSetting::updateOrCreate(
            ['institution_id' => $institutionId, 'key' => self::KEY],
            ['value' => $value, 'description' => 'Reglas del semáforo de riesgo y de promoción', 'updated_by' => $userId],
        );

        return $value;
    }
}
