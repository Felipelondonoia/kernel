<?php

namespace App\Services\Admissions;

use App\Enums\RoleName;
use App\Exceptions\BusinessRuleException;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AdmissionRequirement;
use App\Models\Applicant;
use App\Models\ApplicantDocument;
use App\Models\ApplicantEvent;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use App\Services\Students\EnrollmentService;
use App\Services\Students\StudentService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Aspirantes nuevos: pre-matrícula pública sin cuenta (código de seguimiento + clave), documentos, entrevista,
 * decisión con cupos y matrícula, que crea la ficha del estudiante, su acudiente y la cuenta de la familia.
 */
class ApplicantService
{
    public const DISK = 'local';

    public const MIMES = ['pdf', 'jpg', 'jpeg', 'png'];

    public const MAX_KB = 5120;

    public function __construct(
        private readonly AdmissionContext $ctx,
        private readonly StudentService $students,
        private readonly EnrollmentService $enrollments,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly AdmissionRouteService $route,
    ) {}

    // ── Público ───────────────────────────────────────────────────────────

    public function publicOptions(Institution $inst, ?string $invitationToken = null): array
    {
        $target = $this->ctx->target($inst->id);
        $settings = $this->ctx->settings($inst->id);
        $seats = $target ? $this->ctx->seats($inst->id, $target)->where('capacity', '>', 0) : collect();
        $inv = $this->route->findInvitation($inst->id, $invitationToken);
        $invitationOk = $settings['access'] === 'open' || $inv !== null;

        return [
            'institution' => ['name' => $inst->name, 'code' => $inst->code],
            'open' => $settings['open'] && $target !== null && $seats->isNotEmpty() && $invitationOk,
            'access' => $settings['access'],
            // Solo invitación: sin enlace válido, la página explica cómo pedirlo.
            'needs_invitation' => $settings['access'] === 'invitation' && $inv === null,
            'invitation' => $inv ? ['guardian_name' => $inv->guardian_name, 'email' => $inv->email, 'academic_level_id' => $inv->academic_level_id] : null,
            'message' => $settings['message'],
            'academic_period' => $target ? ['name' => $target->name, 'starts_on' => $target->starts_on->toDateString()] : null,
            // Solo si hay cupo o no: el número exacto es información interna.
            'levels' => $seats->map(fn ($s) => ['id' => $s['level_id'], 'name' => $s['level'], 'has_seats' => $s['free'] > 0])->values(),
            'requirements' => $this->requirements($inst->id)->map(fn ($r) => $this->requirementInfo($r))->values(),
            'relationships' => collect(Guardian::RELATIONSHIPS)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
            'accept' => self::MIMES, 'max_kb' => self::MAX_KB,
        ];
    }

