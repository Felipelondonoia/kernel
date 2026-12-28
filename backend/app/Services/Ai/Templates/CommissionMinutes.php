<?php

namespace App\Services\Ai\Templates;

use App\Services\Ai\AiRequest;

class CommissionMinutes extends Template
{
    public const KEY = 'commission_minutes';

    public const LABEL = 'Actas de comisión';

    public const DESCRIPTION = 'Redacta el acta de la comisión de evaluación y promoción del grupo a partir del consolidado.';

    public const MODULE = 'Analítica';

    public const MAX_TOKENS = 10000;

    public function system(): string
    {
        return <<<'TXT'
Tarea: redactar el borrador del acta de la comisión de evaluación y promoción (Decreto 1290 de 2009, artículo 11) de un grupo.
- Introducción formal (grupo, corte o cierre de año, propósito de la comisión). Deja la fecha, la hora y los asistentes como «[completar]».
- Análisis general basado SOLO en las cifras dadas: promedio del grupo, asignaturas con más desempeños bajos y estado de promoción.
- Un caso por cada estudiante listado con desempeño bajo, con la situación (asignaturas en Bajo) y una recomendación: actividades de apoyo, recuperación, citación a la familia o remisión a orientación según la gravedad. Usa la etiqueta del estudiante tal cual.
- Compromisos institucionales y de las familias.
- Cierre con espacio para firmas.
TXT;
    }

    public function schema(): array
    {
        return self::object([
            'introduction' => self::str(), 'general_analysis' => self::str(),
            'cases' => self::list(self::object(['student' => self::str(), 'situation' => self::str(), 'recommendation' => self::str()])),
            'commitments' => self::list(self::str()), 'closing' => self::str(),
        ]);
    }

    public function sample(AiRequest $request): array
    {
        preg_match_all('/^- (\[ESTUDIANTE_\d+\]).*?Bajo en: (.+)$/m', $request->user, $m, PREG_SET_ORDER);

        return [
            'introduction' => 'En la fecha [completar] se reunió la comisión de evaluación y promoción del grupo para analizar los resultados académicos.',
            'general_analysis' => 'El grupo presenta un desempeño general adecuado, con asignaturas que requieren seguimiento.',
            'cases' => array_map(fn ($x) => ['student' => $x[1], 'situation' => 'Desempeño bajo en: '.trim($x[2]).'.', 'recommendation' => 'Asignar actividades de apoyo y citar a la familia.'], $m),
            'commitments' => ['Los docentes entregarán planes de apoyo en la primera semana del siguiente corte.', 'Las familias acompañarán el desarrollo de las actividades en casa.'],
            'closing' => 'Se levanta la sesión y firman los asistentes. [completar]',
        ];
    }
}
