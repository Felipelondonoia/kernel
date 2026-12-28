<?php

namespace App\Services\Ai;

use App\Models\AiGeneration;
use App\Models\User;
use App\Services\Ai\Templates\Registry;
use App\Services\Ai\Templates\Template;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

/**
 * Punto único por donde pasa toda solicitud a la IA:
 * verifica configuración, activación y presupuesto; anonimiza; llama al proveedor;
 * restaura los nombres; registra consumo y costo. Devuelve un borrador que la persona debe aprobar.
 */
class AiEngine
{
    public function __construct(
        private readonly AiSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    /** Se resuelve en cada uso: el proveedor depende de la configuración vigente. */
    private function client(): AiClient
    {
        return app(AiClient::class);
    }

    public function configured(): bool
    {
        return $this->client()->configured();
    }

    public function monthSpend(int $inst): float
    {
        return (float) AiGeneration::where('institution_id', $inst)->where('created_at', '>=', now()->startOfMonth())->sum('cost_usd');
    }

    /** Estado para la interfaz: si cada función está disponible y por qué no. */
    public function status(int $inst): array
    {
        $s = $this->settings->get($inst);
        $spent = $this->monthSpend($inst);
        $reason = ! $this->configured() ? 'not_configured' : (! $s['enabled'] ? 'disabled' : ($spent >= $s['monthly_budget_usd'] ? 'budget_exceeded' : null));
        $features = [];
        foreach (Registry::all() as $key => $t) {
            $r = $reason ?? ($s['features'][$key] ? null : 'feature_disabled');
            $features[$key] = ['available' => $r === null, 'reason' => $r, 'message' => $r ? AiException::MESSAGES[$r] : null];
        }

        return [
            'configured' => $this->configured(),
            'enabled' => $s['enabled'],
            'provider' => $this->provider(),
            'model' => $this->model(),
            'simulated' => config('ai.driver') === 'fake',
            'monthly_budget_usd' => $s['monthly_budget_usd'],
            'month_spent_usd' => round($spent, 4),
            'features' => $features,
        ];
    }

    public function assertAvailable(int $inst, string $feature): void
    {
        $f = $this->status($inst)['features'][$feature] ?? null;
        if (! $f || ! $f['available']) {
            throw new AiException($f['reason'] ?? 'feature_disabled');
        }
    }

    /**
     * @return array{generation_id: int, draft: array, model: string}
     */
    public function generate(User $user, Template $template, string $prompt, Anonymizer $anon, ?Model $subject = null): array
    {
        $inst = (int) $user->institution_id;
        $this->assertAvailable($inst, $template::KEY);

        $request = $template->request($anon->mask($prompt));
        $started = microtime(true);
        $log = [
            'institution_id' => $inst, 'user_id' => $user->id, 'feature' => $template::KEY,
            'template_version' => $template::KEY.'@'.$template::VERSION,
            'subject_type' => $subject ? class_basename($subject) : null, 'subject_id' => $subject?->getKey(),
            'anonymized_count' => count($anon->labels()),
        ];

        try {
            $result = $this->client()->complete($request);
        } catch (AiException $e) {
            $g = AiGeneration::create($log + ['status' => 'failed', 'error_code' => $e->reason, 'model' => $this->model(),
                'duration_ms' => (int) ((microtime(true) - $started) * 1000)]);
            $this->audit->log('ai.failed', $g, [], ['feature' => $template::KEY, 'error' => $e->reason]);
            throw $e;
        }

        $g = AiGeneration::create($log + [
            'status' => 'completed', 'model' => $result->model,
            'input_tokens' => $result->inputTokens, 'output_tokens' => $result->outputTokens,
            'cost_usd' => $this->cost($result), 'duration_ms' => (int) ((microtime(true) - $started) * 1000),
        ]);
        $this->audit->log('ai.generated', $g, [], ['feature' => $template::KEY, 'template' => $g->template_version, 'tokens' => $result->inputTokens + $result->outputTokens]);

        return ['generation_id' => $g->id, 'draft' => $anon->unmask($result->data), 'model' => $result->model];
    }

    public function decide(User $user, AiGeneration $g, string $decision): AiGeneration
    {
        if ($g->user_id !== $user->id) {
            throw new AuthorizationException('Solo quien generó el borrador puede registrar su decisión.');
        }
        if ($g->status === 'completed' && $g->decision === 'pending') {
            $g->update(['decision' => $decision, 'decided_at' => now()]);
            $this->audit->log('ai.'.$decision, $g, [], ['feature' => $g->feature]);
        }

        return $g;
    }

    public function cost(AiResult $r): float
    {
        [$in, $out] = config('ai.price_override') ?? [null, null];
        if (is_numeric($in) && is_numeric($out)) {
            $p = [(float) $in, (float) $out];
        } else {
            $prices = config('ai.prices');
            $p = $prices[$r->model] ?? null;
            if (! $p) { // versiones con fecha (gpt-4.1-mini-2025-…) o respaldo: el prefijo más largo que coincida
                $best = '';
                foreach ($prices as $id => $price) {
                    if (str_starts_with($r->model, $id) && strlen($id) > strlen($best)) {
                        [$best, $p] = [$id, $price];
                    }
                }
            }
            $p ??= $prices[$this->model()] ?? [0, 0];
        }

        return round(($r->inputTokens * $p[0] + $r->outputTokens * $p[1]) / 1_000_000, 6);
    }

    /** Proveedor y modelo configurados. */
    public function provider(): string
    {
        return (string) config('ai.driver');
    }

    public function model(): string
    {
        return match ($this->provider()) {
            'fake' => 'fake',
            'openai' => (string) config('ai.openai.model'),
            default => (string) config('ai.model'),
        };
    }
}
