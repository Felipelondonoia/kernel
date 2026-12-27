<?php

namespace App\Services\Grading;

use App\Exceptions\BusinessRuleException;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\Grade;
use App\Models\GradeHistory;
use App\Models\GradeHomologation;
use App\Models\GradingScale;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\Submission;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Evaluation\PeriodOverrides;
use App\Services\Inclusion\PiarService;
use App\Support\InstitutionContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Planilla de notas de una asignatura (oferta) en un corte.
 *
 *  - Solo el docente titular de la asignatura registra notas (permiso grades.create).
 *  - Coordinación y directivos consultan (grades.view).
 *  - Un corte cerrado no admite cambios ordinarios: se usan solicitudes de cambio.
 *  - Cada cambio queda en grade_histories y el guardado en la auditoría.
 */
class GradebookService
{
    public function __construct(private readonly AuditLogger $audit, private readonly PeriodOverrides $overrides) {}

    public function calculator(int $institutionId): GradeCalculator
    {
        return new GradeCalculator(GradingScale::defaultFor($institutionId));
    }

    public function isLeadTeacher(User $user, SubjectOffering $offering): bool
    {
        $teacher = $user->teacherProfile();

        return $teacher !== null && $offering->leadAssignment()->where('teacher_id', $teacher->id)->exists();
    }

    public function canEdit(User $user, SubjectOffering $offering): bool
    {
        return $user->can('grades.create')
            && InstitutionContext::sameInstitution($user, $offering->institution_id)
            && $this->isLeadTeacher($user, $offering);
    }

    public function assertCanView(User $user, SubjectOffering $offering): void
    {
        $allowed = InstitutionContext::sameInstitution($user, $offering->institution_id)
            && ($user->can('grades.view') || $this->canEdit($user, $offering));
        if (! $allowed) {
            throw new AuthorizationException('Solo puede consultar las notas de las asignaturas que tiene asignadas.');
        }
    }

    public function assertCanEdit(User $user, SubjectOffering $offering): void
    {
        if (! $this->canEdit($user, $offering)) {
            throw new AuthorizationException('Solo el docente titular de la asignatura puede registrar sus notas.');
        }
    }

    /** @return Collection<int, StudentSubjectEnrollment> estudiantes activos de la asignatura, por apellido */
    public function students(SubjectOffering $offering): Collection
    {
        return StudentSubjectEnrollment::query()
            ->with('enrollment.student.person')
            ->where('subject_offering_id', $offering->id)->where('status', 'active')
            ->whereHas('enrollment', fn ($q) => $q->where('status', 'enrolled'))
            ->get()
            ->sortBy(fn ($s) => mb_strtolower($s->enrollment->student->person->last_name.' '.$s->enrollment->student->person->second_last_name.' '.$s->enrollment->student->person->first_name))
            ->values();
    }

