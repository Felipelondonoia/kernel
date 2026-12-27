<?php

namespace App\Services\Evaluation;

use App\Models\AcademicPeriod;
use App\Models\Assessment;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\QuizAttempt;
use App\Models\StudentSubjectEnrollment;
use App\Models\Submission;
use App\Models\User;
use App\Services\Inclusion\PiarService;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * «Mis actividades» del estudiante: entregas y pruebas en línea de sus asignaturas. La nota de una actividad
 * se muestra cuando el corte está cerrado (publicado) o, en las pruebas que lo permiten, al enviarlas.
 */
class StudentWorkService
{
    public function __construct(
        private readonly EvaluationGuard $guard,
        private readonly SubmissionService $submissions,
        private readonly QuizService $quizzes,
    ) {}

    public function activities(User $user): array
    {
        $student = $this->guard->studentOf($user) ?? throw new AuthorizationException('Esta sección es para estudiantes.');
        $academic = AcademicPeriod::currentFor($student->institution_id);
        $sses = StudentSubjectEnrollment::where('status', 'active')
            ->whereHas('enrollment', fn ($q) => $q->where('student_id', $student->id)->where('status', 'enrolled')->where('academic_period_id', $academic?->id))
            ->get()->keyBy('subject_offering_id');
        $assessments = Assessment::with(['offering.subject', 'offering.leadAssignment.teacher.person', 'assessmentPeriod', 'quiz' => fn ($q) => $q->withCount('questions')])
            ->whereIn('subject_offering_id', $sses->keys())
            ->where(fn ($q) => $q->where('accepts_submissions', true)->orWhereHas('quiz', fn ($z) => $z->whereNotNull('published_at')))
            ->get();
        $sseIds = $sses->pluck('id');
        $subs = Submission::whereIn('assessment_id', $assessments->pluck('id'))->whereIn('student_subject_enrollment_id', $sseIds)->get()->keyBy('assessment_id');
        $attempts = QuizAttempt::whereIn('quiz_id', $assessments->pluck('quiz.id')->filter())->whereIn('student_subject_enrollment_id', $sseIds)->get()->keyBy('quiz_id');
        $grades = Grade::whereIn('assessment_id', $assessments->pluck('id'))->whereIn('student_subject_enrollment_id', $sseIds)->pluck('score', 'assessment_id');
        $today = $this->guard->today();
        $acc = PiarService::accommodationsFor($student->id);

        $rows = $assessments->map(function (Assessment $a) use ($subs, $attempts, $grades, $today, $acc) {
            $closed = $a->assessmentPeriod->isClosed();
            if ($a->quiz) {
                $at = $attempts[$a->quiz->id] ?? null;
                if ($at && $at->status === 'in_progress' && $at->deadline_at && now()->greaterThan($at->deadline_at->copy()->addSeconds(QuizService::GRACE))) {
                    $at = $this->quizzes->finalize($at);
                }
                $status = $at ? $at->status : ($a->quiz->isOpenAt(now()) && ! $closed ? 'available' : ($a->quiz->opens_at && $a->quiz->opens_at > now() && ! $closed ? 'upcoming' : 'closed'));
                $score = $at?->status === 'submitted' && ($closed || $a->quiz->show_results) ? $at->score : null;
                $due = $a->quiz->closes_at?->toIso8601String();
            } else {
                $s = $subs[$a->id] ?? null;
                $due = PiarService::dueFor($a->due_date, $acc);
                $status = $s ? ($s->feedback_at ? 'reviewed' : 'submitted') : ($closed ? 'closed' : ($due && $today > $due ? 'overdue' : 'pending'));
                $score = $closed && isset($grades[$a->id]) ? (float) $grades[$a->id] : null;
            }

            return [
                'id' => $a->id, 'title' => $a->title, 'kind' => $a->quiz ? 'quiz' : 'submission', 'status' => $status,
                'subject' => $a->offering->subject->name, 'teacher' => $a->offering->leadAssignment?->teacher->person->full_name,
                'assessment_period' => $a->assessmentPeriod->name, 'closed' => $closed, 'due' => $due, 'weight' => (float) $a->weight,
                'late' => ($subs[$a->id] ?? null)?->is_late ?? false, 'score' => $score,
                'questions' => $a->quiz?->questions_count, 'time_limit_minutes' => $a->quiz?->time_limit_minutes,
                'extra_minutes' => $a->quiz?->time_limit_minutes && $acc ? (int) round($a->quiz->time_limit_minutes * $acc['extra_time_pct'] / 100) : 0,
            ];
        });
        $todo = ['available', 'in_progress', 'pending', 'overdue'];

        return [
            'student' => ['id' => $student->id, 'name' => $student->person->full_name],
            'counts' => ['todo' => $rows->whereIn('status', $todo)->count(), 'done' => $rows->whereIn('status', ['submitted', 'reviewed'])->count()],
            'activities' => $rows->sortBy(fn ($r) => [in_array($r['status'], $todo, true) ? 0 : 1, $r['due'] ?? '9999', $r['subject']])->values(),
        ];
    }

    public function activity(User $user, Assessment $assessment): array
    {
        $assessment->loadMissing(['offering.subject', 'offering.leadAssignment.teacher.person', 'assessmentPeriod', 'quiz']);
        $sse = $this->guard->studentSse($user, $assessment);
        $base = [
            'id' => $assessment->id, 'title' => $assessment->title, 'description' => $assessment->description,
            'subject' => $assessment->offering->subject->name, 'teacher' => $assessment->offering->leadAssignment?->teacher->person->full_name,
            'assessment_period' => $assessment->assessmentPeriod->name, 'closed' => $assessment->assessmentPeriod->isClosed(),
            'due_date' => PiarService::dueFor($assessment->due_date, $acc = PiarService::accommodationsFor((int) Enrollment::whereKey($sse->enrollment_id)->value('student_id'))),
            'weight' => (float) $assessment->weight,
            'accommodations' => $acc ? ['read_aloud' => (bool) $acc['read_aloud'], 'large_text' => (bool) $acc['large_text'], 'extra_time_pct' => (int) $acc['extra_time_pct'], 'extra_days' => (int) $acc['extra_days']] : null,
        ];
        if ($assessment->quiz?->published_at) {
            return [...$base, 'kind' => 'quiz', ...$this->quizzes->forStudent($user, $assessment)];
        }
        if (! $assessment->accepts_submissions) {
            throw new AuthorizationException('Esta actividad no se entrega en la plataforma.');
        }
        $s = Submission::where('assessment_id', $assessment->id)->where('student_subject_enrollment_id', $sse->id)->first();
        $score = $base['closed'] ? Grade::where('assessment_id', $assessment->id)->where('student_subject_enrollment_id', $sse->id)->value('score') : null;

        return [...$base, 'kind' => 'submission', 'submission' => $s ? $this->submissions->info($s) : null, 'score' => $score !== null ? (float) $score : null,
            'accept' => SubmissionService::MIMES, 'max_kb' => SubmissionService::MAX_KB,
            'can_submit' => ! $base['closed'] && ! $s?->feedback_at];
    }
}
