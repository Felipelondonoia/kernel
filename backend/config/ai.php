<?php

/*
| Motor de IA. Redacta borradores (planeación, preguntas, observaciones,
| retroalimentación, actas, lectura fácil) que siempre revisa una persona.
| Proveedores: Claude (Anthropic, SDK oficial anthropic-ai/sdk) u OpenAI (API REST).
| Las llaves van en backend/.env (ANTHROPIC_API_KEY u OPENAI_API_KEY); nunca en el frontend.
*/

return [
    // anthropic | openai | fake (solo pruebas automáticas y E2E; se rechaza en producción)
    'driver' => env('AI_DRIVER', 'anthropic'),

    'api_key' => env('ANTHROPIC_API_KEY'),

    // OpenAI: se usa con AI_DRIVER=openai.
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
    ],

    // Claude Opus 5.6 requiere retención de datos de 30 días en la cuenta de Anthropic.
    // Con retención cero, use AI_MODEL=claude-opus-5-5.
    'model' => env('AI_MODEL', 'claude-opus-5-6'),

    // Profundidad de razonamiento: low | medium | high | xhigh | max
    'effort' => env('AI_EFFORT', 'medium'),

    'timeout' => (int) env('AI_TIMEOUT', 120),

    // Precios en USD por millón de tokens (entrada, salida) para estimar el costo.
    'prices' => [
        'claude-opus-5-6' => [4.00, 20.00],
        'claude-opus-5-5' => [4.00, 20.00],
        'claude-opus-5' => [5.00, 25.00],
        'claude-opus-4-8' => [5.00, 25.00],
        'claude-sonnet-5-6' => [2.00, 10.00],
        'claude-sonnet-5-5' => [2.00, 10.00],
        'claude-sonnet-5' => [2.00, 10.00],
        'claude-haiku-5-5' => [0.10, 0.50],
        // OpenAI (referencia; verifique en openai.com/api/pricing y ajuste con AI_PRICE_INPUT / AI_PRICE_OUTPUT).
        'gpt-4.1' => [2.00, 8.00],
        'gpt-4.1-mini' => [0.40, 1.60],
        'gpt-4.1-nano' => [0.10, 0.40],
        'gpt-4o' => [2.50, 10.00],
        'gpt-4o-mini' => [0.15, 0.60],
        'fake' => [0.00, 0.00],
    ],

    // Precio propio (USD por millón de tokens) si su modelo no está en la lista o cambió de precio.
    'price_override' => [env('AI_PRICE_INPUT'), env('AI_PRICE_OUTPUT')],

    // Tasa de cambio de referencia para mostrar el costo en pesos (editable).
    'cop_per_usd' => (float) env('AI_COP_PER_USD', 4000),
];
