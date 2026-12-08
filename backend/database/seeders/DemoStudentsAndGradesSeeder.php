<?php

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\Enrollment;
use App\Models\Institution;
use App\Models\Person;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\User;
use Faker\Factory as FakerFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Estudiantes y notas FICTICIOS para demostración (nombres generados, documentos con prefijo 99).
 * 30 estudiantes por grupo; cinco actividades por asignatura y corte. Cortes 1 a 3 cerrados y
 * completos; el 4.º abierto con tres actividades calificadas, como a mitad del periodo.
 */
class DemoStudentsAndGradesSeeder extends Seeder
{
    private const ACTIVITIES = [
        ['Taller en clase', 'hacer', 20], ['Quiz', 'saber', 20], ['Proyecto', 'hacer', 25],
        ['Evaluación de periodo', 'saber', 25], ['Autoevaluación', 'ser', 10],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }
        $faker = FakerFactory::create('es_ES');
        $faker->seed(2026);
        mt_srand(2026);

        $inst = Institution::where('code', 'DEMO')->firstOrFail()->id;
        $period = AcademicPeriod::where('institution_id', $inst)->where('status', 'in_progress')->firstOrFail();
        $admin = User::where('email', 'admin@sige.test')->value('id');
        $groups = AcademicGroup::with('level')->where('academic_period_id', $period->id)->orderByRaw('CHAR_LENGTH(code)')->orderBy('code')->get();

        $ability = [];
        $n = 0;
        foreach ($groups as $group) {
            $offerings = SubjectOffering::where('academic_group_id', $group->id)->where('status', 'active')->pluck('id');
            for ($i = 0; $i < 30; $i++) {
                $n++;
                $age = $group->level->sequence + 5;
                $person = Person::create([
                    'institution_id' => $inst, 'document_type' => 'TI', 'document_number' => '99'.str_pad((string) (20000000 + $n), 8, '0', STR_PAD_LEFT),
                    'first_name' => $faker->firstName(), 'last_name' => $faker->lastName(), 'second_last_name' => $faker->lastName(),
                    'birth_date' => now()->subYears($age)->subDays(mt_rand(0, 364))->toDateString(),
                ]);
                $student = Student::create(['institution_id' => $inst, 'person_id' => $person->id, 'student_code' => '2026'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'admission_date' => '2026-01-19', 'status' => 'active']);
                $enrollment = Enrollment::create(['institution_id' => $inst, 'student_id' => $student->id, 'academic_period_id' => $period->id, 'academic_group_id' => $group->id, 'status' => 'enrolled', 'enrolled_at' => '2026-01-19']);
                foreach ($offerings as $oid) {
                    $sse = StudentSubjectEnrollment::create(['enrollment_id' => $enrollment->id, 'subject_offering_id' => $oid, 'status' => 'active']);
                    // Desempeño base del estudiante con variación por asignatura (algunos quedan en riesgo).
                    $ability[$sse->id] = $this->clamp(($ability['s'.$student->id] ??= $this->normal(3.7, 0.5)) + $this->normal(0, 0.35));
                }
            }
        }

        $cortes = AssessmentPeriod::where('academic_period_id', $period->id)->orderBy('sequence')->get();
        $offerings = SubjectOffering::where('academic_period_id', $period->id)->where('status', 'active')->whereNotNull('academic_group_id')->pluck('id');
        $sses = StudentSubjectEnrollment::whereIn('subject_offering_id', $offerings)->get()->groupBy('subject_offering_id');
        $now = now();
        $rows = [];
        foreach ($offerings as $oid) {
            foreach ($cortes as $c) {
                foreach (self::ACTIVITIES as $pos => [$title, $category, $weight]) {
                    $a = Assessment::create([
                        'institution_id' => $inst, 'subject_offering_id' => $oid, 'assessment_period_id' => $c->id, 'title' => $title,
                        'category' => $category, 'weight' => $weight, 'position' => $pos + 1, 'created_by' => $admin,
                        'due_date' => $c->ends_on->copy()->subDays((4 - $pos) * 10)->toDateString(),
                    ]);
                    // En el corte abierto (4.º) solo hay notas de las tres primeras actividades.
                    if ($c->sequence === 4 && $pos >= 3) {
                        continue;
                    }
                    foreach ($sses[$oid] ?? [] as $sse) {
                        $rows[] = ['assessment_id' => $a->id, 'student_subject_enrollment_id' => $sse->id,
                            'score' => round($this->clamp($ability[$sse->id] + $this->normal(0, 0.45)), 1),
                            'recorded_by' => $admin, 'created_at' => $now, 'updated_at' => $now];
                    }
                    if (count($rows) >= 2000) {
                        DB::table('grades')->insert($rows);
                        $rows = [];
                    }
                }
            }
        }
        if ($rows) {
            DB::table('grades')->insert($rows);
        }

        AssessmentPeriod::where('academic_period_id', $period->id)->where('sequence', '<=', 3)
            ->update(['status' => 'closed', 'closed_at' => $now, 'closed_by' => $admin]);
    }

    private function normal(float $mean, float $sd): float
    {
        $u = max(mt_rand() / mt_getrandmax(), 1e-9);
        $v = mt_rand() / mt_getrandmax();

        return $mean + $sd * sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
    }

    private function clamp(float $x): float
    {
        return max(1.0, min(5.0, $x));
    }
}
