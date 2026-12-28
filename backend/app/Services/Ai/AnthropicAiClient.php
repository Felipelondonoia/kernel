<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use GuzzleHttp\Client as GuzzleClient;
use Psr\Http\Client\ClientInterface;

/**
 * Claude mediante el SDK oficial de Anthropic para PHP.
 * - Respuesta con esquema JSON (structured outputs) para que el borrador encaje en los formularios.
 * - Respaldo del lado del servidor (fallbacks "default") si el modelo declina por sus reglas.
 * - Instrucciones del sistema en caché (cache_control), porque cada plantilla las repite.
 */
class AnthropicAiClient implements AiClient
{
    private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly string $effort,
        private readonly int $timeout = 120,
        private readonly ?ClientInterface $transporter = null,
    ) {}

    public function configured(): bool
    {
        return is_string($this->apiKey) && trim($this->apiKey) !== '';
    }

    public function complete(AiRequest $request): AiResult
    {
        if (! $this->configured()) {
            throw new AiException('not_configured');
        }
        $client = new Client(apiKey: $this->apiKey, requestOptions: [
            'transporter' => $this->transporter ?? new GuzzleClient(['timeout' => $this->timeout]),
            'maxRetries' => 2,
        ]);

        // Una respuesta que no cumple el esquema se descarta y se pide una vez más.
        for ($try = 1; ; $try++) {
            try {
                $message = $client->beta->messages->create(
                    maxTokens: $request->maxTokens,
                    messages: [['role' => 'user', 'content' => $request->user]],
                    model: $this->model,
                    system: [['type' => 'text', 'text' => $request->system, 'cacheControl' => ['type' => 'ephemeral']]],
                    outputConfig: [
                        'effort' => $this->effort,
                        'format' => ['type' => 'json_schema', 'schema' => $request->schema],
                    ],
                    fallbacks: 'default',
                    betas: [self::FALLBACK_BETA],
                );
            } catch (AuthenticationException|PermissionDeniedException) {
                throw new AiException('auth_failed');
            } catch (RateLimitException) {
                throw new AiException('rate_limited');
            } catch (APIConnectionException) {
                throw new AiException('unavailable');
            } catch (APIStatusException $e) {
                report($e);
                throw new AiException('provider_error');
            }

            $stop = $message->stopReason;
            if ($stop === 'refusal') {
                throw new AiException('refused');
            }
            if ($stop === 'schema_enforcement_failed' && $try < 2) {
                continue;
            }
            if ($stop !== 'end_turn') {
                throw new AiException('invalid_output');
            }

            // El JSON está en el último bloque de texto.
            $data = null;
            foreach (array_reverse($message->content) as $block) {
                if (($block->type ?? null) === 'text') {
                    $data = json_decode($block->text, true);
                    break;
                }
            }
            if (! is_array($data)) {
                throw new AiException('invalid_output');
            }

            return new AiResult($data, $message->model, $message->usage->inputTokens, $message->usage->outputTokens);
        }
    }
}