    /** @return array{code: string, token: string, mail_sent: bool} */
    public function submit(Institution $inst, array $data, ?string $invitationToken = null): array
    {
        $target = $this->ctx->target($inst->id);
        $settings = $this->ctx->settings($inst->id);
        if (! $target || ! $settings['open']) {
            throw new BusinessRuleException('Las inscripciones no están abiertas.', 'admissions_closed');
        }
        $inv = $this->route->findInvitation($inst->id, $invitationToken);
        if ($settings['access'] === 'invitation' && ! $inv) {
            throw new BusinessRuleException('Para inscribir al aspirante use el enlace que secretaría le envió por correo. Si venció, solicite uno nuevo.', 'invitation_required');
        }
        $level = AcademicLevel::whereKey($data['academic_level_id'])->whereHas('program', fn ($q) => $q->where('institution_id', $inst->id))->first()
            ?? throw new BusinessRuleException('Elija un grado válido.', 'invalid_level');
        if (Applicant::where('academic_period_id', $target->id)->where('document_type', $data['document_type'])->where('document_number', $data['document_number'])->exists()) {
            throw new BusinessRuleException('Ya hay una pre-inscripción con ese documento para este año. Consulte su estado con el código de seguimiento que recibió.', 'duplicate_applicant');
        }
        $person = Person::where('institution_id', $inst->id)->where('document_type', $data['document_type'])->where('document_number', $data['document_number'])->first();
        if ($person && $person->student()->exists()) {
            throw new BusinessRuleException('El aspirante ya es estudiante del colegio. La renovación se hace desde la cuenta del acudiente.', 'already_student');
        }
        $token = Str::random(40);
        $code = $this->newCode($target->starts_on->format('y'));
        $applicant = DB::transaction(function () use ($inst, $target, $level, $data, $token, $code, $inv) {
            $a = Applicant::create([
                ...collect($data)->only([
                    'document_type', 'document_number', 'first_name', 'middle_name', 'last_name', 'second_last_name', 'birth_date', 'sex', 'address',
                    'previous_school', 'health_insurer', 'has_disability', 'family_notes', 'guardian_document_type', 'guardian_document_number',
                    'guardian_first_name', 'guardian_last_name', 'guardian_relationship', 'guardian_email', 'guardian_mobile',
                ])->all(),
                'institution_id' => $inst->id, 'academic_period_id' => $target->id, 'academic_level_id' => $level->id,
                'code' => $code, 'token_hash' => hash('sha256', $token), 'status' => 'submitted', 'consent_at' => now(), 'invitation_id' => $inv?->id,
            ]);
            $inv?->update(['used_at' => now()]);
            $this->event($a, 'submitted', $inv ? 'Por invitación enviada a '.$inv->email : null, null);

            return $a;
        });
        $this->audit->log('admissions.applicant_submitted', $applicant, [], ['code' => $code, 'level' => $level->name]);
        $this->notifications->safely(fn () => $this->notifications->notify($inst->id, $this->staff($inst->id, 'admissions.manage'), 'admission',
            'Nueva pre-inscripción para '.$level->name, $applicant->fullName(), '/matricula/aspirantes/'.$applicant->id));
        $url = AdmissionMailer::frontendUrl('inscripciones/'.$inst->code.'/seguimiento?codigo='.$code.'&clave='.$token);
        $sent = $this->route->notifyFamily($applicant, 'Pre-inscripción recibida', [
            'Recibimos la información de '.$applicant->fullName().' para '.$level->name.'. El código de seguimiento es '.$code.'.',
            'Con el siguiente enlace puede cargar los documentos, ver las citas y, si el aspirante es admitido, subir el soporte de pago. Guárdelo: es personal.',
        ], 'Ver el proceso y cargar documentos', $url);

        return ['code' => $code, 'token' => $token, 'mail_sent' => $sent];
    }

    public function findByToken(Institution $inst, string $code, string $token): Applicant
    {
        $a = Applicant::where('institution_id', $inst->id)->where('code', strtoupper($code))->first();
        if (! $a || ! hash_equals($a->token_hash, hash('sha256', $token))) {
            abort(404, 'No encontramos una pre-inscripción con ese código y clave.');
        }

        return $a;
    }

