<?php

namespace App\Services\Ai;

use App\Exceptions\BusinessRuleException;

/** Error del motor de IA con un código estable para el frontend. */
class AiException extends BusinessRuleException
{
    public const MESSAGES = [
        'not_configured' => 'La IA no está configurada: falta la llave de API del proveedor en el servidor.',
        'disabled' => 'La institución tiene la IA desactivada.',
        'feature_disabled' => 'Esta función de IA está desactivada en la institución.',
        'budget_exceeded' => 'Se alcanzó el presupuesto mensual de IA de la institución. Puede ampliarlo en Motor de IA.',
        'refused' => 'La IA no generó este borrador por sus reglas de seguridad. Redáctelo manualmente o cambie el contexto.',
        'invalid_output' => 'La IA devolvió una respuesta incompleta. Intente de nuevo.',
        'rate_limited' => 'La IA está recibiendo muchas solicitudes. Espere un momento e intente de nuevo.',
        'unavailable' => 'No fue posible comunicarse con el servicio de IA. Intente más tarde.',
        'auth_failed' => 'El servicio de IA rechazó la llave de API configurada en el servidor.',
        'no_credit' => 'La cuenta del proveedor de IA no tiene saldo. Recárguela en la consola del proveedor.',
        'model_unavailable' => 'El modelo de IA configurado no existe o la cuenta no tiene acceso a él. Revise el modelo en el archivo .env.',
        'provider_error' => 'El servicio de IA respondió con un error. Intente más tarde.',
        'not_enough_context' => 'No hay datos suficientes para generar este borrador.',
    ];

    public function __construct(public readonly string $reason, ?string $message = null)
    {
        parent::__construct($message ?? self::MESSAGES[$reason] ?? self::MESSAGES['provider_error'], 'ai_'.$reason);
    }
}
