<?php

namespace Database\Seeders;

use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\AcademicYear;
use App\Models\ClassPeriod;
use App\Models\Institution;
use App\Models\KnowledgeArea;
use App\Models\Program;
use App\Models\Shift;
use App\Models\Subject;
use Illuminate\Database\Seeder;

/**
 * Estructura académica de la institución de demostración (colegio de básica secundaria y media).
 * Los bimestres se modelarán como cortes evaluativos en la Fase 5; aquí el periodo es el año lectivo.
 */
class AcademicStructureSeeder extends Seeder
{
    public const CLASS_PERIODS = [
        'MAN' => [['06:30', '07:25'], ['07:25', '08:20'], ['08:20', '09:15'], ['09:45', '10:40'], ['10:40', '11:35'], ['11:35', '12:30']],
        'TAR' => [['12:45', '13:40'], ['13:40', '14:35'], ['14:35', '15:30'], ['15:50', '16:45'], ['16:45', '17:40'], ['17:40', '18:35']],
    ];

    public const SUBJECTS = [
        // código, nombre, área, horas, grados (secuencia)
        ['MAT', 'Matemáticas', 'MAT', 5, [6, 7, 8, 9, 10, 11]],
        ['LEN', 'Lengua castellana', 'HUM', 4, [6, 7, 8, 9, 10, 11]],
        ['ING', 'Inglés', 'HUM', 3, [6, 7, 8, 9, 10, 11]],
        ['CNA', 'Ciencias naturales', 'CNA', 3, [6, 7, 8, 9]],
        ['QUI', 'Química', 'CNA', 3, [10, 11]],
        ['FIS', 'Física', 'CNA', 3, [10, 11]],
        ['SOC', 'Ciencias sociales', 'SOC', 3, [6, 7, 8, 9, 10, 11]],
        ['FIL', 'Filosofía', 'FIL', 2, [10, 11]],
        ['EFI', 'Educación física', 'EFI', 2, [6, 7, 8, 9, 10, 11]],
        ['ART', 'Educación artística', 'ART', 1, [6, 7, 8, 9]],
        ['TEC', 'Tecnología e informática', 'TEC', 2, [6, 7, 8, 9, 10, 11]],
        ['ETI', 'Ética y valores', 'ETI', 1, [6, 7, 8, 9, 10, 11]],
        ['REL', 'Educación religiosa', 'REL', 1, [6, 7, 8, 9]],
    ];

    public function run(): void
    {
        $inst = Institution::where('code', 'DEMO')->firstOrFail()->id;

        $shifts = [
            'MAN' => Shift::updateOrCreate(['institution_id' => $inst, 'code' => 'MAN'], ['name' => 'Mañana', 'start_time' => '06:30', 'end_time' => '12:30']),
            'TAR' => Shift::updateOrCreate(['institution_id' => $inst, 'code' => 'TAR'], ['name' => 'Tarde', 'start_time' => '12:45', 'end_time' => '18:40']),
        ];
        // Horas clase de 55 minutos; el hueco entre la 3.ª y la 4.ª es el descanso.
        foreach (self::CLASS_PERIODS as $code => $periods) {
            foreach ($periods as $i => [$start, $end]) {
                ClassPeriod::updateOrCreate(['shift_id' => $shifts[$code]->id, 'sequence' => $i + 1], ['institution_id' => $inst, 'start_time' => $start, 'end_time' => $end]);
            }
        }

        $y2026 = AcademicYear::updateOrCreate(['institution_id' => $inst, 'name' => '2026'], ['starts_on' => '2026-01-19', 'ends_on' => '2026-11-27', 'status' => 'open']);
        AcademicPeriod::updateOrCreate(['academic_year_id' => $y2026->id, 'sequence' => 1], [
            'institution_id' => $inst, 'name' => 'Año lectivo 2026', 'period_type' => 'annual',
            'starts_on' => '2026-01-19', 'ends_on' => '2026-11-27', 'status' => 'in_progress',
        ]);
        $y2027 = AcademicYear::updateOrCreate(['institution_id' => $inst, 'name' => '2027'], ['starts_on' => '2027-01-18', 'ends_on' => '2027-11-26', 'status' => 'planning']);
        AcademicPeriod::updateOrCreate(['academic_year_id' => $y2027->id, 'sequence' => 1], [
            'institution_id' => $inst, 'name' => 'Año lectivo 2027', 'period_type' => 'annual',
            'starts_on' => '2027-01-18', 'ends_on' => '2027-11-26', 'status' => 'planning',
        ]);

        $program = Program::updateOrCreate(['institution_id' => $inst, 'code' => 'BSM'], ['name' => 'Básica secundaria y media académica', 'program_type' => 'basic_secondary']);
        $grades = [6 => 'Sexto', 7 => 'Séptimo', 8 => 'Octavo', 9 => 'Noveno', 10 => 'Décimo', 11 => 'Undécimo'];
        foreach ($grades as $seq => $name) {
            AcademicLevel::updateOrCreate(['program_id' => $program->id, 'sequence' => $seq], ['code' => "G{$seq}", 'name' => $name]);
        }

        $areas = [
            'MAT' => 'Matemáticas', 'HUM' => 'Humanidades: lengua castellana e idiomas extranjeros',
            'CNA' => 'Ciencias naturales y educación ambiental', 'SOC' => 'Ciencias sociales, historia, geografía y democracia',
            'FIL' => 'Filosofía', 'EFI' => 'Educación física, recreación y deportes', 'ART' => 'Educación artística y cultural',
            'TEC' => 'Tecnología e informática', 'ETI' => 'Educación ética y en valores humanos', 'REL' => 'Educación religiosa',
        ];
        $areaIds = [];
        foreach ($areas as $code => $name) {
            $areaIds[$code] = KnowledgeArea::updateOrCreate(['institution_id' => $inst, 'code' => $code], ['name' => $name])->id;
        }

        foreach (self::SUBJECTS as [$code, $name, $area, $hours]) {
            Subject::updateOrCreate(['institution_id' => $inst, 'code' => $code], [
                'name' => $name, 'knowledge_area_id' => $areaIds[$area], 'default_weekly_hours' => $hours, 'is_active' => true,
            ]);
        }
    }
}
