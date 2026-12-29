<?php

namespace App\Services\Admissions;

use App\Exceptions\BusinessRuleException;
use App\Mail\AdmissionMail;
use App\Models\AcademicLevel;
use App\Models\AdmissionInvitation;
use App\Models\Applicant;
use App\Models\ApplicantEvent;
use App\Models\ApplicantPayment;
use App\Models\Charge;
use App\Models\FeeSchedule;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Finance\LedgerService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ruta de admisión de un aspirante nuevo:
 *  1. secretaría envía por correo el enlace de inscripción y, con los documentos, agenda las citas con psicología y coordinación;
 *  2. psicología registra el test de la entrevista (sin él no avanza la ruta);
 *  3. coordinación académica valida y fija los compromisos;
 *  4. coordinación cambia el estado (en proceso, admitido, matriculado);
 *  5. secretaría verifica el pago con los soportes que sube la familia.
 */
class AdmissionRouteService
{
    public const TEST_KEY = 'admissions.interview_test';

    /** Preguntas por defecto del test de entrevista (orientación pedagógica, no clínica). Psicología puede cambiarlas. */
    public const DEFAULT_TEST = [
        ['key' => 'motivo', 'text' => 'Motivo por el que la familia busca el colegio', 'type' => 'text'],
        ['key' => 'familia', 'text' => 'Composición y dinámica familiar (con quién vive, rutinas, acompañamiento en casa)', 'type' => 'text'],
        ['key' => 'escolaridad', 'text' => 'Experiencia escolar previa (desempeño, cambios de colegio, dificultades)', 'type' => 'text'],
        ['key' => 'habitos', 'text' => 'Hábitos de estudio y autonomía', 'type' => 'text'],
        ['key' => 'relaciones', 'text' => 'Relación con compañeros y adultos', 'type' => 'text'],
        ['key' => 'emociones', 'text' => 'Manejo de las emociones y de la frustración', 'type' => 'text'],
        ['key' => 'intereses', 'text' => 'Intereses, fortalezas y talentos', 'type' => 'text'],
        ['key' => 'apoyos', 'text' => 'Apoyos o tratamientos que informa la familia (terapias, valoraciones, PIAR)', 'type' => 'text'],
        ['key' => 'expectativas', 'text' => 'Expectativas de la familia frente al colegio', 'type' => 'text'],
        ['key' => 'disposicion', 'text' => 'Disposición del aspirante durante la entrevista', 'type' => 'scale'],
        ['key' => 'comunicacion', 'text' => 'Comunicación y expresión', 'type' => 'scale'],
        ['key' => 'normas', 'text' => 'Aceptación de normas y límites', 'type' => 'scale'],
        ['key' => 'compromiso', 'text' => 'Compromiso de la familia con el proceso formativo', 'type' => 'scale'],
    ];

    public function __construct(
        private readonly AdmissionContext $ctx,
        private readonly AdmissionMailer $mailer,
        private readonly AuditLogger $audit,
    ) {}

    // ── Test de entrevista ────────────────────────────────────────────────

    /** @return list<array{key: string, text: string, type: string}> */
    public function testTemplate(int $inst): array
    {
        $v = InstitutionSetting::where('institution_id', $inst)->where('key', self::TEST_KEY)->value('value');

        return is_array($v) && ! empty($v['questions']) ? array_values($v['questions']) : self::DEFAULT_TEST;
    }

    /** @param list<array{key?: ?string, text: string, type: string}> $questions */
    public function saveTestTemplate(User $user, array $questions): array
    {
        $used = [];
        $clean = [];
        foreach ($questions as $q) {
            $key = Str::slug($q['key'] ?? '') ?: Str::slug(Str::limit($q['text'], 30, '')) ?: 'p';
            $base = $key;
            for ($i = 2; in_array($key, $used, true); $i++) {
                $key = $base.'-'.$i;
            }
            $used[] = $key;
            $clean[] = ['key' => $key, 'text' => trim($q['text']), 'type' => $q['type'] === 'scale' ? 'scale' : 'text'];
        }
        InstitutionSetting::updateOrCreate(['institution_id' => $user->institution_id, 'key' => self::TEST_KEY], [
            'value' => ['questions' => $clean], 'description' => 'Preguntas del test de la entrevista de admisión', 'updated_by' => $user->id,
        ]);
        $this->audit->log('admissions.interview_test_updated', null, [], ['questions' => count($clean)]);

        return $clean;
    }

