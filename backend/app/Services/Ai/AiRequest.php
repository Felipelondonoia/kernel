<?php

namespace App\Services\Ai;

/** Una solicitud ya anonimizada: instrucciones del sistema, mensaje y esquema JSON de la respuesta. */
final class AiRequest
{
    public function __construct(
        public readonly string $template,
        public readonly string $system,
        public readonly string $user,
        public readonly array $schema,
        public readonly int $maxTokens = 8000,
    ) {}
}
