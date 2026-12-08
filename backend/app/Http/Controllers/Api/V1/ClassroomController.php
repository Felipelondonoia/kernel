<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SaveClassroomRequest;
use App\Http\Requests\V1\StatusRequest;
use App\Http\Resources\V1\ClassroomResource;
use App\Models\AcademicPeriod;
use App\Models\Classroom;
use App\Models\Schedule;
use App\Services\AuditLogger;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

class ClassroomController extends Controller
{
    private const FIELDS = ['campus_id', 'code', 'name', 'classroom_type', 'capacity'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** Aulas con su ocupación semanal en el periodo vigente. */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Classroom::class);
        $inst = InstitutionContext::idFor($request->user());
        $period = AcademicPeriod::currentFor($inst);

        $rooms = Classroom::with('campus:id,name')
            ->where('institution_id', $inst)
            ->when($request->integer('campus_id'), fn ($q, $id) => $q->where('campus_id', $id))
            ->when($request->boolean('only_active'), fn ($q) => $q->where('is_active', true))
            ->orderBy('campus_id')->orderBy('code')
            ->get();

        $minutes = Schedule::query()->active()
            ->whereIn('classroom_id', $rooms->pluck('id'))
            ->whereHas('offering', fn ($q) => $q->where('academic_period_id', $period?->id ?? 0)->where('status', 'active'))
            ->get(['classroom_id', 'start_time', 'end_time'])
            ->groupBy('classroom_id')->map(fn ($rows) => $rows->sum(fn (Schedule $s) => $s->minutes()));
        $rooms->each(fn ($r) => $r->setAttribute('weekly_minutes', $minutes[$r->id] ?? 0));

        return ClassroomResource::collection($rooms)->additional(['meta' => ['types' => collect(Classroom::TYPES)->map(fn ($l, $v) => ['value' => $v, 'label' => $l])->values()]]);
    }

    public function store(SaveClassroomRequest $request): JsonResponse
    {
        $room = Classroom::create([...Arr::only($request->validated(), self::FIELDS), 'institution_id' => InstitutionContext::idFor($request->user()), 'is_active' => true]);
        $this->audit->log('classroom.created', $room, [], Arr::only($room->getAttributes(), self::FIELDS));

        return (new ClassroomResource($room->load('campus:id,name')))->response()->setStatusCode(201);
    }

    public function update(SaveClassroomRequest $request, Classroom $classroom): ClassroomResource
    {
        $old = Arr::only($classroom->getAttributes(), self::FIELDS);
        $classroom->fill(Arr::only($request->validated(), self::FIELDS))->save();
        $changes = Arr::except($classroom->getChanges(), ['updated_at']);
        if ($changes) {
            $this->audit->log('classroom.updated', $classroom, Arr::only($old, array_keys($changes)), $changes);
        }

        return new ClassroomResource($classroom->load('campus:id,name'));
    }

    public function updateStatus(StatusRequest $request, Classroom $classroom): ClassroomResource
    {
        Gate::authorize('changeStatus', $classroom);
        $active = $request->boolean('is_active');
        if (! $active) {
            $inUse = Schedule::query()->active()->where('classroom_id', $classroom->id)
                ->whereHas('offering.period', fn ($q) => $q->where('status', '!=', 'closed'))->count();
            abort_if($inUse > 0, 422, "El aula tiene {$inUse} clases programadas en periodos abiertos. Reprográmelas antes de inactivarla.");
        }
        $classroom->forceFill(['is_active' => $active])->save();
        $this->audit->log($active ? 'classroom.activated' : 'classroom.deactivated', $classroom, ['is_active' => ! $active], ['is_active' => $active]);

        return new ClassroomResource($classroom->load('campus:id,name'));
    }
}
