<?php

namespace App\Services\Ai\Templates;

use App\Services\Ai\AiRequest;

class QuizQuestions extends Template
{
    public const KEY = 'quiz_questions';

    public const LABEL = 'Preguntas para pruebas';

    public const DESCRIPTION = 'Redacta preguntas de selección múltiple, verdadero o falso y respuesta corta con su clave, para la prueba en línea.';

    public const MODULE = 'Evaluar';

    public function system(): string
    {
        return <<<'TXT'
Tarea: redactar preguntas para una prueba en línea del grado indicado.
- Usa solo los tipos pedidos: "single" (selección múltiple, de 3 a 5 opciones, exactamente una correcta), "true_false" (enunciado que es verdadero o falso; indica la respuesta en is_true) y "short" (respuesta de una a tres palabras; lista en accepted_answers las formas válidas).
- Para "single" y "short", is_true debe ser false; para "true_false" y "short", options debe ser [].
- Para "single" y "true_false", accepted_answers debe ser [].
- Enunciados claros, sin ambigüedad ni dobles negaciones, adecuados a la edad. Distractores plausibles.
- Varía el nivel cognitivo (recordar, comprender, aplicar) según la dificultad pedida.
- Entrega exactamente el número de preguntas pedido.
TXT;
    }

    public function schema(): array
    {
        return self::object([
            'questions' => self::list(self::object([
                'type' => ['type' => 'string', 'enum' => ['single', 'true_false', 'short']],
                'prompt' => self::str(),
                'options' => self::list(self::object(['text' => self::str(), 'correct' => ['type' => 'boolean']])),
                'is_true' => ['type' => 'boolean'],
                'accepted_answers' => self::list(self::str()),
            ])),
        ]);
    }

    public function sample(AiRequest $request): array
    {
        preg_match('/Número de preguntas: (\d+)/', $request->user, $n);
        preg_match('/Tipos: (.+)/', $request->user, $t);
        $types = array_map('trim', explode(',', $t[1] ?? 'single'));
        $out = [];
        for ($i = 1; $i <= (int) ($n[1] ?? 3); $i++) {
            $type = $types[($i - 1) % count($types)];
            $out[] = match ($type) {
                'true_false' => ['type' => 'true_false', 'prompt' => "Pregunta de prueba {$i}: el sujeto realiza la acción del verbo.", 'options' => [], 'is_true' => true, 'accepted_answers' => []],
                'short' => ['type' => 'short', 'prompt' => "Pregunta de prueba {$i}: ¿cómo se llama la palabra que nombra?", 'options' => [], 'is_true' => false, 'accepted_answers' => ['sustantivo', 'nombre']],
                default => ['type' => 'single', 'prompt' => "Pregunta de prueba {$i}: ¿cuál es la idea principal de un texto?", 'is_true' => false, 'accepted_answers' => [], 'options' => [
                    ['text' => 'La idea que resume el texto', 'correct' => true], ['text' => 'El título', 'correct' => false], ['text' => 'La última oración', 'correct' => false],
                ]],
            };
        }

        return ['questions' => $out];
    }
}
