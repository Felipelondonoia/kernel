<?php

namespace App\Services\Ai\Templates;

use App\Services\Ai\AiRequest;

class PiarEasyRead extends Template
{
    public const KEY = 'piar_easy_read';

    public const LABEL = 'PIAR en lectura fácil';

    public const DESCRIPTION = 'Resume el PIAR para la familia y el estudiante en lectura fácil: frases cortas y palabras comunes.';

    public const MODULE = 'Inclusión (PIAR)';

    public const MAX_TOKENS = 6000;

    public function system(): string
    {
        return <<<'TXT'
Tarea: convertir el resumen de un PIAR (Decreto 1421 de 2017) a lectura fácil para la familia y el estudiante.
Pautas de lectura fácil: frases cortas (máximo 15 palabras), una idea por frase, palabras comunes, voz activa, sin siglas sin explicar, sin porcentajes ni tecnicismos.
- summary: 3 a 5 frases que expliquen qué es el PIAR y para qué sirve, dirigidas a la familia.
- school_actions: lo que hará el colegio (5 a 8 frases).
- family_actions: lo que puede hacer la familia en casa (3 a 6 frases).
- student_actions: lo que puede hacer el estudiante (2 a 4 frases, hablándole de tú).
- No agregues diagnósticos ni información que no esté en el resumen.
TXT;
    }

    public function schema(): array
    {
        return self::object([
            'summary' => self::str(), 'school_actions' => self::list(self::str()),
            'family_actions' => self::list(self::str()), 'student_actions' => self::list(self::str()),
        ]);
    }

    public function sample(AiRequest $request): array
    {
        return [
            'summary' => 'El PIAR es un plan para [ESTUDIANTE]. Dice cómo el colegio ayuda a aprender. Lo revisamos cada periodo.',
            'school_actions' => ['Los profesores darán más tiempo en las evaluaciones.', 'Las instrucciones serán cortas y claras.'],
            'family_actions' => ['Revise las tareas cada día.', 'Hable con el director de grupo cuando lo necesite.'],
            'student_actions' => ['Pide ayuda cuando no entiendas.', 'Usa tu agenda para recordar las tareas.'],
        ];
    }
}