    /** @return array<string, mixed> */
    public function gradebook(User $user, SubjectOffering $offering, AssessmentPeriod $period): array
    {
        $this->assertCanView($user, $offering);
        $this->assertSamePeriod($offering, $period);
        $offering->loadMissing(['subject', 'group.level', 'leadAssignment.teacher.person', 'period']);
        $scale = GradingScale::defaultFor($offering->institution_id);
        $calc = new GradeCalculator($scale);

        $assessments = Assessment::where('subject_offering_id', $offering->id)->where('assessment_period_id', $period->id)
            ->orderBy('position')->orderBy('id')->get();
        $students = $this->students($offering);
        $grades = Grade::whereIn('assessment_id', $assessments->pluck('id'))->get()
            ->groupBy('student_subject_enrollment_id');
        $weights = $assessments->pluck('weight', 'id')->map(fn ($w) => (float) $w)->all();
        $canEdit = $this->canEdit($user, $offering);
        $overrides = $this->overrides->forSses($students->pluck('id'));
        $assessments->loadMissing(['rubric:id,assessment_id', 'quiz:id,assessment_id,published_at']);
        $submissions = Submission::whereIn('assessment_id', $assessments->pluck('id'))->groupBy('assessment_id')->selectRaw('assessment_id, COUNT(*) n')->pluck('n', 'assessment_id');

        return [
            'offering' => $this->offeringInfo($offering),
            'assessment_period' => $this->periodInfo($period),
            'assessment_periods' => AssessmentPeriod::where('academic_period_id', $offering->academic_period_id)->orderBy('sequence')->get()->map(fn ($p) => $this->periodInfo($p))->values(),
            'assessments' => $assessments->map(fn (Assessment $a) => [
                'id' => $a->id, 'title' => $a->title, 'category' => $a->category, 'weight' => (float) $a->weight,
                'due_date' => $a->due_date?->toDateString(), 'position' => $a->position,
                'graded_count' => $grades->flatten()->where('assessment_id', $a->id)->whereNotNull('score')->count(),
                'description' => $a->description, 'accepts_submissions' => $a->accepts_submissions,
                'has_rubric' => $a->rubric !== null, 'quiz' => $a->quiz ? ['published' => $a->quiz->published_at !== null] : null,
                'submissions_count' => (int) ($submissions[$a->id] ?? 0),
            ])->values(),
            'weight_total' => round(array_sum($weights), 2),
            'students' => $students->map(function (StudentSubjectEnrollment $sse) use ($grades, $weights, $calc, $overrides, $period) {
                $mine = ($grades[$sse->id] ?? collect())->keyBy('assessment_id');
                $result = PeriodOverrides::apply($calc->periodScore($weights, $mine->map(fn ($g) => $g->score)->all()), $overrides[$sse->id][$period->id] ?? null);

                return [
                    'sse_id' => $sse->id,
                    'student' => $this->studentInfo($sse),
                    'grades' => (object) $mine->map(fn (Grade $g) => ['score' => $g->score, 'comment' => $g->comment])->all(),
                    'period' => [...$result, 'level' => $calc->level($result['score']), 'passes' => $calc->passes($result['score'])],
                ];
            })->values(),
            'scale' => $this->scaleInfo($scale),
            'can_edit' => $canEdit && ! $period->isClosed() && ! $offering->period->isClosed(),
            'can_request_change' => $canEdit && $period->isClosed(),
        ];
    }

