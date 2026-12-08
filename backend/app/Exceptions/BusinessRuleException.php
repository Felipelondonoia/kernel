<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Violación de una regla de negocio (p. ej. desactivar al último superadministrador).
 * Se traduce a HTTP 422 con código estable `business_rule` (o el indicado) y, si aplica,
 * `details` con la lista de casos que la incumplen (p. ej. asignaturas incompletas al cerrar un corte).
 */
class BusinessRuleException extends RuntimeException
{
    /** @param list<array<string, mixed>> $details */
    public function __construct(string $message, public readonly string $errorCode = 'business_rule', public readonly int $status = 422, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
