<?php

namespace App\Services\Evaluation;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicPeriod;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\Grade;
use App\Models\GradeHomologation;
use App\Models\GradingScale;
use App\Models\Recovery;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use App\Services\Grading\GradebookService;
use App\Support\InstitutionContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Recuperaciones (Decreto 1290): para cada corte cerrado, los estudiantes con desempeño bajo reciben una actividad
 * de apoyo y su nota. La nota del corte pasa a ser max(original, recuperación limitada por el tope institucional);
 * la nota original y las de las actividades no se borran.
 */
class RecoveryService
{
    public function __construct(
        private readonly EvaluationGuard $guard,
        private readonly GradebookService $gradebook,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function overview(User $user, ?int $assessmentPeriodId, array $filters = []): array
    {
        $inst = InstitutionContext::idFor($user);
        $all = $user->can('evaluation.view');
        if (! $all && ! $user->can('evaluation.manage')) {
            throw new AuthorizationException('No tiene acceso a las recuperaciones.');
        }
        $academic = AcademicPeriod::currentFor($inst);
        $cortes = AssessmentPeriod::where('academic_period_id', $academic?->id)->orderBy('sequence')->get();
        $closed = $cortes->filter(fn ($c) => $c->isClosed())->values();
        $corte = $closed->firstWhere('id', $assessmentPeriodId) ?? $closed->last();
        $scale = GradingScale::defaultFor($inst);
        $base = ['assessment_periods' => $cortes->map(fn ($p) => $this->gradebook->periodInfo($p))->values(), 'assessment_period_id' => $corte?->id,
            'rule' => ['passing_score' => $scale->passing_score, 'recovery_cap' => $scale->recovery_cap, 'min_score' => $scale->min_score, 'max_score' => $scale->max_score],
            'can_configure' => $user->can('grades.close'), 'all' => $all, 'scale' => $this->gradebook->scaleInfo($scale)];
        if (! $corte) {
            return [...$base, 'counts' => ['eligible' => 0, 'pending' => 0, 'graded' => 0, 'passed' => 0], 'rows' => []];
        }
        $teacher = $user->teacherProfile();
        $offerings = SubjectOffering::with(['subject:id,code,name', 'group:id,code', 'leadAssignment.teacher.person'])
            ->where('academic_period_id', $corte->academic_period_id)->where('status', 'active')->whereNotNull('academic_group_id')
            ->when(! $all, fn ($q) => $q->whereHas('leadAssignment', fn ($l) => $l->where('teacher_id', $teacher?->id ?? 0)))
            ->when($filters['group_id'] ?? null, fn ($q, $g) => $q->where('academic_group_id', $g))->get()->keyBy('id');
        $rows = $this->lowStudents($offerings, $corte, $scale);
        $recoveries = Recovery::with('grader:id,name')->where('assessment_period_id', $corte->id)->whereIn('student_subject_enrollment_id', $rows->pluck('sse_id'))->get()->keyBy('student_subject_enrollment_id');
        $out = $rows->map(function ($r) use ($recoveries, $offerings, $user) {
            $rec = $recoveries[$r['sse_id']] ?? null;
            $o = $offerings[$r['offering_id']];

            return [...$r, 'subject' => $o->subject->name, 'group' => $o->group?->code, 'teacher' => $o->leadAssignment?->teacher->person->full_name,
                'recovery' => $rec ? $this->info($rec) : null, 'can_edit' => $this->guard->canManage($user, $o)];
        });
        $status = $filters['status'] ?? null;
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $counts = ['eligible' => $out->whereNull('recovery')->count(), 'pending' => $out->where('recovery.status', 'pending')->count(),
            'graded' => $out->where('recovery.status', 'graded')->count(), 'passed' => $out->filter(fn ($r) => ($r['recovery']['passed'] ?? false))->count()];
        $out = $out->filter(fn ($r) => match ($status) {
            'eligible' => $r['recovery'] === null, 'pending' => ($r['recovery']['status'] ?? null) === 'pending', 'graded' => ($r['recovery']['status'] ?? null) === 'graded', default => true,
        })->filter(fn ($r) => $search === '' || str_contains(mb_strtolower($r['student'].' '.$r['subject'].' '.$r['group'].' '.$r['teacher']), $search));

        return [...$base, 'counts' => $counts, 'rows' => $out->sortBy(fn ($r) => [strlen((string) $r['group']), $r['group'], $r['subject'], $r['student']])->values()];
    }

    public function assign(User $user, int $sseId, AssessmentPeriod $corte, string $activity, ?string $dueDate): Recovery
    {
        $sse = StudentSubjectEnrollment::with(['offering', 'enrollment.student'])->findOrFail($sseId);
        $this->guard->assertManage($user, $sse->offering);
        if ($corte->academic_period_id !== $sse->offering->academic_period_id || ! $corte->isClosed()) {
            throw new BusinessRuleException('Las recuperaciones se asignan sobre cortes cerrados.', 'period_open');
        }
        if (Recovery::where('student_subject_enrollment_id', $sse->id)->where('assessment_period_id', $corte->id)->exists()) {
            throw new BusinessRuleException('El estudiante ya tiene una recuperación en este corte.', 'recovery_exists');
        }
        if (GradeHomologation::where('student_subject_enrollment_id', $sse->id)->where('assessment_period_id', $corte->id)->exists()) {
            throw new BusinessRuleException('La nota de este corte es homologada; no aplica recuperación.', 'homologated');
        }
        $scale = GradingScale::defaultFor($sse->offering->institution_id);
        $original = $this->lowStudents(collect([$sse->offering->id => $sse->offering]), $corte, $scale)->firstWhere('sse_id', $sse->id);
        if (! $original) {
            throw new BusinessRuleException('El estudiante no tiene desempeño bajo en este corte.', 'not_low');
        }
        $rec = DB::transaction(function () use ($user, $sse, $corte, $activity, $dueDate, $original) {
            $rec = Recovery::create(['institution_id' => $sse->offering->institution_id, 'student_subject_enrollment_id' => $sse->id, 'assessment_period_id' => $corte->id,
                'original_score' => $original['original_score'], 'activity' => trim($activity), 'due_date' => $dueDate, 'status' => 'pending', 'created_by' => $user->id]);
            $this->audit->log('recovery.assigned', $rec, [], ['corte' => $corte->name, 'original' => $original['original_score']]);

            return $rec;
        });
        $sse->offering->loadMissing('subject');
        $this->notifyFamily($rec, $sse, "Actividad de recuperación: {$sse->offering->subject->name}",
            "{$corte->name}. ".($dueDate ? 'Entrega: '.Carbon::parse($dueDate)->translatedFormat('j \d\e F').'.' : ''));

        return $rec;
    }

    public function update(User $user, Recovery $rec, string $activity, ?string $dueDate): Recovery
    {
        $rec->loadMissing('sse.offering');
        $this->guard->assertManage($user, $rec->sse->offering);
        $rec->update(['activity' => trim($activity), 'due_date' => $dueDate]);
        $this->audit->log('recovery.updated', $rec, [], []);

        return $rec;
    }

    public function delete(User $user, Recovery $rec): void
    {
        $rec->loadMissing('sse.offering');
        $this->guard->assertManage($user, $rec->sse->offering);
        if ($rec->status === 'graded') {
            throw new BusinessRuleException('La recuperación ya está calificada; no se puede eliminar.', 'recovery_graded');
        }
        $rec->delete();
        $this->audit->log('recovery.deleted', $rec, ['original' => $rec->original_score], []);
    }

    public function grade(User $user, Recovery $rec, float $score): Recovery
    {
        $rec->loadMissing(['sse.offering.subject', 'sse.enrollment.student', 'assessmentPeriod']);
        $this->guard->assertManage($user, $rec->sse->offering);
        $scale = GradingScale::defaultFor($rec->institution_id);
        $calc = $this->gradebook->calculator($rec->institution_id);
        if ($msg = $calc->validationError($score)) {
            throw ValidationException::withMessages(['score' => [$msg]]);
        }
        $old = $rec->only(['score', 'result_score']);
        $capped = $scale->recovery_cap !== null ? min($score, $scale->recovery_cap) : $score;
        $rec->update(['score' => $score, 'result_score' => max($rec->original_score, $capped), 'status' => 'graded', 'graded_by' => $user->id, 'graded_at' => now()]);
        $this->audit->log('recovery.graded', $rec, $old, ['score' => $score, 'result_score' => $rec->result_score, 'cap' => $scale->recovery_cap]);
        $this->notifyFamily($rec, $rec->sse, "Recuperación calificada: {$rec->sse->offering->subject->name}", "{$rec->assessmentPeriod->name}: la nota del corte queda en ".number_format($rec->result_score, $scale->decimals, ',', '').'.');

        return $rec;
    }

    public function setRule(User $user, ?float $cap): GradingScale
    {
        if (! $user->can('grades.close')) {
            throw new AuthorizationException('Solo coordinación puede cambiar la regla de recuperación.');
        }
        $scale = GradingScale::defaultFor(InstitutionContext::idFor($user));
        if ($cap !== null && ($msg = $this->gradebook->calculator($scale->institution_id)->validationError($cap))) {
            throw ValidationException::withMessages(['recovery_cap' => [$msg]]);
        }
        $old = $scale->recovery_cap;
        $scale->update(['recovery_cap' => $cap]);
        $this->audit->log('recovery.rule_updated', $scale, ['recovery_cap' => $old], ['recovery_cap' => $cap]);

        return $scale;
    }

    public function info(Recovery $r): array
    {
        $scale = GradingScale::defaultFor($r->institution_id);

        return ['id' => $r->id, 'activity' => $r->activity, 'due_date' => $r->due_date?->toDateString(), 'status' => $r->status,
            'original_score' => $r->original_score, 'score' => $r->score, 'result_score' => $r->result_score,
            'passed' => $r->result_score !== null && $r->result_score >= $scale->passing_score - 1e-9,
            'graded_by' => $r->relationLoaded('grader') ? $r->grader?->name : null, 'graded_at' => $r->graded_at?->toIso8601String()];
    }

    /**
     * Estudiantes con nota del corte (por actividades) por debajo de la aprobatoria, sin homologación.
     *
     * @param  Collection<int, SubjectOffering>  $offerings
     * @return Collection<int, array<string, mixed>>
     */
    private function lowStudents(Collection $offerings, AssessmentPeriod $corte, GradingScale $scale): Collection
    {
        $calc = $this->gradebook->calculator($scale->institution_id);
        $assessments = Assessment::whereIn('subject_offering_id', $offerings->keys())->where('assessment_period_id', $corte->id)->get()->groupBy('subject_offering_id');
        $sses = StudentSubjectEnrollment::with('enrollment.student.person')->whereIn('subject_offering_id', $offerings->keys())->where('status', 'active')
            ->whereHas('enrollment', fn ($q) => $q->where('status', 'enrolled'))->get();
        $homologated = GradeHomologation::where('assessment_period_id', $corte->id)->whereIn('student_subject_enrollment_id', $sses->pluck('id'))->pluck('student_subject_enrollment_id')->flip();
        $grades = Grade::whereIn('student_subject_enrollment_id', $sses->pluck('id'))->whereIn('assessment_id', $assessments->flatten()->pluck('id'))->get()->groupBy('student_subject_enrollment_id');

        return $sses->reject(fn ($s) => isset($homologated[$s->id]))->map(function ($sse) use ($assessments, $grades, $calc, $scale) {
            $weights = ($assessments[$sse->subject_offering_id] ?? collect())->pluck('weight', 'id')->map(fn ($w) => (float) $w)->all();
            $r = $calc->periodScore($weights, ($grades[$sse->id] ?? collect())->pluck('score', 'assessment_id')->all());
            if ($r['score'] === null || $r['score'] >= $scale->passing_score - 1e-9) {
                return null;
            }

            return ['sse_id' => $sse->id, 'offering_id' => $sse->subject_offering_id, 'student_id' => $sse->enrollment->student_id,
                'student' => $sse->enrollment->student->person->full_name, 'original_score' => $r['score'], 'level' => $calc->level($r['score'])];
        })->filter()->values();
    }

    private function notifyFamily(Recovery $rec, StudentSubjectEnrollment $sse, string $title, string $body): void
    {
        $this->notifications->safely(function () use ($rec, $sse, $title, $body) {
            $studentId = $sse->enrollment->student_id;
            $users = $this->notifications->familyUsers([$studentId])->get($studentId, collect());
            $own = User::active()->where('person_id', $sse->enrollment->student->person_id)->value('id');
            $this->notifications->notify($rec->institution_id, $users->push($own)->filter()->unique()->values(), 'evaluation', $title, $body,
                "/estudiantes/{$studentId}?tab=notas", $studentId, "recovery:{$rec->id}:{$rec->status}");
        });
    }
}
