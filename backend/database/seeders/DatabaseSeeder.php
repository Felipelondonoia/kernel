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
            GradingSeeder::class,
            AdmissionRequirementSeeder::class,
            DemoUserSeeder::class,
            DemoAcademicSeeder::class,
            DemoScheduleSeeder::class,
            DemoStudentsAndGradesSeeder::class,
            DemoClassSessionsSeeder::class,
            DemoCoexistenceSeeder::class,
            DemoDocumentsSeeder::class,
            DemoCommunicationSeeder::class,
            DemoPlanningSeeder::class,
            DemoEvaluationSeeder::class,
            DemoAnalyticsSeeder::class,
            DemoPiarSeeder::class,
            DemoAdmissionsSeeder::class,
            DemoFinanceSeeder::class,
            DemoAdmissionPaymentsSeeder::class,
            DemoResourcesSeeder::class,
            DemoLoansSeeder::class,
        ]);
    }
}
