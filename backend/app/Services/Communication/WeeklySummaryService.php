<?php

namespace App\Services\Communication;

use App\Models\AcademicPeriod;
use App\Models\AnnouncementRecipient;
use App\Models\AssessmentPeriod;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\ClassSessionNote;
use App\Models\CoexistenceCitation;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\User;
use App\Services\Classes\ClassSessionService;
use App\Services\Students\StudentRecordService;
use App\Support\InstitutionContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Resumen semanal por hijo: en lugar de decenas de avisos sueltos, una sola vista con
 * asistencia, novedades, tareas, notas publicadas, citaciones, agenda y circulares pendientes.
 */
class WeeklySummaryService
{
    public function __construct(
        private readonly ClassSessionService $sessions,
        private readonly StudentRecordService $records,
        private readonly AnnouncementService $announcements,
    ) {}

    public function canView(User $user, Student $student): bool
    {
        if (! InstitutionContext::sameInstitution($user, $student->institution_id)) {
            return false;
        }
        if ($user->can('students.view')) {
            return true;
        }

        return $user->person_id !== null && ($student->person_id === $user->person_id
            || $student->guardians()->where('guardians.person_id', $user->person_id)->exists());
    }

    /** @return array<string, mixed> */
    public function build(User $user, Student $student, ?string $week): array
    {
        if (! $this->canView($user, $student)) {
            throw new AuthorizationException('No puede consultar el resumen de este estudiante.');
        }
        $student->loadMissing('person');
        $periodId = AcademicPeriod::currentFor($student->institution_id)?->id;
        $enrollment = Enrollment::with('group:id,code,name')->where('student_id', $student->id)->where('academic_period_id', $periodId)->where('status', 'enrolled')->first();
        $today = $this->sessions->today($student->institution_id);
        $currentWeek = $today->startOfWeek(CarbonImmutable::MONDAY);
        $offeringIds = $enrollment ? StudentSubjectEnrollment::where('enrollment_id', $enrollment->id)->pluck('subject_offering_id') : collect();

        // Sin semana indicada: la actual, o la última con clases si el año ya terminó.
        if ($week) {
            $start = CarbonImmutable::parse($week)->startOfWeek(CarbonImmutable::MONDAY);
        } else {
            $lastClass = ClassSession::whereIn('subject_offering_id', $offeringIds)->where('session_date', '<=', $today->toDateString())->max('session_date');
            $start = $lastClass && CarbonImmutable::parse($lastClass)->lt($currentWeek)
                ? CarbonImmutable::parse($lastClass)->startOfWeek(CarbonImmutable::MONDAY) : $currentWeek;
        }
        $end = $start->addDays(6);
        $from = $start->toDateString();
        $to = $end->toDateString();

        // Asistencia de la semana.
        $attendance = AttendanceRecord::query()->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->join('subject_offerings', 'subject_offerings.id', '=', 'class_sessions.subject_offering_id')
            ->join('subjects', 'subjects.id', '=', 'subject_offerings.subject_id')
            ->where('attendance_records.student_id', $student->id)->whereBetween('class_sessions.session_date', [$from, $to])
            ->orderBy('class_sessions.session_date')->orderBy('class_sessions.start_time')
            ->get(['attendance_records.status', 'class_sessions.session_date', 'class_sessions.start_time', 'subjects.name as subject']);
        $counts = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        foreach ($attendance as $a) {
            $counts[$a->status]++;
        }
        $incidents = $attendance->where('status', '!=', 'present')->map(fn ($a) => [
            'date' => substr((string) $a->session_date, 0, 10), 'subject' => $a->subject, 'status' => $a->status,
            'label' => AttendanceRecord::STATUSES[$a->status] ?? $a->status,
        ])->values();

        // Novedades de clase.
        $notes = ClassSessionNote::with('session.offering.subject:id,name')->where('student_id', $student->id)
            ->whereHas('session', fn ($s) => $s->whereBetween('session_date', [$from, $to]))->get()
            ->sortBy(fn ($n) => $n->session->session_date)->map(fn ($n) => [
                'date' => $n->session->session_date->toDateString(), 'subject' => $n->session->offering->subject->name,
                'label' => ClassSessionNote::TYPES[$n->type][0] ?? $n->type, 'tone' => ClassSessionNote::TYPES[$n->type][1] ?? 'neutral',
            ])->values();

        // Tareas: asignadas en la semana o con entrega en la semana o la siguiente.
        $homework = ClassSession::with('offering.subject:id,name')->whereIn('subject_offering_id', $offeringIds)->whereNotNull('homework')
            ->where(fn ($q) => $q->whereBetween('session_date', [$from, $to])->orWhereBetween('homework_due_on', [$from, $end->addDays(7)->toDateString()]))
            ->orderByRaw('coalesce(homework_due_on, session_date)')->get()->map(fn ($s) => [
                'subject' => $s->offering->subject->name, 'text' => $s->homework,
                'assigned_on' => $s->session_date->toDateString(), 'due_on' => $s->homework_due_on?->toDateString(),
            ])->values();

        // Notas: cortes cerrados (publicados) en la semana y corte en curso.
        $grades = ['published' => [], 'current' => null];
        if ($enrollment) {
            $cortes = AssessmentPeriod::where('academic_period_id', $periodId)->orderBy('sequence')->get();
            $publishedNow = $cortes->filter(fn ($c) => $c->closed_at && $c->closed_at->between($start->startOfDay(), $end->endOfDay()));
            if ($publishedNow->isNotEmpty()) {
                $data = $this->records->grades($user, $enrollment);
                foreach ($publishedNow as $c) {
                    $scores = collect($data['subjects'] ?? [])->where('status', 'active')
                        ->map(fn ($s) => collect($s['periods'])->firstWhere('assessment_period_id', $c->id)['score'] ?? null)->filter(fn ($v) => $v !== null);
                    $grades['published'][] = ['name' => $c->name, 'average' => $scores->isNotEmpty() ? round($scores->avg(), 1) : null, 'subjects' => $scores->count()];
                }
            }
            $open = $cortes->first(fn ($c) => ! $c->isClosed());
            if ($open) {
                $grades['current'] = ['name' => $open->name, 'ends_on' => $open->ends_on->toDateString()];
            }
        }

        // Citaciones próximas (sin el motivo: se consulta en la ficha).
        $citations = CoexistenceCitation::where('student_id', $student->id)->where('status', 'scheduled')
            ->where('scheduled_at', '>=', $from)->where('scheduled_at', '<=', $end->addDays(14)->endOfDay())->orderBy('scheduled_at')->get()
            ->map(fn ($c) => ['scheduled_at' => $c->scheduled_at->format('Y-m-d\TH:i'), 'place' => $c->place])->values();

        $events = collect($this->announcements->events($user, $from, $end->addDays(14)->toDateString()))->where('cancelled', false)->take(8)->values();

        $unread = AnnouncementRecipient::with('announcement:id,title,published_at,status')->where('user_id', $user->id)->whereNull('read_at')
            ->whereHas('announcement', fn ($a) => $a->where('status', 'published'))->get()
            ->sortByDesc(fn ($r) => $r->announcement->published_at)->take(5)->map(fn ($r) => ['id' => $r->announcement_id, 'title' => $r->announcement->title])->values();

        $total = array_sum($counts);

        return [
            'student' => ['id' => $student->id, 'name' => $student->person->full_name, 'first_name' => $student->person->first_name, 'group' => $enrollment?->group?->code],
            'week' => ['start' => $from, 'end' => $to, 'previous' => $start->subWeek()->toDateString(),
                'next' => $start->addWeek()->lte($currentWeek) ? $start->addWeek()->toDateString() : null, 'is_current' => $start->equalTo($currentWeek)],
            'attendance' => ['classes' => $total, ...$counts, 'rate' => $total ? round(($counts['present'] + $counts['late'] + $counts['excused']) / $total * 100) : null, 'incidents' => $incidents],
            'notes' => ['positive' => $notes->where('tone', 'positive')->count(), 'negative' => $notes->where('tone', 'negative')->count(), 'items' => $notes],
            'homework' => $homework,
            'grades' => $grades,
            'citations' => $citations,
            'events' => $events,
            'unread_announcements' => $unread,
        ];
    }
}
