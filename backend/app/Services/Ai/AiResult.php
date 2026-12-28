<?php

namespace App\Services\Ai;

final class AiResult
{
    public function __construct(
        public readonly array $data,
        public readonly string $model,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
    ) {}
}
