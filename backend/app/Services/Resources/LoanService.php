<?php

namespace App\Services\Resources;

use App\Exceptions\BusinessRuleException;
use App\Models\Booking;
use App\Models\Campus;
use App\Models\Classroom;
use App\Models\LoanItem;
use App\Models\Schedule;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reservas de salas especializadas (sistemas, laboratorio, auditorio…) y préstamo de equipos
 * (video beam, portátiles, tabletas…). Evita cruces con otras reservas y con las clases del horario,
 * y lleva la entrega y la devolución con novedades.
 */
class LoanService
{
    public const MAX_DAYS_AHEAD = 60;

    public const MAX_ITEMS = 40;

    public function __construct(
        private readonly ResourceService $resources,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    public static function now(): Carbon
    {
        return Carbon::now(Booking::TZ);
    }

    // ── Consultas ────────────────────────────────────────────────────────

    public function options(User $user): array
    {
        $inst = $user->institution_id;

        return [
            'rooms' => $this->rooms($inst)->map(fn (Classroom $c) => ['id' => $c->id, 'name' => $c->name, 'code' => $c->code, 'type' => Classroom::TYPES[$c->classroom_type] ?? $c->classroom_type,
                'capacity' => $c->capacity, 'campus' => $c->campus?->name, 'campus_id' => $c->campus_id])->values(),
            'campuses' => Campus::where('institution_id', $inst)->orderBy('id')->get(['id', 'name'])->map(fn ($c) => ['id' => $c->id, 'name' => $c->name]),
            'categories' => collect(LoanItem::CATEGORIES)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
            'item_statuses' => collect(LoanItem::STATUSES)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
            'periods' => DB::table('class_periods')->join('shifts', 'shifts.id', '=', 'class_periods.shift_id')->where('class_periods.institution_id', $inst)
                ->orderBy('shifts.id')->orderBy('class_periods.sequence')->get(['shifts.name as shift', 'class_periods.sequence', 'class_periods.start_time', 'class_periods.end_time'])
                ->map(fn ($p) => ['label' => "{$p->shift} · hora {$p->sequence}", 'start' => substr($p->start_time, 0, 5), 'end' => substr($p->end_time, 0, 5)]),
            'offerings' => $this->resources->myOfferings($user)->map(fn ($o) => ['id' => $o->id, 'label' => "{$o->subject->name} · {$o->group?->code}"])->values(),
            'people' => $user->can('loans.manage')
                ? User::where('institution_id', $inst)->where('is_active', true)->permission('loans.book')->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])
                : [],
            'today' => self::now()->toDateString(),
            'max_days' => self::MAX_DAYS_AHEAD,
            'can' => ['manage' => $user->can('loans.manage')],
        ];
    }

    /** Disponibilidad de salas y equipos en una franja, con el motivo de lo ocupado. */
    public function availability(User $user, string $date, string $start, string $end, ?int $ignoreBooking = null): array
    {
        $inst = $user->institution_id;
        $busyRooms = [];
        foreach (Booking::with('requester:id,name')->where('institution_id', $inst)->whereNotNull('classroom_id')->overlapping($date, $start, $end)
            ->when($ignoreBooking, fn ($q) => $q->whereKeyNot($ignoreBooking))->get() as $b) {
            $busyRooms[$b->classroom_id] = 'Reservada por '.$b->requester?->name.' ('.$this->hours($b).')';
        }
        foreach ($this->classesIn($inst, $date, $start, $end) as $s) {
            $busyRooms[$s->classroom_id] ??= "Clase de {$s->offering->subject->name} con {$s->offering->group?->code} (".substr($s->start_time, 0, 5).'–'.substr($s->end_time, 0, 5).')';
        }
        $busyItems = [];
        foreach (Booking::with(['requester:id,name', 'items:id'])->where('institution_id', $inst)->overlapping($date, $start, $end)
            ->when($ignoreBooking, fn ($q) => $q->whereKeyNot($ignoreBooking))->whereHas('items')->get() as $b) {
            foreach ($b->items as $it) {
                $busyItems[$it->id] = 'Reservado por '.$b->requester?->name.' ('.$this->hours($b).')';
            }
        }

        return [
            'rooms' => $this->rooms($inst)->map(fn ($c) => ['id' => $c->id, 'busy' => $busyRooms[$c->id] ?? null])->values(),
            'items' => LoanItem::with('campus:id,name')->where('institution_id', $inst)->where('status', '!=', 'retired')->orderBy('category')->orderBy('code')->get()
                ->map(fn (LoanItem $i) => [...$this->itemRow($i), 'busy' => $i->status === 'maintenance' ? 'En mantenimiento' : ($busyItems[$i->id] ?? null)])->values(),
        ];
    }

    /** Agenda del día: reservas de todos y clases del horario en las salas reservables. */
    public function agenda(User $user, string $date): array
    {
        $inst = $user->institution_id;
        $bookings = Booking::with(['items', 'classroom', 'requester:id,name', 'offering.subject', 'offering.group'])->where('institution_id', $inst)
            ->whereDate('date', $date)->where('status', '!=', 'cancelled')->orderBy('start_time')->get();
        $classes = $this->classesIn($inst, $date, '00:00', '23:59');

        return [
            'date' => $date,
            'bookings' => $bookings->map(fn (Booking $b) => $this->row($b, $user))->values(),
            'classes' => $classes->map(fn (Schedule $s) => ['classroom_id' => $s->classroom_id, 'start' => substr($s->start_time, 0, 5), 'end' => substr($s->end_time, 0, 5),
                'label' => "{$s->offering->subject->name} · {$s->offering->group?->code}"])->values(),
        ];
    }

    public function mine(User $user): array
    {
        $today = self::now()->toDateString();
        $all = Booking::with(['items', 'classroom', 'requester:id,name', 'offering.subject', 'offering.group'])->where('requested_by', $user->id)
            ->orderByDesc('date')->orderByDesc('start_time')->limit(200)->get();
        [$upcoming, $past] = $all->partition(fn (Booking $b) => in_array($b->status, ['reserved', 'delivered'], true) && ($b->date->toDateString() >= $today || $b->status === 'delivered'));

        return [
            'upcoming' => $upcoming->sortBy(fn ($b) => $b->date->toDateString().$b->start_time)->map(fn ($b) => $this->row($b, $user))->values(),
            'past' => $past->take(30)->map(fn ($b) => $this->row($b, $user))->values(),
        ];
    }

    /** Mesa de préstamos: por entregar hoy, prestados, vencidos y devueltos hoy. */
    public function desk(User $user): array
    {
        $this->assertManage($user);
        $now = self::now();
        $base = fn () => Booking::with(['items', 'classroom', 'requester:id,name', 'offering.subject', 'offering.group'])->where('institution_id', $user->institution_id)->whereHas('items');
        $out = $base()->where('status', 'delivered')->orderBy('date')->orderBy('end_time')->get();

        return [
            'to_deliver' => $base()->where('status', 'reserved')->whereDate('date', $now->toDateString())->orderBy('start_time')->get()->map(fn ($b) => $this->row($b, $user))->values(),
            'out' => $out->reject(fn ($b) => $b->isOverdue())->map(fn ($b) => $this->row($b, $user))->values(),
            'overdue' => $out->filter(fn ($b) => $b->isOverdue())->map(fn ($b) => $this->row($b, $user))->values(),
            'returned' => $base()->where('status', 'returned')->where('returned_at', '>=', $now->copy()->startOfDay()->utc())->latest('returned_at')->get()->map(fn ($b) => $this->row($b, $user))->values(),
        ];
    }

    public function row(Booking $b, User $user): array
    {
        $mine = $b->requested_by === $user->id;
        $manage = $user->can('loans.manage');
        $future = $b->startsAt()->isFuture();

        return [
            'id' => $b->id, 'date' => $b->date->toDateString(), 'start' => substr($b->start_time, 0, 5), 'end' => substr($b->end_time, 0, 5),
            'status' => $b->status, 'status_label' => Booking::STATUSES[$b->status], 'overdue' => $b->isOverdue(),
            'requester' => ['id' => $b->requested_by, 'name' => $b->requester?->name], 'is_mine' => $mine,
            'room' => $b->classroom ? ['id' => $b->classroom->id, 'name' => $b->classroom->name] : null,
            'items' => $b->items->map(fn (LoanItem $i) => ['id' => $i->id, 'code' => $i->code, 'name' => $i->name, 'category' => $i->category])->values(),
            'offering' => $b->offering ? "{$b->offering->subject->name} · {$b->offering->group?->code}" : null,
            'purpose' => $b->purpose,
            'delivered_at' => $b->delivered_at?->toIso8601String(), 'returned_at' => $b->returned_at?->toIso8601String(),
            'return_condition' => $b->return_condition, 'return_notes' => $b->return_notes, 'cancel_reason' => $b->cancel_reason,
            'can' => [
                'cancel' => $b->status === 'reserved' && (($mine && $future) || $manage),
                'deliver' => $manage && $b->status === 'reserved' && $b->items->isNotEmpty() && $b->date->toDateString() === self::now()->toDateString(),
                'receive' => $manage && $b->status === 'delivered',
            ],
        ];
    }

    // ── Reservar ─────────────────────────────────────────────────────────

    /** @param array<string, mixed> $d */
    public function create(User $user, array $d): Booking
    {
        abort_unless($user->can('loans.book'), 403);
        $manage = $user->can('loans.manage');
        $inst = $user->institution_id;
        $requester = $user;
        if (! empty($d['requested_by']) && (int) $d['requested_by'] !== $user->id) {
            if (! $manage) {
                throw new AuthorizationException('Solo quien administra los préstamos reserva a nombre de otra persona.');
            }
            $requester = User::where('institution_id', $inst)->where('is_active', true)->findOrFail($d['requested_by']);
        }
        [$date, $start, $end] = $this->validateSlot($d['date'], $d['start_time'], $d['end_time'], $manage);
        $itemIds = array_values(array_unique(array_map('intval', $d['item_ids'] ?? [])));
        $roomId = ! empty($d['classroom_id']) ? (int) $d['classroom_id'] : null;
        if (! $roomId && ! $itemIds) {
            throw ValidationException::withMessages(['item_ids' => ['Elija una sala o al menos un equipo.']]);
        }
        if (count($itemIds) > self::MAX_ITEMS) {
            throw ValidationException::withMessages(['item_ids' => ['Máximo '.self::MAX_ITEMS.' equipos por reserva.']]);
        }
        $offeringId = ! empty($d['subject_offering_id']) ? (int) $d['subject_offering_id'] : null;
        if ($offeringId && ! SubjectOffering::where('institution_id', $inst)->whereKey($offeringId)->exists()) {
            throw ValidationException::withMessages(['subject_offering_id' => ['Elija una de sus clases.']]);
        }

        $booking = DB::transaction(function () use ($user, $requester, $inst, $date, $start, $end, $itemIds, $roomId, $offeringId, $d) {
            $conflicts = [];
            if ($roomId) {
                $room = Classroom::where('institution_id', $inst)->whereKey($roomId)->lockForUpdate()->first();
                if (! $room || ! $room->is_active || ! in_array($room->classroom_type, Booking::ROOM_TYPES, true)) {
                    throw ValidationException::withMessages(['classroom_id' => ['Esa sala no se puede reservar.']]);
                }
                foreach (Booking::with('requester:id,name')->where('classroom_id', $roomId)->overlapping($date, $start, $end)->get() as $b) {
                    $conflicts[] = "{$room->name} ya está reservada por {$b->requester?->name} ({$this->hours($b)}).";
                }
                foreach ($this->classesIn($inst, $date, $start, $end, $roomId) as $s) {
                    $conflicts[] = "{$room->name} tiene clase de {$s->offering->subject->name} con {$s->offering->group?->code} (".substr($s->start_time, 0, 5).'–'.substr($s->end_time, 0, 5).').';
                }
            }
            if ($itemIds) {
                $items = LoanItem::where('institution_id', $inst)->whereIn('id', $itemIds)->lockForUpdate()->get()->keyBy('id');
                if ($items->count() !== count($itemIds)) {
                    throw ValidationException::withMessages(['item_ids' => ['Alguno de los equipos no existe.']]);
                }
                foreach ($items as $it) {
                    if ($it->status !== 'available') {
                        $conflicts[] = "{$it->code} {$it->name} está ".mb_strtolower(LoanItem::STATUSES[$it->status]).'.';
                    }
                }
                foreach (Booking::with(['requester:id,name', 'items'])->where('institution_id', $inst)->overlapping($date, $start, $end)
                    ->whereHas('items', fn ($q) => $q->whereIn('loan_items.id', $itemIds))->get() as $b) {
                    foreach ($b->items->whereIn('id', $itemIds) as $it) {
                        $conflicts[] = "{$it->code} {$it->name} ya está reservado por {$b->requester?->name} ({$this->hours($b)}).";
                    }
                }
            }
            if ($conflicts) {
                throw new BusinessRuleException(implode(' ', array_unique($conflicts)), 'booking_conflict');
            }
            $b = Booking::create([
                'institution_id' => $inst, 'requested_by' => $requester->id, 'created_by' => $user->id, 'classroom_id' => $roomId, 'subject_offering_id' => $offeringId,
                'date' => $date, 'start_time' => $start, 'end_time' => $end, 'purpose' => ! empty($d['purpose']) ? trim($d['purpose']) : null, 'status' => 'reserved',
            ]);
            $b->items()->sync($itemIds);

            return $b;
        });
        $this->audit->log('booking.created', $booking, [], ['date' => $date, 'start' => $start, 'end' => $end, 'room' => $roomId, 'items' => $itemIds]);
        if ($requester->id !== $user->id) {
            $this->notifications->safely(fn () => $this->notifications->notify($inst, [$requester->id], 'loan', 'Se reservó a su nombre',
                "{$this->summary($booking)} el {$booking->date->format('d/m')} ({$this->hours($booking)}).", '/reservas'));
        }

        return $booking->load(['items', 'classroom', 'requester:id,name', 'offering.subject', 'offering.group']);
    }

    public function cancel(User $user, Booking $b, ?string $reason): Booking
    {
        abort_unless($b->institution_id === $user->institution_id, 404);
        $manage = $user->can('loans.manage');
        $mine = $b->requested_by === $user->id;
        if ($b->status !== 'reserved') {
            throw new BusinessRuleException('Solo se cancelan reservas que no se han entregado.', 'not_reserved');
        }
        if (! $manage && ! $mine) {
            throw new AuthorizationException('Solo puede cancelar sus reservas.');
        }
        if (! $manage && ! $b->startsAt()->isFuture()) {
            throw new BusinessRuleException('La reserva ya empezó; pida a quien administra los préstamos que la cancele.', 'started');
        }
        if (! $mine && blank($reason)) {
            throw ValidationException::withMessages(['reason' => ['Escriba el motivo de la cancelación.']]);
        }
        $b->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_reason' => $reason ? trim($reason) : null])->save();
        $this->audit->log('booking.cancelled', $b, [], ['reason' => $reason]);
        if (! $mine) {
            $this->notifications->safely(fn () => $this->notifications->notify($b->institution_id, [$b->requested_by], 'loan', 'Se canceló su reserva',
                "{$this->summary($b)} del {$b->date->format('d/m')} ({$this->hours($b)}). Motivo: {$reason}", '/reservas'));
        }

        return $b;
    }

    // ── Entrega y devolución ─────────────────────────────────────────────

    public function deliver(User $user, Booking $b): Booking
    {
        $this->assertManage($user, $b);
        $b->loadMissing('items');
        if ($b->status !== 'reserved' || $b->items->isEmpty()) {
            throw new BusinessRuleException('Esta reserva no tiene equipos por entregar.', 'not_deliverable');
        }
        if ($b->date->toDateString() !== self::now()->toDateString()) {
            throw new BusinessRuleException('Los equipos se entregan el día de la reserva.', 'wrong_day');
        }
        $stillOut = Booking::with(['requester:id,name', 'items'])->where('status', 'delivered')->whereKeyNot($b->id)
            ->whereHas('items', fn ($q) => $q->whereIn('loan_items.id', $b->items->pluck('id')))->get();
        if ($stillOut->isNotEmpty()) {
            $codes = $stillOut->flatMap(fn ($o) => $o->items->whereIn('id', $b->items->pluck('id'))->map(fn ($i) => "{$i->code} (lo tiene {$o->requester?->name})"));
            throw new BusinessRuleException('Aún no se han devuelto: '.$codes->implode(', ').'.', 'still_out');
        }
        $b->forceFill(['status' => 'delivered', 'delivered_at' => now(), 'delivered_by' => $user->id])->save();
        $this->audit->log('booking.delivered', $b, [], ['items' => $b->items->pluck('code')->all()]);

        return $b;
    }

    /** @param int[] $maintenance equipos que quedan en mantenimiento por la novedad */
    public function receive(User $user, Booking $b, string $condition, ?string $notes, array $maintenance = []): Booking
    {
        $this->assertManage($user, $b);
        if ($b->status !== 'delivered') {
            throw new BusinessRuleException('Esta reserva no tiene equipos prestados.', 'not_delivered');
        }
        if ($condition === 'issue' && blank($notes)) {
            throw ValidationException::withMessages(['notes' => ['Describa la novedad (daño, faltante, etc.).']]);
        }
        $b->loadMissing('items');
        $maintenance = array_values(array_intersect(array_map('intval', $maintenance), $b->items->pluck('id')->all()));
        DB::transaction(function () use ($user, $b, $condition, $notes, $maintenance) {
            $b->forceFill(['status' => 'returned', 'returned_at' => now(), 'returned_by' => $user->id, 'return_condition' => $condition, 'return_notes' => $notes ? trim($notes) : null])->save();
            if ($maintenance) {
                LoanItem::whereIn('id', $maintenance)->update(['status' => 'maintenance', 'status_note' => mb_substr('Novedad en devolución: '.trim((string) $notes), 0, 300)]);
            }
        });
        $this->audit->log('booking.returned', $b, [], ['condition' => $condition, 'notes' => $notes, 'maintenance' => $maintenance]);
        if ($condition === 'issue') {
            $this->notifications->safely(fn () => $this->notifications->notify($b->institution_id, [$b->requested_by], 'loan', 'Novedad en la devolución',
                "{$this->summary($b)}: {$notes}", '/reservas'));
        }

        return $b;
    }

    /** Aviso a quien no ha devuelto equipos vencidos (tarea programada). */
    public function remindOverdue(int $institutionId): int
    {
        $n = 0;
        foreach (Booking::with('items')->where('institution_id', $institutionId)->where('status', 'delivered')->get()->filter->isOverdue() as $b) {
            $this->notifications->safely(fn () => $this->notifications->notify($institutionId, [$b->requested_by], 'loan', 'Tiene equipos por devolver',
                "{$this->summary($b)}: debía devolverlos el {$b->date->format('d/m')} a las ".substr($b->end_time, 0, 5).'.', '/reservas', null, "loan-overdue-{$b->id}-".self::now()->toDateString()));
            $n++;
        }

        return $n;
    }

    // ── Inventario ───────────────────────────────────────────────────────

    public function inventory(User $user): Collection
    {
        $this->assertManage($user);
        $items = LoanItem::with('campus:id,name')->where('institution_id', $user->institution_id)->orderByRaw("status = 'retired'")->orderBy('category')->orderBy('code')->get();
        $out = Booking::with('requester:id,name', 'items:id')->where('institution_id', $user->institution_id)->where('status', 'delivered')->get();
        $holder = [];
        foreach ($out as $b) {
            foreach ($b->items as $i) {
                $holder[$i->id] = ['name' => $b->requester?->name, 'overdue' => $b->isOverdue()];
            }
        }
        $uses = DB::table('booking_items')->join('bookings', 'bookings.id', '=', 'booking_items.booking_id')->whereIn('bookings.status', ['delivered', 'returned'])
            ->groupBy('loan_item_id')->selectRaw('loan_item_id, count(*) n')->pluck('n', 'loan_item_id');

        return $items->map(fn (LoanItem $i) => [...$this->itemRow($i), 'holder' => $holder[$i->id] ?? null, 'loans' => (int) ($uses[$i->id] ?? 0)]);
    }

    /** @param array<string, mixed> $d */
    public function saveItem(User $user, ?LoanItem $item, array $d): LoanItem
    {
        $this->assertManage($user);
        $inst = $user->institution_id;
        if ($item && $item->institution_id !== $inst) {
            abort(404);
        }
        $code = mb_strtoupper(trim($d['code']));
        if (LoanItem::where('institution_id', $inst)->where('code', $code)->when($item, fn ($q) => $q->whereKeyNot($item->id))->exists()) {
            throw ValidationException::withMessages(['code' => ['Ya hay un equipo con esa placa.']]);
        }
        if (! empty($d['campus_id']) && ! Campus::where('institution_id', $inst)->whereKey($d['campus_id'])->exists()) {
            throw ValidationException::withMessages(['campus_id' => ['Elija una sede válida.']]);
        }
        $attrs = ['code' => $code, 'name' => trim($d['name']), 'category' => $d['category'], 'campus_id' => ($d['campus_id'] ?? null) ?: null,
            'serial' => ! empty($d['serial']) ? trim($d['serial']) : null, 'description' => ! empty($d['description']) ? trim($d['description']) : null,
            'status' => $d['status'] ?? ($item->status ?? 'available'), 'status_note' => ! empty($d['status_note']) ? trim($d['status_note']) : null];
        $item ??= new LoanItem(['institution_id' => $inst]);
        $old = $item->exists ? $item->only(['status', 'code']) : [];
        $item->fill($attrs)->save();
        $this->audit->log($old ? 'loan_item.updated' : 'loan_item.created', $item, $old, $item->only(['status', 'code']));

        return $item;
    }

    // ── Apoyos ───────────────────────────────────────────────────────────

    public function itemRow(LoanItem $i): array
    {
        return ['id' => $i->id, 'code' => $i->code, 'name' => $i->name, 'category' => $i->category, 'category_label' => LoanItem::CATEGORIES[$i->category] ?? $i->category,
            'serial' => $i->serial, 'description' => $i->description, 'status' => $i->status, 'status_label' => LoanItem::STATUSES[$i->status] ?? $i->status,
            'status_note' => $i->status_note, 'campus' => $i->campus ? ['id' => $i->campus->id, 'name' => $i->campus->name] : null];
    }

    private function rooms(int $inst): Collection
    {
        return Classroom::with('campus:id,name')->where('institution_id', $inst)->where('is_active', true)->whereIn('classroom_type', Booking::ROOM_TYPES)->orderBy('campus_id')->orderBy('name')->get();
    }

    /** Clases del horario en salas reservables que se cruzan con la franja de esa fecha. */
    private function classesIn(int $inst, string $date, string $start, string $end, ?int $roomId = null): Collection
    {
        $weekday = Carbon::parse($date)->dayOfWeekIso;

        return Schedule::query()->overlapping($weekday, $start, $end, $date, $date)->where('schedules.institution_id', $inst)
            ->when($roomId, fn ($q) => $q->where('classroom_id', $roomId), fn ($q) => $q->whereHas('classroom', fn ($c) => $c->whereIn('classroom_type', Booking::ROOM_TYPES)))
            ->with(['offering.subject:id,name', 'offering.group:id,code'])->orderBy('start_time')->get();
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function validateSlot(string $date, string $start, string $end, bool $manage): array
    {
        $start = substr($start, 0, 5);
        $end = substr($end, 0, 5);
        $day = Carbon::parse($date, Booking::TZ)->startOfDay();
        $now = self::now();
        $errors = [];
        if ($end <= $start) {
            $errors['end_time'] = ['La hora final debe ser posterior a la inicial.'];
        } elseif ($start < '06:00' || $end > '21:00') {
            $errors['start_time'] = ['Las reservas son entre las 6:00 y las 21:00.'];
        } elseif ((strtotime($end) - strtotime($start)) > 6 * 3600) {
            $errors['end_time'] = ['Una reserva dura máximo 6 horas.'];
        }
        if ($day->isSunday()) {
            $errors['date'] = ['No se reserva los domingos.'];
        } elseif (! $manage && Carbon::parse("{$date} {$end}", Booking::TZ)->lte($now)) {
            $errors['date'] = ['Esa franja ya pasó.'];
        } elseif ($day->gt($now->copy()->startOfDay()->addDays(self::MAX_DAYS_AHEAD))) {
            $errors['date'] = ['Se reserva con máximo '.self::MAX_DAYS_AHEAD.' días de anticipación.'];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [$day->toDateString(), $start.':00', $end.':00'];
    }

    private function assertManage(User $user, ?Booking $b = null): void
    {
        if (! $user->can('loans.manage') || ($b && $b->institution_id !== $user->institution_id)) {
            throw new AuthorizationException('Solo quien administra los préstamos puede hacerlo.');
        }
    }

    private function hours(Booking $b): string
    {
        return substr($b->start_time, 0, 5).'–'.substr($b->end_time, 0, 5);
    }

    private function summary(Booking $b): string
    {
        $b->loadMissing(['items', 'classroom']);
        $parts = [];
        if ($b->classroom) {
            $parts[] = $b->classroom->name;
        }
        if ($b->items->isNotEmpty()) {
            $parts[] = $b->items->pluck('code')->implode(', ');
        }

        return implode(' + ', $parts);
    }
}
