<?php

namespace Database\Seeders;

use App\Models\ClassSessionNote;
use App\Models\CoexistenceCase;
use App\Models\CoexistenceCaseAction;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\User;
use App\Services\Coexistence\CoexistenceService;
use App\Support\CoexistenceProtocol;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Convivencia: cuatro casos ficticios en distintos momentos de la ruta, fechados en noviembre de 2026.
 *  1. Tipo I cerrado (conflicto en 601).
 *  2. Tipo II en seguimiento, con el hijo de acudiente@sige.test como afectado: pasos vencidos,
 *     descargos, citación, compromiso y remisión a orientación sin atender.
 *  3. Tipo I reportado por docente@sige.test desde una novedad de clase, sin responsable.
 *  4. Tipo III en seguimiento (porte de arma blanca), con reporte a Policía y SIUCE pendiente.
 * Requiere DemoClassSessionsSeeder.
 */
class DemoCoexistenceSeeder extends Seeder
{
    public function run(CoexistenceService $service): void
    {
        if (app()->isProduction()) {
            return;
        }
        $coord = User::where('email', 'coordinacion@sige.test')->firstOrFail();
        $counselor = User::where('email', 'orientacion@sige.test')->firstOrFail();
        $teacher = User::where('email', 'docente@sige.test')->firstOrFail();
        $guardianPerson = User::where('email', 'acudiente@sige.test')->value('person_id');
        $child = Student::with('person')->whereHas('guardians', fn ($g) => $g->where('guardians.person_id', $guardianPerson))->orderBy('id')->firstOrFail();
        $byGroup = fn (string $code) => Enrollment::where('status', 'enrolled')->whereHas('group', fn ($g) => $g->where('code', $code))
            ->orderBy('id')->pluck('student_id')->all();
        // Sin hermanos del hijo del acudiente demo: el caso 2 no debe involucrar a otro hijo de la misma familia.
        $siblings = Student::whereHas('guardians', fn ($g) => $g->where('guardians.person_id', $guardianPerson))->pluck('id')->all();
        $g601 = array_values(array_diff($byGroup('601'), $siblings));
        $g1001 = $byGroup('1001');

        // 1. Tipo I cerrado
        $c1 = $service->open($coord, [
            'situation_type' => 1, 'category' => 'conflicto', 'title' => 'Discusión por el turno en el computador',
            'description' => 'Dos estudiantes discutieron en voz alta por el uso del computador en clase de tecnología; no hubo agresión física.',
            'occurred_on' => '2026-11-04', 'place' => 'Sala de informática',
            'students' => [['student_id' => $g601[3], 'role' => 'involucrado'], ['student_id' => $g601[4], 'role' => 'involucrado']],
        ]);
        foreach ($c1->steps()->get() as $s) {
            $service->updateStep($coord, $s, ['status' => 'done', 'notes' => 'Realizado con ambas partes.']);
        }
        $service->addCommitment($coord, $c1, ['party' => 'student', 'student_id' => $g601[3], 'description' => 'Respetar los turnos acordados para el uso de los equipos.', 'due_on' => '2026-11-20']);
        $service->reviewCommitment($coord, $c1->commitments()->firstOrFail(), ['status' => 'fulfilled', 'review_notes' => 'Sin nuevas situaciones.']);
        $service->close($coord, $c1, 'Las partes acordaron turnos para el computador y el acuerdo se cumplió durante dos semanas.');
        $this->backdate($c1, '2026-11-04');

        // 2. Tipo II con el hijo del acudiente demo como afectado
        $c2 = $service->open($coord, [
            'situation_type' => 2, 'category' => 'acoso_escolar', 'title' => 'Burlas repetidas y exclusión en el descanso',
            'description' => 'Durante varias semanas un compañero se burla de la estudiante y pide a otros que no la incluyan en los juegos del descanso. La estudiante lo contó a su directora de grupo.',
            'occurred_on' => '2026-11-10', 'place' => 'Patio y salón 601', 'responsible_id' => $coord->id,
            'students' => [['student_id' => $child->id, 'role' => 'afectado'], ['student_id' => $g601[0], 'role' => 'presunto_responsable'], ['student_id' => $g601[1], 'role' => 'testigo']],
        ]);
        $steps = $c2->steps()->get()->keyBy('code');
        $service->updateStep($coord, $steps['atencion_salud'], ['status' => 'not_applicable', 'notes' => 'No hubo afectación física; se ofrece acompañamiento de orientación.']);
        $service->updateStep($coord, $steps['informar_acudientes'], ['status' => 'done', 'notes' => 'Llamada telefónica a las dos familias el 11 de noviembre.']);
        $service->updateStep($coord, $steps['medidas_proteccion'], ['status' => 'done', 'notes' => 'Cambio de puesto y acompañamiento docente en el descanso.']);
        $service->addEntry($coord, $c2, 'statement', 'Reconoce que se ha burlado de la compañera y dice que lo hacía «por molestar». Acepta ofrecer disculpas.', $g601[0]);
        $service->addEntry($coord, $c2, 'note', 'La directora de grupo informa que la estudiante ha estado más callada en clase.', null);
        $service->addReferral($coord, $c2, ['student_id' => $child->id, 'destination' => 'orientacion', 'reason' => 'Acompañamiento emocional por la situación de exclusión.']);
        $service->addCitation($coord, $c2, ['student_id' => $g601[0], 'scheduled_at' => '2027-01-20 07:00', 'place' => 'Coordinación de convivencia',
            'reason' => 'Revisar la situación con la familia y acordar acciones restaurativas.']);
        $service->addCommitment($coord, $c2, ['party' => 'institution', 'description' => 'Acompañamiento docente en el descanso durante cuatro semanas.', 'due_on' => '2027-01-29']);
        $this->backdate($c2, '2026-11-11');

        // 3. Reportado por el docente demo desde una novedad de clase
        $note = ClassSessionNote::with('session')->where('recorded_by', $teacher->id)->where('type', 'indisciplina')->orderBy('id')->first();
        if ($note) {
            $c3 = $service->open($teacher, [
                'situation_type' => 1, 'category' => 'agresion_verbal', 'title' => 'Palabras ofensivas a un compañero en clase',
                'description' => 'En clase, el estudiante respondió con palabras ofensivas a un compañero que le pidió silencio. Se le llamó la atención y se calmó.',
                'occurred_on' => $note->session->session_date->toDateString(), 'place' => 'Salón de clase', 'class_session_note_id' => $note->id,
                'students' => [['student_id' => $note->student_id, 'role' => 'presunto_responsable']],
            ]);
            $this->backdate($c3, $note->session->session_date->toDateString());
        }

        // 4. Tipo III
        $c4 = $service->open($coord, [
            'situation_type' => 3, 'category' => 'porte_armas', 'title' => 'Porte de arma blanca en la maleta',
            'description' => 'Un docente encontró una navaja en la maleta del estudiante durante la revisión acordada con las familias. El estudiante dijo que era para defenderse.',
            'occurred_on' => '2026-11-18', 'place' => 'Salón 1001', 'responsible_id' => $counselor->id,
            'students' => [['student_id' => $g1001[2], 'role' => 'presunto_responsable']],
        ]);
        $steps = $c4->steps()->get()->keyBy('code');
        $service->updateStep($counselor, $steps['atencion_salud'], ['status' => 'not_applicable', 'notes' => 'No hubo lesionados.']);
        $service->updateStep($counselor, $steps['informar_acudientes'], ['status' => 'done', 'notes' => 'La madre se presentó el mismo día.']);
        $service->updateStep($counselor, $steps['policia'], ['status' => 'done', 'notes' => 'Se informó al cuadrante de Policía de Infancia y Adolescencia; acta en archivo.']);
        $service->updateStep($counselor, $steps['comite'], ['status' => 'done', 'notes' => 'Sesión extraordinaria del comité el 19 de noviembre.']);
        $service->addReferral($counselor, $c4, ['student_id' => $g1001[2], 'destination' => 'policia', 'reason' => 'Reporte del porte de arma blanca a la autoridad competente.']);
        $service->respondReferral($coord, $c4->referrals()->firstOrFail(), ['status' => 'received', 'response' => 'Recibido por el cuadrante; se abre verificación de derechos.']);
        $this->backdate($c4, '2026-11-18');
    }