    /** Lo que ve la familia en el seguimiento: sin notas internas. */
    public function track(Applicant $a): array
    {
        $a->load(['level', 'period', 'documents', 'payments']);
        $docs = $a->documents->keyBy('admission_requirement_id');
        $settings = $this->ctx->settings($a->institution_id);
        $waitPos = $a->status === 'waitlisted'
            ? Applicant::where('academic_period_id', $a->academic_period_id)->where('academic_level_id', $a->academic_level_id)->where('status', 'waitlisted')->where('decided_at', '<=', $a->decided_at)->count()
            : null;

        return [
            'code' => $a->code, 'name' => $a->fullName(), 'level' => $a->level->name, 'academic_period' => $a->period->name,
            'status' => $a->status, 'status_label' => Applicant::STATUSES[$a->status],
            'message' => match ($a->status) {
                'submitted' => 'Recibimos su pre-inscripción. Cargue los documentos; secretaría los revisará y le agendará las citas con psicología y con coordinación académica.',
                'in_process' => 'El proceso de admisión está en curso. Asista a las citas con el aspirante y los documentos originales.',
                'admitted' => $this->route->paymentProgress($a)['complete']
                    ? 'El aspirante fue admitido y el pago está verificado. Coordinación formalizará la matrícula.'
                    : 'El aspirante fue admitido. Realice el pago de la matrícula y cargue el soporte aquí; secretaría lo verificará.',
                'waitlisted' => 'El grado no tiene cupo por ahora. El aspirante está en lista de espera, en el puesto '.$waitPos.'.',
                'rejected' => 'El aspirante no fue admitido en esta ocasión. Para más información comuníquese con secretaría.',
                'enrolled' => 'Matrícula realizada. Secretaría le entregará los datos de ingreso a la plataforma.',
                default => 'El proceso de admisión terminó.',
            },
            'appointments' => [
                'psychology' => $a->interview_at ? ['at' => $a->interview_at->toIso8601String(), 'place' => $a->interview_place] : null,
                'coordination' => $a->coord_at ? ['at' => $a->coord_at->toIso8601String(), 'place' => $a->coord_place] : null,
            ],
            'commitments' => $a->validated_at && $a->commitments ? ['items' => $a->commitments, 'accepted' => $a->commitments_accepted] : null,
            'payment' => in_array($a->status, ['admitted', 'enrolled'], true) ? [
                ...$this->route->paymentProgress($a), 'instructions' => $settings['payment_instructions'],
                'supports' => $this->route->paymentRows($a)->map(fn ($p) => collect($p)->except(['id'])->all())->values(), 'can_upload' => $this->route->canUploadPayment($a),
            ] : null,
            'can_upload' => $this->canUpload($a),
            'documents' => $this->requirements($a->institution_id, $a->academic_level_id)->map(fn ($r) => [
                ...$this->requirementInfo($r),
                'document' => ($d = $docs->get($r->id)) ? ['file_name' => $d->file_name, 'status' => $d->status, 'status_label' => ApplicantDocument::STATUSES[$d->status], 'comment' => $d->comment, 'uploaded_at' => $d->updated_at?->toIso8601String()] : null,
            ])->values(),
            'accept' => self::MIMES, 'max_kb' => self::MAX_KB,
        ];
    }

    public function upload(Applicant $a, int $requirementId, UploadedFile $file, ?User $by = null): ApplicantDocument
    {
        if (! $this->canUpload($a)) {
            throw new BusinessRuleException('Esta pre-inscripción ya no recibe documentos.', 'uploads_closed');
        }
        $req = $this->requirements($a->institution_id, $a->academic_level_id)->firstWhere('id', $requirementId)
            ?? throw new BusinessRuleException('Ese documento no se pide para este grado.', 'invalid_requirement');
        $existing = ApplicantDocument::where('applicant_id', $a->id)->where('admission_requirement_id', $req->id)->first();
        if ($existing?->status === 'approved') {
            throw new BusinessRuleException('Este documento ya fue aprobado.', 'document_approved');
        }
        $path = $file->storeAs("admissions/{$a->id}", Str::uuid().'.'.strtolower($file->getClientOriginalExtension()), self::DISK);
        if ($existing) {
            Storage::disk(self::DISK)->delete($existing->file_path);
        }
        $doc = ApplicantDocument::updateOrCreate(['applicant_id' => $a->id, 'admission_requirement_id' => $req->id], [
            'file_path' => $path, 'file_name' => Str::limit($file->getClientOriginalName(), 190, ''), 'mime' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(), 'status' => 'pending', 'comment' => null, 'reviewed_by' => null, 'reviewed_at' => null,
        ]);
        $this->event($a, 'document_uploaded', $req->name, $by?->id);

        return $doc;
    }

    // ── Secretaría y coordinación ─────────────────────────────────────────

