<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Violación de una regla de negocio (p. ej. desactivar al último superadministrador).
 * Se traduce a HTTP 422 con código estable `business_rule` (o el indicado).
 */
class BusinessRuleException extends RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode = 'business_rule', public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
