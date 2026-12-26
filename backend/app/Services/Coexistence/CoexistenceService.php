<?php

namespace App\Services\Coexistence;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicPeriod;
use App\Models\ClassSessionNote;
use App\Models\CoexistenceCase;
use App\Models\CoexistenceCaseAction;
use App\Models\CoexistenceCaseStep;
use App\Models\CoexistenceCitation;
use App\Models\CoexistenceCommitment;
use App\Models\CoexistenceReferral;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use App\Support\CoexistenceProtocol;
use App\Support\InstitutionContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Convivencia escolar: un solo flujo de caso con la ruta de atención de la Ley 1620.
 *
 * Niveles de acceso a un caso:
 *  - full: coexistence.view (coordinación, orientación, rectoría). Ve todo salvo la respuesta de orientación,
 *    reservada a coexistence.referrals.
 *  - reporter: quien reportó el caso (coexistence.view_own): título, tipo, estado y avance de la ruta.
 *  - family: el acudiente de un estudiante involucrado: tipo, estado, y las citaciones y compromisos de su hijo.
 */
class CoexistenceService
{
    public function __construct(private readonly AuditLogger $audit, private readonly NotificationService $notifications) {}

    public function today(int $institutionId): CarbonImmutable
    {
        $tz = Institution::whereKey($institutionId)->value('timezone') ?: config('app.timezone');

        return CarbonImmutable::now($tz)->startOfDay();
    }

    /** Suma días hábiles (lunes a viernes). */
    public static function addBusinessDays(CarbonImmutable $from, int $days): CarbonImmutable
    {
        $d = $from;
        while ($d->isWeekend()) {
            $d = $d->addDay();
        }
        for ($i = 0; $i < $days; $i++) {
            $d = $d->addDay();
            while ($d->isWeekend()) {
                $d = $d->addDay();
            }
        }

        return $d;
    }

    // ---------------------------------------------------------------- Acceso

    public function access(User $user, CoexistenceCase $case): ?string
    {
        if (! InstitutionContext::sameInstitution($user, $case->institution_id)) {
            return null;
        }
        if ($user->can('coexistence.view')) {
            return 'full';
        }
        if (! $user->can('coexistence.view_own')) {
            return null;
        }
        if ($case->reported_by === $user->id) {
            return 'reporter';
        }

        return $this->familyStudentIds($user, $case) !== [] ? 'family' : null;
    }

    /** @return list<int> estudiantes del caso de los que el usuario es acudiente */
    public function familyStudentIds(User $user, CoexistenceCase $case): array
    {
        if (! $user->person_id) {
            return [];
        }

        return $case->students()->whereHas('guardians', fn ($g) => $g->where('guardians.person_id', $user->person_id))->pluck('students.id')->all();
    }

    public function assertAccess(User $user, CoexistenceCase $case): string
    {
        return $this->access($user, $case) ?? throw new AuthorizationException('No tiene acceso a este caso de convivencia.');
    }

    public function canManage(User $user, CoexistenceCase $case): bool
    {
        return $user->can('coexistence.manage') && InstitutionContext::sameInstitution($user, $case->institution_id);
    }

    public function assertManage(User $user, CoexistenceCase $case, bool $allowClosed = false): void
    {
        if (! $this->canManage($user, $case)) {
            throw new AuthorizationException('Solo coordinación u orientación gestionan los casos de convivencia.');
        }
        if (! $allowClosed && $case->isClosed()) {
            throw new BusinessRuleException('El caso está cerrado. Reábralo para registrar nuevas actuaciones.', 'case_closed');
        }
    }

    /** Casos visibles para el usuario. */
    public function visibleQuery(User $user): Builder
    {
        $inst = InstitutionContext::idFor($user);
        $q = CoexistenceCase::query()->where('institution_id', $inst);
        if ($user->can('coexistence.view')) {
            return $q;
        }
        if (! $user->can('coexistence.view_own')) {
            throw new AuthorizationException('No tiene permiso para consultar casos de convivencia.');
        }

        return $q->where(fn ($w) => $w->where('reported_by', $user->id)
            ->orWhereHas('students.guardians', fn ($g) => $g->where('guardians.person_id', $user->person_id ?? 0)));
    }

