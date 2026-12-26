<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\Announcement;
use App\Models\CommunicationSetting;
use App\Models\Conversation;
use App\Models\SchoolEvent;
use App\Models\Student;
use App\Models\UserNotification;
use App\Services\Communication\AnnouncementService;
use App\Services\Communication\AudienceService;
use App\Services\Communication\MessagingService;
use App\Services\Communication\WeeklySummaryService;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Comunicar: mensajes, circulares, agenda, avisos y resumen semanal. */
class CommunicationController extends Controller
{
    public function __construct(
        private readonly MessagingService $messaging,
        private readonly AnnouncementService $announcements,
        private readonly AudienceService $audience,
        private readonly WeeklySummaryService $summary,
    ) {}

    /** Contadores para la barra superior y el menú. */
    public function counters(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'notifications' => UserNotification::where('user_id', $user->id)->whereNull('read_at')->count(),
            'messages' => $user->can('messages.send') ? $this->messaging->unreadTotal($user) : 0,
            'announcements' => $user->can('announcements.view') ? $this->announcements->unreadCount($user) : 0,
        ]]);
    }

    /** Catálogos para publicar: públicos, grados, grupos (los propios si es docente) y tipos de evento. */
    public function options(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('announcements.view'), 403);
        $inst = InstitutionContext::idFor($user);
        $periodId = AcademicPeriod::currentFor($inst)?->id;
        $full = $user->can('announcements.create');
        $groups = AcademicGroup::with('level:id,name,sequence')->where('institution_id', $inst)->where('academic_period_id', $periodId)
            ->when(! $full, fn ($q) => $q->whereIn('id', $this->audience->teacherGroupIds($user, $periodId)))
            ->get(['id', 'code', 'name', 'academic_level_id'])->sortBy('code', SORT_NATURAL)->values();
        $levels = $full ? AcademicLevel::whereIn('id', $groups->pluck('academic_level_id')->unique())->orderBy('sequence')->get(['id', 'name']) : collect();

        return response()->json(['data' => [
            'targets' => collect(AudienceService::TARGETS)->only($full ? array_keys(AudienceService::TARGETS) : ['guardians', 'students'])
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'levels' => $levels->map(fn ($l) => ['id' => $l->id, 'name' => $l->name])->values(),
            'groups' => $groups->map(fn ($g) => ['id' => $g->id, 'code' => $g->code, 'name' => $g->name, 'level_id' => $g->academic_level_id])->values(),
            'event_types' => collect(SchoolEvent::TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'permissions' => [
                'publish' => $this->announcements->canPublish($user), 'publish_all' => $full, 'manage_all' => $user->can('announcements.update'),
                'message' => $user->can('messages.send'), 'contact_any' => $user->can('messages.contact_any'),
                'is_family' => $user->hasRole(RoleName::Guardian->value),
            ],
        ]]);
    }

    // ---------------------------------------------------------------- Avisos

    public function notifications(Request $request): JsonResponse
    {
        $user = $request->user();
        $page = UserNotification::where('user_id', $user->id)->when($request->boolean('unread'), fn ($q) => $q->whereNull('read_at'))
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(min(50, max(5, $request->integer('per_page', 20))));

        return response()->json([
            'data' => $page->getCollection()->map(fn (UserNotification $n) => [
                'id' => $n->id, 'type' => $n->type, 'type_label' => UserNotification::TYPES[$n->type] ?? $n->type,
                'title' => $n->title, 'body' => $n->body, 'url' => $n->url, 'read' => $n->read_at !== null, 'at' => $n->updated_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    public function readNotification(Request $request, UserNotification $notification): JsonResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 404);
        $notification->forceFill(['read_at' => $notification->read_at ?? now()])->save();

        return response()->json(['message' => 'Aviso leído.']);
    }

    public function readAllNotifications(Request $request): JsonResponse
    {
        $n = UserNotification::where('user_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['message' => $n ? "{$n} avisos marcados como leídos." : 'No había avisos sin leer.']);
    }

    // ---------------------------------------------------------------- Mensajes

    public function conversations(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('messages.send'), 403);

        return response()->json(['data' => $this->messaging->inbox($request->user())]);
    }

    public function contacts(Request $request): JsonResponse
    {
        $data = $request->validate(['student_id' => ['required', 'integer']]);
        $user = $request->user();
        abort_unless($user->can('messages.send'), 403);
        $student = Student::findOrFail($data['student_id']);
        abort_unless(InstitutionContext::sameInstitution($user, $student->institution_id), 404);
        $result = $this->messaging->contacts($user, $student);

        return response()->json(['data' => ['side' => $result['side'], 'contacts' => $result['contacts']]]);
    }

    public function startConversation(Request $request): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'], 'recipient_id' => ['required', 'integer'], 'body' => ['required', 'string', 'max:2000'],
        ], [], ['recipient_id' => 'destinatario', 'body' => 'mensaje']);
        $user = $request->user();
        abort_unless($user->can('messages.send'), 403);
        $student = Student::findOrFail($data['student_id']);
        abort_unless(InstitutionContext::sameInstitution($user, $student->institution_id), 404);
        $conversation = $this->messaging->start($user, $student, (int) $data['recipient_id'], $data['body']);

        return response()->json(['data' => ['id' => $conversation->id], 'message' => 'Mensaje enviado.'], 201);
    }

    public function conversation(Request $request, Conversation $conversation): JsonResponse
    {
        return response()->json(['data' => $this->messaging->thread($request->user(), $conversation)]);
    }

    public function sendMessage(Request $request, Conversation $conversation): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']], [], ['body' => 'mensaje']);
        $message = $this->messaging->send($request->user(), $conversation, $data['body']);

        return response()->json(['data' => ['id' => $message->id, 'body' => $message->body, 'mine' => true, 'at' => $message->created_at?->toIso8601String(), 'read' => false],
            'message' => 'Mensaje enviado.'], 201);
    }

    public function settings(Request $request): JsonResponse
    {
        $s = CommunicationSetting::where('user_id', $request->user()->id)->first();

        return response()->json(['data' => ['office_hours' => $s?->office_hours ?? [], 'away_message' => $s?->away_message, 'text' => $this->messaging->hoursText($s)]]);
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'office_hours' => ['present', 'array', 'max:14'],
            'office_hours.*.day' => ['required', 'integer', 'between:1,7'],
            'office_hours.*.start' => ['required', 'date_format:H:i'],
            'office_hours.*.end' => ['required', 'date_format:H:i'],
            'away_message' => ['nullable', 'string', 'max:300'],
        ], [], ['office_hours.*.start' => 'hora inicial', 'office_hours.*.end' => 'hora final', 'away_message' => 'mensaje automático']);
        $s = $this->messaging->saveSettings($request->user(), $data);

        return response()->json(['data' => ['office_hours' => $s->office_hours, 'away_message' => $s->away_message, 'text' => $this->messaging->hoursText($s)],
            'message' => 'Horario de atención guardado.']);
    }

    // ---------------------------------------------------------------- Circulares

    private function audienceRules(): array
    {
        return [
            'audience' => ['required', 'array'],
            'audience.targets' => ['required', 'array', 'min:1'], 'audience.targets.*' => [Rule::in(array_keys(AudienceService::TARGETS))],
            'audience.level_ids' => ['sometimes', 'array'], 'audience.level_ids.*' => ['integer'],
            'audience.group_ids' => ['sometimes', 'array'], 'audience.group_ids.*' => ['integer'],
        ];
    }

    public function announcementsIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('announcements.view'), 403);
        $box = in_array($request->query('box'), ['received', 'sent', 'all'], true) ? $request->query('box') : 'received';
        $page = $this->announcements->list($user, $box, $request->string('search')->trim()->value() ?: null, max(1, $request->integer('page', 1)));

        return response()->json([
            'data' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    public function announcementsStore(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'], 'body' => ['required', 'string', 'max:10000'], 'requires_ack' => ['boolean'],
            ...$this->audienceRules(),
        ], [], ['title' => 'título', 'body' => 'contenido']);
        $a = $this->announcements->publish($request->user(), $data);

        return response()->json(['data' => $this->announcements->show($request->user(), $a),
            'message' => "Circular publicada para {$a->recipients_count} destinatarios."], 201);
    }

    public function announcementsShow(Request $request, Announcement $announcement): JsonResponse
    {
        abort_unless(InstitutionContext::sameInstitution($request->user(), $announcement->institution_id), 404);

        return response()->json(['data' => $this->announcements->show($request->user(), $announcement)]);
    }

    public function announcementsAcknowledge(Request $request, Announcement $announcement): JsonResponse
    {
        $this->announcements->acknowledge($request->user(), $announcement);

        return response()->json(['message' => 'Confirmó que leyó la circular.']);
    }

    public function announcementsRecipients(Request $request, Announcement $announcement): JsonResponse
    {
        $filter = in_array($request->query('filter'), ['unread', 'unacknowledged'], true) ? $request->query('filter') : 'all';
        $page = $this->announcements->recipients($request->user(), $announcement, $filter, $request->string('search')->trim()->value() ?: null, max(1, $request->integer('page', 1)));

        return response()->json([
            'data' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()],
        ]);
    }

    public function announcementsWithdraw(Request $request, Announcement $announcement): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:300']], [], ['reason' => 'motivo']);
        $this->announcements->withdraw($request->user(), $announcement, $data['reason']);

        return response()->json(['message' => 'Circular retirada.']);
    }

    // ---------------------------------------------------------------- Agenda

    public function events(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('announcements.view'), 403);
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        abort_if(now()->parse($data['from'])->diffInDays(now()->parse($data['to'])) > 62, 422, 'Consulte como máximo dos meses.');

        return response()->json(['data' => $this->announcements->events($request->user(), $data['from'], $data['to'])]);
    }

    private function eventRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'], 'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', Rule::in(array_keys(SchoolEvent::TYPES))], 'all_day' => ['boolean'],
            'starts_at' => ['required', 'date'], 'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'location' => ['nullable', 'string', 'max:150'], ...$this->audienceRules(),
        ];
    }

    private const EVENT_ATTRS = ['title' => 'título', 'type' => 'tipo', 'starts_at' => 'inicio', 'ends_at' => 'fin', 'location' => 'lugar'];

    public function eventsStore(Request $request): JsonResponse
    {
        $event = $this->announcements->saveEvent($request->user(), $request->validate($this->eventRules(), [], self::EVENT_ATTRS));

        return response()->json(['data' => $this->announcements->eventRow($request->user(), $event), 'message' => 'Evento publicado en la agenda.'], 201);
    }

    public function eventsUpdate(Request $request, SchoolEvent $event): JsonResponse
    {
        $event = $this->announcements->saveEvent($request->user(), $request->validate($this->eventRules(), [], self::EVENT_ATTRS), $event);

        return response()->json(['data' => $this->announcements->eventRow($request->user(), $event), 'message' => 'Evento actualizado.']);
    }

    public function eventsCancel(Request $request, SchoolEvent $event): JsonResponse
    {
        $this->announcements->cancelEvent($request->user(), $event);

        return response()->json(['message' => 'Evento cancelado.']);
    }

    // ---------------------------------------------------------------- Resumen semanal

    public function weeklySummary(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate(['week' => ['nullable', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->summary->build($request->user(), $student, $data['week'] ?? null)]);
    }
}
