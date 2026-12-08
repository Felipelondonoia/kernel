<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TeacherStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\ListTeachersRequest;
use App\Http\Requests\V1\SaveTeacherRequest;
use App\Http\Requests\V1\TeacherStatusRequest;
use App\Http\Resources\V1\TeacherResource;
use App\Models\AcademicPeriod;
use App\Models\Person;
use App\Models\Teacher;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\Academic\TeacherService;
use App\Services\Academic\TeachingAssignmentService;
use App\Support\InstitutionContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class TeacherController extends Controller
{
    public function __construct(
        private readonly TeacherService $teachers,
        private readonly TeachingAssignmentService $assignments,
    ) {}

    public function index(ListTeachersRequest $request): AnonymousResourceCollection
    {
        $inst = InstitutionContext::idFor($request->user());
        $period = $this->period($request, $inst);
        [$sort, $dir] = $request->sortSpec('name');

        $page = Teacher::query()
            ->with(['person', 'subjects:id,code,name', 'mainCampus:id,name'])
            ->where('teachers.institution_id', $inst)
            ->when($request->validated('search'), function ($q, $s) {
                $q->where(fn ($w) => $w->where('employee_code', 'like', "%{$s}%")
                    ->orWhereHas('person', fn ($p) => $p->where('first_name', 'like', "%{$s}%")
                        ->orWhere('last_name', 'like', "%{$s}%")
                        ->orWhere('second_last_name', 'like', "%{$s}%")
                        ->orWhere('document_number', 'like', "%{$s}%")));
            })
            ->when($request->filter('status'), fn ($q, $st) => $q->where('status', $st))
            ->when($request->filter('subject_id'), fn ($q, $id) => $q->whereHas('subjects', fn ($s) => $s->whereKey($id)))
            ->when($request->filter('campus_id'), fn ($q, $id) => $q->where('main_campus_id', $id))
            ->when($sort === 'name',
                fn ($q) => $q->orderBy(Person::select('last_name')->whereColumn('people.id', 'teachers.person_id'), $dir)
                    ->orderBy(Person::select('first_name')->whereColumn('people.id', 'teachers.person_id'), $dir),
                fn ($q) => $q->orderBy($sort, $dir))
            ->paginate($request->perPage())
            ->withQueryString();

        if ($period) {
            $loads = $this->assignments->loadsByTeacher($page->getCollection()->pluck('id')->all(), $period->id);
            $page->getCollection()->each(fn (Teacher $t) => $t->setAttribute('period_hours', $loads[$t->id] ?? 0.0));
        }

        return TeacherResource::collection($page)->additional(['meta' => ['academic_period_id' => $period?->id]]);
    }

    public function store(SaveTeacherRequest $request): TeacherResource
    {
        $teacher = $this->teachers->create($request->user(), InstitutionContext::idFor($request->user()), $request->validated());

        return $this->detail($request, $teacher);
    }

    public function show(Request $request, Teacher $teacher): TeacherResource
    {
        Gate::authorize('view', $teacher);

        return $this->detail($request, $teacher);
    }

    public function update(SaveTeacherRequest $request, Teacher $teacher): TeacherResource
    {
        $this->teachers->update($teacher, $request->validated());

        return $this->detail($request, $teacher->refresh());
    }

    public function updateStatus(TeacherStatusRequest $request, Teacher $teacher): TeacherResource
    {
        $this->teachers->setStatus($teacher, TeacherStatus::from($request->validated('status')));

        return $this->detail($request, $teacher->refresh());
    }

    /** Perfil con carga académica del periodo (por defecto, el vigente). */
    private function detail(Request $request, Teacher $teacher): TeacherResource
    {
        $teacher->load(['person', 'subjects:id,code,name', 'mainCampus:id,name']);
        $teacher->setRelation('account', User::where('person_id', $teacher->person_id)->first());

        $period = $this->period($request, $teacher->institution_id);
        if ($period) {
            $rows = TeachingAssignment::query()
                ->with(['offering.subject:id,code,name', 'offering.group:id,code,name,academic_level_id', 'offering.group.level:id,name'])
                ->where('teacher_id', $teacher->id)
                ->where('status', 'active')
                ->whereHas('offering', fn ($q) => $q->where('academic_period_id', $period->id))
                ->get()
                ->sortBy(fn ($a) => [$a->offering->group?->code, $a->offering->subject->name])
                ->values();

            $teacher->setAttribute('period_hours', (float) $rows->sum('assigned_hours'));
            $teacher->setAttribute('period_assignments', $rows->map(fn (TeachingAssignment $a) => [
                'assignment_id' => $a->id,
                'offering_id' => $a->subject_offering_id,
                'subject' => ['id' => $a->offering->subject->id, 'code' => $a->offering->subject->code, 'name' => $a->offering->subject->name],
                'group' => $a->offering->group ? ['id' => $a->offering->group->id, 'code' => $a->offering->group->code, 'name' => $a->offering->group->name, 'level' => $a->offering->group->level->name] : null,
                'weekly_hours' => (float) $a->assigned_hours,
                'since' => $a->starts_on->toDateString(),
            ])->all());
        }

        return (new TeacherResource($teacher))->additional(['meta' => ['academic_period_id' => $period?->id]]);
    }

    private function period(Request $request, int $institutionId): ?AcademicPeriod
    {
        $id = $request->integer('academic_period_id');

        return $id
            ? AcademicPeriod::where('institution_id', $institutionId)->find($id)
            : AcademicPeriod::currentFor($institutionId);
    }
}