    // ── Invitaciones ──────────────────────────────────────────────────────

    public function invitations(User $user): Collection
    {
        $target = $this->ctx->target($user->institution_id);
        if (! $target) {
            return collect();
        }

        return AdmissionInvitation::with(['level:id,name', 'creator:id,name', 'applicant:id,invitation_id,code,first_name,middle_name,last_name,second_last_name'])
            ->where('institution_id', $user->institution_id)->where('academic_period_id', $target->id)->latest('id')->limit(300)->get()
            ->map(fn (AdmissionInvitation $i) => $this->invitationRow($i))->values();
    }

    public function invitationRow(AdmissionInvitation $i): array
    {
        return [
            'id' => $i->id, 'guardian_name' => $i->guardian_name, 'email' => $i->email, 'level' => $i->level?->name,
            'state' => $i->state(), 'sent_count' => $i->sent_count, 'last_sent_at' => $i->last_sent_at?->toIso8601String(),
            'expires_at' => $i->expires_at->toIso8601String(), 'used_at' => $i->used_at?->toIso8601String(), 'by' => $i->creator?->name,
            'applicant' => $i->applicant ? ['id' => $i->applicant->id, 'code' => $i->applicant->code, 'name' => $i->applicant->fullName()] : null,
        ];
    }

    /** @return array{invitation: array, url: string, mail_sent: bool} */
    public function invite(User $user, array $data): array
    {
        $inst = $user->institution_id;
        $target = $this->ctx->target($inst) ?? throw new BusinessRuleException('Primero prepare el año lectivo siguiente.', 'no_target');
        $levelId = $data['academic_level_id'] ?? null;
        if ($levelId && ! AcademicLevel::whereKey($levelId)->whereHas('program', fn ($q) => $q->where('institution_id', $inst))->exists()) {
            throw new BusinessRuleException('Elija un grado válido.', 'invalid_level');
        }
        $inv = AdmissionInvitation::create([
            'institution_id' => $inst, 'academic_period_id' => $target->id, 'academic_level_id' => $levelId,
            'guardian_name' => trim($data['guardian_name']), 'email' => Str::lower(trim($data['email'])), 'token_hash' => '',
            'expires_at' => now()->addDays(AdmissionInvitation::DAYS), 'created_by' => $user->id,
        ]);
        [$url, $sent] = $this->sendInvitation($inv);
        $this->audit->log('admissions.invitation_sent', $inv, [], ['mail_sent' => $sent]);

        return ['invitation' => $this->invitationRow($inv->fresh(['level', 'creator', 'applicant'])), 'url' => $url, 'mail_sent' => $sent];
    }

    /** Reenvía con un enlace nuevo (el anterior deja de servir) y renueva el plazo. */
    public function resend(User $user, AdmissionInvitation $inv): array
    {
        abort_unless($inv->institution_id === $user->institution_id, 404);
        if ($inv->used_at) {
            throw new BusinessRuleException('La familia ya usó este enlace para inscribir al aspirante.', 'invitation_used');
        }
        $inv->update(['expires_at' => now()->addDays(AdmissionInvitation::DAYS)]);
        [$url, $sent] = $this->sendInvitation($inv);
        $this->audit->log('admissions.invitation_resent', $inv, [], ['mail_sent' => $sent]);

        return ['invitation' => $this->invitationRow($inv->fresh(['level', 'creator', 'applicant'])), 'url' => $url, 'mail_sent' => $sent];
    }