    /** Ubica el caso en su fecha real: creación, plazos y cumplimiento de la ruta, bitácora y cierre (un día por actuación). */
    private function backdate(CoexistenceCase $case, string $date): void
    {
        $start = CarbonImmutable::parse($date)->setTime(10, 0);
        $limit = CarbonImmutable::parse('2026-11-25 16:00');
        $at = fn (int $k) => $start->addDays($k)->min($limit);
        $case->forceFill(['created_at' => $start, 'updated_at' => $start])->save();
        foreach ($case->steps()->get() as $s) {
            $days = collect(CoexistenceProtocol::STEPS[$case->situation_type])->firstWhere(0, $s->code)[3] ?? 0;
            $due = CoexistenceService::addBusinessDays($start->startOfDay(), $days);
            $s->forceFill(['due_on' => $due->toDateString(), 'completed_at' => $s->completed_at ? $due->setTime(15, 0)->min($limit) : null])->save();
        }
        foreach (CoexistenceCaseAction::where('coexistence_case_id', $case->id)->orderBy('id')->get() as $k => $a) {
            $a->forceFill(['created_at' => $at($k), 'updated_at' => $at($k)])->save();
        }
        if ($case->closed_at) {
            $case->forceFill(['closed_at' => $limit->subDays(3)])->save();
        }
    }
}