    public function index(User $user, array $f): array
    {
        $inst = $user->institution_id;
        $target = $this->ctx->target($inst);
        if (! $target) {
            return ['target' => null, 'rows' => [], 'counts' => []];
        }
        $reqs = $this->requirements($inst);
        $all = Applicant::with(['level:id,name', 'documents:id,applicant_id,admission_requirement_id,status', 'payments:id,applicant_id,status,amount'])->where('academic_period_id', $target->id)->where('institution_id', $inst)->get();
        $rows = $all->when(! empty($f['status']), fn ($c) => $c->where('status', $f['status']))
            ->when(! empty($f['level_id']), fn ($c) => $c->where('academic_level_id', (int) $f['level_id']));
        if ($search = Str::lower(Str::ascii(trim($f['search'] ?? '')))) {
            $rows = $rows->filter(fn (Applicant $a) => str_contains(Str::lower(Str::ascii($a->fullName().' '.$a->code.' '.$a->document_number.' '.$a->guardianName())), $search));
        }

        return [
            'target' => ['id' => $target->id, 'name' => $target->name],
            'counts' => collect(Applicant::STATUSES)->map(fn ($l, $k) => $all->where('status', $k)->count())->all() + ['total' => $all->count()],
            'rows' => $rows->sortBy('created_at')->map(function (Applicant $a) use ($reqs) {
                $p = $this->docProgress($a, $reqs);

                return [
                    'id' => $a->id, 'code' => $a->code, 'name' => $a->fullName(), 'level' => $a->level->name, 'level_id' => $a->academic_level_id,
                    'guardian' => $a->guardianName(), 'status' => $a->status, 'status_label' => Applicant::STATUSES[$a->status],
                    'documents' => $p, 'interview_at' => $a->interview_at?->toIso8601String(), 'coord_at' => $a->coord_at?->toIso8601String(),
                    'route' => ['interview' => $a->interview_done_at !== null, 'validated' => $a->validated_at !== null,
                        'payment' => in_array($a->status, ['admitted', 'enrolled'], true) ? $this->route->paymentProgress($a) : null],
                    'created_at' => $a->created_at?->toIso8601String(),
                ];
            })->values(),
        ];
    }

