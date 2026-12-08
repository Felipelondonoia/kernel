<?php

namespace App\Enums;

/** Tipos de documento de identidad usados en Colombia. */
enum DocumentType: string
{
    case CC = 'CC';   // Cédula de ciudadanía
    case TI = 'TI';   // Tarjeta de identidad
    case RC = 'RC';   // Registro civil
    case CE = 'CE';   // Cédula de extranjería
    case PA = 'PA';   // Pasaporte
    case PPT = 'PPT'; // Permiso por protección temporal
    case NIT = 'NIT';
}
