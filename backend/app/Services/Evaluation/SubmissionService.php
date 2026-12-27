<?php

namespace App\Services\Evaluation;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicPeriod;
use App\Models\Assessment;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\StudentSubjectEnrollment;
use App\Models\Submission;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use App\Services\Grading\GradebookService;
use App\Services\Inclusion\PiarService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bandeja de entregas: el estudiante entrega texto y/o un archivo; el docente ve quién entregó, a tiempo o tarde,
 * retroalimenta y califica. Los archivos quedan en el disco privado del servidor; el texto y la retroalimentación, cifrados.
 */
class SubmissionService
{
    public const DISK = 'local';

    public const MIMES = ['pdf', 'doc', 'docx', 'odt', 'txt', 'jpg', 'jpeg', 'png', 'ppt', 'pptx', 'xls', 'xlsx'];

    public const MAX_KB = 10240;

    public function __construct(
        private readonly EvaluationGuard $guard,
        private readonly GradebookService $gradebook,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function submit(User $user, Assessment $assessment, ?string $body, ?UploadedFile $file): Submission
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod']);
        $sse = $this->guard->studentSse($user, $assessment);
        if (! $assessment->accepts_submissions) {
            throw new BusinessRuleException('Esta actividad no recibe entregas en la plataforma.', 'submissions_closed');
        }
        if ($assessment->assessmentPeriod->isClosed() || $assessment->offering->period->isClosed()) {
            throw new BusinessRuleException('El corte de esta actividad ya está cerrado.', 'period_closed');
        }
        $existing = Submission::where('assessment_id', $assessment->id)->where('student_subject_enrollment_id', $sse->id)->first();
        if ($existing?->feedback_at) {
            throw new BusinessRuleException('Su entrega ya fue revisada por el docente; no se puede reemplazar.', 'submission_reviewed');
        }
        $body = $body !== null && trim($body) !== '' ? trim($body) : null;
        if ($body === null && $file === null && ! $existing?->file_path) {
            throw new BusinessRuleException('Escriba su respuesta o adjunte un archivo.', 'submission_empty');
        }

        return DB::transaction(function () use ($assessment, $sse, $body, $file, $existing) {
            $submission = $existing ?? new Submission(['assessment_id' => $assessment->id, 'student_subject_enrollment_id' => $sse->id, 'versions' => 0]);
            if ($file) {
                if ($existing?->file_path) {
                    Storage::disk(self::DISK)->delete($existing->file_path);
                }
                $path = $file->storeAs("submissions/{$assessment->id}/{$sse->id}", Str::uuid().'.'.strtolower($file->getClientOriginalExtension()), self::DISK);
                $submission->fill(['file_path' => $path, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 200), 'file_mime' => $file->getMimeType(), 'file_size' => $file->getSize()]);
            }
            $submission->fill([
                'body' => $body, 'submitted_at' => now(), 'versions' => $submission->versions + 1,
                'is_late' => ($due = PiarService::dueFor($assessment->due_date, PiarService::accommodationsFor((int) Enrollment::whereKey($sse->enrollment_id)->value('student_id')))) !== null && $this->guard->today() > $due,
            ])->save();
            $this->audit->log('submission.sent', $submission, [], ['assessment' => $assessment->title, 'late' => $submission->is_late, 'file' => $submission->file_name !== null, 'version' => $submission->versions]);

            return $submission;
        });
    }

    public function download(User $user, Submission $submission): StreamedResponse
    {
        $submission->loadMissing('assessment.offering');
        $own = false;
        try {
            $own = $this->guard->studentSse($user, $submission->assessment)->id === $submission->student_subject_enrollment_id;
        } catch (AuthorizationException) {
        }
        if (! $own) {
            $this->guard->assertView($user, $submission->assessment->offering);
        }
        if (! $submission->file_path || ! Storage::disk(self::DISK)->exists($submission->file_path)) {
            throw new BusinessRuleException('La entrega no tiene archivo.', 'file_missing', 404);
        }
        $this->audit->log('submission.downloaded', $submission, [], ['own' => $own]);

        return Storage::disk(self::DISK)->download($submission->file_path, $submission->file_name);
    }

    /** Estado de entregas de una actividad: todos los estudiantes, con su entrega y su nota. */
    public function inbox(User $user, Assessment $assessment): array
    {
        $assessment->loadMissing(['offering.period', 'assessmentPeriod']);
        $this->guard->assertView($user, $assessment->offering);
        $students = $this->gradebook->students($assessment->offering);
        $subs = Submission::where('assessment_id', $assessment->id)->get()->keyBy('student_subject_enrollment_id');
        $grades = Grade::where('assessment_id', $assessment->id)->pluck('score', 'student_subject_enrollment_id');
        $rows = $students->map(function ($sse) use ($subs, $grades) {
            $s = $subs[$sse->id] ?? null;

            return [
                'sse_id' => $sse->id, 'name' => $sse->enrollment->student->person->full_name,
                'status' => $s === null ? 'missing' : ($s->feedback_at ? 'reviewed' : ($s->is_late ? 'late' : 'submitted')),
                'submission' => $s ? $this->info($s) : null,
                'score' => isset($grades[$sse->id]) ? (float) $grades[$sse->id] : null,
            ];
        })->values();

        return [
            'counts' => ['total' => $rows->count(), 'submitted' => $rows->whereIn('status', ['submitted', 'late', 'reviewed'])->count(),
                'late' => $rows->filter(fn ($r) => $r['submission']['is_late'] ?? false)->count(), 'missing' => $rows->where('status', 'missing')->count(),
                'reviewed' => $rows->where('status', 'reviewed')->count()],
            'students' => $rows,
        ];
    }

    /** Retroalimenta (y opcionalmente califica) una entrega. La nota pasa a la planilla. */
    public function review(User $user, Submission $submission, ?string $feedback, ?float $score, bool $setScore): Submission
    {
        $submission->loadMissing(['assessment.offering.period', 'assessment.assessmentPeriod', 'sse.enrollment.student']);
        $assessment = $submission->assessment;
        $this->guard->assertManage($user, $assessment->offering);
        if ($setScore) {
            $this->gradebook->save($user, $assessment->offering, $assessment->assessmentPeriod, [['assessment_id' => $assessment->id, 'student_subject_enrollment_id' => $submission->student_subject_enrollment_id, 'score' => $score]]);
        } else {
            $this->gradebook->assertOpen($assessment->offering, $assessment->assessmentPeriod);
        }
        $submission->fill(['feedback' => $feedback !== null && trim($feedback) !== '' ? trim($feedback) : null, 'feedback_by' => $user->id, 'feedback_at' => now()])->save();
        $this->audit->log('submission.reviewed', $submission, [], ['assessment' => $assessment->title, 'scored' => $setScore]);
        $studentUser = User::active()->where('person_id', $submission->sse->enrollment->student->person_id)->value('id');
        if ($studentUser) {
            $this->notifications->safely(fn () => $this->notifications->notify($assessment->institution_id, [$studentUser], 'evaluation',
                "Entrega revisada: {$assessment->title}", 'El docente dejó retroalimentación sobre su entrega.', "/mis-actividades/{$assessment->id}",
                $submission->sse->enrollment->student_id, "submission-reviewed:{$submission->id}"));
        }

        return $submission;
    }

    /** Bandeja del docente: actividades con entregas o pruebas de sus asignaturas y cuántas esperan revisión. */
    public function teacherInbox(User $user): array
    {
        $teacher = $user->teacherProfile();
        if (! $teacher || ! $user->can('evaluation.manage')) {
            throw new AuthorizationException('La bandeja de entregas es para docentes.');
        }
        $academic = AcademicPeriod::currentFor($teacher->institution_id);
        $assessments = Assessment::with(['offering.subject', 'offering.group:id,code', 'assessmentPeriod', 'quiz.attempts', 'quiz.questions'])
            ->whereHas('offering', fn ($q) => $q->where('academic_period_id', $academic?->id)->whereHas('leadAssignment', fn ($l) => $l->where('teacher_id', $teacher->id)))
            ->where(fn ($q) => $q->where('accepts_submissions', true)->orWhereHas('quiz'))->get();
        $subs = Submission::whereIn('assessment_id', $assessments->pluck('id'))->get()->groupBy('assessment_id');
        $students = StudentSubjectEnrollment::where('status', 'active')->whereHas('enrollment', fn ($q) => $q->where('status', 'enrolled'))
            ->whereIn('subject_offering_id', $assessments->pluck('subject_offering_id')->unique())->groupBy('subject_offering_id')
            ->selectRaw('subject_offering_id, COUNT(*) n')->pluck('n', 'subject_offering_id');

        $rows = $assessments->map(function (Assessment $a) use ($subs, $students) {
            if ($a->quiz) {
                $done = $a->quiz->attempts->where('status', 'submitted');
                $pending = $done->filter(fn ($at) => $a->quiz->questions->contains(fn ($q) => $q->type === 'short' && ($at->points[$q->id]['auto'] ?? true)
                    && ($at->points[$q->id]['earned'] ?? 0) == 0 && trim((string) ($at->answers[$q->id] ?? '')) !== ''))->count();
                $count = $done->count();
            } else {
                $mine = $subs[$a->id] ?? collect();
                $count = $mine->count();
                $pending = $mine->whereNull('feedback_at')->count();
            }

            return ['id' => $a->id, 'offering_id' => $a->subject_offering_id, 'title' => $a->title, 'kind' => $a->quiz ? 'quiz' : 'submission',
                'subject' => $a->offering->subject->name, 'group' => $a->offering->group?->code, 'assessment_period' => $a->assessmentPeriod->name,
                'closed' => $a->assessmentPeriod->isClosed(), 'due' => $a->quiz?->closes_at?->toIso8601String() ?? $a->due_date?->toDateString(),
                'published' => $a->quiz ? $a->quiz->published_at !== null : null,
                'students' => (int) ($students[$a->subject_offering_id] ?? 0), 'received' => $count, 'pending_review' => $pending];
        });

        return ['activities' => $rows->sortBy(fn ($r) => [$r['closed'] ? 1 : 0, -$r['pending_review'], $r['due'] ?? '9999'])->values(),
            'counts' => ['pending_review' => $rows->sum('pending_review'), 'activities' => $rows->count()]];
    }

    public function info(Submission $s, bool $withBody = true): array
    {
        return [
            'id' => $s->id, 'body' => $withBody ? $s->body : null,
            'file' => $s->file_path ? ['name' => $s->file_name, 'size' => $s->file_size, 'mime' => $s->file_mime] : null,
            'submitted_at' => $s->submitted_at->toIso8601String(), 'is_late' => $s->is_late, 'versions' => $s->versions,
            'feedback' => $s->feedback, 'feedback_at' => $s->feedback_at?->toIso8601String(),
        ];
    }
}