    /** @return array{0: string, 1: bool} */
    private function sendInvitation(AdmissionInvitation $inv): array
    {
        $token = Str::random(40);
        $inst = Institution::findOrFail($inv->institution_id);
        $url = AdmissionMailer::frontendUrl('inscripciones/'.$inst->code.'?invitacion='.$token);
        $inv->forceFill(['token_hash' => hash('sha256', $token)])->save();
        $sent = $this->mailer->send($inv->email, new AdmissionMail($inst->name, 'Inscripción de aspirante', 'Hola, '.$inv->guardian_name.'.', [
            'Gracias por su interés en '.$inst->name.'. Para iniciar el proceso de admisión, registre la información básica del aspirante en el siguiente enlace.',
            'Después de enviarla podrá cargar los documentos y consultar el avance. Secretaría revisará la información y le confirmará las citas con psicología y con coordinación académica.',
            'El enlace vence el '.$inv->expires_at->translatedFormat('j \d\e F \d\e Y').'.',
        ], 'Inscribir al aspirante', $url));
        $inv->update(['mail_status' => $sent ? 'sent' : 'failed', 'sent_count' => $inv->sent_count + 1, 'last_sent_at' => now()]);

        return [$url, $sent];
    }

    public function findInvitation(int $inst, ?string $token): ?AdmissionInvitation
    {
        if (! $token || ! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }
        $inv = AdmissionInvitation::where('institution_id', $inst)->where('token_hash', hash('sha256', $token))->first();

        return $inv && ! $inv->used_at && $inv->expires_at->isFuture() ? $inv : null;
    }

    // ── Citas ─────────────────────────────────────────────────────────────

    /** Personas que pueden atender cada cita: psicología (entrevista) y coordinación (validación). */
    public function staffOptions(int $inst): array
    {
        $users = User::where('institution_id', $inst)->where('is_active', true)->orderBy('name')->get();
        $pick = fn (string $perm) => $users->filter(fn (User $u) => $u->can($perm))->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values();

        return ['psychology' => $pick('admissions.interview'), 'coordination' => $pick('admissions.decide')];
    }

    public function scheduleAppointments(User $user, Applicant $a, array $data): void
    {
        $this->assertSame($user, $a);
        if (! in_array($a->status, ['submitted', 'in_process', 'waitlisted'], true)) {
            throw new BusinessRuleException('No se pueden agendar citas en este estado.', 'invalid_status');
        }
        $staff = $this->staffOptions($a->institution_id);
        foreach (['interviewer_id' => 'psychology', 'coordinator_id' => 'coordination'] as $field => $list) {
            if (! empty($data[$field]) && ! $staff[$list]->contains('id', (int) $data[$field])) {
                throw new BusinessRuleException($list === 'psychology' ? 'Elija a alguien de psicología u orientación.' : 'Elija a alguien de coordinación académica.', 'invalid_staff');
            }
        }
        $before = [$a->interview_at?->toIso8601String(), $a->coord_at?->toIso8601String()];
        $a->fill([
            'interview_at' => $data['interview_at'] ?? $a->interview_at, 'interview_place' => $data['interview_place'] ?? $a->interview_place,
            'interviewer_id' => $data['interviewer_id'] ?? $a->interviewer_id,
            'coord_at' => $data['coord_at'] ?? $a->coord_at, 'coord_place' => $data['coord_place'] ?? $a->coord_place,
            'coordinator_id' => $data['coordinator_id'] ?? $a->coordinator_id,
        ]);
        if ($a->status === 'submitted') {
            $a->status = 'in_process';
        }
        $a->save();
        $a->load(['interviewer:id,name', 'coordinator:id,name']);
        $this->event($a, 'appointments', $this->appointmentsText($a), $user->id);

        if ($before !== [$a->interview_at?->toIso8601String(), $a->coord_at?->toIso8601String()]) {
            $lines = ['Programamos las citas del proceso de admisión de '.$a->fullName().':'];
            if ($a->interview_at) {
                $lines[] = 'Entrevista con psicología: '.$this->when($a->interview_at).($a->interview_place ? ', '.$a->interview_place : '').'.';
            }
            if ($a->coord_at) {
                $lines[] = 'Cita con coordinación académica: '.$this->when($a->coord_at).($a->coord_place ? ', '.$a->coord_place : '').'.';
            }
            $lines[] = 'Asistan el aspirante y su acudiente. Si no pueden asistir, comuníquese con la secretaría del colegio.';
            $this->notifyFamily($a, 'Citas del proceso de admisión', $lines);
        }
    }

    // ── Psicología ────────────────────────────────────────────────────────

