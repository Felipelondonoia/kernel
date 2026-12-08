<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\ListSchedulesRequest;
use App\Http\Requests\V1\SaveScheduleRequest;
use App\Http\Resources\V1\ScheduleResource;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\Classroom;
use App\Models\Schedule;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\TeacherAvailability;
use App\Services\Scheduling\ScheduleConflictService;
use App\Services\Scheduling\ScheduleService;
use App\Support\InstitutionContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ScheduleController extends Controller
{
    public function __construct(
        private readonly ScheduleService $schedules,
        private readonly ScheduleConflictService $conflicts,
    ) {}

    /**
     * Horario semanal de un grupo, un docente o un aula en un periodo (por defecto, el vigente).
     * Con schedules.view_own (docente) solo se puede consultar el horario propio.
     */
    public function index(ListSchedulesRequest $request): JsonResponse
    {
        $actor = $request->user();
        $inst = InstitutionContext::idFor($actor);
        $view = $request->validated('view');
        $id = (int) $request->validated('id');

        if (! $actor->can('schedules.view')) {
            $own = $actor->teacherProfile();
            if ($view !== 'teacher' || ! $own || $own->id !== $id) {
                throw new AuthorizationException('Solo puede consultar su propio horario.');
            }
        }

        $periodId = $request->validated('academic_period_id');
        $period = $periodId ? AcademicPeriod::where('institution_id', $inst)->findOrFail($periodId) : AcademicPeriod::currentFor($inst);
        abort_if(! $period, 404, 'No hay periodo académico vigente.');
        $classMinutes = ScheduleService::classMinutes($inst);

        [$entity, $scope, $window, $offerings, $availability] = match ($view) {
            'group' => $this->groupContext($inst, $id, $period),
            'teacher' => $this->teacherContext($inst, $id, $period),
            'classroom' => $this->classroomContext($inst, $id),
        };

        $blocks = Schedule::query()->active()
            ->whereHas('offering', fn ($q) => $q->where('academic_period_id', $period->id)->where('status', 'active'))
            ->where($scope)
            ->with(['offering.subject:id,code,name', 'offering.group:id,code,name', 'offering.leadAssignment.teacher.person', 'classroom:id,code,name'])
            ->orderBy('weekday')->orderBy('start_time')
            ->get();

        $minutesByOffering = $offerings === null ? collect() : Schedule::query()->active()
            ->whereIn('subject_offering_id', $offerings->pluck('id'))
            ->get(['subject_offering_id', 'start_time', 'end_time'])
            ->groupBy('subject_offering_id')
            ->map(fn ($rows) => $rows->sum(fn (Schedule $s) => $s->minutes()));

        $times = $blocks->flatMap(fn ($b) => [substr($b->start_time, 0, 5), substr($b->end_time, 0, 5)]);

        return response()->json([
            'data' => ScheduleResource::collection($blocks),
            'meta' => [
                'view' => $view,
                'entity' => $entity,
                'period' => ['id' => $period->id, 'name' => $period->name, 'starts_on' => $period->starts_on->toDateString(), 'ends_on' => $period->ends_on->toDateString(), 'is_closed' => $period->isClosed()],
                'class_minutes' => $classMinutes,
                'window' => [
                    'start' => collect([$window[0] ?? null, $times->min()])->filter()->min() ?? '06:30',
                    'end' => collect([$window[1] ?? null, $times->max()])->filter()->max() ?? '18:30',
                ],
                'availability' => $availability,
                'offerings' => $offerings?->map(fn (SubjectOffering $o) => [
                    'offering_id' => $o->id,
                    'subject' => ['id' => $o->subject->id, 'code' => $o->subject->code, 'name' => $o->subject->name],
                    'group' => $o->group ? ['id' => $o->group->id, 'code' => $o->group->code] : null,
                    'teacher' => $o->leadAssignment ? ['id' => $o->leadAssignment->teacher->id, 'name' => $o->leadAssignment->teacher->person->full_name] : null,
                    'weekly_hours' => (float) $o->weekly_hours,
                    'scheduled_minutes' => (int) ($minutesByOffering[$o->id] ?? 0),
                    'scheduled_hours' => round(($minutesByOffering[$o->id] ?? 0) / $classMinutes, 1),
                ])->values(),
                'can_edit' => $actor->can('schedules.create') && ! $period->isClosed(),
                'can_override' => $actor->can('schedules.override'),
            ],
        ]);
    }

    public function store(SaveScheduleRequest $request): JsonResponse
    {
        Gate::authorize('create', Schedule::class);
        $offering = SubjectOffering::findOrFail($request->validated('subject_offering_id'));
        $schedule = $this->schedules->save($request->user(), $offering, $request->validated(), null, $request->boolean('override'), $request->validated('override_reason'));

        return (new ScheduleResource($this->loaded($schedule)))->response()->setStatusCode(201);
    }

    public function update(SaveScheduleRequest $request, Schedule $schedule): ScheduleResource
    {
        $schedule = $this->schedules->save($request->user(), $schedule->offering, $request->validated(), $schedule, $request->boolean('override'), $request->validated('override_reason'));

        return new ScheduleResource($this->loaded($schedule));
    }

    public function destroy(Schedule $schedule): JsonResponse
    {
        Gate::authorize('delete', $schedule);
        $this->schedules->cancel($schedule->load('offering.period'));

        return response()->json(['data' => ['message' => 'Clase retirada del horario.']]);
    }

    /** Intercambia día y hora de dos clases (arrastrar una clase sobre otra en el horario general). */
    public function swap(Request $request): JsonResponse
    {
        $inst = InstitutionContext::idFor($request->user());
        $data = $request->validate([
            'first_id' => ['required', 'integer', Rule::exists('schedules', 'id')->where('institution_id', $inst)],
            'second_id' => ['required', 'integer', 'different:first_id', Rule::exists('schedules', 'id')->where('institution_id', $inst)],
            'override' => ['sometimes', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ], [], ['first_id' => 'la primera clase', 'second_id' => 'la segunda clase']);
        [$a, $b] = [Schedule::findOrFail($data['first_id']), Schedule::findOrFail($data['second_id'])];
        Gate::authorize('update', $a);
        Gate::authorize('update', $b);

        $swapped = $this->schedules->swap($request->user(), $a, $b, (bool) ($data['override'] ?? false), $data['override_reason'] ?? null);

        return response()->json(['data' => ScheduleResource::collection(array_map(fn ($s) => $this->loaded($s), $swapped))]);
    }

    /** Verifica una franja sin guardarla (para mostrar conflictos mientras se edita). */
    public function check(SaveScheduleRequest $request): JsonResponse
    {
        $current = $request->validated('schedule_id') ? Schedule::findOrFail($request->validated('schedule_id')) : null;
        $offering = $current?->offering ?? SubjectOffering::findOrFail($request->validated('subject_offering_id'));
        $slot = $this->schedules->normalize($offering, $request->validated(), $current);

        return response()->json(['data' => [
            'conflicts' => $this->conflicts->check($offering, $slot, $current?->id),
            'can_override' => $request->user()->can('schedules.override'),
        ]]);
    }

    private function loaded(Schedule $s): Schedule
    {
        return $s->load(['offering.subject:id,code,name', 'offering.group:id,code,name', 'offering.leadAssignment.teacher.person', 'classroom:id,code,name']);
    }

    private function groupContext(int $inst, int $id, AcademicPeriod $period): array
    {
        $group = AcademicGroup::with(['shift', 'level:id,name', 'classroom:id,name'])->where('institution_id', $inst)->findOrFail($id);
        $offerings = $group->activeOfferings()->with(['subject:id,code,name', 'group:id,code', 'leadAssignment.teacher.person'])->get()->sortBy('subject.name')->values();

        return [
            ['id' => $group->id, 'label' => "Grupo {$group->code} · {$group->level->name}", 'shift' => $group->shift->name, 'capacity' => $group->capacity,
                'classroom' => $group->classroom ? ['id' => $group->classroom_id, 'name' => $group->classroom->name] : null],
            fn ($q) => $q->whereHas('offering', fn ($o) => $o->where('academic_group_id', $group->id)),
            [$group->shift->start_time ? substr($group->shift->start_time, 0, 5) : null, $group->shift->end_time ? substr($group->shift->end_time, 0, 5) : null],
            $offerings,
            null,
        ];
    }

    private function teacherContext(int $inst, int $id, AcademicPeriod $period): array
    {
        $teacher = Teacher::with('person')->where('institution_id', $inst)->findOrFail($id);
        $offerings = SubjectOffering::where('academic_period_id', $period->id)->where('status', 'active')
            ->whereHas('leadAssignment', fn ($q) => $q->where('teacher_id', $teacher->id))
            ->with(['subject:id,code,name', 'group:id,code', 'leadAssignment.teacher.person'])->get()->sortBy(['group.code', 'subject.name'])->values();
        $availability = TeacherAvailability::where('teacher_id', $teacher->id)->orderBy('weekday')->orderBy('start_time')->get()
            ->map(fn ($a) => ['weekday' => $a->weekday, 'start_time' => substr($a->start_time, 0, 5), 'end_time' => substr($a->end_time, 0, 5)]);

        return [
            ['id' => $teacher->id, 'label' => $teacher->person->full_name, 'max_weekly_hours' => $teacher->max_weekly_hours !== null ? (float) $teacher->max_weekly_hours : null],
            fn ($q) => $q->whereHas('offering.leadAssignment', fn ($a) => $a->where('teacher_id', $teacher->id)),
            [$availability->min('start_time'), $availability->max('end_time')],
            $offerings,
            $availability->values(),
        ];
    }

    private function classroomContext(int $inst, int $id): array
    {
        $room = Classroom::with('campus:id,name')->where('institution_id', $inst)->findOrFail($id);

        return [
            ['id' => $room->id, 'label' => "{$room->name} · {$room->campus->name}", 'capacity' => $room->capacity],
            fn ($q) => $q->where('schedules.classroom_id', $room->id),
            [null, null],
            null,
            null,
        ];
    }
}
