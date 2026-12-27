<?php

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\Enrollment;
use App\Models\Piar;
use App\Models\Student;
use App\Models\User;
use App\Services\Inclusion\PiarService;
use Illuminate\Database\Seeder;

/** PIAR ficticios generados a partir de diagnósticos de ejemplo, en distintos estados. */
class DemoPiarSeeder extends Seeder
{
    public function run(PiarService $piars): void
    {
        $teacher = User::where('email', 'docente@sige.test')->first();
        $counselor = User::where('email', 'orientacion@sige.test')->first();
        $guardian = User::where('email', 'acudiente@sige.test')->first();
        if (! $teacher || ! $counselor || ! Enrollment::exists()) {
            return;
        }
        Piar::query()->delete();
        $period = $piars->period($teacher);
        $nth = function (string $group, int $n) use ($period): ?Student {
            $g = AcademicGroup::where('academic_period_id', $period->id)->where('code', $group)->first();

            return $g ? Student::whereHas('enrollments', fn ($q) => $q->where('academic_group_id', $g->id)->where('status', 'enrolled'))
                ->join('people', 'people.id', '=', 'students.person_id')->orderBy('people.last_name')->orderBy('people.first_name')
                ->select('students.*')->skip($n)->first() : null;
        };
        $son = $guardian ? Student::whereHas('guardians', fn ($q) => $q->where('guardians.person_id', $guardian->person_id))->orderByDesc('id')->first() : null;

        $cases = [
            [$son, $teacher, ['diagnosis' => 'Hipoacusia neurosensorial bilateral moderada (CIE-10 H90.3). Usa audífonos en ambos oídos y se apoya en la lectura labial.',
                'diagnosis_source' => 'Otorrinolaringología, IPS Audición Demo', 'diagnosis_date' => '2025-08-14', 'has_medical_support' => true], 'approve', false],
            [$nth('701', 4), $teacher, ['diagnosis' => 'Síndrome de Down (trisomía 21), CIE-10 Q90.9. Requiere apoyos en lectura y cálculo.',
                'diagnosis_source' => 'Pediatría, Hospital Demo', 'diagnosis_date' => '2019-02-01', 'has_medical_support' => true], null, false],
            [$nth('901', 6), $counselor, ['diagnosis' => 'Trastorno del espectro autista, grado 1 de apoyo (F84.0). Sensibilidad al ruido.',
                'diagnosis_source' => 'Psiquiatría infantil, Clínica Demo', 'diagnosis_date' => '2024-05-20', 'has_medical_support' => true], 'approve', true],
            [$nth('801', 9), $counselor, ['diagnosis' => 'Dislexia y disortografía según valoración de fonoaudiología.', 'has_medical_support' => false], 'return', false],
        ];
        foreach ($cases as [$student, $author, $data, $decision, $ack]) {
            if (! $student) {
                continue;
            }
            $piar = $piars->generate($author, $student, $data);
            if ($decision === 'approve') {
                $piars->review($counselor, $piar, 'approve', null);
            } elseif ($decision === 'return') {
                $piars->review($counselor, $piar, 'return', 'Adjunte la fecha y la entidad que emite el diagnóstico.');
            }
            if ($ack) {
                $familyUser = User::whereIn('person_id', $student->guardians()->pluck('guardians.person_id'))->first();
                if ($familyUser) {
                    $piars->acknowledge($familyUser, $piar->fresh());
                }
            }
        }
    }
}