    /**
     * @param  array<string, string|int|null>  $answers  respuesta por clave de pregunta
     */
    public function saveInterview(User $user, Applicant $a, array $answers, string $concept, ?string $recommendations, ?string $notes): void
    {
        $this->assertSame($user, $a);
        if (! in_array($a->status, ['in_process', 'waitlisted'], true)) {
            throw new BusinessRuleException('Primero secretaría debe agendar la entrevista.', 'invalid_status');
        }
        $missing = [];
        $test = [];
        foreach ($this->testTemplate($a->institution_id) as $q) {
            $v = $answers[$q['key']] ?? null;
            if ($q['type'] === 'scale') {
                $v = is_numeric($v) && (int) $v >= 1 && (int) $v <= 5 ? (int) $v : null;
            } else {
                $v = is_string($v) && trim($v) !== '' ? Str::limit(trim($v), 2000, '') : null;
            }
            if ($v === null) {
                $missing[] = $q['text'];
            }
            $test[] = ['key' => $q['key'], 'text' => $q['text'], 'type' => $q['type'], 'answer' => $v];
        }
        if ($missing) {
            throw new BusinessRuleException('Responda todas las preguntas del test. Faltan '.count($missing).': '.Str::limit(implode('; ', $missing), 200).'.', 'test_incomplete');
        }
        if ($concept !== 'favorable' && trim((string) $recommendations) === '') {
            throw new BusinessRuleException('Escriba las recomendaciones o el motivo del concepto.', 'recommendations_required');
        }
        $first = $a->interview_done_at === null;
        $a->update([
            'interview_test' => $test, 'interview_concept' => $concept, 'interview_recommendations' => trim((string) $recommendations) ?: null,
            'interview_notes' => $notes !== null ? (trim($notes) ?: null) : $a->interview_notes,
            'interview_done_by' => $user->id, 'interview_done_at' => now(),
        ]);
        $this->event($a, 'interview_test', ($first ? '' : 'Actualizado · ').Applicant::CONCEPTS[$concept], $user->id);
        $this->audit->log('admissions.interview_recorded', $a, [], ['code' => $a->code, 'concept' => $concept]);
    }

    // ── Coordinación académica ────────────────────────────────────────────

    /** @param list<string> $commitments */
    public function validate(User $user, Applicant $a, string $result, ?string $notes, array $commitments, bool $accepted): void
    {
        $this->assertSame($user, $a);
        if (! in_array($a->status, ['in_process', 'waitlisted', 'admitted'], true)) {
            throw new BusinessRuleException('La validación ya no se puede cambiar en este estado.', 'invalid_status');
        }
        if (! $a->interview_done_at) {
            throw new BusinessRuleException('Falta el test de la entrevista con psicología: sin él no avanza la ruta de admisión.', 'interview_missing');
        }
        $commitments = array_values(array_filter(array_map(fn ($c) => Str::limit(trim((string) $c), 300, ''), $commitments), fn ($c) => $c !== ''));
        if ($result === 'with_commitments' && ! $commitments) {
            throw new BusinessRuleException('Escriba al menos un compromiso.', 'commitments_required');
        }
        if ($result === 'not_approved' && trim((string) $notes) === '') {
            throw new BusinessRuleException('Escriba el motivo (uso interno).', 'notes_required');
        }
        $a->update([
            'validation_result' => $result, 'validation_notes' => trim((string) $notes) ?: null, 'commitments' => $commitments ?: null,
            'commitments_accepted' => $commitments ? $accepted : false, 'validated_by' => $user->id, 'validated_at' => now(),
        ]);
        $this->event($a, 'validated', Applicant::VALIDATIONS[$result].($commitments ? ' · '.count($commitments).' compromiso(s)'.($accepted ? ', aceptados' : ', sin aceptar') : ''), $user->id);
        $this->audit->log('admissions.applicant_validated', $a, [], ['code' => $a->code, 'result' => $result]);
    }

