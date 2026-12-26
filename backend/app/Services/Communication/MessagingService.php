<?php

namespace App\Services\Communication;

use App\Enums\RoleName;
use App\Exceptions\BusinessRuleException;
use App\Models\AcademicPeriod;
use App\Models\CommunicationSetting;
use App\Models\Conversation;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Institution;
use App\Models\Message;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\InstitutionContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mensajes uno a uno entre un funcionario y un acudiente, siempre sobre un estudiante.
 * La familia nunca ve el correo ni el celular del docente: solo su nombre y su horario de atención.
 */
class MessagingService
{
    /** Roles institucionales que cualquier familia puede contactar. */
    public const INSTITUTIONAL_ROLES = [RoleName::Rector, RoleName::AcademicCoordinator, RoleName::AcademicSecretary, RoleName::SchoolCounselor];

    public function __construct(private readonly NotificationService $notifications, private readonly AuditLogger $audit) {}

    // ---------------------------------------------------------------- Acceso

    public function isFamilyOf(User $user, Student $student): bool
    {
        return $user->person_id !== null && $user->hasRole(RoleName::Guardian->value)
            && $student->guardians()->where('guardians.person_id', $user->person_id)->exists();
    }

    /** Un funcionario puede escribir sobre un estudiante: con contact_any, a cualquiera; el docente, a los de sus grupos. */
    public function staffCanReach(User $user, Student $student): bool
    {
        if (! $user->can('messages.send') || ! InstitutionContext::sameInstitution($user, $student->institution_id) || $user->hasRole(RoleName::Guardian->value)) {
            return false;
        }
        if ($user->can('messages.contact_any')) {
            return true;
        }
        $periodId = AcademicPeriod::currentFor($student->institution_id)?->id;

        return $user->teacherProfile() !== null && Student::whereKey($student->id)->linkedTo($user, $periodId)->exists();
    }

    /**
     * Funcionarios a los que la familia puede escribir sobre su hijo: director de grupo, docentes y directivos.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function staffContacts(Student $student): Collection
    {
        $periodId = AcademicPeriod::currentFor($student->institution_id)?->id;
        $enrollment = $student->enrollments()->with(['group.homeroomTeacher', 'group.offerings' => fn ($q) => $q->where('status', 'active')->with(['subject:id,name', 'leadAssignment.teacher'])])
            ->where('academic_period_id', $periodId)->where('status', 'enrolled')->first();
        $byPerson = [];
        if ($enrollment) {
            $group = $enrollment->group;
            if ($group->homeroomTeacher) {
                $byPerson[$group->homeroomTeacher->person_id]['labels'][] = 'Director(a) de grupo';
            }
            foreach ($group->offerings as $o) {
                if ($t = $o->leadAssignment?->teacher) {
                    $byPerson[$t->person_id]['labels'][] = $o->subject->name;
                }
            }
        }
        $teacherUsers = User::active()->whereIn('person_id', array_keys($byPerson))->role(RoleName::Teacher->value)->get();
        $settings = CommunicationSetting::whereIn('user_id', $teacherUsers->pluck('id'))->get()->keyBy('user_id');
        $teachers = $teacherUsers->map(fn ($u) => [
            'user_id' => $u->id, 'name' => $u->name, 'kind' => 'teacher', 'detail' => implode(' · ', array_unique($byPerson[$u->person_id]['labels'])),
            'office_hours' => $this->hoursText($settings[$u->id] ?? null),
        ])->sortBy(fn ($c) => [str_starts_with($c['detail'], 'Director') ? 0 : 1, Str::ascii($c['name'])])->values();

        $roles = array_map(fn ($r) => $r->value, self::INSTITUTIONAL_ROLES);
        $staff = User::active()->where('institution_id', $student->institution_id)->role($roles)->with('roles:id,name')->get();
        $staffSettings = CommunicationSetting::whereIn('user_id', $staff->pluck('id'))->get()->keyBy('user_id');
        $labels = [RoleName::Rector->value => 'Rectoría', RoleName::AcademicCoordinator->value => 'Coordinación', RoleName::AcademicSecretary->value => 'Secretaría académica', RoleName::SchoolCounselor->value => 'Orientación escolar'];
        $institutional = $staff->map(fn ($u) => [
            'user_id' => $u->id, 'name' => $u->name, 'kind' => 'institutional',
            'detail' => $labels[$u->roles->pluck('name')->first(fn ($r) => isset($labels[$r]))] ?? 'Institución',
            'office_hours' => $this->hoursText($staffSettings[$u->id] ?? null),
        ])->sortBy('detail')->values();

        return $teachers->concat($institutional)->unique('user_id')->values();
    }

    /** @return Collection<int, array<string, mixed>> */
    public function familyContacts(Student $student): Collection
    {
        $student->loadMissing('guardians.person');
        $users = User::active()->whereIn('person_id', $student->guardians->pluck('person_id'))->role(RoleName::Guardian->value)->get()->keyBy('person_id');

        return $student->guardians->sortByDesc(fn ($g) => $g->pivot->is_primary)->map(fn ($g) => [
            'user_id' => $users[$g->person_id]?->id ?? null, 'name' => $g->person->full_name, 'kind' => 'family',
            'detail' => (Guardian::RELATIONSHIPS[$g->pivot->relationship] ?? 'Acudiente').($g->pivot->is_primary ? ' · principal' : ''),
            'has_account' => isset($users[$g->person_id]), 'office_hours' => null,
        ])->values();
    }

