<?php

namespace Database\Seeders;

use App\Models\AdmissionRequirement;
use App\Models\Institution;
use Illuminate\Database\Seeder;

/** Documentos habituales de la pre-matrícula en Colombia; cada colegio los ajusta en Admisiones → Configuración. */
class AdmissionRequirementSeeder extends Seeder
{
    public const DEFAULTS = [
        ['Registro civil de nacimiento', 'Copia legible.', true],
        ['Documento de identidad del aspirante', 'Tarjeta de identidad por ambas caras (desde los 7 años).', true],
        ['Certificado de notas del último año cursado', 'Expedido por el colegio anterior.', true],
        ['Certificado de comportamiento', 'Expedido por el colegio anterior.', false],
        ['Paz y salvo del colegio anterior', null, false],
        ['Certificado de afiliación a EPS', 'Con fecha no mayor a 30 días.', true],
        ['Documento de identidad del acudiente', null, true],
        ['Fotografía reciente', 'Fondo blanco, tipo documento.', false],
    ];

    public function run(): void
    {
        foreach (Institution::all() as $inst) {
            if (AdmissionRequirement::where('institution_id', $inst->id)->exists()) {
                continue;
            }
            foreach (self::DEFAULTS as $i => [$name, $desc, $req]) {
                AdmissionRequirement::create(['institution_id' => $inst->id, 'name' => $name, 'description' => $desc, 'is_required' => $req, 'sort' => $i]);
            }
        }
    }
}
