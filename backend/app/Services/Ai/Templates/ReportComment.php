<?php

namespace App\Services\Ai\Templates;

use App\Services\Ai\AiRequest;

class ReportComment extends Template
{
    public const KEY = 'report_comment';

    public const LABEL = 'Observaciones del boletín';

    public const DESCRIPTION = 'Redacta la observación del director de grupo para el boletín a partir de las notas del corte.';

    public const MODULE = 'Documentos';

    public const MAX_TOKENS = 3000;

    public function system(): string
    {
        return <<<'TXT'
Tarea: redactar la observación del director de grupo para el boletín de un estudiante.
- Entre 2 y 4 oraciones (máximo 600 caracteres), dirigidas a la familia, con tono formativo y respetuoso.
- Reconoce primero los logros concretos; luego indica con precisión las asignaturas o aspectos por mejorar y una recomendación práctica.
- Refiérete al estudiante como [ESTUDIANTE]. No menciones puestos, comparaciones con compañeros, ni datos que no estén en la solicitud.
TXT;
    }

    public function schema(): array
    {
        return self::object(['comment' => self::str()]);
    }

    public function sample(AiRequest $request): array
    {
        return ['comment' => '[ESTUDIANTE] mostró compromiso durante el corte y buenos resultados en varias asignaturas. Recomendamos reforzar en casa los hábitos de estudio en las áreas con desempeño más bajo.'];
    }
}
