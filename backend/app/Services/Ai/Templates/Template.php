<?php

namespace App\Services\Ai\Templates;

use App\Services\Ai\AiRequest;

/**
 * Plantilla de instrucciones versionada. Cambiar el texto de system() o el esquema exige subir VERSION:
 * cada generación guarda la versión con que se hizo.
 */
abstract class Template
{
    public const KEY = '';

    public const VERSION = '1';

    public const LABEL = '';

    public const DESCRIPTION = '';

    /** Módulo donde aparece el botón. */
    public const MODULE = '';

    public const MAX_TOKENS = 8000;

    /** Reglas comunes a todas las plantillas. */
    protected const BASE = <<<'TXT'
Eres el asistente pedagógico de Kernel Aula, una plataforma de gestión escolar de un colegio en Colombia.
Redactas BORRADORES que un docente o directivo revisará y editará antes de usarlos; nunca se publican sin su aprobación.
Reglas:
- Escribe en español de Colombia, claro y respetuoso, sin tecnicismos innecesarios.
- Usa el marco colombiano cuando aplique: Ley 115 de 1994, Decreto 1290 de 2009 (evaluación), Decreto 1421 de 2017 (inclusión), Estándares Básicos de Competencias (EBC) y Derechos Básicos de Aprendizaje (DBA) del MEN.
- Las personas aparecen con etiquetas como [ESTUDIANTE_1]. Úsalas tal cual cuando te refieras a ellas; no inventes nombres, documentos ni datos de contacto.
- No inventes diagnósticos, notas, hechos ni normas. Si falta información, escribe un texto general que el docente pueda completar.
- No incluyas datos sensibles (salud, situación familiar) que no estén en la solicitud.
- Responde solo con el JSON pedido.
TXT;

    abstract public function system(): string;

    abstract public function schema(): array;

    /** Respuesta de ejemplo para el proveedor simulado (pruebas). */
    abstract public function sample(AiRequest $request): array;

    public function request(string $user): AiRequest
    {
        return new AiRequest(static::KEY.'@'.static::VERSION, self::BASE."\n\n".$this->system(), $user, $this->schema(), static::MAX_TOKENS);
    }

    public function info(): array
    {
        return ['key' => static::KEY, 'version' => static::VERSION, 'label' => static::LABEL, 'description' => static::DESCRIPTION, 'module' => static::MODULE];
    }

    /** Esquema de objeto estricto (todas las propiedades obligatorias, sin extras). */
    protected static function object(array $properties): array
    {
        return ['type' => 'object', 'properties' => $properties, 'required' => array_keys($properties), 'additionalProperties' => false];
    }

    protected static function str(string $description = ''): array
    {
        return array_filter(['type' => 'string', 'description' => $description]);
    }

    protected static function list(array $items, string $description = ''): array
    {
        return array_filter(['type' => 'array', 'items' => $items, 'description' => $description]);
    }
}
