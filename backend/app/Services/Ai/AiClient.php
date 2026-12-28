<?php

namespace App\Services\Ai;

interface AiClient
{
    public function configured(): bool;

    /** @throws AiException */
    public function complete(AiRequest $request): AiResult;
}
