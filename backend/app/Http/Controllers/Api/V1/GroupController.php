<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\AddGroupSubjectsRequest;
use App\Http\Requests\V1\ListGroupsRequest;
use App\Http\Requests\V1\SaveGroupRequest;
use App\Http\Requests\V1\StatusRequest;
use App\Http\Resources\V1\GroupResource;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Services\Academic\GroupService;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class GroupController extends Controller
{
    public function __construct(private readonly GroupService $groups) {}

    public function index(ListGroupsRequest $request): AnonymousResourceCollection
    {
        $inst = InstitutionContext::idFor($request->user());
        $periodId = $request->filter('academic_period_id') ?? AcademicPeriod::currentFor($inst)?->id;
        [$sort, $dir] = $request->sortSpec('code');

        $groups = $this->baseQuery()
            ->where('academic_groups.institution_id', $inst)
            ->when($periodId, fn ($q) => $q->where('academic_period_id', $periodId))
            ->when($request->validated('search'), fn ($q, $s) => $q->where(fn ($w) => $w->where('code', 'like', "%{$s}%")->orWhere('name', 'like', "%{$s}%")))
            ->when($request->filter('academic_level_id'), fn ($q, $id) => $q->where('academic_level_id', $id))
            ->when($request->filter('campus_id'), fn ($q, $id) => $q->where('campus_id', $id))
            ->when($request->filter('shift_id'), fn ($q, $id) => $q->where('shift_id', $id))
            ->when($request->filter('is_active') !== null, fn ($q) => $q->where('is_active', (bool) $request->filter('is_active')))
            ->when($request->filter('pending_teachers'), fn ($q) => $q->whereHas('pendingOfferings'))
            // Orden natural de códigos: 601, 602, 701 … 1101 (no alfabético).
            ->when($sort === 'code', fn ($q) => $q->orderByRaw('CHAR_LENGTH(code) '.$dir)->orderBy('code', $dir), fn ($q) => $q->orderBy($sort, $dir))
            ->paginate($request->perPage())
            ->withQueryString();

        return GroupResource::collection($groups)->additional(['meta' => ['academic_period_id' => $periodId ? (int) $periodId : null]]);
    }

    public function store(SaveGroupRequest $request): JsonResponse
    {
        $group = $this->groups->create(InstitutionContext::idFor($request->user()), $request->validated());

        return $this->detail($group)->response()->setStatusCode(201);
    }

    public function show(AcademicGroup $group): GroupResource
    {
        Gate::authorize('view', $group);

        return $this->detail($group);
    }

    public function update(SaveGroupRequest $request, AcademicGroup $group): GroupResource
    {
        $this->groups->update($group, $request->validated());

        return $this->detail($group);
    }

    public function updateStatus(StatusRequest $request, AcademicGroup $group): GroupResource
    {
        Gate::authorize('changeStatus', $group);
        $this->groups->setActive($group, $request->boolean('is_active'));

        return $this->detail($group);
    }

    public function addSubjects(AddGroupSubjectsRequest $request, AcademicGroup $group): GroupResource
    {
        $items = collect($request->validated('subjects'));
        $this->groups->addSubjects(
            $group,
            $items->pluck('subject_id')->map(fn ($id) => (int) $id)->all(),
            $items->filter(fn ($i) => isset($i['weekly_hours']))->mapWithKeys(fn ($i) => [(int) $i['subject_id'] => (float) $i['weekly_hours']])->all(),
        );

        return $this->detail($group);
    }

    private function baseQuery()
    {
        return AcademicGroup::query()
            ->with(['period', 'level.program:id,name', 'campus:id,name', 'shift:id,name', 'classroom:id,name', 'homeroomTeacher.person'])
            ->withCount(['activeOfferings', 'pendingOfferings'])
            ->withSum('activeOfferings as weekly_hours_sum', 'weekly_hours');
    }

    private function detail(AcademicGroup $group): GroupResource
    {
        $group = $this->baseQuery()->with([
            'activeOfferings' => fn ($q) => $q->join('subjects', 'subjects.id', '=', 'subject_offerings.subject_id')->orderBy('subjects.name')->select('subject_offerings.*'),
            'activeOfferings.subject.area:id,name',
            'activeOfferings.leadAssignment.teacher.person',
            'activeOfferings.schedules:id,subject_offering_id,start_time,end_time',
        ])->findOrFail($group->id);

        return new GroupResource($group);
    }
}
