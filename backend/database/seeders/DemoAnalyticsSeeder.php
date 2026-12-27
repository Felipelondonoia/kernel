<?php

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\AssessmentPeriod;
use App\Models\Institution;
use App\Models\RiskFollowup;
use App\Models\User;
use App\Services\Analytics\AnalyticsScope;
use App\Services\Analytics\RiskService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Datos ficticios para Analítica: algunos estudiantes con inasistencia alta en el cuarto periodo
 * y seguimientos registrados sobre alertas rojas.
 */
class DemoAnalyticsSeeder extends Seeder
{
    public function run(): void
    {
        $inst = Institution::where('code', 'DEMO')->value('id') ?? Institution::value('id');
        $period = AcademicPeriod::where('institution_id', $inst)->orderBy('starts_on')->first();
        $corte = AssessmentPeriod::where('academic_period_id', $period->id)->where('sequence', 4)->first();
        if (! $corte || ! DB::table('attendance_records')->exists()) {
            return;
        }
        RiskFollowup::query()->delete();

        // Inasistencia: el segundo estudiante (por apellido) de algunos grupos falta varios días completos.
        $plan = ['801' => ['2026-11-03', '2026-11-04'], '901' => ['2026-11-05', '2026-11-06'], '1101' => ['2026-11-09', '2026-11-10', '2026-11-11', '2026-11-12'],
            '602' => ['2026-11-12', '2026-11-13', '2026-11-17', '2026-11-18'], '1001' => ['2026-11-04', '2026-11-05']];
        foreach ($plan as $code => $days) {
            $group = AcademicGroup::where('academic_period_id', $period->id)->where('code', $code)->first();
            $student = DB::table('enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')->join('people as p', 'p.id', '=', 's.person_id')
                ->where('e.academic_group_id', $group->id)->where('e.status', 'enrolled')->orderBy('p.last_name')->orderBy('p.first_name')
                ->skip(1)->value('s.id');
            DB::table('attendance_records')->where('student_id', $student)
                ->whereIn('class_session_id', DB::table('class_sessions')->whereIn('session_date', $days)->pluck('id'))
                ->update(['status' => 'absent', 'note' => null]);
        }

        // Seguimientos sobre algunas alertas rojas.
        $coord = User::where('email', 'coordinacion@sige.test')->first();
        $counselor = User::where('email', 'orientacion@sige.test')->first();
        $teacher = User::where('email', 'docente@sige.test')->first();
        $scope = AnalyticsScope::for($coord, $period->id, ['analytics.view']);
        $red = app(RiskService::class)->forScope($scope, $corte)['students']->where('risk', 'red')->values();
        $notes = [
            ['citacion_acudiente', $coord, 'Se citó a la acudiente para el 24 de noviembre. Se acordó revisar el horario de estudio en casa y la asistencia.'],
            ['plan_apoyo', $teacher, 'Plan de apoyo con talleres semanales en las asignaturas en Bajo; el estudiante se compromete a entregarlos los viernes.'],
            ['remision_orientacion', $coord, 'Se remite a orientación por bajo rendimiento repentino y desmotivación reportada por el director de grupo.'],
            ['seguimiento_docente', $teacher, 'Conversación con el estudiante sobre sus resultados; se revisará el avance al final de la próxima semana.'],
            ['compromiso', $counselor, 'Compromiso firmado con el estudiante y la familia para mejorar la asistencia y la entrega de trabajos.'],
            ['citacion_acudiente', $coord, 'Primera citación al acudiente: no asistió. Se reprograma para la siguiente semana por llamada telefónica.'],
        ];
        foreach ($notes as $i => [$action, $user, $text]) {
            $s = $red[$i * 3] ?? null;
            if (! $s || ! $user) {
                continue;
            }
            $f = RiskFollowup::create([
                'institution_id' => $inst, 'student_id' => $s['student_id'], 'assessment_period_id' => $corte->id, 'level' => 'red',
                'reasons' => array_column($s['reasons'], 'text'), 'action' => $action, 'notes' => $text,
                'due_on' => '2026-11-'.(24 + $i % 3), 'created_by' => $user->id,
            ]);
            $f->forceFill(['created_at' => "2026-11-1{$i} 10:30:00", 'updated_at' => "2026-11-1{$i} 10:30:00"])->save();
        }
    }
}
