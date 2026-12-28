<?php

namespace App\Services\Ai;

use Closure;

/**
 * Proveedor simulado SOLO para pruebas automáticas y E2E (AI_DRIVER=fake). No llama a ningún servicio:
 * devuelve la respuesta registrada con respond() o la de ejemplo de cada plantilla.
 * Guarda las solicitudes para que las pruebas verifiquen que llegan anonimizadas.
 */
class FakeAiClient implements AiClient
{
    /** @var list<AiRequest> */
    public array $requests = [];

    /** @var array<string, array|Closure|AiException> */
    private array $responses = [];

    public function configured(): bool
    {
        return true;
    }

    public function respond(string $template, array|Closure|AiException $response): self
    {
        $this->responses[$template] = $response;

        return $this;
    }

    public function complete(AiRequest $request): AiResult
    {
        $this->requests[] = $request;
        $r = $this->responses[$request->template] ?? null;
        if ($r instanceof AiException) {
            throw $r;
        }
        $data = $r instanceof Closure ? $r($request) : ($r ?? Templates\Registry::get($request->template)->sample($request));

        return new AiResult($data, 'fake', intdiv(strlen($request->system.$request->user), 4), intdiv(strlen(json_encode($data)), 4));
    }
}