    public function show(User $user, Applicant $a): array
    {
        $this->assertSame($user, $a);
        $a->load(['level', 'period', 'documents.requirement', 'events.user:id,name', 'interviewer:id,name', 'coordinator:id,name', 'interviewDoneBy:id,name',
            'validator:id,name', 'decider:id,name', 'enrollment.group:id,code', 'payments', 'invitation:id,email,created_by']);
        $docs = $a->documents->keyBy('admission_requirement_id');
        $reqs = $this->requirements($a->institution_id, $a->academic_level_id);
        // El test completo es reservado de psicología; quien decide ve el concepto y las recomendaciones.
        $seeTest = $user->can('admissions.interview');
        $seeConcept = $seeTest || $user->can('admissions.decide');
        $free = $this->ctx->freeSeats($a->institution_id, $a->period, $a->academic_level_id);
        $groups = AcademicGroup::where('academic_period_id', $a->academic_period_id)->where('academic_level_id', $a->academic_level_id)->where('is_active', true)->orderBy('code')->get()
            ->map(fn ($g) => ['id' => $g->id, 'code' => $g->code, 'name' => $g->name, 'free' => $g->capacity - $this->enrollments->enrolledCount($g)]);
        $progress = $this->docProgress($a, $reqs);

        return [
            'id' => $a->id, 'code' => $a->code, 'status' => $a->status, 'status_label' => Applicant::STATUSES[$a->status],
            'academic_period' => $a->period->name, 'level' => ['id' => $a->level->id, 'name' => $a->level->name],
            'created_at' => $a->created_at?->toIso8601String(),
            'student' => [
                'name' => $a->fullName(), 'document_type' => $a->document_type, 'document_number' => $a->document_number,
                'birth_date' => $a->birth_date->toDateString(), 'age' => $a->birth_date->age, 'sex' => $a->sex, 'address' => $a->address,
                'previous_school' => $a->previous_school, 'health_insurer' => $a->health_insurer, 'has_disability' => $a->has_disability,
                'family_notes' => $a->family_notes,
            ],
            'guardian' => [
                'name' => $a->guardianName(), 'document' => $a->guardian_document_type.' '.$a->guardian_document_number,
                'relationship' => Guardian::RELATIONSHIPS[$a->guardian_relationship] ?? $a->guardian_relationship, 'email' => $a->guardian_email, 'mobile' => $a->guardian_mobile,
            ],
            'consent_at' => $a->consent_at?->toIso8601String(),
            'documents' => $reqs->map(fn ($r) => [
                ...$this->requirementInfo($r),
                'document' => ($d = $docs->get($r->id)) ? ['id' => $d->id, 'file_name' => $d->file_name, 'size' => $d->size, 'status' => $d->status,
                    'status_label' => ApplicantDocument::STATUSES[$d->status], 'comment' => $d->comment, 'uploaded_at' => $d->updated_at?->toIso8601String()] : null,
            ])->values(),
            'progress' => $progress,
            'invited' => $a->invitation_id !== null,
            'appointments' => [
                'psychology' => ['at' => $a->interview_at?->toIso8601String(), 'place' => $a->interview_place, 'user_id' => $a->interviewer_id, 'user' => $a->interviewer?->name],
                'coordination' => ['at' => $a->coord_at?->toIso8601String(), 'place' => $a->coord_place, 'user_id' => $a->coordinator_id, 'user' => $a->coordinator?->name],
            ],
            'staff' => $user->can('admissions.manage') ? $this->route->staffOptions($a->institution_id) : null,
            'interview' => [
                'done_at' => $a->interview_done_at?->toIso8601String(), 'by' => $a->interviewDoneBy?->name,
                'concept' => $seeConcept ? $a->interview_concept : null, 'concept_label' => $seeConcept && $a->interview_concept ? Applicant::CONCEPTS[$a->interview_concept] : null,
                'recommendations' => $seeConcept ? $a->interview_recommendations : null,
                'test' => $seeTest ? $a->interview_test : null, 'notes' => $seeTest ? $a->interview_notes : null,
                'template' => $seeTest ? $this->route->testTemplate($a->institution_id) : null,
            ],
            'validation' => [
                'at' => $a->validated_at?->toIso8601String(), 'by' => $a->validator?->name, 'result' => $a->validation_result,
                'result_label' => $a->validation_result ? Applicant::VALIDATIONS[$a->validation_result] : null,
                'notes' => $user->can('admissions.decide') ? $a->validation_notes : null,
                'commitments' => $a->commitments ?? [], 'accepted' => $a->commitments_accepted,
            ],
            'payment' => [...$this->route->paymentProgress($a), 'supports' => $this->route->paymentRows($a)],
            'blockers' => $this->route->admissionBlockers($a, $progress),
            'decision' => ['by' => $a->decider?->name, 'at' => $a->decided_at?->toIso8601String(), 'note' => $user->can('admissions.decide') || $user->can('admissions.manage') ? $a->decision_note : null],
            'free_seats' => $free, 'groups' => $groups,
            'enrollment' => $a->enrollment ? ['id' => $a->enrollment->id, 'group' => $a->enrollment->group?->code, 'student_id' => $a->student_id] : null,
            'events' => $a->events->sortByDesc('id')->map(fn (ApplicantEvent $e) => ['action' => ApplicantEvent::ACTIONS[$e->action] ?? $e->action, 'comment' => $e->comment, 'by' => $e->user?->name ?? 'Familia', 'at' => $e->created_at?->toIso8601String()])->values(),
            'can' => [
                'review' => $user->can('admissions.manage') && $this->canUpload($a),
                'upload' => $user->can('admissions.manage') && $this->canUpload($a),
                'schedule' => $user->can('admissions.manage') && in_array($a->status, ['submitted', 'in_process', 'waitlisted'], true),
                'interview' => $user->can('admissions.interview') && in_array($a->status, ['in_process', 'waitlisted'], true),
                'validate' => $user->can('admissions.decide') && in_array($a->status, ['in_process', 'waitlisted', 'admitted'], true),
                'decide' => $user->can('admissions.decide') && in_array($a->status, ['submitted', 'in_process', 'waitlisted', 'admitted', 'rejected'], true),
                'verify_payment' => $user->can('admissions.manage') && $a->status === 'admitted',
                'upload_payment' => $user->can('admissions.manage') && $this->route->canUploadPayment($a),
                'enroll' => $user->can('admissions.decide') && $a->status === 'admitted',
                'withdraw' => $user->can('admissions.manage') && ! in_array($a->status, ['enrolled', 'withdrawn'], true),
            ],
        ];
    }

