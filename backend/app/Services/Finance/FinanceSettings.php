<?php

namespace App\Services\Finance;

use App\Models\InstitutionSetting;

/** Reglas de tesorería de la institución (recargo por mora, datos bancarios, paz y salvo). */
class FinanceSettings
{
    public const KEY = 'finance';

    public const DEFAULTS = [
        'late_fee_percent' => 0.0,   // % mensual sobre el saldo vencido; 0 = sin recargo
        'grace_days' => 5,           // días después del vencimiento sin recargo
        'require_clearance' => false, // exigir paz y salvo para renovar la matrícula
        'bank_name' => null,
        'bank_account' => null,
        'bank_account_type' => null,
        'instructions' => null,
    ];

    public function get(int $inst): array
    {
        $v = InstitutionSetting::where('institution_id', $inst)->where('key', self::KEY)->value('value') ?? [];
        $s = array_merge(self::DEFAULTS, array_intersect_key($v, self::DEFAULTS));
        $s['late_fee_percent'] = (float) $s['late_fee_percent'];
        $s['grace_days'] = (int) $s['grace_days'];
        $s['require_clearance'] = (bool) $s['require_clearance'];

        return $s;
    }

    public function save(int $inst, array $data, int $userId): array
    {
        InstitutionSetting::updateOrCreate(['institution_id' => $inst, 'key' => self::KEY], [
            'value' => array_merge($this->get($inst), array_intersect_key($data, self::DEFAULTS)),
            'description' => 'Reglas de tesorería', 'updated_by' => $userId,
        ]);

        return $this->get($inst);
    }
}
