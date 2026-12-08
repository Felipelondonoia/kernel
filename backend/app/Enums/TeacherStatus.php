<?php

namespace App\Enums;

enum TeacherStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case OnLeave = 'on_leave';
    case Retired = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Inactive => 'Inactivo',
            self::OnLeave => 'En licencia',
            self::Retired => 'Retirado',
        };
    }
}