    /** @return array{side: string, contacts: Collection<int, array<string, mixed>>} */
    public function contacts(User $user, Student $student): array
    {
        if ($this->isFamilyOf($user, $student) && $user->can('messages.send')) {
            return ['side' => 'family', 'contacts' => $this->staffContacts($student)->where('user_id', '!=', $user->id)->values()];
        }
        if ($this->staffCanReach($user, $student)) {
            return ['side' => 'staff', 'contacts' => $this->familyContacts($student)];
        }

        throw new AuthorizationException('No puede enviar mensajes sobre este estudiante.');
    }

    // ---------------------------------------------------------------- Conversaciones

    public function start(User $sender, Student $student, int $recipientId, string $body): Conversation
    {
        ['side' => $side, 'contacts' => $contacts] = $this->contacts($sender, $student);
        $contact = $contacts->firstWhere('user_id', $recipientId);
        if (! $contact) {
            throw ValidationException::withMessages(['recipient_id' => [$side === 'family'
                ? 'Esa persona no está entre los contactos del estudiante.'
                : 'El destinatario debe ser un acudiente del estudiante con cuenta en la plataforma.']]);
        }
        $attrs = $side === 'family'
            ? ['student_id' => $student->id, 'staff_user_id' => $recipientId, 'family_user_id' => $sender->id]
            : ['student_id' => $student->id, 'staff_user_id' => $sender->id, 'family_user_id' => $recipientId];

        return DB::transaction(function () use ($attrs, $student, $sender, $body) {
            $conversation = Conversation::firstOrCreate($attrs, ['institution_id' => $student->institution_id]);
            $this->send($sender, $conversation, $body);

            return $conversation;
        });
    }

    public function send(User $sender, Conversation $conversation, string $body): Message
    {
        $this->assertParticipant($sender, $conversation);
        $body = trim($body);
        if ($body === '') {
            throw ValidationException::withMessages(['body' => ['Escriba el mensaje.']]);
        }
        $side = $conversation->sideOf($sender);
        // Quien escribe sigue siendo participante válido: la familia, mientras sea acudiente; el docente, mientras tenga al estudiante.
        $student = $conversation->student;
        if ($side === 'family' ? ! $this->isFamilyOf($sender, $student) : ! $this->staffCanReach($sender, $student)) {
            throw new BusinessRuleException('Ya no puede escribir en esta conversación: cambió su vínculo con el estudiante.', 'conversation_closed', 403);
        }
        $message = $conversation->messages()->create(['sender_id' => $sender->id, 'body' => $body]);
        $conversation->forceFill(['last_message_at' => $message->created_at, "{$side}_last_read_at" => $message->created_at])->save();

        $recipientId = $side === 'family' ? $conversation->staff_user_id : $conversation->family_user_id;
        $otherSide = $side === 'family' ? 'staff' : 'family';
        $unread = $conversation->messages()->where('sender_id', '!=', $recipientId)
            ->when($conversation->{"{$otherSide}_last_read_at"}, fn ($q, $t) => $q->where('created_at', '>', $t))->count();
        $student->loadMissing('person');
        $this->notifications->safely(fn () => $this->notifications->notify($conversation->institution_id, [$recipientId], 'message',
            ($unread > 1 ? "{$unread} mensajes nuevos de " : 'Nuevo mensaje de ').$sender->name, "Sobre {$student->person->full_name}.",
            "/mensajes?c={$conversation->id}", $student->id, "conversation:{$conversation->id}"));

        return $message;
    }

