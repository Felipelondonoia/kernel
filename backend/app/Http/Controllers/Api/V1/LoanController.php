<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\LoanItem;
use App\Services\Resources\LoanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Reservas de salas especializadas y préstamo de equipos. */
class LoanController extends Controller
{
    public function __construct(private readonly LoanService $loans) {}

    public function options(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('loans.book'), 403);

        return response()->json(['data' => $this->loans->options($request->user())]);
    }

    public function availability(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('loans.book'), 403);
        $d = $request->validate($this->slotRules() + ['ignore' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->loans->availability($request->user(), $d['date'], $d['start_time'], $d['end_time'], $d['ignore'] ?? null)]);
    }

    public function agenda(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('loans.book'), 403);
        $d = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->loans->agenda($request->user(), $d['date'])]);
    }

    public function mine(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('loans.book'), 403);

        return response()->json(['data' => $this->loans->mine($request->user())]);
    }

    public function store(Request $request): JsonResponse
    {
        $d = $request->validate($this->slotRules() + [
            'classroom_id' => ['nullable', 'integer'], 'item_ids' => ['nullable', 'array', 'max:'.LoanService::MAX_ITEMS], 'item_ids.*' => ['integer'],
            'subject_offering_id' => ['nullable', 'integer'], 'purpose' => ['nullable', 'string', 'max:300'], 'requested_by' => ['nullable', 'integer'],
        ], [], ['purpose' => 'el motivo']);
        $b = $this->loans->create($request->user(), $d);

        return response()->json(['data' => $this->loans->row($b, $request->user()), 'message' => 'Reserva confirmada.'], 201);
    }

    public function cancel(Request $request, Booking $booking): JsonResponse
    {
        $d = $request->validate(['reason' => ['nullable', 'string', 'max:300']]);
        $this->loans->cancel($request->user(), $booking, $d['reason'] ?? null);

        return response()->json(['data' => $this->loans->row($booking->fresh(['items', 'classroom', 'requester', 'offering.subject', 'offering.group']), $request->user())]);
    }

    public function desk(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->loans->desk($request->user())]);
    }

    public function deliver(Request $request, Booking $booking): JsonResponse
    {
        $this->loans->deliver($request->user(), $booking);

        return response()->json(['data' => $this->loans->row($booking->fresh(['items', 'classroom', 'requester', 'offering.subject', 'offering.group']), $request->user())]);
    }

    public function receive(Request $request, Booking $booking): JsonResponse
    {
        $d = $request->validate([
            'condition' => ['required', Rule::in(['ok', 'issue'])], 'notes' => ['nullable', 'string', 'max:500'],
            'maintenance_item_ids' => ['nullable', 'array'], 'maintenance_item_ids.*' => ['integer'],
        ], [], ['notes' => 'la novedad']);
        $this->loans->receive($request->user(), $booking, $d['condition'], $d['notes'] ?? null, $d['maintenance_item_ids'] ?? []);

        return response()->json(['data' => $this->loans->row($booking->fresh(['items', 'classroom', 'requester', 'offering.subject', 'offering.group']), $request->user())]);
    }

    public function inventory(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->loans->inventory($request->user())->values()]);
    }

    public function storeItem(Request $request): JsonResponse
    {
        $item = $this->loans->saveItem($request->user(), null, $this->validateItem($request));

        return response()->json(['data' => $this->loans->itemRow($item->load('campus'))], 201);
    }

    public function updateItem(Request $request, LoanItem $item): JsonResponse
    {
        $item = $this->loans->saveItem($request->user(), $item, $this->validateItem($request));

        return response()->json(['data' => $this->loans->itemRow($item->load('campus'))]);
    }

    private function slotRules(): array
    {
        return ['date' => ['required', 'date_format:Y-m-d'], 'start_time' => ['required', 'date_format:H:i'], 'end_time' => ['required', 'date_format:H:i']];
    }

    private function validateItem(Request $request): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._-]+$/'], 'name' => ['required', 'string', 'min:3', 'max:120'],
            'category' => ['required', Rule::in(array_keys(LoanItem::CATEGORIES))], 'campus_id' => ['nullable', 'integer'],
            'serial' => ['nullable', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:300'],
            'status' => ['nullable', Rule::in(array_keys(LoanItem::STATUSES))], 'status_note' => ['nullable', 'string', 'max:300'],
        ], ['code.regex' => 'La placa solo admite letras, números, punto, guion y guion bajo.'], ['code' => 'la placa', 'name' => 'el nombre', 'category' => 'el tipo']);
    }
}
