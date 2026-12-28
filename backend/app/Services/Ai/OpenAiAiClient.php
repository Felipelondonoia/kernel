<?php

namespace App\Services\Ai;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Client\ClientInterface;

/**
 * OpenAI mediante su API REST (Chat Completions) con salida estructurada:
 * response_format json_schema con strict=true, para que el borrador encaje en los formularios.
 * Las plantillas ya usan esquemas estrictos (todas las propiedades obligatorias, sin extras).
 */
class OpenAiAiClient implements AiClient
{
    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl = 'https://api.openai.com/v1',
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
        $http = $this->transporter ?? new GuzzleClient(['timeout' => $this->timeout]);
        $body = [
            'model' => $this->model,
            'messages' => [
                ['role' => 'system', 'content' => $request->system],
                ['role' => 'user', 'content' => $request->user],
            ],
            'max_completion_tokens' => $request->maxTokens,
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['name' => str_replace(['@', '.'], '_', $request->template), 'strict' => true, 'schema' => $request->schema],
            ],
        ];

        // Un reintento ante fallas de red o del servicio (5xx).
        for ($try = 1; ; $try++) {
            try {
                $response = $http->request('POST', rtrim($this->baseUrl, '/').'/chat/completions', [
                    'headers' => ['Authorization' => 'Bearer '.$this->apiKey, 'Content-Type' => 'application/json', 'Accept' => 'application/json'],
                    'body' => json_encode($body, JSON_UNESCAPED_UNICODE),
                    'http_errors' => false,
                ]);
            } catch (ConnectException|RequestException) {
                if ($try < 2) {
                    continue;
                }
                throw new AiException('unavailable');
            }

            $status = $response->getStatusCode();
            $json = json_decode((string) $response->getBody(), true);
            if ($status >= 500 && $try < 2) {
                continue;
            }
            if ($status !== 200) {
                throw new AiException($this->errorReason($status, $json));
            }

            $choice = $json['choices'][0] ?? null;
            $message = $choice['message'] ?? [];
            if (! empty($message['refusal']) || ($choice['finish_reason'] ?? null) === 'content_filter') {
                throw new AiException('refused');
            }
            if (($choice['finish_reason'] ?? null) !== 'stop') {
                throw new AiException('invalid_output');
            }
            $data = json_decode((string) ($message['content'] ?? ''), true);
            if (! is_array($data)) {
                throw new AiException('invalid_output');
            }

            return new AiResult($data, (string) ($json['model'] ?? $this->model), (int) ($json['usage']['prompt_tokens'] ?? 0), (int) ($json['usage']['completion_tokens'] ?? 0));
        }
    }

    private function errorReason(int $status, mixed $json): string
    {
        $code = is_array($json) ? ($json['error']['code'] ?? $json['error']['type'] ?? null) : null;

        return match (true) {
            $code === 'insufficient_quota' => 'no_credit',
            $status === 401, $status === 403 => 'auth_failed',
            $status === 429 => 'rate_limited',
            $status === 404 => 'model_unavailable',
            $status >= 500 => 'unavailable',
            default => 'provider_error',
        };
    }
}