    public function download(User $user, Applicant $a, ApplicantDocument $d): StreamedResponse
    {
        $this->assertSame($user, $a);
        abort_unless($d->applicant_id === $a->id && Storage::disk(self::DISK)->exists($d->file_path), 404);
        $this->audit->log('admissions.document_downloaded', $a, [], ['requirement' => $d->admission_requirement_id]);

        return Storage::disk(self::DISK)->download($d->file_path, $d->file_name);
    }

    public function reviewDocument(User $user, Applicant $a, ApplicantDocument $d, string $status, ?string $comment): void
    {
        $this->assertSame($user, $a);
        abort_unless($d->applicant_id === $a->id, 404);
        $d->loadMissing('requirement');
        if ($status === 'rejected' && trim((string) $comment) === '') {
            throw new BusinessRuleException('Escriba por qué se rechaza el documento: la familia lo verá.', 'comment_required');
        }
        $d->update(['status' => $status, 'comment' => $comment ? trim($comment) : null, 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
        $this->event($a, $status === 'approved' ? 'document_approved' : 'document_rejected', $d->requirement?->name.($comment ? ': '.$comment : ''), $user->id);
    }

    /** Coordinación cambia el estado: en proceso, admitido, lista de espera o no admitido. */
    public function decide(User $user, Applicant $a, string $decision, ?string $note): void
    {
        $this->assertSame($user, $a);
        if (! in_array($a->status, ['submitted', 'in_process', 'waitlisted', 'admitted', 'rejected'], true)) {
            throw new BusinessRuleException('El estado ya no se puede cambiar.', 'invalid_status');
        }
        if ($decision === $a->status) {
            throw new BusinessRuleException('El aspirante ya está en ese estado.', 'same_status');
        }
        $a->loadMissing(['period', 'level', 'documents', 'payments']);
        if ($decision === 'rejected' && trim((string) $note) === '') {
            throw new BusinessRuleException('Registre el motivo de la decisión (uso interno).', 'note_required');
        }
        if ($a->status === 'admitted' && $a->payments->contains('status', 'verified') && $decision !== 'admitted') {
            throw new BusinessRuleException('El aspirante ya tiene un pago verificado. Si la familia desiste, registre el desistimiento y gestione la devolución en Finanzas.', 'payment_verified');
        }
        if ($decision === 'admitted') {
            $blockers = $this->route->admissionBlockers($a, $this->docProgress($a, $this->requirements($a->institution_id)));
            if ($blockers) {
                throw new BusinessRuleException(implode(' ', $blockers), 'route_incomplete');
            }
            if ($this->ctx->freeSeats($a->institution_id, $a->period, $a->academic_level_id) <= 0) {
                throw new BusinessRuleException('No hay cupos libres en '.$a->level->name.'. Déjelo en lista de espera.', 'no_seats');
            }
        }
        $isDecision = in_array($decision, ['admitted', 'waitlisted', 'rejected'], true);
        $a->update(['status' => $decision, 'decision_note' => $note ? trim($note) : ($isDecision ? null : $a->decision_note),
            'decided_by' => $isDecision ? $user->id : null, 'decided_at' => $isDecision ? now() : null]);
        $this->event($a, $decision, $note ? Str::limit(trim($note), 200) : null, $user->id);
        $this->audit->log('admissions.applicant_'.$decision, $a, [], ['code' => $a->code]);

        if ($decision === 'admitted') {
            $pay = $this->route->paymentProgress($a);
            $instructions = $this->ctx->settings($a->institution_id)['payment_instructions'];
            $this->route->notifyFamily($a, 'Aspirante admitido', array_values(array_filter([
                $a->fullName().' fue admitido(a) para '.$a->level->name.'. ¡Bienvenidos!',
                $pay['expected'] ? 'El valor de la matrícula es $ '.number_format($pay['expected'], 0, ',', '.').'.' : null,
                $instructions ? 'Cómo pagar: '.$instructions : null,
                'Después de pagar, cargue el soporte en el enlace de seguimiento que recibió al inscribirse. Secretaría lo verificará y coordinación formalizará la matrícula.',
            ])));
        }
    }

    public function withdraw(User $user, Applicant $a, ?string $reason): void
    {
        $this->assertSame($user, $a);
        if (in_array($a->status, ['enrolled', 'withdrawn'], true)) {
            throw new BusinessRuleException('El proceso ya terminó.', 'invalid_status');
        }
        $a->update(['status' => 'withdrawn']);
        $this->event($a, 'withdrawn', $reason, $user->id);
    }

    /**
     * Matricula al admitido: crea su ficha y la del acudiente, lo inscribe en el grupo y abre la cuenta de la familia
     * con una clave temporal que se muestra una sola vez.
     */
    public function enroll(User $user, Applicant $a, int $groupId): array
    {
        $this->assertSame($user, $a);
        if ($a->status !== 'admitted') {
            throw new BusinessRuleException('Solo se matriculan aspirantes admitidos.', 'not_admitted');
        }
        if (! $this->route->paymentProgress($a)['complete']) {
            throw new BusinessRuleException('Secretaría aún no ha verificado el pago de la matrícula.', 'payment_pending');
        }
        $group = AcademicGroup::with('period')->where('academic_period_id', $a->academic_period_id)->where('academic_level_id', $a->academic_level_id)->findOrFail($groupId);
        $account = null;
        $password = null;

        $student = DB::transaction(function () use ($a, $group, &$account, &$password) {
            $student = $this->students->create($a->institution_id, [
                'person' => [
                    'document_type' => $a->document_type, 'document_number' => $a->document_number, 'first_name' => $a->first_name, 'middle_name' => $a->middle_name,
                    'last_name' => $a->last_name, 'second_last_name' => $a->second_last_name, 'birth_date' => $a->birth_date->toDateString(), 'sex' => $a->sex, 'address' => $a->address,
                ],
                'previous_school' => $a->previous_school, 'admission_date' => now()->toDateString(),
                'profile' => ['health_insurer' => $a->health_insurer, 'has_disability' => $a->has_disability],
                'guardians' => [[
                    'person' => ['document_type' => $a->guardian_document_type, 'document_number' => $a->guardian_document_number, 'first_name' => $a->guardian_first_name,
                        'last_name' => $a->guardian_last_name, 'email' => $a->guardian_email, 'mobile' => $a->guardian_mobile, 'address' => $a->address],
                    'relationship' => $a->guardian_relationship, 'is_primary' => true, 'lives_with_student' => true, 'can_pick_up' => true, 'is_financial_responsible' => true,
                ]],
            ]);
            $enrollment = $this->enrollments->enroll($student, $group);
            $a->update(['status' => 'enrolled', 'student_id' => $student->id, 'enrollment_id' => $enrollment->id]);

            // Cuenta de la familia: si ya tiene una (hermanos), se reutiliza.
            $gPerson = $student->guardians()->with('person')->first()->person;
            $account = User::where('person_id', $gPerson->id)->first();
            if (! $account && ! User::where('email', $a->guardian_email)->exists()) {
                $password = Str::password(10, symbols: false);
                $account = User::create(['name' => $gPerson->full_name, 'email' => $a->guardian_email, 'password' => Hash::make($password),
                    'must_change_password' => true, 'is_active' => true, 'institution_id' => $a->institution_id, 'person_id' => $gPerson->id]);
                $account->assignRole(Role::where('name', RoleName::Guardian->value)->firstOrFail());
            }

            return $student;
        });
        $this->event($a, 'enrolled', $group->code, $user->id);
        $this->audit->log('admissions.applicant_enrolled', $a, [], ['code' => $a->code, 'student_id' => $student->id, 'group' => $group->code]);
        try {
            $this->route->registerInFinance($a, $student);
        } catch (\Throwable $e) {
            report($e); // la matrícula queda hecha; tesorería puede registrar el pago a mano
        }
        $this->route->notifyFamily($a, 'Matrícula realizada', [
            $a->fullName().' quedó matriculado(a) en '.$group->code.' para el '.Str::lower($a->period->name ?? 'año lectivo').'.',
            'Secretaría le entregará los datos de ingreso a la plataforma. Al entrar por primera vez deberá crear su propia contraseña.',
        ]);

        return [
            'student_id' => $student->id, 'enrollment_id' => $a->enrollment_id, 'group' => $group->code,
            'account' => $account ? ['email' => $account->email, 'temporary_password' => $password, 'existing' => $password === null] : null,
        ];
    }

    // ── Requisitos ────────────────────────────────────────────────────────

    /** @return Collection<int, AdmissionRequirement> */
    public function requirements(int $inst, ?int $levelId = null): Collection
    {
        return AdmissionRequirement::where('institution_id', $inst)->where('is_active', true)->orderBy('sort')->orderBy('id')->get()
            ->when($levelId !== null, fn ($c) => $c->filter(fn ($r) => $r->appliesTo($levelId))->values());
    }

    public function requirementInfo(AdmissionRequirement $r): array
    {
        return ['id' => $r->id, 'name' => $r->name, 'description' => $r->description, 'required' => $r->is_required, 'level_ids' => $r->level_ids ? array_map('intval', $r->level_ids) : null];
    }

    /** @param list<array{id?: ?int, name: string, description?: ?string, level_ids?: ?list<int>, is_required: bool}> $items */
    public function saveRequirements(User $user, array $items): Collection
    {
        $inst = $user->institution_id;
        DB::transaction(function () use ($inst, $items) {
            $keep = [];
            foreach (array_values($items) as $i => $item) {
                $r = ! empty($item['id']) ? AdmissionRequirement::where('institution_id', $inst)->findOrFail($item['id']) : new AdmissionRequirement(['institution_id' => $inst]);
                $r->fill(['name' => $item['name'], 'description' => $item['description'] ?? null, 'level_ids' => ! empty($item['level_ids']) ? array_values($item['level_ids']) : null,
                    'is_required' => (bool) $item['is_required'], 'sort' => $i, 'is_active' => true])->save();
                $keep[] = $r->id;
            }
            // Los que ya tienen documentos cargados se desactivan en lugar de borrarse.
            AdmissionRequirement::where('institution_id', $inst)->whereNotIn('id', $keep ?: [0])->get()->each(
                fn ($r) => ApplicantDocument::where('admission_requirement_id', $r->id)->exists() ? $r->update(['is_active' => false]) : $r->delete()
            );
        });
        $this->audit->log('admissions.requirements_updated', null, [], ['count' => count($items)]);

        return $this->requirements($inst);
    }

    // ── Apoyo ─────────────────────────────────────────────────────────────

    /** @param Collection<int, AdmissionRequirement> $reqs */
    private function docProgress(Applicant $a, Collection $reqs): array
    {
        $mine = $reqs->filter(fn ($r) => $r->appliesTo($a->academic_level_id));
        $docs = $a->documents->keyBy('admission_requirement_id');
        $required = $mine->where('is_required', true);

        return [
            'required' => $required->count(),
            'approved' => $required->filter(fn ($r) => $docs->get($r->id)?->status === 'approved')->count(),
            'pending_review' => $mine->filter(fn ($r) => $docs->get($r->id)?->status === 'pending')->count(),
            'rejected' => $mine->filter(fn ($r) => $docs->get($r->id)?->status === 'rejected')->count(),
            'missing' => $required->filter(fn ($r) => $docs->get($r->id)?->status !== 'approved')->pluck('name')->values()->all(),
        ];
    }

    private function canUpload(Applicant $a): bool
    {
        return in_array($a->status, ['submitted', 'in_process', 'waitlisted', 'admitted'], true);
    }

    private function newCode(string $yy): string
    {
        do {
            $code = 'A'.$yy.'-'.Str::upper(Str::random(6));
        } while (! preg_match('/^A\d{2}-[A-Z0-9]{6}$/', $code) || Applicant::where('code', $code)->exists());

        return $code;
    }

    private function event(Applicant $a, string $action, ?string $comment, ?int $userId): void
    {
        ApplicantEvent::create(['applicant_id' => $a->id, 'action' => $action, 'comment' => $comment ? Str::limit($comment, 490) : null, 'user_id' => $userId]);
    }

    /** @return Collection<int, int> */
    private function staff(int $inst, string $permission): Collection
    {
        return User::where('institution_id', $inst)->where('is_active', true)->get()->filter(fn (User $u) => $u->can($permission))->pluck('id');
    }

    private function assertSame(User $user, Applicant $a): void
    {
        abort_unless($a->institution_id === $user->institution_id, 404);
    }
}
