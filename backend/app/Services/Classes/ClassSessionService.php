<?php

namespace App\Services\Classes;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicPeriod;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\ClassSessionNote;
use App\Models\Institution;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use App\Services\Grading\AssessmentService;
use App\Services\Grading\GradebookService;
use App\Services\Inclusion\PiarService;
use App\Services\Planning\LessonPlanService;
use App\Services\Students\StudentService;
use App\Support\InstitutionContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mis clases: la clase del horario convertida en sesión real.
 *
 *  - El docente titular registra asistencia, novedades, diario y tarea de sus clases:
 *    hoy o días anteriores mientras el corte de esa fecha siga abierto. Nunca fechas futuras.
 *  - Coordinación (attendance.correct) corrige una asistencia ya tomada, con motivo.
 *  - Toda escritura queda en la auditoría; la asistencia se guarda completa (idempotente),
 *    lo que permite reenviarla desde un dispositivo que estuvo sin conexión.
 */
class ClassSessionService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly GradebookService $gradebook,
        private readonly AssessmentService $assessments,
        private readonly StudentService $studentService,
        private readonly NotificationService $notifications,
        private readonly LessonPlanService $plans,
    ) {}

    public function today(int $institutionId): CarbonImmutable
    {
        $tz = Institution::whereKey($institutionId)->value('timezone') ?: config('app.timezone');

        return CarbonImmutable::now($tz)->startOfDay();
    }

    // ---------------------------------------------------------------- Mi día

    /** @return array<string, mixed> */
    public function myDay(User $user, ?string $date): array
    {
        $inst = InstitutionContext::idFor($user);
        $teacher = $user->teacherProfile();
        if (! $teacher || ! $user->can('attendance.create')) {
            throw new AuthorizationException('«Mi día» es la pantalla de los docentes con clases asignadas.');
        }
        $today = $this->today($inst);
        $day = $date ? CarbonImmutable::parse($date, $today->timezone)->startOfDay() : $today;

        $schedules = Schedule::query()->active()
            ->with(['classroom:id,code,name', 'offering.subject:id,code,name', 'offering.group:id,code,name,academic_level_id', 'offering.group.level:id,name', 'offering.period'])
            ->where('institution_id', $inst)
            ->whereHas('offering', fn ($o) => $o->where('status', 'active')
                ->whereHas('leadAssignment', fn ($a) => $a->where('teacher_id', $teacher->id)))
            ->get();

        $classes = $this->schedulesOn($schedules, $day)->values();
        $sessions = ClassSession::withCount([
            'attendance as absent_count' => fn ($q) => $q->where('status', 'absent'),
            'attendance as late_count' => fn ($q) => $q->where('status', 'late'),
            'notes',
        ])->whereIn('subject_offering_id', $classes->pluck('subject_offering_id'))->whereDate('session_date', $day)->get()
            ->keyBy(fn ($s) => $s->subject_offering_id.'|'.substr($s->start_time, 0, 5));
        $counts = $this->studentCounts($classes->pluck('subject_offering_id'));

        return [
            'date' => $day->toDateString(),
            'today' => $today->toDateString(),
            'is_today' => $day->equalTo($today),
            'teacher' => ['id' => $teacher->id, 'name' => $teacher->person?->full_name],
            'classes' => $classes->map(function (Schedule $s) use ($sessions, $counts, $day, $user) {
                $session = $sessions[$s->subject_offering_id.'|'.substr($s->start_time, 0, 5)] ?? null;

                return [
                    'schedule_id' => $s->id,
                    'start_time' => substr($s->start_time, 0, 5),
                    'end_time' => substr($s->end_time, 0, 5),
                    'classroom' => $s->classroom ? ['code' => $s->classroom->code, 'name' => $s->classroom->name] : null,
                    'offering' => $this->offeringInfo($s->offering),
                    'students_count' => (int) ($counts[$s->subject_offering_id] ?? 0),
                    'session' => $session ? [
                        'id' => $session->id,
                        'attendance_taken' => $session->attendanceTaken(),
                        'absent' => (int) $session->absent_count,
                        'late' => (int) $session->late_count,
                        'notes' => (int) $session->notes_count,
                        'has_homework' => filled($session->homework),
                        'topic' => $session->topic,
                    ] : null,
                    'can_record' => $this->recordBlocker($user, $s->offering, $day) === null,
                    'blocked_reason' => $this->recordBlocker($user, $s->offering, $day),
                ];
            }),
            'previous_class_date' => $this->nearestClassDate($schedules, $day, -1),
            'next_class_date' => $this->nearestClassDate($schedules, $day, 1, $today),
            'pending' => $this->pendingAttendance($schedules, $today, $user),
        ];
    }

    /** @param Collection<int, Schedule> $schedules */
    private function schedulesOn(Collection $schedules, CarbonImmutable $day): Collection
    {
        $d = $day->toDateString();

        return $schedules->filter(fn (Schedule $s) => $s->weekday === $day->dayOfWeekIso
            && $s->valid_from->toDateString() <= $d && $s->valid_to->toDateString() >= $d
            && $s->offering->period && $s->offering->period->starts_on->toDateString() <= $d && $s->offering->period->ends_on->toDateString() >= $d)
            ->sortBy('start_time');
    }

    /** Fecha más cercana (antes o después) en la que el docente tiene clases. */
    private function nearestClassDate(Collection $schedules, CarbonImmutable $from, int $step, ?CarbonImmutable $limit = null): ?string
    {
        $day = $from;
        for ($i = 0; $i < 400; $i++) {
            $day = $day->addDays($step);
            if ($limit && $step > 0 && $day->greaterThan($limit->addDays(30))) {
                return null;
            }
            if ($this->schedulesOn($schedules, $day)->isNotEmpty()) {
                return $day->toDateString();
            }
        }

        return null;
    }

    /**
     * Clases ya dictadas (en cortes abiertos) cuya asistencia no se ha tomado.
     *
     * @return list<array<string, mixed>>
     */
    private function pendingAttendance(Collection $schedules, CarbonImmutable $today, User $user): array
    {
        $pending = [];
        $day = $today;
        $classDays = 0;
        for ($i = 0; $i < 120 && $classDays < 10; $i++) {
            $classes = $this->schedulesOn($schedules, $day);
            if ($classes->isNotEmpty()) {
                $classDays++;
                $taken = ClassSession::whereIn('subject_offering_id', $classes->pluck('subject_offering_id'))->whereDate('session_date', $day)
                    ->whereNotNull('attendance_taken_at')->get()->map(fn ($s) => $s->subject_offering_id.'|'.substr($s->start_time, 0, 5))->all();
                foreach ($classes as $s) {
                    if (in_array($s->subject_offering_id.'|'.substr($s->start_time, 0, 5), $taken, true) || $this->recordBlocker($user, $s->offering, $day) !== null) {
                        continue;
                    }
                    $pending[] = ['date' => $day->toDateString(), 'schedule_id' => $s->id, 'start_time' => substr($s->start_time, 0, 5),
                        'subject' => $s->offering->subject->name, 'group' => $s->offering->group?->code];
                }
            }
            $day = $day->subDay();
        }

        return $pending;
    }

    // ---------------------------------------------------------------- Permisos

    /** Motivo por el que el usuario no puede registrar la clase de esa fecha, o null si puede. */
    public function recordBlocker(User $user, SubjectOffering $offering, CarbonImmutable $day): ?string
    {
        if (! $user->can('attendance.create') || ! InstitutionContext::sameInstitution($user, $offering->institution_id) || ! $this->gradebook->isLeadTeacher($user, $offering)) {
            return 'Solo el docente titular de la asignatura registra su clase.';
        }
        if ($day->greaterThan($this->today($offering->institution_id))) {
            return 'La clase aún no ha llegado: la asistencia se toma el día de la clase.';
        }
        $period = $offering->relationLoaded('period') ? $offering->period : AcademicPeriod::find($offering->academic_period_id);
        if ($period->isClosed()) {
            return 'El periodo académico está cerrado.';
        }
        $corte = $this->corteFor($offering, $day);
        if (! $corte) {
            return 'La fecha está fuera de los cortes del periodo.';
        }
        if ($corte->isClosed()) {
            return "El {$corte->name} está cerrado. Para cambiar la asistencia acuda a coordinación.";
        }

        return null;
    }

    public function canRecord(User $user, ClassSession $session): bool
    {
        return $this->recordBlocker($user, $session->offering, CarbonImmutable::parse($session->session_date->toDateString())) === null;
    }

    public function canCorrect(User $user, ClassSession $session): bool
    {
        return $user->can('attendance.correct') && InstitutionContext::sameInstitution($user, $session->institution_id);
    }

    public function assertCanView(User $user, ClassSession $session): void
    {
        $ok = InstitutionContext::sameInstitution($user, $session->institution_id)
            && ($user->can('attendance.view') || ($user->can('attendance.create') && $this->gradebook->isLeadTeacher($user, $session->offering)));
        if (! $ok) {
            throw new AuthorizationException('Solo puede consultar las clases de sus asignaturas.');
        }
    }

    private function assertCanRecord(User $user, ClassSession $session): void
    {
        $blocker = $this->recordBlocker($user, $session->offering, CarbonImmutable::parse($session->session_date->toDateString()));
        if ($blocker !== null) {
            throw new AuthorizationException($blocker);
        }
    }

    public function corteFor(SubjectOffering $offering, CarbonImmutable $day): ?AssessmentPeriod
    {
        return AssessmentPeriod::where('academic_period_id', $offering->academic_period_id)
            ->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day)->orderBy('sequence')->first();
    }

    // ---------------------------------------------------------------- Sesión

    /** Abre (o devuelve) la sesión de una clase del horario en una fecha. */
    public function open(User $user, Schedule $schedule, string $date): ClassSession
    {
        $schedule->loadMissing(['offering.period', 'offering.leadAssignment']);
        $offering = $schedule->offering;
        if (! InstitutionContext::sameInstitution($user, $schedule->institution_id)) {
            throw new AuthorizationException('La clase no pertenece a su institución.');
        }
        $day = CarbonImmutable::parse($date)->startOfDay();
        $d = $day->toDateString();
        if ($schedule->status !== 'active' || $offering->status !== 'active' || $schedule->weekday !== $day->dayOfWeekIso
            || $schedule->valid_from->toDateString() > $d || $schedule->valid_to->toDateString() < $d) {
            throw new BusinessRuleException('Esa clase no está en el horario de la fecha indicada.', 'not_scheduled');
        }
        $existing = $this->findSession($offering->id, $d, $schedule->start_time);
        if ($existing) {
            $this->assertCanView($user, $existing);

            return $existing;
        }
        $blocker = $this->recordBlocker($user, $offering, $day);
        if ($blocker !== null) {
            throw new AuthorizationException($blocker);
        }

        return DB::transaction(function () use ($user, $schedule, $offering, $d) {
            SubjectOffering::whereKey($offering->id)->lockForUpdate()->first();
            if ($existing = $this->findSession($offering->id, $d, $schedule->start_time)) {
                return $existing;
            }

            return ClassSession::create([
                'institution_id' => $offering->institution_id, 'subject_offering_id' => $offering->id, 'schedule_id' => $schedule->id,
                'teacher_id' => $offering->leadAssignment?->teacher_id, 'session_date' => $d,
                'start_time' => $schedule->start_time, 'end_time' => $schedule->end_time, 'created_by' => $user->id,
            ]);
        });
    }

    private function findSession(int $offeringId, string $date, string $start): ?ClassSession
    {
        return ClassSession::where('subject_offering_id', $offeringId)->whereDate('session_date', $date)->where('start_time', $start)->first();
    }

    /** @return array<string, mixed> */
    public function detail(User $user, ClassSession $session): array
    {
        $session->loadMissing(['offering.subject', 'offering.group.level', 'offering.period', 'offering.leadAssignment.teacher.person', 'schedule.classroom', 'assessment']);
        $this->assertCanView($user, $session);
        $day = CarbonImmutable::parse($session->session_date->toDateString());
        $records = $session->attendance()->get()->keyBy('student_subject_enrollment_id');
        $notes = $session->notes()->with(['author:id,name', 'coexistenceCase:id,class_session_note_id,code'])->orderBy('id')->get()->groupBy('student_id');
        $roster = $this->roster($session, $records);
        $corte = $this->corteFor($session->offering, $day);
        $canRecord = $this->canRecord($user, $session);

        return [
            'id' => $session->id,
            'date' => $session->session_date->toDateString(),
            'start_time' => substr($session->start_time, 0, 5),
            'end_time' => substr($session->end_time, 0, 5),
            'classroom' => $session->schedule?->classroom ? ['code' => $session->schedule->classroom->code, 'name' => $session->schedule->classroom->name] : null,
            'offering' => $this->offeringInfo($session->offering),
            'corte' => $corte ? ['id' => $corte->id, 'name' => $corte->name, 'status' => $corte->status] : null,
            'attendance_taken_at' => $session->attendance_taken_at?->toIso8601String(),
            'topic' => $session->topic,
            'diary' => $session->diary,
            'homework' => $session->homework,
            'homework_due_on' => $session->homework_due_on?->toDateString(),
            'planned_units' => $this->plans->unitsOn($session->subject_offering_id, $session->session_date->toDateString())
                ->map(fn ($u) => ['id' => $u->id, 'title' => $u->title, 'topics' => $u->topics])->values(),
            'assessment' => $session->assessment ? ['id' => $session->assessment->id, 'title' => $session->assessment->title,
                'weight' => (float) $session->assessment->weight, 'deleted' => $session->assessment->trashed()] : null,
            'students' => $roster->map(fn ($r) => [
                ...$r,
                'notes' => ($notes[$r['student']['id']] ?? collect())->map(fn (ClassSessionNote $n) => $this->noteJson($user, $n, $canRecord))->values(),
            ])->values(),
            'note_types' => collect(ClassSessionNote::TYPES)->map(fn ($t, $k) => ['value' => $k, 'label' => $t[0], 'tone' => $t[1]])->values(),
            'can_record' => $canRecord,
            'blocked_reason' => $canRecord ? null : $this->recordBlocker($user, $session->offering, $day),
            'can_correct' => ! $canRecord && $this->canCorrect($user, $session) && $session->attendanceTaken(),
            'can_create_assessment' => $canRecord && $session->assessment_id === null && $corte?->isClosed() === false,
            'assessment_weight_available' => $corte ? round(max(0, 100 - (float) Assessment::where('subject_offering_id', $session->subject_offering_id)
                ->where('assessment_period_id', $corte->id)->sum('weight')), 2) : null,
        ];
    }

    /**
     * Estudiantes de la clase: los inscritos hoy en la asignatura y, para sesiones pasadas,
     * quienes ya tienen asistencia registrada (aunque luego se hayan retirado).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function roster(ClassSession $session, Collection $records): Collection
    {
        $current = $this->gradebook->students($session->offering);
        $extraIds = $records->keys()->diff($current->pluck('id'));
        $extra = $extraIds->isEmpty() ? collect() : StudentSubjectEnrollment::with('enrollment.student.person')->whereIn('id', $extraIds)->get();

        $piar = PiarService::studentsWithPiar($session->offering->academic_period_id);

        return $current->concat($extra)->map(function (StudentSubjectEnrollment $sse) use ($records, $current, $piar) {
            $st = $sse->enrollment->student;
            $p = $st->person;
            $rec = $records[$sse->id] ?? null;

            return [
                'sse_id' => $sse->id,
                'student' => ['id' => $st->id, 'code' => $st->student_code,
                    'name' => trim($p->last_name.' '.$p->second_last_name).', '.trim($p->first_name.' '.$p->middle_name),
                    'short_name' => trim($p->first_name.' '.$p->last_name), 'piar' => isset($piar[$st->id])],
                'status' => $rec?->status ?? 'present',
                'recorded' => $rec !== null,
                'note' => $rec?->note,
                'withdrawn' => ! $current->contains('id', $sse->id),
            ];
        });
    }

    // ---------------------------------------------------------------- Asistencia

    /**
     * Guarda la asistencia completa de la sesión. Quien no venga en la lista queda presente.
     *
     * @param  list<array{sse_id: int, status: string, note?: string|null}>  $items
     */
    public function saveAttendance(User $user, ClassSession $session, array $items, ?string $reason): array
    {
        $session->loadMissing(['offering.period', 'offering.subject', 'offering.group']);
        $correcting = false;
        if (! $this->canRecord($user, $session)) {
            if (! $this->canCorrect($user, $session) || ! $session->attendanceTaken()) {
                $this->assertCanRecord($user, $session);
            }
            $correcting = true;
            if (blank($reason) || mb_strlen(trim($reason)) < 10) {
                throw ValidationException::withMessages(['reason' => ['Escriba el motivo de la corrección (mínimo 10 caracteres).']]);
            }
        }

        $records = $session->attendance()->get()->keyBy('student_subject_enrollment_id');
        $roster = $this->roster($session, $records)->keyBy('sse_id');
        $errors = [];
        foreach ($items as $i => $item) {
            if (! $roster->has((int) $item['sse_id'])) {
                $errors["records.$i.sse_id"] = ['El estudiante no pertenece a esta clase.'];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $given = collect($items)->keyBy(fn ($i) => (int) $i['sse_id']);

        $absenceChanged = [];
        $result = DB::transaction(function () use ($user, $session, $roster, $given, $records, $correcting, $reason, &$absenceChanged) {
            $changes = [];
            foreach ($roster as $sseId => $row) {
                if ($row['withdrawn'] && ! $given->has($sseId)) {
                    continue;
                }
                $status = $given[$sseId]['status'] ?? 'present';
                $note = isset($given[$sseId]['note']) ? (trim((string) $given[$sseId]['note']) ?: null) : ($records[$sseId]->note ?? null);
                $rec = $records[$sseId] ?? new AttendanceRecord(['class_session_id' => $session->id, 'student_subject_enrollment_id' => $sseId, 'student_id' => $row['student']['id']]);
                $old = $rec->exists ? $rec->status : null;
                if ($rec->exists && $old === $status && $rec->note === $note) {
                    continue;
                }
                $rec->fill(['status' => $status, 'note' => $note, 'recorded_by' => $user->id])->save();
                if ($old !== $status && ($old === 'absent' || $status === 'absent')) {
                    $absenceChanged[] = $row['student']['id'];
                }
                if ($session->attendanceTaken() && $old !== $status) {
                    $changes[] = ['student' => $row['student']['code'], 'from' => $old ?? 'present', 'to' => $status];
                }
            }
            $first = ! $session->attendanceTaken();
            if ($first) {
                $session->forceFill(['attendance_taken_at' => now(), 'attendance_taken_by' => $user->id])->save();
            }
            $summary = $this->counts($session);
            $context = ['subject' => $session->offering->subject->code, 'group' => $session->offering->group?->code,
                'date' => $session->session_date->toDateString(), ...$summary];
            if ($first) {
                $this->audit->log('attendance.taken', $session, [], $context);
            } elseif ($changes) {
                $this->audit->log($correcting ? 'attendance.corrected' : 'attendance.updated', $session, [], [...$context, 'changes' => $changes, 'reason' => $correcting ? trim($reason) : null]);
            }

            return ['changed' => count($changes), 'first_time' => $first, 'summary' => $summary];
        });

        // Aviso a la familia: un solo aviso por estudiante y día con todas sus inasistencias.
        foreach (Student::whereIn('id', $absenceChanged)->get() as $student) {
            $this->notifications->safely(fn () => $this->notifications->refreshAbsences($student, $session->session_date->toDateString()));
        }

        return $result;
    }

    /** @return array{present: int, absent: int, late: int, excused: int} */
    public function counts(ClassSession $session): array
    {
        $c = AttendanceRecord::where('class_session_id', $session->id)->groupBy('status')->selectRaw('status, COUNT(*) n')->pluck('n', 'status');

        return ['present' => (int) ($c['present'] ?? 0), 'absent' => (int) ($c['absent'] ?? 0), 'late' => (int) ($c['late'] ?? 0), 'excused' => (int) ($c['excused'] ?? 0)];
    }

    // ---------------------------------------------------------------- Diario y tarea

    /** @param array<string, mixed> $data */
    public function saveJournal(User $user, ClassSession $session, array $data): ClassSession
    {
        $session->loadMissing(['offering.period', 'offering.subject']);
        $this->assertCanRecord($user, $session);

        return DB::transaction(function () use ($user, $session, $data) {
            $fields = ['topic', 'diary', 'homework', 'homework_due_on'];
            $old = collect($session->only($fields))->map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v)->all();
            $session->fill(collect($data)->only($fields)->map(fn ($v) => is_string($v) ? (trim($v) ?: null) : $v)->all());
            if (! empty($data['create_assessment']) && $session->assessment_id === null) {
                if (blank($session->homework)) {
                    throw ValidationException::withMessages(['homework' => ['Describa la tarea para crear la actividad en la planilla.']]);
                }
                $corte = $this->corteFor($session->offering, CarbonImmutable::parse($session->session_date->toDateString()));
                $assessment = $this->assessments->create($user, $session->offering, $corte, [
                    'title' => mb_strimwidth($data['assessment_title'] ?? ('Tarea '.$session->session_date->format('d/m').': '.$session->homework), 0, 150, '…'),
                    'category' => 'hacer', 'weight' => (float) $data['assessment_weight'],
                    'due_date' => $session->homework_due_on?->toDateString() ?? $session->session_date->toDateString(),
                ]);
                $session->assessment_id = $assessment->id;
            }
            $changed = array_keys(array_diff_assoc(array_map('strval', collect($session->only($fields))->map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v)->all()), array_map('strval', $old)));
            $session->save();
            if ($changed || $session->wasChanged('assessment_id')) {
                $this->audit->log('class_session.journal_saved', $session, [], ['fields' => $changed, 'assessment_id' => $session->assessment_id]);
            }

            return $session;
        });
    }

    // ---------------------------------------------------------------- Novedades

    /** @param array<string, mixed> $data */
    public function addNote(User $user, ClassSession $session, array $data): ClassSessionNote
    {
        $session->loadMissing(['offering.period', 'offering.subject']);
        if (! empty($data['client_uuid']) && ($dup = ClassSessionNote::where('client_uuid', $data['client_uuid'])->first())) {
            if ($dup->class_session_id !== $session->id) {
                throw new BusinessRuleException('El identificador de la novedad ya fue usado en otra clase.', 'duplicate_uuid');
            }

            return $dup;
        }
        $this->assertCanRecord($user, $session);
        $records = $session->attendance()->get()->keyBy('student_subject_enrollment_id');
        if (! $this->roster($session, $records)->contains(fn ($r) => $r['student']['id'] === (int) $data['student_id'])) {
            throw ValidationException::withMessages(['student_id' => ['El estudiante no pertenece a esta clase.']]);
        }
        $student = Student::findOrFail($data['student_id']);

        return DB::transaction(function () use ($user, $session, $data, $student) {
            $note = ClassSessionNote::create([
                'institution_id' => $session->institution_id, 'class_session_id' => $session->id, 'student_id' => $student->id,
                'type' => $data['type'], 'description' => isset($data['description']) ? (trim($data['description']) ?: null) : null,
                'client_uuid' => $data['client_uuid'] ?? null, 'recorded_by' => $user->id,
            ]);
            if (! empty($data['to_observer'])) {
                if (! Gate::forUser($user)->allows('createObservation', $student)) {
                    throw new AuthorizationException('No puede registrar anotaciones en el observador de este estudiante.');
                }
                [$label, , $obsType] = ClassSessionNote::TYPES[$note->type];
                $obs = $this->studentService->addObservation($user, $student, [
                    'type' => $obsType, 'observed_on' => $session->session_date->toDateString(),
                    'description' => trim("{$label} en {$session->offering->subject->name}.".($note->description ? ' '.$note->description : '')),
                    'is_confidential' => false,
                ], $session->offering->academic_period_id);
                $note->forceFill(['student_observation_id' => $obs->id])->save();
            }
            $this->audit->log('class_session.note_added', $note, [], ['student' => $student->student_code, 'type' => $note->type,
                'subject' => $session->offering->subject->code, 'date' => $session->session_date->toDateString(), 'to_observer' => $note->student_observation_id !== null]);

            return $note;
        });
    }

    public function deleteNote(User $user, ClassSessionNote $note): void
    {
        $note->loadMissing('session.offering.period');
        $this->assertCanRecord($user, $note->session);
        if ($note->recorded_by !== $user->id) {
            throw new AuthorizationException('Solo quien registró la novedad puede borrarla.');
        }
        $note->delete();
        $this->audit->log('class_session.note_deleted', $note, ['type' => $note->type, 'student_id' => $note->student_id], []);
    }

    /** @return array<string, mixed> */
    public function noteJson(User $user, ClassSessionNote $n, bool $canRecord): array
    {
        return [
            'id' => $n->id, 'type' => $n->type, 'label' => $n->label(), 'tone' => ClassSessionNote::TYPES[$n->type][1] ?? 'neutral',
            'description' => $n->description, 'in_observer' => $n->student_observation_id !== null,
            'author' => $n->author?->name, 'created_at' => $n->created_at->toIso8601String(),
            'can_delete' => $canRecord && $n->recorded_by === $user->id && ! ($n->relationLoaded('coexistenceCase') && $n->coexistenceCase),
            'case' => $n->relationLoaded('coexistenceCase') && $n->coexistenceCase ? ['id' => $n->coexistenceCase->id, 'code' => $n->coexistenceCase->code] : null,
        ];
    }

    // ---------------------------------------------------------------- Coordinación

    /** Todas las clases del día en la institución, con el estado de su asistencia. */
    public function overview(User $user, ?string $date): array
    {
        if (! $user->can('attendance.view')) {
            throw new AuthorizationException('No tiene permiso para consultar la asistencia institucional.');
        }
        $inst = InstitutionContext::idFor($user);
        $today = $this->today($inst);
        $day = $date ? CarbonImmutable::parse($date)->startOfDay() : $today;
        $schedules = Schedule::query()->active()->where('institution_id', $inst)
            ->with(['offering.subject:id,code,name', 'offering.group:id,code,name,academic_level_id', 'offering.group.level:id,name', 'offering.period', 'offering.leadAssignment.teacher.person'])
            ->whereHas('offering', fn ($o) => $o->where('status', 'active')->whereNotNull('academic_group_id'))
            ->get();
        $classes = $this->schedulesOn($schedules, $day)->sortBy(fn ($s) => [$s->start_time, strlen($s->offering->group->code), $s->offering->group->code])->values();
        $sessions = ClassSession::whereIn('subject_offering_id', $classes->pluck('subject_offering_id'))->whereDate('session_date', $day)->get()
            ->keyBy(fn ($s) => $s->subject_offering_id.'|'.substr($s->start_time, 0, 5));
        $countsBySession = AttendanceRecord::whereIn('class_session_id', $sessions->pluck('id'))->groupBy('class_session_id', 'status')
            ->selectRaw('class_session_id, status, COUNT(*) n')->get()->groupBy('class_session_id');
        $past = $day->lessThanOrEqualTo($today);

        $rows = $classes->map(function (Schedule $s) use ($sessions, $countsBySession) {
            $session = $sessions[$s->subject_offering_id.'|'.substr($s->start_time, 0, 5)] ?? null;
            $c = $session ? ($countsBySession[$session->id] ?? collect())->pluck('n', 'status') : collect();

            return [
                'schedule_id' => $s->id,
                'start_time' => substr($s->start_time, 0, 5), 'end_time' => substr($s->end_time, 0, 5),
                'offering' => $this->offeringInfo($s->offering),
                'session_id' => $session?->id,
                'attendance_taken' => (bool) $session?->attendanceTaken(),
                'absent' => (int) ($c['absent'] ?? 0), 'late' => (int) ($c['late'] ?? 0), 'excused' => (int) ($c['excused'] ?? 0),
            ];
        });

        return [
            'date' => $day->toDateString(),
            'today' => $today->toDateString(),
            'is_past_or_today' => $past,
            'totals' => [
                'classes' => $rows->count(),
                'taken' => $rows->where('attendance_taken', true)->count(),
                'absent' => $rows->sum('absent'), 'late' => $rows->sum('late'),
            ],
            'classes' => $rows->values(),
            'previous_class_date' => $this->nearestClassDate($schedules, $day, -1),
            'next_class_date' => $this->nearestClassDate($schedules, $day, 1, $today),
        ];
    }

    // ---------------------------------------------------------------- Ficha del estudiante

    /** Resumen de asistencia y novedades del estudiante en un periodo académico. */
    public function studentSummary(Student $student, int $academicPeriodId): array
    {
        $records = AttendanceRecord::query()
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->join('subject_offerings', 'subject_offerings.id', '=', 'class_sessions.subject_offering_id')
            ->join('subjects', 'subjects.id', '=', 'subject_offerings.subject_id')
            ->where('attendance_records.student_id', $student->id)
            ->where('subject_offerings.academic_period_id', $academicPeriodId)
            ->select('attendance_records.status', 'attendance_records.note', 'class_sessions.session_date', 'class_sessions.start_time',
                'subjects.id as subject_id', 'subjects.name as subject_name')
            ->orderByDesc('class_sessions.session_date')->orderByDesc('class_sessions.start_time')
            ->get();

        $bySubject = $records->groupBy('subject_id')->map(function ($rows) {
            $n = $rows->count();
            $absent = $rows->where('status', 'absent')->count();

            return [
                'subject' => $rows->first()->subject_name,
                'sessions' => $n,
                'absent' => $absent,
                'late' => $rows->where('status', 'late')->count(),
                'excused' => $rows->where('status', 'excused')->count(),
                'attendance_rate' => $n ? round(100 * ($n - $absent) / $n, 1) : null,
            ];
        })->sortBy(fn ($r) => Str::ascii(mb_strtolower($r['subject'])))->values();

        $notes = ClassSessionNote::with(['session.offering.subject:id,name', 'author:id,name'])
            ->where('student_id', $student->id)
            ->whereHas('session.offering', fn ($o) => $o->where('academic_period_id', $academicPeriodId))
            ->latest('id')->limit(100)->get();

        $total = $records->count();
        $absent = $records->where('status', 'absent')->count();

        return [
            'totals' => [
                'sessions' => $total, 'absent' => $absent,
                'late' => $records->where('status', 'late')->count(), 'excused' => $records->where('status', 'excused')->count(),
                'attendance_rate' => $total ? round(100 * ($total - $absent) / $total, 1) : null,
            ],
            'by_subject' => $bySubject,
            'events' => $records->where('status', '!=', 'present')->take(100)->map(fn ($r) => [
                'date' => substr((string) $r->session_date, 0, 10), 'time' => substr($r->start_time, 0, 5),
                'subject' => $r->subject_name, 'status' => $r->status, 'label' => AttendanceRecord::STATUSES[$r->status] ?? $r->status, 'note' => $r->note,
            ])->values(),
            'notes' => $notes->map(fn (ClassSessionNote $n) => [
                'id' => $n->id, 'date' => $n->session->session_date->toDateString(), 'subject' => $n->session->offering->subject->name,
                'type' => $n->type, 'label' => $n->label(), 'tone' => ClassSessionNote::TYPES[$n->type][1] ?? 'neutral',
                'description' => $n->description, 'author' => $n->author?->name,
            ])->values(),
        ];
    }

    // ---------------------------------------------------------------- Apoyo

    private function offeringInfo(SubjectOffering $o): array
    {
        return [
            'id' => $o->id,
            'subject' => ['id' => $o->subject->id, 'code' => $o->subject->code, 'name' => $o->subject->name],
            'group' => $o->group ? ['id' => $o->group->id, 'code' => $o->group->code, 'name' => $o->group->name, 'level' => $o->group->level?->name] : null,
            'teacher' => $o->relationLoaded('leadAssignment') && $o->leadAssignment?->teacher ? $o->leadAssignment->teacher->person?->full_name : null,
        ];
    }

    /** @return Collection<int, int> estudiantes activos por oferta */
    private function studentCounts(Collection $offeringIds): Collection
    {
        return StudentSubjectEnrollment::whereIn('subject_offering_id', $offeringIds->unique())->where('status', 'active')
            ->whereHas('enrollment', fn ($q) => $q->where('status', 'enrolled'))
            ->groupBy('subject_offering_id')->selectRaw('subject_offering_id, COUNT(*) n')->pluck('n', 'subject_offering_id');
    }
}
