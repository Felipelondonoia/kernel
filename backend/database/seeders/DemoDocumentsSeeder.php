<?php

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\AssessmentPeriod;
use App\Models\Enrollment;
use App\Models\ReportCardComment;
use App\Models\Student;
use App\Models\User;
use App\Services\Documents\DocumentService;
use Illuminate\Database\Seeder;

/**
 * Documentos de demostración (ficticios): observaciones del director de grupo en 601, boletines emitidos de los
 * cortes cerrados (1 a 3 para 601; el 3 para los demás grupos de 2026) y una constancia de estudio para la hija del acudiente demo.
 * El cuarto corte queda abierto: sus boletines se emiten después de cerrarlo.
 * Requiere DemoStudentsAndGradesSeeder.
 */
class DemoDocumentsSeeder extends Seeder
{
    private const COMMENTS = [
        'Muestra compromiso con sus deberes y participa activamente en clase. Se le invita a mantener este ritmo.',
        'Ha mejorado su organización y la entrega de tareas. Debe reforzar la lectura en casa con acompañamiento de la familia.',
        'Es respetuoso(a) con sus compañeros y docentes. Necesita mayor concentración en las explicaciones para avanzar en matemáticas.',
        'Su desempeño es destacado. Se recomienda participar en las actividades de liderazgo del grupo.',
        'Presenta dificultades en algunas asignaturas; se acordó un plan de apoyo con la familia y se hará seguimiento semanal.',
    ];

    public function run(DocumentService $documents): void
    {
        if (app()->isProduction()) {
            return;
        }
        $secretary = User::where('email', 'secretaria@sige.test')->firstOrFail();
        $director = User::where('email', 'docente@sige.test')->firstOrFail();
        $periods = AssessmentPeriod::where('status', 'closed')->orderBy('sequence')->get();
        if ($periods->isEmpty()) {
            return;
        }
        $groups = AcademicGroup::where('academic_period_id', $periods->first()->academic_period_id)->where('is_active', true)->orderBy('code')->get();

        // Observaciones del director de grupo (docente demo) para su grupo.
        $own = $groups->firstWhere('homeroom_teacher_id', $director->teacherProfile()?->id);
        if ($own) {
            $enrollments = Enrollment::where('academic_group_id', $own->id)->where('status', 'enrolled')->orderBy('id')->get();
            foreach ($periods as $p) {
                foreach ($enrollments as $i => $e) {
                    ReportCardComment::create(['institution_id' => $e->institution_id, 'enrollment_id' => $e->id, 'assessment_period_id' => $p->id,
                        'comment' => self::COMMENTS[($i + $p->sequence) % count(self::COMMENTS)], 'updated_by' => $director->id]);
                }
            }
        }

        // Todos los cortes cerrados para el grupo del director demo; el último corte cerrado para los demás grupos.
        foreach ($periods as $p) {
            foreach ($groups as $g) {
                if ($g->id !== $own?->id && $p->id !== $periods->last()->id) {
                    continue;
                }
                $r = $documents->issueReportCards($secretary, $g, $p);
                // Fecha de emisión realista: el lunes siguiente al cierre del corte.
                foreach ($r['documents'] as $doc) {
                    $at = $p->ends_on->copy()->next('Monday')->setTime(8, 0);
                    $snapshot = $doc->snapshot;
                    $snapshot['issued_at'] = $at->toIso8601String();
                    $doc->forceFill(['issued_at' => $at, 'snapshot' => $snapshot, 'content_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE))])->save();
                }
            }
        }

        $guardianPerson = User::where('email', 'acudiente@sige.test')->value('person_id');
        $child = Student::whereHas('guardians', fn ($g) => $g->where('guardians.person_id', $guardianPerson))->orderBy('id')->first();
        if ($child) {
            $documents->issueCertificate($secretary, $child, ['type' => 'study_certificate', 'purpose' => 'Caja de compensación familiar']);
        }
    }
}
