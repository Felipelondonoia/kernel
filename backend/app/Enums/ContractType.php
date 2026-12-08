<?php

namespace App\Enums;

/** Tipo de vinculación docente. */
enum ContractType: string
{
    case FullTime = 'full_time';
    case PartTime = 'part_time';
    case Hourly = 'hourly';
    case Contractor = 'contractor';

    public function label(): string
    {
        return match ($this) {
            self::FullTime => 'Tiempo completo',
            self::PartTime => 'Medio tiempo',
            self::Hourly => 'Hora cátedra',
            self::Contractor => 'Prestación de servicios',
        };
    }
}
