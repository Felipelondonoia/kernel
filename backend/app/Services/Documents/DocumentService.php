<?php

namespace App\Services\Documents;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\AssessmentPeriod;
use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\GradingScale;
use App\Models\Institution;
use App\Models\IssuedDocument;
use App\Models\ReportCardComment;
use App\Models\Student;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use App\Services\Grading\GradeCalculator;
use App\Services\Students\StudentRecordService;
use App\Support\InstitutionContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Boletines por corte, constancias de estudio y certificados de notas.
 *
 * Cada documento emitido congela su contenido en `snapshot` (cifrado) y lleva un consecutivo y un código de
 * verificación. El PDF se genera siempre desde el snapshot: lo que se verifica es exactamente lo que se emitió.
 */
class DocumentService
{
    /** Sin 0/O ni 1/I/L para que el código se pueda dictar y digitar sin errores. */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private readonly AuditLogger $audit, private readonly StudentRecordService $records, private readonly NotificationService $notifications) {}

    // ---------------------------------------------------------------- Acceso

    public function isOwnStudent(User $user, Student $student): bool
    {
        if (! $user->person_id) {
            return false;
        }

        return $student->person_id === $user->person_id
            || $student->guardians()->where('guardians.person_id', $user->person_id)->exists();
    }

    public function canView(User $user, IssuedDocument $doc): bool
    {
        if (! InstitutionContext::sameInstitution($user, $doc->institution_id)) {
            return false;
        }
        if ($user->can('documents.view')) {
            return true;
        }

        return $user->can('documents.view_own') && ! $doc->isRevoked() && $this->isOwnStudent($user, $doc->student);
    }

    /** Coordinación escribe en cualquier grupo; el docente, solo en el grupo que dirige. */
    public function canComment(User $user, AcademicGroup $group): bool
    {
        if (! $user->can('documents.comment') || ! InstitutionContext::sameInstitution($user, $group->institution_id)) {
            return false;
        }
        if ($user->can('documents.issue')) {
            return true;
        }
        $teacher = $user->teacherProfile();

        return $teacher !== null && $group->homeroom_teacher_id === $teacher->id;
    }

    /** Grupos que el usuario puede consultar en la pantalla de boletines. */
    public function groupsFor(User $user, int $periodId): Collection
    {
        $q = AcademicGroup::with(['level:id,name', 'homeroomTeacher.person'])->where('institution_id', InstitutionContext::idFor($user))
            ->where('academic_period_id', $periodId)->where('is_active', true)->orderBy('code');
        if (! $user->can('documents.issue') && ! $user->can('documents.view')) {
            $q->where('homeroom_teacher_id', $user->teacherProfile()?->id ?? 0);
        }

        return $q->get();
    }

    // ---------------------------------------------------------------- Boletines

    /** Estado del grupo para un corte: estudiantes, observación del director y boletín vigente. */
    public function reportCardStatus(User $user, AcademicGroup $group, AssessmentPeriod $period): array
    {
        $canComment = $this->canComment($user, $group);
        if (! $canComment && ! $user->can('documents.issue') && ! $user->can('documents.view')) {
            throw new AuthorizationException('No tiene acceso a los boletines de este grupo.');
        }
        $this->assertSamePeriod($group, $period);
        $enrollments = Enrollment::with('student.person')->where('academic_group_id', $group->id)->where('status', 'enrolled')->get()
            ->sortBy(fn ($e) => Str::ascii($e->student->person->last_name.' '.$e->student->person->second_last_name.' '.$e->student->person->first_name))->values();
        $comments = ReportCardComment::whereIn('enrollment_id', $enrollments->pluck('id'))->where('assessment_period_id', $period->id)->get()->keyBy('enrollment_id');
        $issued = IssuedDocument::where('type', 'report_card')->where('assessment_period_id', $period->id)->whereNull('revoked_at')
            ->whereIn('enrollment_id', $enrollments->pluck('id'))->get()->keyBy('enrollment_id');

        return [
            'group' => ['id' => $group->id, 'code' => $group->code, 'name' => $group->name, 'director' => $group->homeroomTeacher?->person->full_name],
            'period' => ['id' => $period->id, 'name' => $period->name, 'status' => $period->status, 'closed' => $period->isClosed()],
            'students' => $enrollments->map(function (Enrollment $e) use ($comments, $issued) {
                $c = $comments->get($e->id);
                $doc = $issued->get($e->id);

                return [
                    'enrollment_id' => $e->id,
                    'student' => ['id' => $e->student->id, 'name' => $this->sortName($e->student), 'code' => $e->student->student_code],
                    'comment' => $c?->comment,
                    'comment_updated_at' => $c?->updated_at?->toIso8601String(),
                    'document' => $doc ? ['id' => $doc->id, 'number' => $doc->number, 'issued_at' => $doc->issued_at->toIso8601String(),
                        'outdated' => $c !== null && $c->updated_at->gt($doc->issued_at)] : null,
                ];
            })->values(),
            'permissions' => ['comment' => $canComment, 'issue' => $user->can('documents.issue') && $period->isClosed()],
        ];
    }

    public function saveComment(User $user, Enrollment $enrollment, AssessmentPeriod $period, ?string $comment): ?ReportCardComment
    {
        $group = $enrollment->group()->firstOrFail();
        if (! $this->canComment($user, $group)) {
            throw new AuthorizationException('Solo el director del grupo o coordinación escriben las observaciones del boletín.');
        }
        $this->assertSamePeriod($group, $period);
        $comment = $comment !== null ? trim($comment) : null;
        $existing = ReportCardComment::where('enrollment_id', $enrollment->id)->where('assessment_period_id', $period->id)->first();
        if (blank($comment)) {
            $existing?->delete();
            $this->audit->log('report_card.comment_deleted', $enrollment, [], ['assessment_period_id' => $period->id]);

            return null;
        }
        $row = ReportCardComment::updateOrCreate(
            ['enrollment_id' => $enrollment->id, 'assessment_period_id' => $period->id],
            ['institution_id' => $enrollment->institution_id, 'comment' => $comment, 'updated_by' => $user->id],
        );
        $this->audit->log($existing ? 'report_card.comment_updated' : 'report_card.comment_created', $enrollment, [], ['assessment_period_id' => $period->id]);

        return $row;
    }

    /**
     * Emite los boletines del grupo para un corte cerrado. Si un estudiante ya tenía boletín de ese corte,
     * el anterior queda anulado y enlazado al nuevo.
     *
     * @param  list<int>|null  $studentIds
     * @return array{batch_id: string, documents: Collection<int, IssuedDocument>}
     */
    public function issueReportCards(User $user, AcademicGroup $group, AssessmentPeriod $period, ?array $studentIds = null): array
    {
        if (! $user->can('documents.issue') || ! InstitutionContext::sameInstitution($user, $group->institution_id)) {
            throw new AuthorizationException('No tiene permiso para emitir boletines.');
        }
        $this->assertSamePeriod($group, $period);
        if (! $period->isClosed()) {
            throw new BusinessRuleException("El {$period->name} no está cerrado. Los boletines se emiten con el corte cerrado y las notas publicadas.", 'period_open');
        }
        $enrollments = Enrollment::with(['student.person', 'group'])->where('academic_group_id', $group->id)->where('status', 'enrolled')
            ->when($studentIds, fn ($q) => $q->whereIn('student_id', $studentIds))->get();
        if ($enrollments->isEmpty()) {
            throw new BusinessRuleException('El grupo no tiene estudiantes matriculados para emitir boletines.', 'no_students');
        }
        $batch = (string) Str::uuid();
        $docs = DB::transaction(function () use ($user, $enrollments, $period, $batch) {
            return $enrollments->map(function (Enrollment $e) use ($user, $period, $batch) {
                $snapshot = $this->reportCardSnapshot($user, $e, $period);
                $previous = IssuedDocument::where('type', 'report_card')->where('enrollment_id', $e->id)->where('assessment_period_id', $period->id)->whereNull('revoked_at')->get();
                $doc = $this->store($user, 'report_card', $e->student, $snapshot, "Boletín {$period->name} — {$e->group->code}", [
                    'enrollment_id' => $e->id, 'academic_period_id' => $e->academic_period_id, 'assessment_period_id' => $period->id, 'batch_id' => $batch,
                ]);
                foreach ($previous as $p) {
                    $p->update(['revoked_at' => now(), 'revoked_by' => $user->id, 'revoke_reason' => "Reemplazado por {$doc->number}", 'replaced_by_id' => $doc->id]);
                }

                return $doc;
            });
        });
        $this->audit->log('documents.report_cards_issued', $group, [], ['assessment_period_id' => $period->id, 'count' => $docs->count(), 'batch_id' => $batch]);
        $this->notifications->safely(fn () => $this->notifications->reportCardsIssued($docs));

        return ['batch_id' => $batch, 'documents' => $docs];
    }

    /** Contenido del boletín de un estudiante para un corte (también para la vista previa). */
    public function reportCardSnapshot(User $user, Enrollment $enrollment, AssessmentPeriod $period): array
    {
        $enrollment->loadMissing(['student.person', 'group.level', 'group.homeroomTeacher.person', 'group.shift', 'group.campus']);
        $grades = $this->records->grades($user, $enrollment);
        $periods = collect($grades['assessment_periods'] ?? [])->filter(fn ($p) => $p['sequence'] <= $period->sequence)->values();
        $isFinal = ! AssessmentPeriod::where('academic_period_id', $period->academic_period_id)->where('sequence', '>', $period->sequence)->exists();
        $offerings = SubjectOffering::with('subject.area')->whereIn('id', collect($grades['subjects'] ?? [])->pluck('offering_id'))->get()->keyBy('id');
        $absences = $this->absences($enrollment->student_id, $period->starts_on->toDateString(), $period->ends_on->toDateString());
        $scale = GradingScale::defaultFor($enrollment->institution_id);
        $calc = new GradeCalculator($scale);

        $subjects = collect($grades['subjects'] ?? [])->where('status', 'active')->map(function ($s) use ($periods, $period, $offerings, $absences, $isFinal) {
            $byPeriod = collect($s['periods'])->keyBy('assessment_period_id');
            $current = $byPeriod[$period->id] ?? null;
            $off = $offerings[$s['offering_id']] ?? null;

            return [
                'area' => $off?->subject->area?->name,
                'name' => $s['subject']['name'],
                'hours' => $off?->weekly_hours,
                'teacher' => $s['teacher'],
                'scores' => $periods->map(fn ($p) => $byPeriod[$p['id']]['score'] ?? null)->all(),
                'score' => $current['score'] ?? null,
                'level' => $current['level'] ?? null,
                'absences' => $absences[$s['offering_id']]['absent'] ?? 0,
                'excused' => $absences[$s['offering_id']]['excused'] ?? 0,
                'final' => $isFinal ? ['score' => $s['final']['score'], 'level' => $s['final']['level'], 'passes' => $s['final']['passes']] : null,
            ];
        })->sortBy(fn ($s) => Str::ascii(($s['area'] ?? 'zz').' '.$s['name']))->values();
        $scored = $subjects->pluck('score')->filter(fn ($v) => $v !== null);
        $average = $scored->isEmpty() ? null : $calc->round($scored->avg());
        $comment = ReportCardComment::where('enrollment_id', $enrollment->id)->where('assessment_period_id', $period->id)->first();

        return [
            ...$this->header($enrollment->institution_id),
            'student' => $this->studentBlock($enrollment->student),
            'group' => ['code' => $enrollment->group->code, 'name' => $enrollment->group->name, 'level' => $enrollment->group->level?->name,
                'shift' => $enrollment->group->shift?->name, 'campus' => $enrollment->group->campus?->name],
            'year' => AcademicPeriod::whereKey($enrollment->academic_period_id)->value('name'),
            'period' => ['name' => $period->name, 'sequence' => $period->sequence, 'starts_on' => $period->starts_on->toDateString(), 'ends_on' => $period->ends_on->toDateString()],
            'periods' => $periods->map(fn ($p) => ['name' => $p['name'], 'short' => 'P'.$p['sequence'], 'weight' => $p['weight']])->all(),
            'director' => $enrollment->group->homeroomTeacher?->person->full_name,
            'subjects' => $subjects->all(),
            'average' => $average,
            'average_level' => $calc->level($average),
            'failed' => $subjects->filter(fn ($s) => $s['score'] !== null && ! $calc->passes($s['score']))->count(),
            'comment' => $comment?->comment,
            'is_final' => $isFinal,
            'scale' => $this->scaleBlock($scale),
        ];
    }

    // ---------------------------------------------------------------- Certificados

    /** @param array{type: string, academic_period_id?: int|null, purpose?: string|null} $data */
    public function issueCertificate(User $user, Student $student, array $data): IssuedDocument
    {
        if (! $user->can('documents.issue') || ! InstitutionContext::sameInstitution($user, $student->institution_id)) {
            throw new AuthorizationException('No tiene permiso para emitir certificados.');
        }
        $periodId = $data['academic_period_id'] ?? AcademicPeriod::currentFor($student->institution_id)?->id;
        $enrollment = Enrollment::with(['group.level', 'group.shift', 'group.campus'])->where('student_id', $student->id)->where('academic_period_id', $periodId)
            ->when($data['type'] === 'study_certificate', fn ($q) => $q->where('status', 'enrolled'))->latest('id')->first();
        if (! $enrollment) {
            throw new BusinessRuleException($data['type'] === 'study_certificate'
                ? 'El estudiante no tiene matrícula vigente en ese año lectivo.'
                : 'El estudiante no tiene matrícula en ese año lectivo.', 'no_enrollment');
        }
        $student->loadMissing('person');
        $year = AcademicPeriod::whereKey($periodId)->value('name');
        $purpose = isset($data['purpose']) ? (trim($data['purpose']) ?: null) : null;
        $base = [
            ...$this->header($student->institution_id),
            'student' => $this->studentBlock($student),
            'group' => ['code' => $enrollment->group->code, 'name' => $enrollment->group->name, 'level' => $enrollment->group->level?->name,
                'shift' => $enrollment->group->shift?->name, 'campus' => $enrollment->group->campus?->name],
            'year' => $year,
            'purpose' => $purpose,
            'enrolled_at' => $enrollment->enrolled_at?->toDateString(),
        ];

        if ($data['type'] === 'study_certificate') {
            $snapshot = $base;
            $title = "Constancia de estudio — {$year}";
        } else {
            $grades = $this->records->grades($user, $enrollment);
            $closed = collect($grades['assessment_periods'] ?? [])->where('status', 'closed')->values();
            if ($closed->isEmpty()) {
                throw new BusinessRuleException('Aún no hay periodos cerrados en ese año lectivo: no hay notas oficiales para certificar.', 'no_closed_periods');
            }
            $complete = $closed->count() === count($grades['assessment_periods']);
            $offerings = SubjectOffering::with('subject.area')->whereIn('id', collect($grades['subjects'])->pluck('offering_id'))->get()->keyBy('id');
            $scale = GradingScale::defaultFor($student->institution_id);
            $snapshot = [...$base,
                'periods' => $closed->map(fn ($p) => ['name' => $p['name'], 'short' => 'P'.$p['sequence'], 'weight' => $p['weight']])->all(),
                'complete' => $complete,
                'subjects' => collect($grades['subjects'])->where('status', 'active')->map(function ($s) use ($closed, $offerings, $complete) {
                    $byPeriod = collect($s['periods'])->keyBy('assessment_period_id');
                    $off = $offerings[$s['offering_id']] ?? null;

                    return [
                        'area' => $off?->subject->area?->name, 'name' => $s['subject']['name'], 'hours' => $off?->weekly_hours,
                        'scores' => $closed->map(fn ($p) => $byPeriod[$p['id']]['score'] ?? null)->all(),
                        'final' => $complete ? ['score' => $s['final']['score'], 'level' => $s['final']['level'], 'passes' => $s['final']['passes']] : null,
                    ];
                })->sortBy(fn ($s) => Str::ascii(($s['area'] ?? 'zz').' '.$s['name']))->values()->all(),
                'scale' => $this->scaleBlock($scale),
            ];
            $title = ($complete ? 'Certificado de notas' : 'Certificado parcial de notas')." — {$year}";
        }

        $doc = DB::transaction(fn () => $this->store($user, $data['type'], $student, $snapshot, $title, [
            'enrollment_id' => $enrollment->id, 'academic_period_id' => $periodId,
        ]));
        $this->audit->log('documents.certificate_issued', $doc, [], ['type' => $doc->type, 'number' => $doc->number, 'student_id' => $student->id]);

        return $doc;
    }

    /**
     * Paz y salvo financiero (lo emite tesorería tras verificar que no hay saldo vencido).
     * El módulo de Finanzas hace la verificación; aquí solo se arma y guarda el documento con su código QR.
     */
    public function issueClearance(User $user, Student $student, int $periodId, array $extra): IssuedDocument
    {
        $student->loadMissing('person');
        $enrollment = Enrollment::with(['group.level'])->where('student_id', $student->id)->where('academic_period_id', $periodId)->latest('id')->first();
        $year = AcademicPeriod::whereKey($periodId)->value('name');
        $snapshot = [
            ...$this->header($student->institution_id), 'student' => $this->studentBlock($student), 'year' => $year,
            'group' => $enrollment ? ['code' => $enrollment->group->code, 'level' => $enrollment->group->level?->name] : null, ...$extra,
        ];
        $doc = DB::transaction(fn () => $this->store($user, 'clearance', $student, $snapshot, "Paz y salvo — {$year}", [
            'enrollment_id' => $enrollment?->id, 'academic_period_id' => $periodId,
        ]));
        $this->audit->log('documents.certificate_issued', $doc, [], ['type' => 'clearance', 'number' => $doc->number, 'student_id' => $student->id]);

        return $doc;
    }

    // ---------------------------------------------------------------- Registro y verificación

    public function revoke(User $user, IssuedDocument $doc, string $reason): IssuedDocument
    {
        if (! $user->can('documents.revoke') || ! InstitutionContext::sameInstitution($user, $doc->institution_id)) {
            throw new AuthorizationException('No tiene permiso para anular documentos.');
        }
        if ($doc->isRevoked()) {
            throw new BusinessRuleException('El documento ya está anulado.', 'already_revoked');
        }
        $doc->update(['revoked_at' => now(), 'revoked_by' => $user->id, 'revoke_reason' => trim($reason)]);
        $this->audit->log('documents.revoked', $doc, [], ['number' => $doc->number]);

        return $doc;
    }

    /** Lo que muestra la página pública de verificación: sin notas ni documento de identidad completo. */
    public function verify(string $code): ?array
    {
        $normalized = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
        if (strlen($normalized) !== 12) {
            return null;
        }
        $doc = IssuedDocument::with(['institution:id,name,city', 'replacement:id,number'])
            ->where('verification_code', implode('-', str_split($normalized, 4)))->first();
        if (! $doc) {
            return null;
        }
        $s = $doc->snapshot['student'];

        return [
            'valid' => ! $doc->isRevoked(),
            'status' => $doc->isRevoked() ? 'revoked' : 'valid',
            'number' => $doc->number,
            'type' => IssuedDocument::TYPES[$doc->type],
            'title' => $doc->title,
            'institution' => $doc->institution->name,
            'city' => $doc->institution->city,
            'student' => $s['name'],
            'document' => $s['document_type'].' ****'.substr($s['document_number'], -3),
            'issued_at' => $doc->issued_at->toIso8601String(),
            'revoked_at' => $doc->revoked_at?->toIso8601String(),
            'revoke_reason' => $doc->revoked_at ? ($doc->replacement ? "Reemplazado por {$doc->replacement->number}" : 'Anulado por la institución') : null,
            'content_hash' => $doc->content_hash,
        ];
    }

    public function verificationUrl(IssuedDocument $doc): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/verificar/'.$doc->verification_code;
    }

    // ---------------------------------------------------------------- Apoyo

    private function store(User $user, string $type, Student $student, array $snapshot, string $title, array $extra): IssuedDocument
    {
        Institution::whereKey($student->institution_id)->lockForUpdate()->first();
        $year = CarbonImmutable::now()->year;
        $prefix = IssuedDocument::PREFIX[$type]."-{$year}-";
        $last = IssuedDocument::where('institution_id', $student->institution_id)->where('number', 'like', $prefix.'%')->orderByDesc('number')->value('number');
        $number = $prefix.str_pad((string) ((int) substr((string) $last, strlen($prefix)) + 1), 6, '0', STR_PAD_LEFT);
        do {
            $code = implode('-', str_split(collect(range(1, 12))->map(fn () => self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)])->implode(''), 4));
        } while (IssuedDocument::where('verification_code', $code)->exists());
        $snapshot['number'] = $number;
        $snapshot['issued_at'] = now()->toIso8601String();

        return IssuedDocument::create([
            'institution_id' => $student->institution_id, 'type' => $type, 'number' => $number, 'verification_code' => $code,
            'student_id' => $student->id, 'title' => $title, 'snapshot' => $snapshot,
            'content_hash' => hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE)),
            'issued_by' => $user->id, 'issued_at' => now(), ...$extra,
        ]);
    }

    private function header(int $institutionId): array
    {
        $i = Institution::findOrFail($institutionId);

        return ['institution' => ['name' => $i->name, 'legal_id' => $i->legal_id, 'city' => $i->city, 'address' => $i->address, 'phone' => $i->phone, 'email' => $i->email,
            'color' => $i->primary_color ?: '#1D4ED8', 'timezone' => $i->timezone ?: 'America/Bogota']];
    }

    private function studentBlock(Student $student): array
    {
        $p = $student->person;

        return ['name' => $p->full_name, 'sort_name' => $this->sortName($student), 'document_type' => $p->document_type instanceof \BackedEnum ? $p->document_type->value : $p->document_type, 'document_number' => $p->document_number, 'code' => $student->student_code];
    }

    private function scaleBlock(GradingScale $scale): array
    {
        return ['min' => (float) $scale->min_score, 'max' => (float) $scale->max_score, 'passing' => (float) $scale->passing_score, 'decimals' => (int) $scale->decimals,
            'levels' => $scale->levels->map(fn ($l) => ['name' => $l->name, 'min' => (float) $l->min_score, 'max' => (float) $l->max_score])->values()->all()];
    }

    private function sortName(Student $student): string
    {
        $p = $student->person;

        return trim(implode(' ', array_filter([$p->last_name, $p->second_last_name]))).', '.trim($p->first_name.' '.$p->middle_name);
    }

    /** @return array<int, array{absent: int, excused: int}> por subject_offering_id */
    private function absences(int $studentId, string $from, string $to): array
    {
        return AttendanceRecord::query()->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->where('attendance_records.student_id', $studentId)->whereBetween('class_sessions.session_date', [$from, $to])
            ->whereIn('attendance_records.status', ['absent', 'excused'])
            ->groupBy('class_sessions.subject_offering_id')
            ->selectRaw("class_sessions.subject_offering_id as offering_id, SUM(attendance_records.status = 'absent') as absent, SUM(attendance_records.status = 'excused') as excused")
            ->get()->mapWithKeys(fn ($r) => [(int) $r->offering_id => ['absent' => (int) $r->absent, 'excused' => (int) $r->excused]])->all();
    }

    private function assertSamePeriod(AcademicGroup $group, AssessmentPeriod $period): void
    {
        if ($group->academic_period_id !== $period->academic_period_id) {
            throw new BusinessRuleException('El corte no pertenece al año lectivo del grupo.', 'period_mismatch');
        }
    }
}
