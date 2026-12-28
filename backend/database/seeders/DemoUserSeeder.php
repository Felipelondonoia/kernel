<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Una cuenta ficticia por rol (dominio reservado .test). Solo para entornos locales y de pruebas.
 * Contraseña: SEED_DEMO_PASSWORD o, si no está definida, una aleatoria que se muestra una sola vez.
 */
class DemoUserSeeder extends Seeder
{
    public const ACCOUNTS = [
        RoleName::SuperAdmin->value => ['superadmin@sige.test', 'Superadministrador Demo'],
        RoleName::InstitutionAdmin->value => ['admin@sige.test', 'Administración Demo'],
        RoleName::Rector->value => ['rectoria@sige.test', 'Rectoría Demo'],
        RoleName::AcademicCoordinator->value => ['coordinacion@sige.test', 'Coordinación Académica Demo'],
        RoleName::AcademicSecretary->value => ['secretaria@sige.test', 'Secretaría Académica Demo'],
        RoleName::Teacher->value => ['docente@sige.test', 'Docente Demo'],
        RoleName::Student->value => ['estudiante@sige.test', 'Estudiante Demo'],
        RoleName::Guardian->value => ['acudiente@sige.test', 'Acudiente Demo'],
        RoleName::AdministrativeStaff->value => ['administrativo@sige.test', 'Personal Administrativo Demo'],
        RoleName::SchoolCounselor->value => ['orientacion@sige.test', 'Orientación Escolar Demo'],
        RoleName::Treasurer->value => ['tesoreria@sige.test', 'Tesorería Demo'],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->warn('DemoUserSeeder no se ejecuta en producción.');

            return;
        }

        $password = config('app.seed_demo_password') ?: Str::password(16, symbols: false);
        // Las cuentas por persona (docente.N, familia.N, estudiante.N) usan la misma contraseña.
        config(['app.seed_demo_password' => $password]);
        $institution = Institution::where('code', 'DEMO')->firstOrFail();

        foreach (self::ACCOUNTS as $role => [$email, $name]) {
            $user = User::updateOrCreate(['email' => $email], [
                'name' => $name,
                'password' => $password,
                'institution_id' => $role === RoleName::SuperAdmin->value ? null : $institution->id,
                'is_active' => true,
            ]);
            $user->syncRoles([$role]);
        }

        if (! config('app.seed_demo_password')) {
            $this->command?->warn("Contraseña generada para las cuentas demo: {$password}");
        }
    }
}
