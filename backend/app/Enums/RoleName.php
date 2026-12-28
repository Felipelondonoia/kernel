<?php

namespace App\Enums;

/**
 * Roles base del sistema. Son roles "de sistema": no se pueden eliminar ni renombrar.
 */
enum RoleName: string
{
    case SuperAdmin = 'superadministrador';
    case InstitutionAdmin = 'administrador_institucional';
    case Rector = 'rector';
    case AcademicCoordinator = 'coordinador_academico';
    case AcademicSecretary = 'secretaria_academica';
    case Teacher = 'docente';
    case Student = 'estudiante';
    case Guardian = 'acudiente';
    case AdministrativeStaff = 'personal_administrativo';
    case SchoolCounselor = 'orientador';
    case Treasurer = 'tesoreria';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Superadministrador',
            self::InstitutionAdmin => 'Administrador institucional',
            self::Rector => 'Rector / Director',
            self::AcademicCoordinator => 'Coordinador académico',
            self::AcademicSecretary => 'Secretaría académica',
            self::Teacher => 'Docente',
            self::Student => 'Estudiante',
            self::Guardian => 'Acudiente',
            self::AdministrativeStaff => 'Personal administrativo',
            self::SchoolCounselor => 'Orientación escolar',
            self::Treasurer => 'Tesorería',
        };
    }
}
