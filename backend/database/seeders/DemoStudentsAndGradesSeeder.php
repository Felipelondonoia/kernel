<?php

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Person;
use App\Models\Student;
use App\Models\StudentObservation;
use App\Models\StudentProfile;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\User;
use Faker\Factory as FakerFactory;
use Faker\Generator;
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
                $firstName = $faker->firstName();
                $person = Person::create([
                    'institution_id' => $inst, 'document_type' => 'TI', 'document_number' => '99'.str_pad((string) (20000000 + $n), 8, '0', STR_PAD_LEFT),
                    'first_name' => $firstName, 'last_name' => $faker->lastName(), 'second_last_name' => $faker->lastName(),
                    'birth_date' => now()->subYears($age)->subDays(mt_rand(0, 364))->toDateString(), 'sex' => self::sexOf($firstName),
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

        $this->seedFamiliesAndRecords($faker, $inst, $period->id, $admin);
    }

    /**
     * Acudientes ficticios (documentos con prefijo 98; uno de cada diez comparte madre con el anterior,
     * como hermanos), perfil de salud y contexto, y algunas anotaciones del observador.
     * Vincula las cuentas demo de estudiante y acudiente al primer estudiante del 601.
     */
    private function seedFamiliesAndRecords(Generator $faker, int $inst, int $periodId, ?int $admin): void
    {
        $students = Student::with('person')->where('institution_id', $inst)->orderBy('id')->get();
        $g = 0;
        $previousMother = null;
        foreach ($students as $i => $student) {
            $last = $student->person->last_name;
            $second = $student->person->second_last_name;
            if ($previousMother && $i % 10 === 1) {
                $mother = $previousMother; // hermanos: mismos apellidos y misma madre
                $student->person->update(['last_name' => $students[$i - 1]->person->last_name, 'second_last_name' => $students[$i - 1]->person->second_last_name]);
            } else {
                $mother = $this->guardian($inst, ++$g, $faker->firstNameFemale(), $second, $faker);
            }
            $previousMother = $mother;
            $student->guardians()->attach($mother->id, ['relationship' => 'madre', 'is_primary' => true, 'lives_with_student' => true, 'can_pick_up' => true, 'is_financial_responsible' => $i % 3 !== 0]);
            if ($i % 3 === 0) {
                $father = $this->guardian($inst, ++$g, $faker->firstNameMale(), $last, $faker);
                $student->guardians()->attach($father->id, ['relationship' => 'padre', 'is_primary' => false, 'lives_with_student' => $i % 2 === 0, 'can_pick_up' => true, 'is_financial_responsible' => true]);
            }
            StudentProfile::create([
                'student_id' => $student->id,
                'blood_type' => ['O+', 'O+', 'A+', 'B+', 'O-', 'AB+'][$i % 6],
                'health_insurer' => ['Nueva EPS', 'Sura EPS', 'Sanitas', 'Salud Total', 'Coosalud'][$i % 5],
                'allergies' => $i % 9 === 0 ? 'Alergia a la penicilina' : null,
                'medical_conditions' => $i % 17 === 0 ? 'Asma leve; usa inhalador' : null,
                'socioeconomic_stratum' => [1, 2, 2, 3, 3, 4][$i % 6],
                'sisben_group' => ['A3', 'B2', 'B5', 'C4', null][$i % 5],
                'ethnic_group' => $i % 23 === 0 ? 'afrocolombiano' : 'ninguno',
                'lives_with' => $i % 3 === 0 ? 'Padre y madre' : 'Madre',
            ]);
        }

        $notes = [
            ['positiva', 'Lideró con responsabilidad el trabajo en grupo de la feria de ciencias.', null],
            ['academica', 'Bajo rendimiento en las últimas evaluaciones; no entrega tareas con regularidad.', 'Se acuerda plan de refuerzo y citación al acudiente.'],
            ['convivencia', 'Uso del celular en clase después de dos llamados de atención.', 'Diálogo con el estudiante y anotación en el observador.'],
            ['general', 'Llega tarde con frecuencia en la primera hora de clase.', 'Se informa al acudiente.'],
        ];
        $period = AcademicPeriod::find($periodId);
        foreach ($students->filter(fn ($s, $i) => $i % 7 === 0)->values() as $k => $student) {
            [$type, $text, $actions] = $notes[$k % 4];
            StudentObservation::create([
                'institution_id' => $inst, 'student_id' => $student->id, 'academic_period_id' => $periodId, 'type' => $type,
                'observed_on' => $period->starts_on->copy()->addDays(20 + $k * 9)->min(now())->toDateString(),
                'description' => $text, 'actions_taken' => $actions, 'is_confidential' => $k % 11 === 0, 'recorded_by' => $admin,
            ]);
        }

        $first = $students->first();
        User::where('email', 'estudiante@sige.test')->update(['person_id' => $first->person_id]);
        User::where('email', 'acudiente@sige.test')->update(['person_id' => $first->guardians()->wherePivot('is_primary', true)->first()->person_id]);
    }

    /** Sexo coherente con el nombre ficticio generado (lista de nombres femeninos de Faker es_ES). */
    private static function sexOf(string $firstName): string
    {
        static $female = null;
        $female ??= (fn () => static::$firstNameFemale)->bindTo(null, \Faker\Provider\es_ES\Person::class)();

        return in_array($firstName, $female, true) ? 'F' : 'M';
    }

    private function guardian(int $inst, int $n, string $firstName, string $lastName, Generator $faker): Guardian
    {
        $person = Person::create([
            'institution_id' => $inst, 'document_type' => 'CC', 'document_number' => '98'.str_pad((string) (30000000 + $n), 8, '0', STR_PAD_LEFT),
            'first_name' => $firstName, 'last_name' => $lastName, 'second_last_name' => $faker->lastName(),
            'mobile' => '300'.str_pad((string) (1000000 + $n), 7, '0', STR_PAD_LEFT), 'email' => 'acudiente'.$n.'@correo.test',
        ]);

        return Guardian::create(['institution_id' => $inst, 'person_id' => $person->id, 'occupation' => $faker->randomElement(['Comerciante', 'Docente', 'Enfermera', 'Conductor', 'Contadora', 'Independiente'])]);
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