    /**
     * Guarda notas en bloque. Cada elemento: assessment_id, student_subject_enrollment_id, score (null = borrar), comment.
     *
     * @param  list<array{assessment_id: int, student_subject_enrollment_id: int, score: float|null, comment?: string|null}>  $items
     * @return int cantidad de notas modificadas
     */
    public function save(User $user, SubjectOffering $offering, AssessmentPeriod $period, array $items): int
    {
        $this->assertCanEdit($user, $offering);
        $this->assertSamePeriod($offering, $period);
        $this->assertOpen($offering, $period);
        $calc = $this->calculator($offering->institution_id);

        $assessmentIds = Assessment::where('subject_offering_id', $offering->id)->where('assessment_period_id', $period->id)->pluck('id')->all();
        $studentIds = $this->students($offering)->pluck('id')->all();
        $homologated = GradeHomologation::whereIn('student_subject_enrollment_id', $studentIds)->where('assessment_period_id', $period->id)->pluck('student_subject_enrollment_id')->all();
        $errors = [];
        foreach ($items as $i => $item) {
            if (! in_array((int) $item['assessment_id'], $assessmentIds, true)) {
                $errors["grades.$i.assessment_id"] = ['La actividad no pertenece a esta asignatura y corte.'];
            }
            if (! in_array((int) $item['student_subject_enrollment_id'], $studentIds, true)) {
                $errors["grades.$i.student_subject_enrollment_id"] = ['El estudiante no está inscrito en esta asignatura.'];
            } elseif (in_array((int) $item['student_subject_enrollment_id'], $homologated, true)) {
                $errors["grades.$i.student_subject_enrollment_id"] = ['El estudiante tiene la nota de este corte homologada; no se registran actividades.'];
            }
            if ($item['score'] !== null && ($msg = $calc->validationError((float) $item['score']))) {
                $errors["grades.$i.score"] = [$msg];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($user, $offering, $period, $items) {
            $changed = 0;
            foreach ($items as $item) {
                $grade = Grade::firstOrNew(['assessment_id' => $item['assessment_id'], 'student_subject_enrollment_id' => $item['student_subject_enrollment_id']]);
                $old = $grade->exists ? $grade->score : null;
                $new = $item['score'] === null ? null : (float) $item['score'];
                $commentChanged = array_key_exists('comment', $item) && $item['comment'] !== $grade->comment;
                if ($grade->exists && $old === $new && ! $commentChanged) {
                    continue;
                }
                if (! $grade->exists && $new === null && empty($item['comment'])) {
                    continue;
                }
                $grade->fill(['score' => $new, 'recorded_by' => $user->id]);
                if (array_key_exists('comment', $item)) {
                    $grade->comment = $item['comment'] ?: null;
                }
                $grade->save();
                if ($old !== $new) {
                    GradeHistory::create(['grade_id' => $grade->id, 'old_score' => $old, 'new_score' => $new, 'changed_by' => $user->id]);
                }
                $changed++;
            }
            if ($changed > 0) {
                $offering->loadMissing(['subject', 'group']);
                $this->audit->log('grades.saved', $offering, [], [
                    'assessment_period' => $period->name, 'subject' => $offering->subject->code,
                    'group' => $offering->group?->code, 'changed' => $changed,
                ]);
            }

            return $changed;
        });
    }

    /** Definitivas de la asignatura: nota de cada corte y nota final por estudiante. */
    public function summary(User $user, SubjectOffering $offering): array
    {
        $this->assertCanView($user, $offering);
        $offering->loadMissing(['subject', 'group.level', 'leadAssignment.teacher.person']);
        $calc = $this->calculator($offering->institution_id);
        $periods = AssessmentPeriod::where('academic_period_id', $offering->academic_period_id)->orderBy('sequence')->get();
        $assessments = Assessment::where('subject_offering_id', $offering->id)->get()->groupBy('assessment_period_id');
        $students = $this->students($offering);
        $grades = Grade::whereIn('assessment_id', $assessments->flatten()->pluck('id'))->get()->groupBy('student_subject_enrollment_id');
        $overrides = $this->overrides->forSses($students->pluck('id'));

        return [
            'offering' => $this->offeringInfo($offering),
            'assessment_periods' => $periods->map(fn ($p) => $this->periodInfo($p))->values(),
            'students' => $students->map(function ($sse) use ($periods, $assessments, $grades, $calc, $overrides) {
                $mine = ($grades[$sse->id] ?? collect())->pluck('score', 'assessment_id')->all();
                $perPeriod = $periods->map(function ($p) use ($assessments, $mine, $calc, $overrides, $sse) {
                    $weights = ($assessments[$p->id] ?? collect())->pluck('weight', 'id')->map(fn ($w) => (float) $w)->all();
                    $r = PeriodOverrides::apply($calc->periodScore($weights, $mine), $overrides[$sse->id][$p->id] ?? null);

                    return ['assessment_period_id' => $p->id, 'weight' => (float) $p->weight, 'score' => $r['score'], 'complete' => $r['complete'], 'level' => $calc->level($r['score']), 'override' => $r['override']];
                })->values();
                $final = $calc->finalScore($perPeriod->map(fn ($x) => ['weight' => $x['weight'], 'score' => $x['score'], 'complete' => $x['complete']])->all());

                return [
                    'sse_id' => $sse->id,
                    'student' => $this->studentInfo($sse),
                    'periods' => $perPeriod,
                    'final' => [...$final, 'level' => $calc->level($final['score']), 'passes' => $calc->passes($final['score'])],
                ];
            })->values(),
            'scale' => $this->scaleInfo(GradingScale::defaultFor($offering->institution_id)),
        ];
    }

    /**
     * Registra la nota de una actividad que calcula el sistema (prueba en línea), con su historial.
     * Quien llama valida permisos; aquí solo se exige que el corte siga abierto.
     */
    public function record(Assessment $assessment, int $sseId, ?float $score, ?int $byUserId, ?string $reason = null): void
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod']);
        $this->assertOpen($assessment->offering, $assessment->assessmentPeriod);
        DB::transaction(function () use ($assessment, $sseId, $score, $byUserId, $reason) {
            $grade = Grade::firstOrNew(['assessment_id' => $assessment->id, 'student_subject_enrollment_id' => $sseId]);
            $old = $grade->exists ? $grade->score : null;
            if ($grade->exists && $old === $score) {
                return;
            }
            $grade->fill(['score' => $score, 'recorded_by' => $byUserId])->save();
            GradeHistory::create(['grade_id' => $grade->id, 'old_score' => $old, 'new_score' => $score, 'changed_by' => $byUserId, 'reason' => $reason]);
        });
    }