    /** Lo que falta para poder admitir: la ruta en orden. @return list<string> */
    public function admissionBlockers(Applicant $a, array $docProgress): array
    {
        $out = [];
        if ($docProgress['missing']) {
            $out[] = 'Faltan documentos obligatorios aprobados: '.implode(', ', $docProgress['missing']).'.';
        }
        if (! $a->interview_done_at) {
            $out[] = 'Falta el test de la entrevista con psicología.';
        }
        if (! $a->validated_at) {
            $out[] = 'Falta la validación de coordinación académica.';
        } elseif ($a->validation_result === 'not_approved') {
            $out[] = 'La validación de coordinación quedó en «No cumple».';
        } elseif ($a->commitments && ! $a->commitments_accepted) {
            $out[] = 'La familia aún no acepta los compromisos.';
        }

        return $out;
    }

    // ── Pago ──────────────────────────────────────────────────────────────

    /** Valor de la matrícula del grado en el año destino, según las tarifas de Finanzas (null si no hay tarifa). */
    public function expectedPayment(Applicant $a): ?int
    {
        $s = FeeSchedule::where('academic_period_id', $a->academic_period_id)
            ->where(fn ($q) => $q->whereNull('academic_level_id')->orWhere('academic_level_id', $a->academic_level_id))
            ->whereHas('concept', fn ($q) => $q->where('kind', 'enrollment')->where('is_active', true))
            ->orderByRaw('academic_level_id is null')->first();

        return $s ? (int) $s->amount : null;
    }

    /** @return array{expected: ?int, verified: int, pending: int, complete: bool} */
    public function paymentProgress(Applicant $a): array
    {
        $a->loadMissing('payments');
        $expected = $this->expectedPayment($a);
        $verified = (int) $a->payments->where('status', 'verified')->sum('amount');
        $hasVerified = $a->payments->contains('status', 'verified');

        return [
            'expected' => $expected, 'verified' => $verified, 'pending' => $a->payments->where('status', 'pending')->count(),
            'complete' => $hasVerified && ($expected === null || $verified >= $expected),
        ];
    }

    public function paymentRows(Applicant $a): Collection
    {
        return $a->payments->sortBy('id')->map(fn (ApplicantPayment $p) => [
            'id' => $p->id, 'file_name' => $p->file_name, 'amount' => $p->amount, 'paid_on' => $p->paid_on->toDateString(), 'reference' => $p->reference,
            'status' => $p->status, 'status_label' => ApplicantPayment::STATUSES[$p->status], 'comment' => $p->comment,
            'uploaded_at' => $p->created_at?->toIso8601String(), 'reviewed_at' => $p->reviewed_at?->toIso8601String(),
        ])->values();
    }

    public function canUploadPayment(Applicant $a): bool
    {
        return $a->status === 'admitted' && ! $this->paymentProgress($a)['complete'];
    }

    public function uploadPayment(Applicant $a, UploadedFile $file, int $amount, string $paidOn, ?string $reference, ?User $by = null): ApplicantPayment
    {
        if (! $this->canUploadPayment($a)) {
            throw new BusinessRuleException($a->status === 'admitted' ? 'El pago ya fue verificado.' : 'El soporte de pago se carga cuando el aspirante es admitido.', 'payment_closed');
        }
        if ($a->payments()->where('status', 'pending')->count() >= 5) {
            throw new BusinessRuleException('Hay varios soportes por verificar. Espere la revisión de secretaría.', 'too_many_pending');
        }
        $path = $file->storeAs("admissions/{$a->id}/payments", Str::uuid().'.'.strtolower($file->getClientOriginalExtension()), ApplicantService::DISK);
        $p = ApplicantPayment::create([
            'applicant_id' => $a->id, 'file_path' => $path, 'file_name' => Str::limit($file->getClientOriginalName(), 190, ''), 'mime' => (string) $file->getMimeType(),
            'size' => (int) $file->getSize(), 'amount' => $amount, 'paid_on' => $paidOn, 'reference' => $reference ? Str::limit(trim($reference), 80, '') : null,
            'status' => 'pending', 'uploaded_by' => $by?->id,
        ]);
        $this->event($a, 'payment_uploaded', '$ '.number_format($amount, 0, ',', '.'), $by?->id);

        return $p;
    }

