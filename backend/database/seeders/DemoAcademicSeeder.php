<?php

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\Campus;
use App\Models\Institution;
use App\Models\Person;
use App\Models\Shift;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Docentes, grupos y asignaciones FICTICIOS para demostración. Documentos con prefijo 99.
 * Deja algunas asignaturas sin docente a propósito para mostrar el flujo de asignación.
 */
class DemoAcademicSeeder extends Seeder
{
    /** nombre, segundo nombre, apellido, segundo apellido, especialidad, asignaturas */
    private const TEACHERS = [
        ['Andrea', null, 'Morales', 'Ruiz', 'Licenciatura en Matemáticas', ['MAT', 'FIS']],
        ['Julián', 'Esteban', 'Castaño', 'Rojas', 'Licenciatura en Matemáticas', ['MAT', 'TEC']],
        ['Paula', null, 'Restrepo', 'Gil', 'Licenciatura en Lengua Castellana', ['LEN', 'ETI']],
        ['Camilo', null, 'Herrera', 'Duque', 'Licenciatura en Idiomas', ['ING']],
        ['Natalia', 'María', 'Ospina', 'Vélez', 'Licenciatura en Ciencias Naturales', ['CNA', 'QUI']],
        ['Mauricio', null, 'Salazar', 'Mejía', 'Licenciatura en Ciencias Sociales', ['SOC', 'FIL', 'ETI']],
        ['Diana', null, 'Cárdenas', 'Arango', 'Licenciatura en Educación Física', ['EFI', 'ART']],
        ['Sergio', null, 'Valencia', 'Toro', 'Ingeniería de Sistemas', ['TEC', 'MAT']],
        ['Lucía', null, 'Montoya', 'Patiño', 'Licenciatura en Lengua Castellana', ['LEN', 'REL']],
    ];

    /** código, grado, sede, jornada, cupo */
    private const GROUPS = [
        ['601', 6, 'PRINCIPAL', 'MAN', 38], ['602', 6, 'PRINCIPAL', 'TAR', 36], ['701', 7, 'PRINCIPAL', 'MAN', 37],
        ['801', 8, 'NORTE', 'MAN', 35], ['901', 9, 'PRINCIPAL', 'MAN', 34], ['1001', 10, 'PRINCIPAL', 'MAN', 32],
        ['1101', 11, 'PRINCIPAL', 'MAN', 30],
    ];

    /** Asignaturas que quedan sin docente para la demostración: grupo => códigos. */
    private const LEAVE_PENDING = ['602' => ['ING', 'ART'], '1101' => ['FIL']];

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $inst = Institution::where('code', 'DEMO')->firstOrFail()->id;
        $period = AcademicPeriod::where('institution_id', $inst)->where('name', 'Año lectivo 2026')->firstOrFail();
        $subjects = Subject::where('institution_id', $inst)->get()->keyBy('code');
        $campuses = Campus::where('institution_id', $inst)->get()->keyBy('code');
        $shifts = Shift::where('institution_id', $inst)->get()->keyBy('code');
        $levels = AcademicLevel::whereHas('program', fn ($q) => $q->where('institution_id', $inst))->get()->keyBy('sequence');
        $admin = User::where('email', 'admin@sige.test')->first();

        $teachers = [];
        foreach (self::TEACHERS as $i => [$first, $middle, $last, $last2, $specialty, $codes]) {
            $person = Person::updateOrCreate(
                ['institution_id' => $inst, 'document_type' => 'CC', 'document_number' => '99100'.str_pad((string) ($i + 1), 5, '0', STR_PAD_LEFT)],
                ['first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, 'second_last_name' => $last2,
                    'email' => strtolower($this->ascii($first).'.'.$this->ascii($last)).'@docentes.sige.test', 'mobile' => '300000'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT)],
            );
            $teacher = Teacher::updateOrCreate(['person_id' => $person->id], [
                'institution_id' => $inst, 'employee_code' => 'DOC-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'hire_date' => now()->subYears(2 + $i)->startOfYear()->toDateString(), 'contract_type' => $i === 8 ? 'hourly' : 'full_time',
                'specialty' => $specialty, 'education_level' => $i % 3 === 0 ? 'especializacion' : 'licenciatura',
                'max_weekly_hours' => $i === 8 ? 12 : 22, 'main_campus_id' => $campuses['PRINCIPAL']->id, 'status' => 'active',
            ]);
            $teacher->subjects()->sync(collect($codes)->map(fn ($c) => $subjects[$c]->id)->all());
            $teachers[] = $teacher;
        }

        // La cuenta demo de docente queda vinculada al perfil de Paula Restrepo.
        User::where('email', 'docente@sige.test')->update(['person_id' => $teachers[2]->person_id, 'name' => 'Paula Restrepo']);

        $load = array_fill_keys(array_map(fn ($t) => $t->id, $teachers), 0.0);
        foreach (self::GROUPS as $gi => [$code, $grade, $campus, $shift, $capacity]) {
            $group = AcademicGroup::updateOrCreate(
                ['academic_period_id' => $period->id, 'campus_id' => $campuses[$campus]->id, 'code' => $code],
                ['institution_id' => $inst, 'academic_level_id' => $levels[$grade]->id, 'shift_id' => $shifts[$shift]->id,
                    'name' => "{$levels[$grade]->name} ".chr(64 + (int) substr($code, -1)), 'capacity' => $capacity, 'is_active' => true,
                    'homeroom_teacher_id' => $teachers[$gi % count($teachers)]->id],
            );

            foreach (AcademicStructureSeeder::SUBJECTS as [$sc, , , $hours, $gradesFor]) {
                if (! in_array($grade, $gradesFor, true)) {
                    continue;
                }
                $offering = SubjectOffering::updateOrCreate(['academic_group_id' => $group->id, 'subject_id' => $subjects[$sc]->id], [
                    'institution_id' => $inst, 'academic_period_id' => $period->id, 'weekly_hours' => $hours, 'status' => 'active',
                ]);
                if (in_array($sc, self::LEAVE_PENDING[$code] ?? [], true) || $offering->leadAssignment()->exists()) {
                    continue;
                }
                // Docente habilitado con menor carga que no supere su máximo.
                $candidate = collect($teachers)
                    ->filter(fn (Teacher $t) => in_array($sc, self::TEACHERS[array_search($t, $teachers, true)][5], true))
                    ->filter(fn (Teacher $t) => (float) $t->max_weekly_hours >= $load[$t->id] + $hours)
                    ->sortBy(fn (Teacher $t) => $load[$t->id])
                    ->first();
                if ($candidate) {
                    TeachingAssignment::create([
                        'subject_offering_id' => $offering->id, 'teacher_id' => $candidate->id, 'role' => 'lead',
                        'starts_on' => $period->starts_on->toDateString(), 'assigned_hours' => $hours, 'status' => 'active', 'assigned_by' => $admin?->id,
                    ]);
                    $load[$candidate->id] += $hours;
                }
            }
        }
    }

    private function ascii(string $s): string
    {
        return iconv('UTF-8', 'ASCII//TRANSLIT', $s) ?: $s;
    }
}
