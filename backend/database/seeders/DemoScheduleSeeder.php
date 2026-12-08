<?php

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\Campus;
use App\Models\Classroom;
use App\Models\Institution;
use App\Models\Schedule;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\TeacherAvailability;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Aulas y horario de demostración. Construye el horario con las mismas reglas que valida el
 * sistema (sin choques de grupo, docente ni aula; dentro de la jornada y de la disponibilidad),
 * en bloques de 55 minutos con descanso. Lo que no cabe queda sin programar, como en la realidad.
 */
class DemoScheduleSeeder extends Seeder
{
    /** Las franjas son las horas clase de cada jornada (AcademicStructureSeeder). */
    private const SLOTS = AcademicStructureSeeder::CLASS_PERIODS;

    private const ROOMS = [
        'PRINCIPAL' => [
            ['A101', 'Aula 101', 'classroom', 40], ['A102', 'Aula 102', 'classroom', 40], ['A103', 'Aula 103', 'classroom', 40],
            ['A104', 'Aula 104', 'classroom', 38], ['A105', 'Aula 105', 'classroom', 36], ['A106', 'Aula 106', 'classroom', 36],
            ['LAB1', 'Laboratorio de ciencias', 'lab', 32], ['SIS1', 'Sala de sistemas', 'computer_lab', 34], ['POLI', 'Polideportivo', 'sports', 120],
        ],
        'NORTE' => [['N201', 'Aula N-201', 'classroom', 38], ['N202', 'Aula N-202', 'classroom', 38], ['NPAT', 'Patio cubierto', 'sports', 80]],
    ];

    /** Aula habitual por grupo. */
    private const HOME = ['601' => 'A101', '602' => 'A101', '701' => 'A102', '801' => 'N201', '901' => 'A103', '1001' => 'A104', '1101' => 'A105'];

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }
        $inst = Institution::where('code', 'DEMO')->firstOrFail()->id;
        $period = AcademicPeriod::where('institution_id', $inst)->where('status', 'in_progress')->firstOrFail();
        $admin = User::where('email', 'admin@sige.test')->value('id');

        $rooms = [];
        foreach (self::ROOMS as $campusCode => $list) {
            $campus = Campus::where('institution_id', $inst)->where('code', $campusCode)->firstOrFail();
            foreach ($list as [$code, $name, $type, $cap]) {
                $rooms[$campusCode][$type][] = $rooms[$campusCode]['by_code'][$code] = Classroom::updateOrCreate(
                    ['campus_id' => $campus->id, 'code' => $code],
                    ['institution_id' => $inst, 'name' => $name, 'classroom_type' => $type, 'capacity' => $cap, 'is_active' => true],
                );
            }
        }

        // La docente de hora cátedra no trabaja los viernes.
        $hourly = Teacher::where('institution_id', $inst)->where('contract_type', 'hourly')->first();
        if ($hourly) {
            $hourly->availabilities()->delete();
            foreach ([1, 2, 3, 4] as $day) {
                TeacherAvailability::create(['teacher_id' => $hourly->id, 'weekday' => $day, 'start_time' => '06:30', 'end_time' => '18:40']);
            }
        }
        $availability = TeacherAvailability::get()->groupBy('teacher_id');

        $busy = ['group' => [], 'teacher' => [], 'room' => []];
        $groups = AcademicGroup::with(['campus', 'shift'])->where('academic_period_id', $period->id)->orderByRaw('CAST(code AS UNSIGNED)')->get();

        foreach ($groups as $g) {
            $campusCode = $g->campus->code;
            $home = $rooms[$campusCode]['by_code'][self::HOME[$g->code] ?? array_key_first(self::HOME)] ?? null;
            $g->forceFill(['classroom_id' => $home?->id])->save();

            $offerings = SubjectOffering::with(['subject', 'leadAssignment'])->where('academic_group_id', $g->id)->where('status', 'active')->get()
                ->sortByDesc('weekly_hours')->values();
            $slots = self::SLOTS[$g->shift->code] ?? self::SLOTS['MAN'];

            foreach ($offerings as $oi => $o) {
                $room = match ($o->subject->code) {
                    'EFI' => $rooms[$campusCode]['sports'][0] ?? $home,
                    'TEC' => $rooms[$campusCode]['computer_lab'][0] ?? $home,
                    'QUI', 'FIS' => $rooms[$campusCode]['lab'][0] ?? $home,
                    default => $home,
                };
                $teacherId = $o->leadAssignment?->teacher_id;
                $needed = (int) round((float) $o->weekly_hours);
                $perDay = [];
                // Recorre días rotando el punto de partida para repartir la asignatura en la semana.
                for ($pass = 0; $pass < 2 && $needed > 0; $pass++) {
                    for ($d = 0; $d < 5 && $needed > 0; $d++) {
                        $day = (($d + $oi) % 5) + 1;
                        if (($perDay[$day] ?? 0) > $pass) {
                            continue;
                        }
                        foreach ($slots as $si => [$start, $end]) {
                            if ($this->free($busy, $day, $si, $g->shift->code, $g->id, $teacherId, $room?->id)
                                && $this->available($availability[$teacherId] ?? null, $day, $start, $end)) {
                                Schedule::create([
                                    'institution_id' => $inst, 'subject_offering_id' => $o->id, 'classroom_id' => $room?->id,
                                    'weekday' => $day, 'start_time' => $start, 'end_time' => $end,
                                    'valid_from' => $period->starts_on->toDateString(), 'valid_to' => $period->ends_on->toDateString(),
                                    'status' => 'active', 'created_by' => $admin,
                                ]);
                                $key = "{$day}-{$g->shift->code}-{$si}";
                                $busy['group'][$g->id][$key] = $busy['room'][$room?->id ?? 0][$key] = true;
                                if ($teacherId) {
                                    $busy['teacher'][$teacherId][$key] = true;
                                }
                                $perDay[$day] = ($perDay[$day] ?? 0) + 1;
                                $needed--;
                                break;
                            }
                        }
                    }
                }
            }
        }
    }

    private function free(array $busy, int $day, int $slot, string $shift, int $groupId, ?int $teacherId, ?int $roomId): bool
    {
        $key = "{$day}-{$shift}-{$slot}";

        return empty($busy['group'][$groupId][$key])
            && (! $teacherId || empty($busy['teacher'][$teacherId][$key]))
            && (! $roomId || empty($busy['room'][$roomId][$key]));
    }

    private function available($blocks, int $day, string $start, string $end): bool
    {
        return ! $blocks || $blocks->contains(fn ($b) => $b->weekday === $day && substr($b->start_time, 0, 5) <= $start && substr($b->end_time, 0, 5) >= $end);
    }
}
