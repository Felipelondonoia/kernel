<?php

namespace App\Services\Grading;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicPeriod;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\Grade;
use App\Models\GradeHomologation;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use Illuminate\Support\Facades\DB;

/**
 * Cortes evaluativos del periodo. Sus porcentajes deben sumar 100 %. Cerrar un corte lo vuelve
 * oficial (publicado): exige que cada asignatura tenga actividades que sumen 100 % y todas sus notas.
 */
class AssessmentPeriodService
{
    public function __construct(private readonly AuditLogger $audit, private readonly NotificationService $notifications) {}

    /**
     * Reemplaza la configuración de cortes de un periodo. Los cortes cerrados no se modifican.
     *
     * @param  list<array{id?: int|null, name: string, weight: float, starts_on: string, ends_on: string}>  $items
     */
    public function configure(AcademicPeriod $period, array $items): void
    {
        $total = array_sum(array_map(fn ($i) => (float) $i['weight'], $items));
        if (abs($total - 100) > 0.001) {
            throw new BusinessRuleException(sprintf('Los porcentajes de los cortes deben sumar 100 %% (suman %s %%).', rtrim(rtrim(number_format($total, 2, ',', ''), '0'), ',')), 'weights_not_100');
        }
        $existing = AssessmentPeriod::where('academic_period_id', $period->id)->get()->keyBy('id');
        $keep = collect($items)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

        DB::transaction(function () use ($period, $items, $existing, $keep) {
            foreach ($existing as $id => $p) {
                if (! in_array($id, $keep, true)) {
                    if ($p->isClosed() || Assessment::where('assessment_period_id', $id)->exists()) {
                        throw new BusinessRuleException("No se puede eliminar el {$p->name}: ya tiene actividades o está cerrado.", 'assessment_period_in_use');
                    }
                    $p->delete();
                }
            }
            foreach (array_values($items) as $i => $item) {
                $p = isset($item['id']) ? $existing[(int) $item['id']] ?? null : null;
                if ($p && $p->isClosed() && ((float) $p->weight !== (float) $item['weight'] || $p->name !== $item['name'])) {
                    throw new BusinessRuleException("El {$p->name} está cerrado; no se puede cambiar su nombre ni su porcentaje.", 'assessment_period_closed');
                }
                // Secuencia temporal alta para evitar choques con el índice único al reordenar.
                ($p ?? new AssessmentPeriod(['institution_id' => $period->institution_id, 'academic_period_id' => $period->id, 'status' => 'open']))
                    ->fill(['name' => $item['name'], 'weight' => $item['weight'], 'starts_on' => $item['starts_on'], 'ends_on' => $item['ends_on'], 'sequence' => 100 + $i])
                    ->save();
            }
            AssessmentPeriod::where('academic_period_id', $period->id)->orderBy('sequence')->get()
                ->each(fn ($p, $i) => $p->forceFill(['sequence' => $i + 1])->save());
            $this->audit->log('assessment_periods.configured', $period, [], ['periods' => collect($items)->map(fn ($i) => $i['name'].' '.$i['weight'].'%')->all()]);
        });
    }

