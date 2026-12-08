<?php

namespace Database\Seeders;

use App\Models\Campus;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use Illuminate\Database\Seeder;

/** Institución ficticia de demostración. No contiene datos reales. */
class InstitutionSeeder extends Seeder
{
    public function run(): void
    {
        $institution = Institution::updateOrCreate(['code' => 'DEMO'], [
            'name' => 'Institución Educativa Demostración Kernel Aula',
            'legal_id' => '000000000-0',
            'institution_type' => 'school',
            'email' => 'contacto@demo.sige.test',
            'city' => 'Ciudad Demo',
            'primary_color' => '#1D4ED8',
            'secondary_color' => '#0F766E',
            'timezone' => 'America/Bogota',
        ]);

        Campus::updateOrCreate(['institution_id' => $institution->id, 'code' => 'PRINCIPAL'], ['name' => 'Sede Principal', 'is_main' => true]);
        Campus::updateOrCreate(['institution_id' => $institution->id, 'code' => 'NORTE'], ['name' => 'Sede Norte']);

        $defaults = [
            'attendance.absence_alert_threshold' => [15, 'Porcentaje de inasistencia que genera alerta'],
            'grading.decimals' => [1, 'Decimales en calificaciones'],
            'grading.rounding_mode' => ['half_up', 'Modo de redondeo'],
            'schedule.class_minutes' => [55, 'Duración de una hora clase en minutos'],
            'privacy.policy_version' => ['1.0', 'Versión vigente de la política de tratamiento de datos (Ley 1581 de 2012)'],
        ];
        foreach ($defaults as $key => [$value, $description]) {
            InstitutionSetting::updateOrCreate(
                ['institution_id' => $institution->id, 'key' => $key],
                ['value' => $value, 'description' => $description],
            );
        }
    }
}