    public function assertParticipant(User $user, Conversation $conversation): void
    {
        if (! $conversation->isParticipant($user)) {
            throw new AuthorizationException('No participa en esta conversación.');
        }
    }

    /** @return Collection<int, array<string, mixed>> */
    public function inbox(User $user): Collection
    {
        $conversations = Conversation::with(['student.person', 'staff.roles:id,name', 'family'])
            ->where(fn ($q) => $q->where('staff_user_id', $user->id)->orWhere('family_user_id', $user->id))
            ->whereNotNull('last_message_at')->orderByDesc('last_message_at')->limit(200)->get();
        if ($conversations->isEmpty()) {
            return collect();
        }
        $last = Message::whereIn('id', Message::selectRaw('max(id)')->whereIn('conversation_id', $conversations->pluck('id'))->groupBy('conversation_id'))->get()->keyBy('conversation_id');
        $groups = $this->groupCodes($conversations->pluck('student_id')->unique()->all(), $user->institution_id);

        return $conversations->map(function (Conversation $c) use ($user, $last, $groups) {
            $side = $c->sideOf($user);
            $other = $side === 'family' ? $c->staff : $c->family;
            $lastMsg = $last[$c->id] ?? null;

            return [
                'id' => $c->id,
                'student' => ['id' => $c->student_id, 'name' => $c->student->person->full_name, 'group' => $groups[$c->student_id] ?? null],
                'other' => ['id' => $other->id, 'name' => $other->name],
                'last_message' => $lastMsg ? ['body' => Str::limit($lastMsg->body, 90), 'mine' => $lastMsg->sender_id === $user->id, 'at' => $lastMsg->created_at?->toIso8601String()] : null,
                'unread' => $this->unreadIn($c, $user),
                'last_message_at' => $c->last_message_at?->toIso8601String(),
            ];
        })->values();
    }

    private function unreadIn(Conversation $c, User $user): int
    {
        $readAt = $c->{$c->sideOf($user).'_last_read_at'};

        return $c->messages()->where('sender_id', '!=', $user->id)->when($readAt, fn ($q) => $q->where('created_at', '>', $readAt))->count();
    }

    public function unreadTotal(User $user): int
    {
        return (int) DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('messages.sender_id', '!=', $user->id)
            ->where(fn ($q) => $q->where(fn ($s) => $s->where('conversations.staff_user_id', $user->id)
                ->where(fn ($r) => $r->whereNull('conversations.staff_last_read_at')->orWhereColumn('messages.created_at', '>', 'conversations.staff_last_read_at')))
                ->orWhere(fn ($f) => $f->where('conversations.family_user_id', $user->id)
                    ->where(fn ($r) => $r->whereNull('conversations.family_last_read_at')->orWhereColumn('messages.created_at', '>', 'conversations.family_last_read_at'))))
            ->count();
    }

    /** Hilo completo; al abrirlo se marca como leído. @return array<string, mixed> */
    public function thread(User $user, Conversation $conversation): array
    {
        $this->assertParticipant($user, $conversation);
        $conversation->loadMissing(['student.person', 'staff', 'family']);
        $side = $conversation->sideOf($user);
        $otherSide = $side === 'family' ? 'staff' : 'family';
        $conversation->forceFill(["{$side}_last_read_at" => now()])->save();
        $this->notifications->markRead($user, "conversation:{$conversation->id}");

        $otherRead = $conversation->{"{$otherSide}_last_read_at"};
        $messages = $conversation->messages()->orderByDesc('id')->limit(300)->get()->reverse()->values();
        $staffSettings = CommunicationSetting::where('user_id', $conversation->staff_user_id)->first();
        $other = $side === 'family' ? $conversation->staff : $conversation->family;
        $groups = $this->groupCodes([$conversation->student_id], $conversation->institution_id);

        return [
            'id' => $conversation->id,
            'side' => $side,
            'student' => ['id' => $conversation->student_id, 'name' => $conversation->student->person->full_name, 'group' => $groups[$conversation->student_id] ?? null],
            'other' => ['id' => $other->id, 'name' => $other->name],
            'staff_hours' => [
                'text' => $this->hoursText($staffSettings),
                'within' => $this->withinHours($staffSettings, $conversation->institution_id),
                'away_message' => $staffSettings?->away_message,
            ],
            'can_send' => $side === 'family' ? $this->isFamilyOf($user, $conversation->student) : $this->staffCanReach($user, $conversation->student),
            'messages' => $messages->map(fn (Message $m) => [
                'id' => $m->id, 'body' => $m->body, 'mine' => $m->sender_id === $user->id, 'at' => $m->created_at?->toIso8601String(),
                'read' => $m->sender_id === $user->id && $otherRead !== null && $otherRead->greaterThanOrEqualTo($m->created_at),
            ])->all(),
        ];
    }

