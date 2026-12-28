<?php

namespace App\Services\Ai\Templates;

use App\Services\Ai\AiRequest;

class PlanDraft extends Template
{
    public const KEY = 'plan_draft';

    public const LABEL = 'Copiloto de planeación';

    public const DESCRIPTION = 'Propone competencias, estándares, DBA, criterios, evidencias, metodología, unidades y niveles de desempeño del plan del corte.';

    public const MODULE = 'Planear';

    public const MAX_TOKENS = 12000;

    public function system(): string
    {
        return <<<'TXT'
Tarea: proponer el plan de un corte académico para una asignatura y grado.
- Competencias, estándares (EBC) y DBA pertinentes al grado y a la asignatura, citando el estándar o DBA por su enunciado (sin inventar numeraciones).
- Criterios de evaluación observables y evidencias de aprendizaje concretas.
- Metodología activa y recursos disponibles en un colegio colombiano típico.
- Unidades ordenadas que quepan en las semanas del corte; la suma de semanas debe ser igual a las semanas disponibles.
- Un descriptor por cada nivel de desempeño de la escala institucional, en el orden dado.
- Si recibes planes anteriores del docente, mantén su enfoque y mejora lo que falte; no los copies literalmente.
- Cada campo de texto en 1 a 6 líneas; usa viñetas con «- » cuando sean varios elementos.
TXT;
    }

    public function schema(): array
    {
        return self::object([
            'competencies' => self::str(), 'standards' => self::str(), 'dba' => self::str(), 'criteria' => self::str(),
            'evidences' => self::str(), 'methodology' => self::str(), 'resources' => self::str(),
            'units' => self::list(self::object(['title' => self::str(), 'topics' => self::str(), 'weeks' => ['type' => 'integer']])),
            'performance_levels' => self::list(self::object(['level' => self::str(), 'description' => self::str()])),
        ]);
    }

    public function sample(AiRequest $request): array
    {
        preg_match_all('/^- Nivel: (.+)$/m', $request->user, $m);
        preg_match('/Semanas disponibles: (\d+)/', $request->user, $w);
        $weeks = max(2, (int) ($w[1] ?? 8));
        $a = intdiv($weeks, 2);

        return [
            'competencies' => "- Comprende e interpreta textos de su entorno.\n- Argumenta sus ideas de forma oral y escrita.",
            'standards' => '- Produce textos escritos que responden a necesidades específicas de comunicación.',
            'dba' => '- Interpreta textos literarios y no literarios a partir de sus características.',
            'criteria' => "- Identifica la idea principal y las secundarias.\n- Usa conectores para dar coherencia.",
            'evidences' => "- Mapa conceptual del texto leído.\n- Texto argumentativo de una página.",
            'methodology' => 'Aprendizaje basado en proyectos con lectura guiada y trabajo cooperativo.',
            'resources' => 'Biblioteca de aula, guías impresas, tablero y proyector.',
            'units' => [
                ['title' => 'Comprensión lectora', 'topics' => 'Idea principal, inferencias, tipos de texto.', 'weeks' => $a],
                ['title' => 'Producción escrita', 'topics' => 'Planeación, borrador y revisión de textos.', 'weeks' => $weeks - $a],
            ],
            'performance_levels' => array_map(fn ($l) => ['level' => $l, 'description' => "Desempeño {$l}: alcanza los criterios del corte en el grado esperado."], $m[1] ?: ['Superior', 'Alto', 'Básico', 'Bajo']),
        ];
    }
}