    public function assertOpen(SubjectOffering $offering, AssessmentPeriod $period): void
    {
        $offering->loadMissing('period');
        if ($period->isClosed()) {
            throw new BusinessRuleException("El {$period->name} está cerrado. Para modificar una nota, envíe una solicitud de cambio.", 'assessment_period_closed');
        }
        if ($offering->period->isClosed()) {
            throw new BusinessRuleException('El periodo académico está cerrado.', 'period_closed');
        }
    }

    public function assertSamePeriod(SubjectOffering $offering, AssessmentPeriod $period): void
    {
        if ($period->academic_period_id !== $offering->academic_period_id) {
            throw new BusinessRuleException('El corte no pertenece al periodo de la asignatura.');
        }
    }

    public function offeringInfo(SubjectOffering $o): array
    {
        $t = $o->leadAssignment?->teacher;

        return [
            'id' => $o->id,
            'subject' => ['id' => $o->subject->id, 'code' => $o->subject->code, 'name' => $o->subject->name],
            'group' => $o->group ? ['id' => $o->group->id, 'code' => $o->group->code, 'name' => $o->group->name, 'level' => $o->group->level?->name] : null,
            'teacher' => $t ? ['id' => $t->id, 'name' => $t->person->full_name] : null,
            'academic_period_id' => $o->academic_period_id,
        ];
    }

    public function periodInfo(AssessmentPeriod $p): array
    {
        return [
            'id' => $p->id, 'name' => $p->name, 'sequence' => $p->sequence, 'weight' => (float) $p->weight,
            'starts_on' => $p->starts_on->toDateString(), 'ends_on' => $p->ends_on->toDateString(),
            'status' => $p->status, 'closed_at' => $p->closed_at?->toIso8601String(),
        ];
    }

    public function scaleInfo(GradingScale $s): array
    {
        return [
            'name' => $s->name, 'min_score' => $s->min_score, 'max_score' => $s->max_score, 'passing_score' => $s->passing_score,
            'decimals' => $s->decimals, 'rounding_mode' => $s->rounding_mode,
            'levels' => $s->levels->map(fn ($l) => ['name' => $l->name, 'min_score' => $l->min_score, 'max_score' => $l->max_score])->values(),
        ];
    }

    private function studentInfo(StudentSubjectEnrollment $sse): array
    {
        $st = $sse->enrollment->student;
        $p = $st->person;

        return [
            'id' => $st->id,
            'code' => $st->student_code,
            'name' => trim(implode(' ', array_filter([$p->last_name, $p->second_last_name]))).', '.trim($p->first_name.' '.$p->middle_name),
            'piar' => isset(PiarService::studentsWithPiar($sse->enrollment->academic_period_id)[$st->id]),
        ];
    }
}
