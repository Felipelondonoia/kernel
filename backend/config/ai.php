<?php

/*
| Motor de IA. Redacta borradores (planeación, preguntas, observaciones,
| retroalimentación, actas, lectura fácil) que siempre revisa una persona.
| Proveedor: Claude (Anthropic) mediante el SDK oficial anthropic-ai/sdk.
| La llave va en ANTHROPIC_API_KEY (backend/.env); nunca en el frontend.
*/

return [
    // anthropic | fake (solo pruebas automáticas y E2E; se rechaza en producción)
    'driver' => env('AI_DRIVER', 'anthropic'),

    'api_key' => env('ANTHROPIC_API_KEY'),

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
        'fake' => [0.00, 0.00],
    ],

    // Tasa de cambio de referencia para mostrar el costo en pesos (editable).
    'cop_per_usd' => (float) env('AI_COP_PER_USD', 4000),
];
