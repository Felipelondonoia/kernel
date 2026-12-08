<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\ListSubjectsRequest;
use App\Http\Requests\V1\SaveSubjectRequest;
use App\Http\Requests\V1\StatusRequest;
use App\Http\Resources\V1\SubjectResource;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Services\AuditLogger;
use App\Support\InstitutionContext;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SubjectController extends Controller
{
    private const FIELDS = ['code', 'name', 'knowledge_area_id', 'description', 'default_weekly_hours', 'default_credits'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function index(ListSubjectsRequest $request): AnonymousResourceCollection
    {
        $inst = InstitutionContext::idFor($request->user());
        [$sort, $dir] = $request->sortSpec('name');

        $subjects = Subject::query()
            ->with('area:id,name')
            ->withCount('teachers')
            ->where('institution_id', $inst)
            ->when($request->validated('search'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%")))
            ->when($request->filter('knowledge_area_id'), fn ($q, $id) => $q->where('knowledge_area_id', $id))
            ->when($request->filter('is_active') !== null, fn ($q) => $q->where('is_active', (bool) $request->filter('is_active')))
            ->orderBy($sort, $dir)
            ->paginate($request->perPage())
            ->withQueryString();

        return SubjectResource::collection($subjects);
    }

    public function store(SaveSubjectRequest $request): SubjectResource
    {
        $subject = DB::transaction(function () use ($request) {
            $subject = Subject::create([...Arr::only($request->validated(), self::FIELDS), 'institution_id' => InstitutionContext::idFor($request->user()), 'is_active' => true]);
            $this->audit->log('subject.created', $subject, [], Arr::only($subject->getAttributes(), self::FIELDS));

            return $subject;
        });

        return new SubjectResource($subject->load('area:id,name')->loadCount('teachers'));
    }

    public function show(Subject $subject): SubjectResource
    {
        Gate::authorize('view', $subject);

        return new SubjectResource($subject->load('area:id,name')->loadCount('teachers'));
    }

    public function update(SaveSubjectRequest $request, Subject $subject): SubjectResource
    {
        DB::transaction(function () use ($request, $subject) {
            $old = Arr::only($subject->getAttributes(), self::FIELDS);
            $subject->fill(Arr::only($request->validated(), self::FIELDS))->save();
            $changes = Arr::except($subject->getChanges(), ['updated_at']);
            if ($changes !== []) {
                $this->audit->log('subject.updated', $subject, Arr::only($old, array_keys($changes)), $changes);
            }
        });

        return new SubjectResource($subject->load('area:id,name')->loadCount('teachers'));
    }

    public function updateStatus(StatusRequest $request, Subject $subject): SubjectResource
    {
        Gate::authorize('changeStatus', $subject);
        $active = $request->boolean('is_active');

        if (! $active) {
            $inUse = SubjectOffering::where('subject_id', $subject->id)->where('status', 'active')
                ->whereHas('period', fn ($q) => $q->where('status', '!=', 'closed'))->count();
            if ($inUse > 0) {
                throw new BusinessRuleException("La asignatura está programada en {$inUse} grupos de periodos abiertos. Retírela de esos grupos antes de inactivarla.", 'subject_in_use');
            }
        }

        $subject->forceFill(['is_active' => $active])->save();
        $this->audit->log($active ? 'subject.activated' : 'subject.deactivated', $subject, ['is_active' => ! $active], ['is_active' => $active]);

        return new SubjectResource($subject->load('area:id,name')->loadCount('teachers'));
    }
}