    /**
     * Problemas que impiden cerrar el corte (lista vacía = se puede cerrar).
     *
     * @return list<array{offering_id: int, group: ?string, subject: string, teacher: ?string, problem: string}>
     */
    public function closingIssues(AssessmentPeriod $period): array
    {
        $offerings = SubjectOffering::with(['subject:id,code,name', 'group:id,code', 'leadAssignment.teacher.person'])
            ->where('academic_period_id', $period->academic_period_id)->where('status', 'active')->whereNotNull('academic_group_id')->get();
        $weights = Assessment::where('assessment_period_id', $period->id)->groupBy('subject_offering_id')
            ->selectRaw('subject_offering_id, SUM(weight) w, COUNT(*) n')->get()->keyBy('subject_offering_id');
        // Los estudiantes con nota homologada en el corte no necesitan notas por actividad.
        $homologated = GradeHomologation::where('assessment_period_id', $period->id)->pluck('student_subject_enrollment_id');
        $students = StudentSubjectEnrollment::where('status', 'active')->whereHas('enrollment', fn ($q) => $q->where('status', 'enrolled'))
            ->whereIn('subject_offering_id', $offerings->pluck('id'))->whereNotIn('id', $homologated)->groupBy('subject_offering_id')
            ->selectRaw('subject_offering_id, COUNT(*) n')->pluck('n', 'subject_offering_id');
        $graded = Grade::join('assessments', 'assessments.id', '=', 'grades.assessment_id')
            ->join('student_subject_enrollments as sse', 'sse.id', '=', 'grades.student_subject_enrollment_id')
            ->where('assessments.assessment_period_id', $period->id)->whereNull('assessments.deleted_at')
            ->whereNotNull('grades.score')->where('sse.status', 'active')->whereNotIn('sse.id', $homologated)
            ->groupBy('assessments.subject_offering_id')
            ->selectRaw('assessments.subject_offering_id, COUNT(*) n')->pluck('n', 'subject_offering_id');

        $issues = [];
        foreach ($offerings->sortBy(fn ($o) => [strlen((string) $o->group?->code), $o->group?->code, $o->subject->name]) as $o) {
            $base = ['offering_id' => $o->id, 'group' => $o->group?->code, 'subject' => $o->subject->name, 'teacher' => $o->leadAssignment?->teacher->person->full_name];
            $w = (float) ($weights[$o->id]->w ?? 0);
            $n = (int) ($weights[$o->id]->n ?? 0);
            if (abs($w - 100) > 0.001) {
                $issues[] = [...$base, 'problem' => $n === 0 ? 'Sin actividades evaluativas' : sprintf('Las actividades suman %s %%', rtrim(rtrim(number_format($w, 2, ',', ''), '0'), ','))];

                continue;
            }
            $missing = (int) ($students[$o->id] ?? 0) * $n - (int) ($graded[$o->id] ?? 0);
            if ($missing > 0) {
                $issues[] = [...$base, 'problem' => "Faltan {$missing} notas por registrar"];
            }
        }

        return $issues;
    }

    public function close(User $user, AssessmentPeriod $period): AssessmentPeriod
    {
        if ($period->isClosed()) {
            throw new BusinessRuleException("El {$period->name} ya está cerrado.", 'assessment_period_closed');
        }
        $previousOpen = AssessmentPeriod::where('academic_period_id', $period->academic_period_id)->where('sequence', '<', $period->sequence)->where('status', '!=', 'closed')->first();
        if ($previousOpen) {
            throw new BusinessRuleException("Cierre primero el {$previousOpen->name}.", 'previous_period_open');
        }
        $total = (float) AssessmentPeriod::where('academic_period_id', $period->academic_period_id)->sum('weight');
        if (abs($total - 100) > 0.001) {
            throw new BusinessRuleException('Los porcentajes de los cortes del periodo no suman 100 %. Ajuste la configuración antes de cerrar.', 'weights_not_100');
        }
        $issues = $this->closingIssues($period);
        if ($issues) {
            throw new BusinessRuleException(count($issues).' asignaturas no están listas para cerrar el corte.', 'period_incomplete', 422, $issues);
        }

        $period = DB::transaction(function () use ($user, $period) {
            $period->forceFill(['status' => 'closed', 'closed_at' => now(), 'closed_by' => $user->id])->save();
            $this->audit->log('assessment_period.closed', $period, ['status' => 'open'], ['status' => 'closed', 'name' => $period->name]);

            return $period;
        });
        // Al cerrar, las notas quedan publicadas: aviso a las familias.
        $this->notifications->safely(fn () => $this->notifications->gradesPublished($period));

        return $period;
    }
}