    /** @return array<int, string> */
    private function groupCodes(array $studentIds, int $institutionId): array
    {
        $periodId = AcademicPeriod::currentFor($institutionId)?->id;

        return Enrollment::with('group:id,code')->whereIn('student_id', $studentIds)->where('academic_period_id', $periodId)
            ->where('status', 'enrolled')->get()->mapWithKeys(fn ($e) => [$e->student_id => $e->group?->code])->all();
    }

    // ---------------------------------------------------------------- Horario de atención

    /** @param array<string, mixed> $data */
    public function saveSettings(User $user, array $data): CommunicationSetting
    {
        if (! $user->can('messages.send') || $user->hasRole(RoleName::Guardian->value)) {
            throw new AuthorizationException('Solo los funcionarios configuran horario de atención.');
        }
        $hours = collect($data['office_hours'] ?? [])->map(fn ($h) => ['day' => (int) $h['day'], 'start' => $h['start'], 'end' => $h['end']]);
        foreach ($hours as $i => $h) {
            if ($h['start'] >= $h['end']) {
                throw ValidationException::withMessages(["office_hours.$i.end" => ['La hora final debe ser posterior a la inicial.']]);
            }
        }
        $setting = CommunicationSetting::updateOrCreate(['user_id' => $user->id], [
            'office_hours' => $hours->sortBy(['day', 'start'])->values()->all(), 'away_message' => isset($data['away_message']) ? (trim($data['away_message']) ?: null) : null,
        ]);
        $this->audit->log('messages.settings_updated', $user, [], ['days' => $hours->count()]);

        return $setting;
    }

    /** «Lunes a viernes, 7:00 a 14:00». Agrupa días seguidos con el mismo horario. */
    public function hoursText(?CommunicationSetting $s): ?string
    {
        $hours = collect($s?->office_hours ?? []);
        if ($hours->isEmpty()) {
            return null;
        }
        $fmt = fn ($t) => ltrim(substr($t, 0, 5), '0');
        $byTime = $hours->groupBy(fn ($h) => $h['start'].'-'.$h['end']);
        $parts = [];
        foreach ($byTime as $range => $items) {
            $days = $items->pluck('day')->unique()->sort()->values();
            $runs = [];
            foreach ($days as $d) {
                if ($runs && end($runs)[1] === $d - 1) {
                    $runs[count($runs) - 1][1] = $d;
                } else {
                    $runs[] = [$d, $d];
                }
            }
            $dayText = collect($runs)->map(fn ($r) => $r[0] === $r[1] ? CommunicationSetting::DAYS[$r[0]]
                : CommunicationSetting::DAYS[$r[0]].($r[1] - $r[0] === 1 ? ' y ' : ' a ').CommunicationSetting::DAYS[$r[1]])->implode(', ');
            [$a, $b] = explode('-', $range);
            $parts[] = Str::ucfirst($dayText).", {$fmt($a)} a {$fmt($b)}";
        }

        return implode('; ', $parts);
    }

    public function withinHours(?CommunicationSetting $s, int $institutionId): ?bool
    {
        if (! $s || ! $s->office_hours) {
            return null;
        }
        $tz = Institution::whereKey($institutionId)->value('timezone') ?: config('app.timezone');
        $now = CarbonImmutable::now($tz);
        $time = $now->format('H:i');

        return collect($s->office_hours)->contains(fn ($h) => (int) $h['day'] === $now->dayOfWeekIso && $time >= $h['start'] && $time < $h['end']);
    }
}