    // ---------------------------------------------------------------- Apertura y edición

    /** @param array<string, mixed> $data */
    public function open(User $user, array $data): CoexistenceCase
    {
        if (! $user->can('coexistence.create')) {
            throw new AuthorizationException('No tiene permiso para reportar situaciones de convivencia.');
        }
        $inst = InstitutionContext::idFor($user);
        $period = AcademicPeriod::currentFor($inst);
        $students = $this->resolveStudents($user, $inst, $data['students']);

        $note = null;
        if (! empty($data['class_session_note_id'])) {
            $note = ClassSessionNote::where('institution_id', $inst)->findOrFail($data['class_session_note_id']);
            if ($note->recorded_by !== $user->id && ! $user->can('coexistence.manage')) {
                throw new AuthorizationException('Solo puede abrir casos desde novedades que usted registró.');
            }
            if (! $students->has($note->student_id)) {
                throw ValidationException::withMessages(['students' => ['El estudiante de la novedad debe estar entre los involucrados.']]);
            }
        }

        $responsible = null;
        if ($user->can('coexistence.manage')) {
            $responsible = $this->resolveResponsible($inst, $data['responsible_id'] ?? $user->id);
        }

        return DB::transaction(function () use ($user, $inst, $period, $data, $students, $note, $responsible) {
            Institution::whereKey($inst)->lockForUpdate()->first();
            $year = $this->today($inst)->year;
            $seq = CoexistenceCase::where('institution_id', $inst)->where('code', 'like', "CONV-{$year}-%")->count() + 1;
            $case = CoexistenceCase::create([
                'institution_id' => $inst, 'academic_period_id' => $period?->id,
                'code' => sprintf('CONV-%d-%04d', $year, $seq),
                'situation_type' => (int) $data['situation_type'], 'category' => $data['category'],
                'title' => trim($data['title']), 'description' => trim($data['description']),
                'occurred_on' => $data['occurred_on'], 'place' => isset($data['place']) ? (trim($data['place']) ?: null) : null,
                'status' => 'open', 'responsible_id' => $responsible?->id, 'class_session_note_id' => $note?->id, 'reported_by' => $user->id,
            ]);
            $case->students()->sync($students->map(fn ($role) => ['role' => $role])->all());
            $this->createSteps($case, $case->situation_type);
            $this->event($user, $case, 'Caso abierto: '.CoexistenceCase::TYPES[$case->situation_type].($note ? ' (desde una novedad de clase)' : ''));
            $this->audit->log('coexistence.case_opened', $case, [], ['code' => $case->code, 'type' => $case->situation_type,
                'category' => $case->category, 'students' => $students->count(), 'from_note' => $note?->id]);

            return $case;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(User $user, CoexistenceCase $case, array $data): CoexistenceCase
    {
        $this->assertManage($user, $case);

        return DB::transaction(function () use ($user, $case, $data) {
            $changes = [];
            if (array_key_exists('responsible_id', $data)) {
                $r = $data['responsible_id'] ? $this->resolveResponsible($case->institution_id, (int) $data['responsible_id']) : null;
                if ($case->responsible_id !== $r?->id) {
                    $case->steps()->where('status', 'pending')->where(fn ($q) => $q->whereNull('responsible_id')->orWhere('responsible_id', $case->responsible_id))
                        ->update(['responsible_id' => $r?->id]);
                    $case->responsible_id = $r?->id;
                    $changes[] = 'responsable';
                    $this->event($user, $case, $r ? "Responsable asignado: {$r->name}" : 'Caso sin responsable');
                }
            }
            if (isset($data['situation_type']) && (int) $data['situation_type'] !== $case->situation_type) {
                $from = $case->situation_type;
                $case->situation_type = (int) $data['situation_type'];
                $this->reclassify($case);
                $changes[] = 'tipo';
                $this->event($user, $case, "Reclasificado de tipo {$this->roman($from)} a tipo {$this->roman($case->situation_type)}");
            }
            foreach (['category', 'title', 'description', 'occurred_on', 'place'] as $f) {
                if (array_key_exists($f, $data)) {
                    $v = is_string($data[$f]) ? (trim($data[$f]) ?: null) : $data[$f];
                    $old = $f === 'occurred_on' ? $case->occurred_on?->toDateString() : $case->{$f};
                    if ($old !== $v) {
                        $case->{$f} = $v;
                        $changes[] = $f;
                    }
                }
            }
            if (isset($data['students'])) {
                $students = $this->resolveStudents($user, $case->institution_id, $data['students']);
                $case->students()->sync($students->map(fn ($role) => ['role' => $role])->all());
                $changes[] = 'involucrados';
            }
            $case->save();
            if ($changes) {
                $this->audit->log('coexistence.case_updated', $case, [], ['code' => $case->code, 'fields' => array_values(array_unique($changes))]);
            }

            return $case;
        });
    }

    private function createSteps(CoexistenceCase $case, int $type, int $offset = 0): void
    {
        $start = $this->today($case->institution_id);
        foreach (CoexistenceProtocol::STEPS[$type] as $i => [$code, $title, $guidance, $days]) {
            $case->steps()->create([
                'sequence' => $offset + $i + 1, 'code' => $code, 'title' => $title, 'guidance' => $guidance,
                'responsible_id' => $case->responsible_id, 'due_on' => self::addBusinessDays($start, $days)->toDateString(), 'status' => 'pending',
            ]);
        }
    }

    /** Al cambiar de tipo: se conservan los pasos hechos y se agregan los del nuevo protocolo que falten. */
    private function reclassify(CoexistenceCase $case): void
    {
        $case->steps()->where('status', 'pending')->delete();
        $kept = $case->steps()->pluck('code')->all();
        $start = $this->today($case->institution_id);
        $seq = (int) $case->steps()->max('sequence');
        foreach (CoexistenceProtocol::STEPS[$case->situation_type] as [$code, $title, $guidance, $days]) {
            if (in_array($code, $kept, true)) {
                continue;
            }
            $case->steps()->create([
                'sequence' => ++$seq, 'code' => $code, 'title' => $title, 'guidance' => $guidance,
                'responsible_id' => $case->responsible_id, 'due_on' => self::addBusinessDays($start, $days)->toDateString(), 'status' => 'pending',
            ]);
        }
    }

    /**
     * @param  list<array{student_id: int, role: string}>  $items
     * @return Collection<int, string> student_id => rol
     */
    private function resolveStudents(User $user, int $inst, array $items): Collection
    {
        $ids = collect($items)->pluck('student_id')->map(fn ($v) => (int) $v)->unique()->values();
        $found = Student::where('institution_id', $inst)->whereIn('id', $ids)->pluck('id');
        if ($found->count() !== $ids->count()) {
            throw ValidationException::withMessages(['students' => ['Uno de los estudiantes no existe en la institución.']]);
        }
        if (! $user->can('students.view')) {
            $period = AcademicPeriod::currentFor($inst);
            $linked = Student::whereIn('id', $ids)->linkedTo($user, $period?->id)->count();
            if ($linked !== $ids->count()) {
                throw ValidationException::withMessages(['students' => ['Solo puede reportar situaciones de estudiantes de sus grupos.']]);
            }
        }

        return collect($items)->mapWithKeys(fn ($i) => [(int) $i['student_id'] => $i['role']]);
    }

    private function resolveResponsible(int $inst, int $userId): User
    {
        $u = User::where('institution_id', $inst)->where('is_active', true)->find($userId);
        if (! $u || ! $u->can('coexistence.manage')) {
            throw ValidationException::withMessages(['responsible_id' => ['El responsable debe ser alguien de coordinación u orientación.']]);
        }

        return $u;
    }

    // ---------------------------------------------------------------- Ruta

    /** @param array<string, mixed> $data */
    public function updateStep(User $user, CoexistenceCaseStep $step, array $data): CoexistenceCaseStep
    {
        $case = $step->loadMissing('case')->case;
        $this->assertManage($user, $case);
        if (($data['status'] ?? null) === 'not_applicable' && blank($data['notes'] ?? $step->notes)) {
            throw ValidationException::withMessages(['notes' => ['Explique por qué el paso no aplica.']]);
        }

        return DB::transaction(function () use ($user, $step, $case, $data) {
            $old = $step->status;
            if (array_key_exists('responsible_id', $data)) {
                $step->responsible_id = $data['responsible_id'] ? $this->resolveResponsible($case->institution_id, (int) $data['responsible_id'])->id : null;
            }
            $step->fill(Arr::only($data, ['due_on', 'notes']));
            if (isset($data['status']) && $data['status'] !== $old) {
                $step->status = $data['status'];
                $step->completed_at = $data['status'] === 'pending' ? null : now();
                $step->completed_by = $data['status'] === 'pending' ? null : $user->id;
                $label = ['done' => 'Paso cumplido', 'not_applicable' => 'Paso marcado como no aplica', 'pending' => 'Paso reabierto'][$data['status']];
                $this->event($user, $case, "{$label}: {$step->title}");
                if ($case->status === 'open' && $data['status'] !== 'pending') {
                    $case->update(['status' => 'follow_up']);
                }
            }
            $step->save();
            $this->audit->log('coexistence.step_updated', $case, ['status' => $old], ['code' => $case->code, 'step' => $step->code, 'status' => $step->status]);

            return $step;
        });
    }

    // ---------------------------------------------------------------- Bitácora y descargos

    public function addEntry(User $user, CoexistenceCase $case, string $type, string $body, ?int $studentId): CoexistenceCaseAction
    {
        $this->assertManage($user, $case);
        if ($type === 'statement') {
            if (! $studentId || ! $case->students()->whereKey($studentId)->exists()) {
                throw ValidationException::withMessages(['student_id' => ['Los descargos deben ser de un estudiante involucrado en el caso.']]);
            }
        }
        $student = $studentId ? Student::with('person')->find($studentId) : null;
        $summary = $type === 'statement' ? 'Descargos de '.$student?->person->full_name : 'Nota de seguimiento';
        $action = CoexistenceCaseAction::create(['coexistence_case_id' => $case->id, 'type' => $type, 'student_id' => $student?->id,
            'summary' => $summary, 'body' => trim($body), 'recorded_by' => $user->id]);
        $this->audit->log('coexistence.entry_added', $case, [], ['code' => $case->code, 'type' => $type]);

        return $action;
    }

    // ---------------------------------------------------------------- Citaciones

    /** @param array<string, mixed> $data */
    public function addCitation(User $user, CoexistenceCase $case, array $data): CoexistenceCitation
    {
        $this->assertManage($user, $case);
        $student = $this->involvedStudent($case, (int) $data['student_id']);
        $guardian = null;
        if (! empty($data['guardian_id'])) {
            $guardian = $student->guardians()->whereKey($data['guardian_id'])->first()
                ?? throw ValidationException::withMessages(['guardian_id' => ['El acudiente no corresponde al estudiante.']]);
        }
        $citation = CoexistenceCitation::create([
            'coexistence_case_id' => $case->id, 'student_id' => $student->id, 'guardian_id' => $guardian?->id,
            'scheduled_at' => $data['scheduled_at'], 'place' => trim($data['place']), 'reason' => trim($data['reason']),
            'status' => 'scheduled', 'created_by' => $user->id,
        ]);
        $this->event($user, $case, sprintf('Citación programada al acudiente de %s para el %s', $student->person->full_name,
            CarbonImmutable::parse($data['scheduled_at'])->format('d/m/Y H:i')));
        $this->audit->log('coexistence.citation_created', $case, [], ['code' => $case->code, 'scheduled_at' => $data['scheduled_at']]);
        $this->notifications->safely(fn () => $this->notifications->citationScheduled($citation));

        return $citation;
    }

    /** @param array<string, mixed> $data */
    public function updateCitation(User $user, CoexistenceCitation $citation, array $data): CoexistenceCitation
    {
        $case = $citation->loadMissing('case')->case;
        $this->assertManage($user, $case);
        if (($data['status'] ?? null) === 'attended' && blank($data['outcome'] ?? null)) {
            throw ValidationException::withMessages(['outcome' => ['Registre lo tratado y acordado en la reunión.']]);
        }
        $old = $citation->status;
        $citation->fill([...Arr::only($data, ['status', 'outcome', 'scheduled_at', 'place']), 'updated_by' => $user->id])->save();
        if ($old !== $citation->status) {
            $citation->loadMissing('student.person');
            $this->event($user, $case, 'Citación '.mb_strtolower(CoexistenceCitation::STATUSES[$citation->status]).': acudiente de '.$citation->student->person->full_name);
        }
        $this->audit->log('coexistence.citation_updated', $case, ['status' => $old], ['code' => $case->code, 'status' => $citation->status]);

        return $citation;
    }

    // ---------------------------------------------------------------- Compromisos

    /** @param array<string, mixed> $data */
    public function addCommitment(User $user, CoexistenceCase $case, array $data): CoexistenceCommitment
    {
        $this->assertManage($user, $case);
        $student = ! empty($data['student_id']) ? $this->involvedStudent($case, (int) $data['student_id']) : null;
        if ($data['party'] !== 'institution' && ! $student) {
            throw ValidationException::withMessages(['student_id' => ['Indique el estudiante del compromiso.']]);
        }
        $c = CoexistenceCommitment::create([
            'coexistence_case_id' => $case->id, 'student_id' => $student?->id, 'party' => $data['party'],
            'description' => trim($data['description']), 'due_on' => $data['due_on'], 'status' => 'pending', 'created_by' => $user->id,
        ]);
        $this->event($user, $case, 'Compromiso de '.mb_strtolower(CoexistenceCommitment::PARTIES[$c->party]).($student ? ' ('.$student->person->full_name.')' : '').' con revisión el '.$c->due_on->format('d/m/Y'));
        $this->audit->log('coexistence.commitment_created', $case, [], ['code' => $case->code, 'party' => $c->party]);

        return $c;
    }

    /** @param array<string, mixed> $data */
    public function reviewCommitment(User $user, CoexistenceCommitment $c, array $data): CoexistenceCommitment
    {
        $case = $c->loadMissing('case')->case;
        $this->assertManage($user, $case);
        $c->fill(['status' => $data['status'], 'review_notes' => $data['review_notes'] ?? null,
            'reviewed_at' => $data['status'] === 'pending' ? null : now(), 'reviewed_by' => $data['status'] === 'pending' ? null : $user->id])->save();
        $this->event($user, $case, 'Compromiso '.mb_strtolower(CoexistenceCommitment::STATUSES[$c->status]).': '.mb_strimwidth($c->description, 0, 80, '…'));
        $this->audit->log('coexistence.commitment_reviewed', $case, [], ['code' => $case->code, 'status' => $c->status]);

        return $c;
    }

    // ---------------------------------------------------------------- Remisiones

    /** @param array<string, mixed> $data */
    public function addReferral(User $user, CoexistenceCase $case, array $data): CoexistenceReferral
    {
        $this->assertManage($user, $case);
        $student = $this->involvedStudent($case, (int) $data['student_id']);
        if (CoexistenceReferral::where('coexistence_case_id', $case->id)->where('student_id', $student->id)
            ->where('destination', $data['destination'])->whereIn('status', ['sent', 'received'])->exists()) {
            throw new BusinessRuleException('Ya hay una remisión abierta de este estudiante a ese destino.', 'duplicate_referral');
        }
        $r = CoexistenceReferral::create(['coexistence_case_id' => $case->id, 'student_id' => $student->id, 'destination' => $data['destination'],
            'reason' => trim($data['reason']), 'status' => 'sent', 'sent_by' => $user->id]);
        $this->event($user, $case, 'Remisión de '.$student->person->full_name.' a '.CoexistenceReferral::DESTINATIONS[$r->destination]);
        $this->audit->log('coexistence.referral_sent', $case, [], ['code' => $case->code, 'destination' => $r->destination]);

        return $r;
    }

    /** Orientación atiende las remisiones internas; las externas las actualiza quien gestiona el caso. */
    public function canRespondReferral(User $user, CoexistenceReferral $r): bool
    {
        $inst = $r->loadMissing('case')->case->institution_id;
        if (! InstitutionContext::sameInstitution($user, $inst) || $r->case->isClosed()) {
            return false;
        }

        return $r->destination === 'orientacion' ? $user->can('coexistence.referrals') : $user->can('coexistence.manage');
    }

    /** @param array<string, mixed> $data */
    public function respondReferral(User $user, CoexistenceReferral $r, array $data): CoexistenceReferral
    {
        if (! $this->canRespondReferral($user, $r)) {
            throw new AuthorizationException($r->destination === 'orientacion' ? 'Solo orientación escolar atiende las remisiones a orientación.' : 'No puede actualizar esta remisión.');
        }
        if (in_array($data['status'], ['attended', 'closed'], true) && blank($data['response'] ?? $r->response)) {
            throw ValidationException::withMessages(['response' => ['Registre la respuesta o el resultado de la atención.']]);
        }
        $old = $r->status;
        $r->fill(['status' => $data['status'], 'response' => array_key_exists('response', $data) ? $data['response'] : $r->response,
            'responded_by' => $user->id, 'responded_at' => now()])->save();
        if ($old !== $r->status) {
            $this->event($user, $r->case, 'Remisión a '.CoexistenceReferral::DESTINATIONS[$r->destination].': '.mb_strtolower(CoexistenceReferral::STATUSES[$r->status]));
        }
        $this->audit->log('coexistence.referral_updated', $r->case, ['status' => $old], ['code' => $r->case->code, 'status' => $r->status]);

        return $r;
    }

    // ---------------------------------------------------------------- Cierre

    public function close(User $user, CoexistenceCase $case, string $summary): CoexistenceCase
    {
        $this->assertManage($user, $case);
        $pending = $case->steps()->where('status', 'pending')->get();
        if ($pending->isNotEmpty()) {
            throw new BusinessRuleException('No se puede cerrar: hay pasos de la ruta pendientes. Cúmplalos o márquelos como «no aplica» con su justificación.',
                'pending_steps', 422, ['steps' => $pending->pluck('title')->all()]);
        }
        $open = CoexistenceReferral::where('coexistence_case_id', $case->id)->whereIn('status', ['sent', 'received'])->count();
        if ($open > 0) {
            throw new BusinessRuleException("No se puede cerrar: hay {$open} remisiones sin respuesta.", 'open_referrals');
        }
        $case->fill(['status' => 'closed', 'closing_summary' => trim($summary), 'closed_at' => now(), 'closed_by' => $user->id])->save();
        $this->event($user, $case, 'Caso cerrado');
        $this->audit->log('coexistence.case_closed', $case, [], ['code' => $case->code]);

        return $case;
    }

    public function reopen(User $user, CoexistenceCase $case, string $reason): CoexistenceCase
    {
        $this->assertManage($user, $case, allowClosed: true);
        if (! $case->isClosed()) {
            throw new BusinessRuleException('El caso no está cerrado.');
        }
        $case->fill(['status' => 'follow_up', 'closed_at' => null, 'closed_by' => null])->save();
        CoexistenceCaseAction::create(['coexistence_case_id' => $case->id, 'type' => 'event', 'summary' => 'Caso reabierto', 'body' => trim($reason), 'recorded_by' => $user->id]);
        $this->audit->log('coexistence.case_reopened', $case, [], ['code' => $case->code]);

        return $case;
    }

    // ---------------------------------------------------------------- Apoyo

    private function involvedStudent(CoexistenceCase $case, int $studentId): Student
    {
        return $case->students()->with('person')->whereKey($studentId)->first()
            ?? throw ValidationException::withMessages(['student_id' => ['El estudiante no está involucrado en el caso.']]);
    }

    private function event(User $user, CoexistenceCase $case, string $summary): void
    {
        CoexistenceCaseAction::create(['coexistence_case_id' => $case->id, 'type' => 'event', 'summary' => mb_strimwidth($summary, 0, 255, '…'), 'recorded_by' => $user->id]);
    }

    private function roman(int $t): string
    {
        return [1 => 'I', 2 => 'II', 3 => 'III'][$t];
    }

    /** Responsables posibles: usuarios activos con coexistence.manage. */
    public function managers(int $inst): array
    {
        return User::where('institution_id', $inst)->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->can('coexistence.manage'))
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all();
    }

    /** Guardians del estudiante para el formulario de citación. */
    public function guardiansOf(Student $student): array
    {
        return $student->guardians()->with('person')->get()->map(fn (Guardian $g) => [
            'id' => $g->id, 'name' => $g->person->full_name, 'relationship' => $g->pivot->relationship ?? null, 'is_primary' => (bool) ($g->pivot->is_primary ?? false),
        ])->values()->all();
    }
}
