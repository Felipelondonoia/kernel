<?php

namespace App\Services\Communication;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicPeriod;
use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\Enrollment;
use App\Models\SchoolEvent;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\InstitutionContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Circulares con confirmación de lectura y eventos de la agenda. */
class AnnouncementService
{
    public const RECIPIENT_TYPES = ['guardian' => 'Acudiente', 'student' => 'Estudiante', 'teacher' => 'Docente', 'staff' => 'Directivo/administrativo'];

    public function __construct(
        private readonly AudienceService $audience,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public function canPublish(User $user): bool
    {
        return $user->can('announcements.create') || $user->can('announcements.create_own');
    }

    public function canManage(User $user, Announcement|SchoolEvent $item): bool
    {
        return InstitutionContext::sameInstitution($user, $item->institution_id)
            && ($item->created_by === $user->id || $user->can('announcements.update'));
    }

    // ---------------------------------------------------------------- Circulares

    /** @param array<string, mixed> $data */
    public function publish(User $author, array $data): Announcement
    {
        if (! $this->canPublish($author)) {
            throw new AuthorizationException('No tiene permiso para publicar circulares.');
        }
        $institutionId = InstitutionContext::idFor($author);
        $audience = $this->audience->normalize($author, $data['audience'] ?? []);
        $recipients = $this->audience->recipients($institutionId, $audience);
        if ($recipients->isEmpty()) {
            throw new BusinessRuleException('Nadie de ese público tiene cuenta activa en la plataforma.', 'no_recipients');
        }

        $announcement = DB::transaction(function () use ($author, $data, $institutionId, $audience, $recipients) {
            $a = Announcement::create([
                'institution_id' => $institutionId, 'title' => trim($data['title']), 'body' => trim($data['body']), 'audience' => $audience,
                'requires_ack' => (bool) ($data['requires_ack'] ?? false), 'status' => 'published', 'recipients_count' => $recipients->count(),
                'published_at' => now(), 'created_by' => $author->id,
            ]);
            foreach ($recipients->chunk(500) as $chunk) {
                AnnouncementRecipient::insert($chunk->map(fn ($r) => ['announcement_id' => $a->id, 'user_id' => $r['user_id'],
                    'recipient_type' => $r['type'], 'student_id' => $r['student_id']])->all());
            }

            return $a;
        });
        $this->notifications->safely(fn () => $this->notifications->notify($institutionId, $recipients->pluck('user_id')->reject(fn ($id) => $id === $author->id),
            'announcement', 'Circular: '.$announcement->title, $announcement->requires_ack ? 'Requiere confirmar que la leyó.' : Str::limit($announcement->body, 120),
            "/circulares/{$announcement->id}", null, "announcement:{$announcement->id}"));
        $this->audit->log('announcements.published', $announcement, [], ['title' => $announcement->title, 'audience' => $this->audience->describe($audience), 'recipients' => $recipients->count()]);

        return $announcement;
    }

    /** @return LengthAwarePaginator<int, Announcement> */
    public function list(User $user, string $box, ?string $search, int $page): LengthAwarePaginator
    {
        $institutionId = InstitutionContext::idFor($user);
        $query = Announcement::with('author:id,name')->where('institution_id', $institutionId)
            ->when($search, fn ($q, $s) => $q->where('title', 'like', '%'.addcslashes($s, '%_').'%'))->orderByDesc('published_at');
        match ($box) {
            'sent' => $query->where('created_by', $user->id),
            'all' => $user->can('announcements.update') ? null : $query->whereRaw('1 = 0'),
            default => $query->whereHas('recipients', fn ($r) => $r->where('user_id', $user->id)),
        };
        $paginator = $query->paginate(20, ['*'], 'page', $page);
        $receipts = AnnouncementRecipient::where('user_id', $user->id)->whereIn('announcement_id', $paginator->getCollection()->pluck('id'))->get()->keyBy('announcement_id');
        $stats = $this->stats($paginator->getCollection()->filter(fn ($a) => $this->canManage($user, $a))->pluck('id')->all());
        $paginator->getCollection()->transform(fn (Announcement $a) => $this->row($user, $a, $receipts[$a->id] ?? null, $stats[$a->id] ?? null));

        return $paginator;
    }

    /** @return array<int, array{read: int, acknowledged: int}> */
    private function stats(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return AnnouncementRecipient::whereIn('announcement_id', $ids)->groupBy('announcement_id')
            ->selectRaw('announcement_id, sum(read_at is not null) as r, sum(acknowledged_at is not null) as k')->get()
            ->mapWithKeys(fn ($s) => [$s->announcement_id => ['read' => (int) $s->r, 'acknowledged' => (int) $s->k]])->all();
    }

    /** @return array<string, mixed> */
    private function row(User $user, Announcement $a, ?AnnouncementRecipient $receipt, ?array $stats, bool $withBody = false): array
    {
        return [
            'id' => $a->id, 'title' => $a->title, 'excerpt' => Str::limit(preg_replace('/\s+/', ' ', $a->body), 160),
            'body' => $withBody ? $a->body : null,
            'author' => $a->author?->name, 'published_at' => $a->published_at->toIso8601String(), 'audience' => $this->audience->describe($a->audience),
            'audience_raw' => $this->canManage($user, $a) ? $a->audience : null,
            'requires_ack' => $a->requires_ack, 'status' => $a->status, 'withdrawn_at' => $a->withdrawn_at?->toIso8601String(), 'withdraw_reason' => $a->withdraw_reason,
            'receipt' => $receipt ? ['read_at' => $receipt->read_at?->toIso8601String(), 'acknowledged_at' => $receipt->acknowledged_at?->toIso8601String()] : null,
            'stats' => $stats !== null ? ['recipients' => $a->recipients_count, ...$stats] : null,
            'can_manage' => $this->canManage($user, $a),
        ];
    }

    /** Abre la circular: si es destinatario queda leída. @return array<string, mixed> */
    public function show(User $user, Announcement $a): array
    {
        $receipt = AnnouncementRecipient::where('announcement_id', $a->id)->where('user_id', $user->id)->first();
        if (! $receipt && ! $this->canManage($user, $a)) {
            throw new AuthorizationException('Esta circular no está dirigida a usted.');
        }
        if ($receipt && ! $receipt->read_at) {
            $receipt->forceFill(['read_at' => now()])->save();
        }
        if ($receipt) {
            $this->notifications->markRead($user, "announcement:{$a->id}");
        }
        $a->loadMissing('author:id,name');

        return $this->row($user, $a, $receipt, $this->canManage($user, $a) ? ($this->stats([$a->id])[$a->id] ?? ['read' => 0, 'acknowledged' => 0]) : null, true);
    }

    public function acknowledge(User $user, Announcement $a): AnnouncementRecipient
    {
        $receipt = AnnouncementRecipient::where('announcement_id', $a->id)->where('user_id', $user->id)->first()
            ?? throw new AuthorizationException('Esta circular no está dirigida a usted.');
        if (! $a->requires_ack) {
            throw new BusinessRuleException('Esta circular no pide confirmación.', 'ack_not_required');
        }
        if ($a->isWithdrawn()) {
            throw new BusinessRuleException('La circular fue retirada.', 'announcement_withdrawn');
        }
        if (! $receipt->acknowledged_at) {
            $receipt->forceFill(['acknowledged_at' => now(), 'read_at' => $receipt->read_at ?? now()])->save();
        }

        return $receipt;
    }

    /** Lectura por destinatario (autor o coordinación). */
    public function recipients(User $user, Announcement $a, string $filter, ?string $search, int $page): LengthAwarePaginator
    {
        if (! $this->canManage($user, $a)) {
            throw new AuthorizationException('Solo el autor y coordinación ven la lectura de la circular.');
        }
        $query = AnnouncementRecipient::with(['user:id,name', 'student.person'])->where('announcement_id', $a->id)
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->when($filter === 'unacknowledged', fn ($q) => $q->whereNull('acknowledged_at'))
            ->when($search, fn ($q, $s) => $q->where(fn ($w) => $w->whereHas('user', fn ($u) => $u->where('name', 'like', '%'.addcslashes($s, '%_').'%'))
                ->orWhereHas('student.person', fn ($p) => $p->whereRaw("concat_ws(' ', first_name, middle_name, last_name, second_last_name) like ?", ['%'.addcslashes($s, '%_').'%']))))
            ->join('users', 'users.id', '=', 'announcement_recipients.user_id')->orderBy('users.name')->select('announcement_recipients.*');
        $paginator = $query->paginate(25, ['*'], 'page', $page);
        $periodId = AcademicPeriod::currentFor($a->institution_id)?->id;
        $groups = Enrollment::with('group:id,code')->whereIn('student_id', $paginator->getCollection()->pluck('student_id')->filter())
            ->where('academic_period_id', $periodId)->where('status', 'enrolled')->get()->mapWithKeys(fn ($e) => [$e->student_id => $e->group?->code]);
        $paginator->getCollection()->transform(fn (AnnouncementRecipient $r) => [
            'user' => $r->user?->name, 'type' => self::RECIPIENT_TYPES[$r->recipient_type] ?? $r->recipient_type,
            'student' => $r->student ? ['id' => $r->student_id, 'name' => $r->student->person->full_name, 'group' => $groups[$r->student_id] ?? null] : null,
            'read_at' => $r->read_at?->toIso8601String(), 'acknowledged_at' => $r->acknowledged_at?->toIso8601String(),
        ]);

        return $paginator;
    }

    public function withdraw(User $user, Announcement $a, string $reason): Announcement
    {
        if (! $this->canManage($user, $a)) {
            throw new AuthorizationException('Solo el autor o coordinación pueden retirar la circular.');
        }
        if ($a->isWithdrawn()) {
            throw new BusinessRuleException('La circular ya fue retirada.', 'already_withdrawn');
        }
        $a->forceFill(['status' => 'withdrawn', 'withdrawn_at' => now(), 'withdrawn_by' => $user->id, 'withdraw_reason' => trim($reason)])->save();
        $this->audit->log('announcements.withdrawn', $a, ['status' => 'published'], ['status' => 'withdrawn', 'reason' => trim($reason)]);

        return $a;
    }

    public function unreadCount(User $user): int
    {
        return AnnouncementRecipient::where('user_id', $user->id)->whereNull('read_at')
            ->whereHas('announcement', fn ($a) => $a->where('status', 'published'))->count();
    }

    // ---------------------------------------------------------------- Agenda

    /** @return list<array<string, mixed>> */
    public function events(User $user, string $from, string $to): array
    {
        $institutionId = InstitutionContext::idFor($user);
        $seeAll = $user->can('announcements.create') || $user->can('announcements.update');
        $profile = $seeAll ? null : $this->audience->profile($user);
        $creator = $this->canPublish($user);

        return SchoolEvent::with('author:id,name')->where('institution_id', $institutionId)
            ->where('starts_at', '<=', $to.' 23:59:59')->where(fn ($q) => $q->where('starts_at', '>=', $from)->orWhere('ends_at', '>=', $from))
            ->orderBy('starts_at')->get()
            ->filter(fn (SchoolEvent $e) => $seeAll || ($creator && $e->created_by === $user->id) || $this->audience->matches($e->audience, $profile))
            ->map(fn (SchoolEvent $e) => $this->eventRow($user, $e))->values()->all();
    }

    /** @return array<string, mixed> */
    public function eventRow(User $user, SchoolEvent $e): array
    {
        return [
            'id' => $e->id, 'title' => $e->title, 'description' => $e->description, 'type' => $e->type, 'type_label' => SchoolEvent::TYPES[$e->type] ?? $e->type,
            'starts_at' => $e->starts_at->format('Y-m-d\TH:i'), 'ends_at' => $e->ends_at?->format('Y-m-d\TH:i'), 'all_day' => $e->all_day,
            'location' => $e->location, 'audience' => $this->audience->describe($e->audience),
            'audience_raw' => $this->canManage($user, $e) ? $e->audience : null,
            'author' => $e->author?->name, 'cancelled' => $e->cancelled_at !== null, 'can_manage' => $this->canManage($user, $e),
        ];
    }

    /** @param array<string, mixed> $data */
    public function saveEvent(User $user, array $data, ?SchoolEvent $event = null): SchoolEvent
    {
        if ($event ? ! $this->canManage($user, $event) : ! $this->canPublish($user)) {
            throw new AuthorizationException('No tiene permiso para publicar eventos en la agenda.');
        }
        if ($event?->cancelled_at) {
            throw new BusinessRuleException('El evento está cancelado.', 'event_cancelled');
        }
        $attrs = [
            'title' => trim($data['title']), 'description' => isset($data['description']) ? (trim($data['description']) ?: null) : null,
            'type' => $data['type'], 'all_day' => (bool) ($data['all_day'] ?? false),
            'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'] ?? null,
            'location' => isset($data['location']) ? (trim($data['location']) ?: null) : null,
            'audience' => $this->audience->normalize($user, $data['audience'] ?? []),
        ];
        if ($attrs['all_day']) {
            $attrs['starts_at'] = substr($attrs['starts_at'], 0, 10).' 00:00:00';
            $attrs['ends_at'] = $attrs['ends_at'] ? substr($attrs['ends_at'], 0, 10).' 23:59:59' : null;
        }
        if ($event) {
            $event->fill($attrs)->save();
            $this->audit->log('events.updated', $event, [], ['title' => $event->title]);

            return $event;
        }
        $event = SchoolEvent::create([...$attrs, 'institution_id' => InstitutionContext::idFor($user), 'created_by' => $user->id]);
        $this->audit->log('events.created', $event, [], ['title' => $event->title, 'starts_at' => $event->starts_at->toDateTimeString()]);

        return $event;
    }

    public function cancelEvent(User $user, SchoolEvent $event): SchoolEvent
    {
        if (! $this->canManage($user, $event)) {
            throw new AuthorizationException('Solo el autor o coordinación pueden cancelar el evento.');
        }
        $event->forceFill(['cancelled_at' => now()])->save();
        $this->audit->log('events.cancelled', $event, [], ['title' => $event->title]);

        return $event;
    }
}
