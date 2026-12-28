<?php

namespace App\Services\Ai;

use App\Models\InstitutionSetting;
use App\Services\Ai\Templates\Registry;

/** Ajustes de IA de la institución: activación, funciones y presupuesto mensual. */
class AiSettings
{
    public const KEY = 'ai';

    public function get(int $inst): array
    {
        $v = InstitutionSetting::where('institution_id', $inst)->where('key', self::KEY)->value('value') ?? [];
        $features = array_fill_keys(Registry::keys(), true);
        foreach ((array) ($v['features'] ?? []) as $k => $on) {
            if (array_key_exists($k, $features)) {
                $features[$k] = (bool) $on;
            }
        }

        return [
            'enabled' => (bool) ($v['enabled'] ?? true),
            'features' => $features,
            'monthly_budget_usd' => (float) ($v['monthly_budget_usd'] ?? 20),
        ];
    }

    public function save(int $inst, array $data, int $userId): array
    {
        $cur = $this->get($inst);
        $next = [
            'enabled' => (bool) ($data['enabled'] ?? $cur['enabled']),
            'features' => array_merge($cur['features'], array_intersect_key((array) ($data['features'] ?? []), $cur['features'])),
            'monthly_budget_usd' => round((float) ($data['monthly_budget_usd'] ?? $cur['monthly_budget_usd']), 2),
        ];
        InstitutionSetting::updateOrCreate(['institution_id' => $inst, 'key' => self::KEY], [
            'value' => $next, 'description' => 'Motor de IA', 'updated_by' => $userId,
        ]);

        return $this->get($inst);
    }
}
