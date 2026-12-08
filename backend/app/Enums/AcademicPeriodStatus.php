<?php

namespace App\Enums;

enum AcademicPeriodStatus: string
{
    case Planning = 'planning';
    case Enrollment = 'enrollment';
    case InProgress = 'in_progress';
    case Grading = 'grading';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Planning => 'En planeación',
            self::Enrollment => 'En matrículas',
            self::InProgress => 'En curso',
            self::Grading => 'En cierre de notas',
            self::Closed => 'Cerrado',
        };
    }
}
