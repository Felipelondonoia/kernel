<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            InstitutionSeeder::class,
            AcademicStructureSeeder::class,
            DemoUserSeeder::class,
            DemoAcademicSeeder::class,
            DemoScheduleSeeder::class,
        ]);
    }
}
