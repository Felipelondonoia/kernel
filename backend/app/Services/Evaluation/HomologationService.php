<?php

namespace App\Services\Evaluation;

use App\Models\AssessmentPeriod;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeHomologation;
use App\Models\GradingScale;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Grading\GradebookService;
use App\Support\InstitutionContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Notas homologadas: estudiantes que llegan trasladados traen la nota de los cortes cursados en el colegio de origen. */
class HomologationService
{
    public function __construct(private readonly GradebookService $gradebook, private readonly AuditLogger $audit) {}

    private function assertCan(User $user, ?int $institutionId, string $permission = 'evaluation.homologate'): void
    {
        if (! $user->can($permission) || ! InstitutionContext::sameInstitution($user, $institutionId)) {
            throw new AuthorizationException('No tiene permiso para registrar notas homologadas.');
        }
    }

    /** Listado de estudiantes con notas homologadas. */
    public function index(User $user, ?string $search): array
    {
        if (! $user->canAny(['evaluation.homologate', 'evaluation.view'])) {
            throw new AuthorizationException('No tiene acceso a las homologaciones.');
        }
        $rows = GradeHomologation::with(['sse.enrollment.student.person', 'sse.enrollment.group:id,code', 'assessmentPeriod:id,name,sequence', 'recorder:id,name'])
            ->where('institution_id', InstitutionContext::idFor($user))->get()
            ->groupBy(fn ($h) => $h->sse->enrollment_id)
            ->map(function ($items) {
                $first = $items->first();
                $e = $first->sse->enrollment;

                return ['student_id' => $e->student_id, 'student' => $e->student->person->full_name, 'group' => $e->group?->code,
                    'origin_institution' => $first->origin_institution, 'support' => $first->support,
                    'cortes' => $items->pluck('assessmentPeriod')->unique('id')->sortBy('sequence')->pluck('name')->values(),
                    'subjects' => $items->pluck('student_subject_enrollment_id')->unique()->count(), 'grades' => $items->count(),
                    'recorded_by' => $items->sortByDesc('updated_at')->first()->recorder?->name, 'updated_at' => $items->max('updated_at')->toIso8601String()];
            })->values();
        $q = mb_strtolower(trim((string) $search));

        return $rows->filter(fn ($r) => $q === '' || str_contains(mb_strtolower($r['student'].' '.$r['group'].' '.$r['origin_institution']), $q))->sortBy('student')->values()->all();
    }

    /** Matriz asignaturas × cortes de la matrícula vigente del estudiante, con las notas homologadas. */
    public function forStudent(User $user, Student $student): array
    {
        if (! $user->canAny(['evaluation.homologate', 'evaluation.view']) || ! InstitutionContext::sameInstitution($user, $student->institution_id)) {
            throw new AuthorizationException('No tiene acceso a las homologaciones.');
        }
        $student->loadMissing('person');
        $enrollment = Enrollment::with('group:id,code')->where('student_id', $student->id)->where('status', 'enrolled')->latest('id')->first();
        if (! $enrollment) {
            return ['student' => ['id' => $student->id, 'name' => $student->person->full_name], 'enrollment' => null, 'assessment_periods' => [], 'subjects' => [], 'origin_institution' => null, 'support' => null];
        }
        $periods = AssessmentPeriod::where('academic_period_id', $enrollment->academic_period_id)->orderBy('sequence')->get();
        $sses = StudentSubjectEnrollment::with('offering.subject')->where('enrollment_id', $enrollment->id)->where('status', 'active')->get()->sortBy(fn ($s) => $s->offering->subject->name)->values();
        $homs = GradeHomologation::whereIn('student_subject_enrollment_id', $sses->pluck('id'))->get();
        $graded = Grade::join('assessments', 'assessments.id', '=', 'grades.assessment_id')->whereNull('assessments.deleted_at')->whereNotNull('grades.score')
            ->whereIn('grades.student_subject_enrollment_id', $sses->pluck('id'))
            ->selectRaw('grades.student_subject_enrollment_id sse, assessments.assessment_period_id p, COUNT(*) n')->groupBy('sse', 'p')->get()
            ->mapWithKeys(fn ($r) => ["{$r->sse}:{$r->p}" => (int) $r->n]);

        return [
            'student' => ['id' => $student->id, 'name' => $student->person->full_name],
            'enrollment' => ['id' => $enrollment->id, 'group' => $enrollment->group?->code],
            'assessment_periods' => $periods->map(fn ($p) => $this->gradebook->periodInfo($p))->values(),
            'origin_institution' => $homs->first()?->origin_institution, 'support' => $homs->first()?->support,
            'scale' => $this->gradebook->scaleInfo(GradingScale::defaultFor($student->institution_id)),
            'can_edit' => $user->can('evaluation.homologate'),
            'subjects' => $sses->map(fn ($s) => ['sse_id' => $s->id, 'subject' => $s->offering->subject->name,
                'scores' => (object) $homs->where('student_subject_enrollment_id', $s->id)->pluck('score', 'assessment_period_id')->all(),
                'graded' => (object) $periods->mapWithKeys(fn ($p) => [$p->id => $graded["{$s->id}:{$p->id}"] ?? 0])->all()])->values(),
        ];
    }

    /**
     * Guarda las notas homologadas del estudiante (score null = quitar la homologación de esa celda).
     *
     * @param  list<array{sse_id: int, assessment_period_id: int, score: float|null}>  $items
     */
    public function save(User $user, Student $student, array $items, string $origin, string $support): int
    {
        $this->assertCan($user, $student->institution_id);
        $enrollment = Enrollment::where('student_id', $student->id)->where('status', 'enrolled')->latest('id')->firstOrFail();
        $sseIds = StudentSubjectEnrollment::where('enrollment_id', $enrollment->id)->where('status', 'active')->pluck('id')->all();
        $periodIds = AssessmentPeriod::where('academic_period_id', $enrollment->academic_period_id)->pluck('id')->all();
        $calc = $this->gradebook->calculator($student->institution_id);
        $errors = [];
        foreach ($items as $i => $it) {
            if (! in_array((int) $it['sse_id'], $sseIds, true) || ! in_array((int) $it['assessment_period_id'], $periodIds, true)) {
                $errors["items.$i"] = ['La asignatura o el corte no corresponden a la matrícula del estudiante.'];
            } elseif ($it['score'] !== null && ($msg = $calc->validationError((float) $it['score']))) {
                $errors["items.$i.score"] = [$msg];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($user, $student, $items, $origin, $support, $sseIds) {
            $changed = 0;
            foreach ($items as $it) {
                $key = ['student_subject_enrollment_id' => (int) $it['sse_id'], 'assessment_period_id' => (int) $it['assessment_period_id']];
                $h = GradeHomologation::where($key)->first();
                if ($it['score'] === null) {
                    if ($h) {
                        $h->delete();
                        $changed++;
                    }

                    continue;
                }
                $h ??= new GradeHomologation([...$key, 'institution_id' => $student->institution_id]);
                $h->fill(['score' => (float) $it['score'], 'origin_institution' => trim($origin), 'support' => trim($support), 'recorded_by' => $user->id]);
                if ($h->isDirty()) {
                    $h->save();
                    $changed++;
                }
            }
            // El colegio de origen y el soporte son los mismos para todas las notas homologadas del estudiante.
            GradeHomologation::whereIn('student_subject_enrollment_id', $sseIds)->update(['origin_institution' => trim($origin), 'support' => trim($support)]);
            if ($changed) {
                $this->audit->log('grades.homologated', $student, [], ['origin' => trim($origin), 'changed' => $changed]);
            }

            return $changed;
        });
    }
}
