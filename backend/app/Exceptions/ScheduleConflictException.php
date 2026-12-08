<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * La franja propuesta choca con otras clases o restricciones. Se responde 409 con la lista
 * de conflictos para que el cliente los muestre y, si son excepcionables, ofrezca autorizarlos.
 */
class ScheduleConflictException extends RuntimeException
{
    /** @param list<array{type: string, message: string, overridable: bool, schedule_id?: int|null}> $conflicts */
    public function __construct(public readonly array $conflicts, string $message = 'La clase se cruza con otras programaciones o restricciones.')
    {
        parent::__construct($message);
    }
}