    public function reviewPayment(User $user, Applicant $a, ApplicantPayment $p, string $status, ?string $comment): void
    {
        $this->assertSame($user, $a);
        abort_unless($p->applicant_id === $a->id, 404);
        if ($p->status !== 'pending') {
            throw new BusinessRuleException('Este soporte ya fue revisado.', 'already_reviewed');
        }
        if ($status === 'rejected' && trim((string) $comment) === '') {
            throw new BusinessRuleException('Escriba por qué se rechaza el soporte: la familia lo verá.', 'comment_required');
        }
        $p->update(['status' => $status, 'comment' => $comment ? Str::limit(trim($comment), 300, '') : null, 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
        $this->event($a, $status === 'verified' ? 'payment_verified' : 'payment_rejected', '$ '.number_format($p->amount, 0, ',', '.').($comment ? ': '.$comment : ''), $user->id);
        $this->audit->log('admissions.payment_'.$status, $a, [], ['code' => $a->code, 'amount' => $p->amount]);
        if ($status === 'rejected') {
            $this->notifyFamily($a, 'Soporte de pago rechazado', ['Secretaría revisó el soporte de pago de '.$a->fullName().' y no lo pudo verificar: '.trim((string) $comment).'.',
                'Cargue un nuevo soporte desde el enlace de seguimiento que recibió al inscribirse.']);
        }
    }

    public function downloadPayment(User $user, Applicant $a, ApplicantPayment $p): StreamedResponse
    {
        $this->assertSame($user, $a);
        abort_unless($p->applicant_id === $a->id && Storage::disk(ApplicantService::DISK)->exists($p->file_path), 404);
        $this->audit->log('admissions.payment_downloaded', $a, [], ['payment' => $p->id]);

        return Storage::disk(ApplicantService::DISK)->download($p->file_path, $p->file_name);
    }

    /** Al matricular, los soportes verificados quedan como pagos en Finanzas (aplicados a la matrícula y siguientes cuotas). */
    public function registerInFinance(Applicant $a, Student $student): int
    {
        $ledger = app(LedgerService::class);
        $done = 0;
        foreach ($a->payments()->where('status', 'verified')->whereNull('finance_payment_id')->orderBy('id')->get() as $p) {
            $due = (int) Charge::where('student_id', $student->id)->whereIn('status', Charge::OPEN)->get()->sum(fn (Charge $c) => $c->balance());
            $amount = min($p->amount, $due);
            if ($amount <= 0) {
                break;
            }
            $payment = $ledger->record((int) $p->reviewed_by, $student, [
                'paid_on' => $p->paid_on->toDateString(), 'amount' => $amount, 'method' => 'transfer', 'bank_reference' => $p->reference,
                'notes' => 'Soporte verificado en Admisiones ('.$a->code.')',
            ]);
            $p->update(['finance_payment_id' => $payment->id]);
            $done++;
        }

        return $done;
    }

    // ── Apoyo ─────────────────────────────────────────────────────────────

    public function appointmentsText(Applicant $a): string
    {
        return collect([
            $a->interview_at ? 'Psicología: '.$this->when($a->interview_at).($a->interviewer ? ' con '.$a->interviewer->name : '') : null,
            $a->coord_at ? 'Coordinación: '.$this->when($a->coord_at).($a->coordinator ? ' con '.$a->coordinator->name : '') : null,
        ])->filter()->implode(' · ');
    }

    public function notifyFamily(Applicant $a, string $title, array $lines, ?string $actionLabel = null, ?string $actionUrl = null): bool
    {
        $inst = Institution::find($a->institution_id);

        return $this->mailer->send($a->guardian_email, new AdmissionMail($inst?->name ?? 'Colegio', $title, 'Hola, '.$a->guardianName().'.', $lines, $actionLabel, $actionUrl));
    }

    private function when(\DateTimeInterface $d): string
    {
        return Carbon::instance($d)->translatedFormat('l j \d\e F, g:i a');
    }

    private function event(Applicant $a, string $action, ?string $comment, ?int $userId): void
    {
        ApplicantEvent::create(['applicant_id' => $a->id, 'action' => $action, 'comment' => $comment ? Str::limit($comment, 490) : null, 'user_id' => $userId]);
    }

    private function assertSame(User $user, Applicant $a): void
    {
        abort_unless($a->institution_id === $user->institution_id, 404);
    }
}
