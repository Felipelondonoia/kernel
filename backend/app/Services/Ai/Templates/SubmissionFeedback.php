<?php

namespace App\Services\Ai\Templates;

use App\Services\Ai\AiRequest;

class SubmissionFeedback extends Template
{
    public const KEY = 'submission_feedback';

    public const LABEL = 'Calificación asistida';

    public const DESCRIPTION = 'Sugiere la retroalimentación de una entrega y, si la actividad tiene rúbrica, un nivel por criterio. El docente decide la nota.';

    public const MODULE = 'Evaluar';

    public const MAX_TOKENS = 4000;

    public function system(): string
    {
        return <<<'TXT'
Tarea: ayudar al docente a revisar la entrega escrita de un estudiante.
- Escribe una retroalimentación para el estudiante (3 a 6 oraciones): qué logró, qué debe mejorar y un paso concreto.
- Si hay rúbrica, sugiere para cada criterio el nombre EXACTO de uno de sus niveles y una razón breve basada en la entrega. Sin rúbrica, devuelve suggested_levels vacío.
- Si la entrega es solo un archivo o está vacía, dilo en la retroalimentación y no adivines su contenido.
- El docente decide la calificación final; no asignes notas numéricas.
TXT;
    }

    public function schema(): array
    {
        return self::object([
            'feedback' => self::str(),
            'suggested_levels' => self::list(self::object(['criterion' => self::str(), 'level' => self::str(), 'reason' => self::str()])),
        ]);
    }

    public function sample(AiRequest $request): array
    {
        preg_match_all('/^- Criterio: (.+?) \| Niveles: ([^,\n]+)/m', $request->user, $m, PREG_SET_ORDER);

        return [
            'feedback' => 'Tu texto presenta una idea clara y bien organizada. Revisa la puntuación y amplía los argumentos con un ejemplo. Como siguiente paso, relee el párrafo final y agrega una conclusión.',
            'suggested_levels' => array_map(fn ($x) => ['criterion' => trim($x[1]), 'level' => trim($x[2]), 'reason' => 'La entrega cumple este criterio de forma consistente.'], $m),
        ];
    }
}
