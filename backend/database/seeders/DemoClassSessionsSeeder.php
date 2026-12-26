<?php

namespace Database\Seeders;

use App\Models\AcademicPeriod;
use App\Models\ClassSessionNote;
use App\Models\Institution;
use App\Models\Schedule;
use App\Models\StudentSubjectEnrollment;
use App\Models\Teacher;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Mis clases: tres semanas de clases dictadas (2 al 25 de noviembre de 2026) con asistencia
 * y novedades ficticias. Las clases del 26 y 27 de noviembre quedan sin asistencia para que
 * «Mi día» muestre pendientes al docente demo. Requiere DemoStudentsAndGradesSeeder.
 */
class DemoClassSessionsSeeder extends Seeder
{
    private const TOPICS = ['Repaso y retroalimentación', 'Trabajo en grupos', 'Explicación de conceptos nuevos', 'Taller práctico',
        'Lectura y análisis', 'Resolución de ejercicios', 'Socialización de proyectos', 'Evaluación formativa'];

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }
        mt_srand(2027);
        $inst = Institution::where('code', 'DEMO')->firstOrFail()->id;
        $period = AcademicPeriod::where('institution_id', $inst)->where('status', 'in_progress')->firstOrFail();
        $schedules = Schedule::query()->active()->where('institution_id', $inst)
            ->whereHas('offering', fn ($o) => $o->where('academic_period_id', $period->id)->where('status', 'active')->whereNotNull('academic_group_id'))
            ->with('offering.leadAssignment')->get()->groupBy('weekday');
        $sses = StudentSubjectEnrollment::with('enrollment:id,student_id')->where('status', 'active')
            ->whereIn('subject_offering_id', $schedules->flatten()->pluck('subject_offering_id')->unique())->get()->groupBy('subject_offering_id');
        $userByTeacher = Teacher::where('institution_id', $inst)->get(['id', 'person_id'])
            ->mapWithKeys(fn ($t) => [$t->id => User::where('person_id', $t->person_id)->value('id')]);
        $admin = User::where('email', 'admin@sige.test')->value('id');
        $types = array_keys(ClassSessionNote::TYPES);

        $notes = [];
        for ($day = CarbonImmutable::parse('2026-11-02'); $day->lte(CarbonImmutable::parse('2026-11-25')); $day = $day->addDay()) {
            foreach ($schedules[$day->dayOfWeekIso] ?? [] as $s) {
                $teacherId = $s->offering->leadAssignment?->teacher_id;
                $by = $userByTeacher[$teacherId] ?? $admin;
                $at = $day->setTimeFromTimeString($s->start_time)->addMinutes(10);
                $hasHomework = mt_rand(1, 100) <= 30;
                $sessionId = DB::table('class_sessions')->insertGetId([
                    'institution_id' => $inst, 'subject_offering_id' => $s->subject_offering_id, 'schedule_id' => $s->id, 'teacher_id' => $teacherId,
                    'session_date' => $day->toDateString(), 'start_time' => $s->start_time, 'end_time' => $s->end_time,
                    'topic' => self::TOPICS[mt_rand(0, count(self::TOPICS) - 1)],
                    'homework' => $hasHomework ? 'Terminar los ejercicios trabajados en clase.' : null,
                    'homework_due_on' => $hasHomework ? $day->addDays(7)->toDateString() : null,
                    'attendance_taken_at' => $at, 'attendance_taken_by' => $by, 'created_by' => $by, 'created_at' => $at, 'updated_at' => $at,
                ]);
                $rows = [];
                foreach ($sses[$s->subject_offering_id] ?? [] as $sse) {
                    $r = mt_rand(1, 1000);
                    $status = $r <= 40 ? 'absent' : ($r <= 70 ? 'late' : ($r <= 80 ? 'excused' : 'present'));
                    $rows[] = ['class_session_id' => $sessionId, 'student_subject_enrollment_id' => $sse->id, 'student_id' => $sse->enrollment->student_id,
                        'status' => $status, 'note' => $status === 'excused' ? 'Excusa médica presentada por el acudiente.' : null,
                        'recorded_by' => $by, 'created_at' => $at, 'updated_at' => $at];
                    if ($status !== 'absent' && mt_rand(1, 100) <= 3) {
                        $notes[] = ['institution_id' => $inst, 'class_session_id' => $sessionId, 'student_id' => $sse->enrollment->student_id,
                            'type' => $types[mt_rand(0, 5)], 'description' => null, 'recorded_by' => $by, 'created_at' => $at, 'updated_at' => $at];
                    }
                }
                DB::table('attendance_records')->insert($rows);
            }
        }
        foreach (array_chunk($notes, 1000) as $chunk) {
            DB::table('class_session_notes')->insert($chunk);
        }
    }
}
