<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ScheduleResource;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\ClassPeriod;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\TeacherAvailability;
use App\Services\Scheduling\ScheduleService;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Horario general del colegio para una jornada: filas de docentes y de grupos, columnas de
 * día × hora clase, bloques programados y horas pendientes por programar. Una sola petición.
 */
class MasterScheduleController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('schedules.view'), 403);
        $data = $request->validate([
            'academic_period_id' => ['nullable', 'integer'],
            'shift_id' => ['nullable', 'integer'],
            'campus_id' => ['nullable', 'integer'],
        ]);
        $inst = InstitutionContext::idFor($request->user());
        $period = isset($data['academic_period_id'])
            ? AcademicPeriod::where('institution_id', $inst)->findOrFail($data['academic_period_id'])
            : AcademicPeriod::currentFor($inst);
        abort_if(! $period, 404, 'No hay periodo académico vigente.');

        $shifts = Shift::where('institution_id', $inst)->where('is_active', true)->orderBy('start_time')->get();
        $shift = isset($data['shift_id']) ? $shifts->firstWhere('id', (int) $data['shift_id']) : $shifts->first();
        abort_if(! $shift, 404, 'La jornada no existe.');

        $groups = AcademicGroup::with(['level:id,name', 'classroom:id,code,name'])
            ->where('institution_id', $inst)->where('academic_period_id', $period->id)->where('shift_id', $shift->id)->where('is_active', true)
            ->when($data['campus_id'] ?? null, fn ($q, $id) => $q->where('campus_id', $id))
            ->orderByRaw('CHAR_LENGTH(code)')->orderBy('code')
            ->get();

        $offerings = SubjectOffering::with(['subject:id,code,name', 'leadAssignment:id,subject_offering_id,teacher_id'])
            ->whereIn('academic_group_id', $groups->pluck('id'))->where('status', 'active')->get();

        $blocks = Schedule::query()->active()
            ->whereIn('subject_offering_id', $offerings->pluck('id'))
            ->with(['offering.subject:id,code,name', 'offering.group:id,code,name', 'offering.leadAssignment.teacher.person', 'classroom:id,code,name'])
            ->orderBy('weekday')->orderBy('start_time')
            ->get();

        $teacherIds = $offerings->pluck('leadAssignment.teacher_id')->filter()->unique()->values();
        $teachers = Teacher::with('person')->whereIn('id', $teacherIds)->get()
            ->sortBy(fn (Teacher $t) => $t->person->last_name.' '.$t->person->first_name)->values();
        $availability = TeacherAvailability::whereIn('teacher_id', $teacherIds)->orderBy('weekday')->orderBy('start_time')->get()->groupBy('teacher_id');

        $periods = ClassPeriod::where('shift_id', $shift->id)->orderBy('sequence')->get()
            ->map(fn ($p) => ['sequence' => $p->sequence, 'start_time' => substr($p->start_time, 0, 5), 'end_time' => substr($p->end_time, 0, 5)]);
        if ($periods->isEmpty()) {
            // Sin horas clase configuradas: se derivan de las franjas ya programadas.
            $periods = $blocks->map(fn ($b) => [substr($b->start_time, 0, 5), substr($b->end_time, 0, 5)])->unique()->sort()->values()
                ->map(fn ($t, $i) => ['sequence' => $i + 1, 'start_time' => $t[0], 'end_time' => $t[1]]);
        }

        $classMinutes = ScheduleService::classMinutes($inst);
        $minutes = $blocks->groupBy('subject_offering_id')->map(fn ($rows) => $rows->sum(fn (Schedule $s) => $s->minutes()));
        $pending = $offerings->map(fn (SubjectOffering $o) => [
            'offering_id' => $o->id,
            'group_id' => $o->academic_group_id,
            'teacher_id' => $o->leadAssignment?->teacher_id,
            'subject' => ['id' => $o->subject->id, 'code' => $o->subject->code, 'name' => $o->subject->name],
            'remaining' => max(0, (int) round((float) $o->weekly_hours - ($minutes[$o->id] ?? 0) / $classMinutes)),
        ])->filter(fn ($p) => $p['remaining'] > 0)->values();

        return response()->json(['data' => [
            'period' => ['id' => $period->id, 'name' => $period->name, 'is_closed' => $period->isClosed()],
            'shift' => ['id' => $shift->id, 'name' => $shift->name],
            'shifts' => $shifts->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            'days' => $blocks->contains('weekday', 6) ? [1, 2, 3, 4, 5, 6] : [1, 2, 3, 4, 5],
            'class_periods' => $periods->values(),
            'teachers' => $teachers->map(fn (Teacher $t) => [
                'id' => $t->id,
                'name' => $t->person->full_name,
                'short_name' => trim($t->person->first_name.' '.$t->person->last_name),
                'availability' => ($availability[$t->id] ?? collect())->map(fn ($a) => ['weekday' => $a->weekday, 'start_time' => substr($a->start_time, 0, 5), 'end_time' => substr($a->end_time, 0, 5)])->values(),
            ]),
            'groups' => $groups->map(fn (AcademicGroup $g) => [
                'id' => $g->id, 'code' => $g->code, 'name' => $g->name, 'level' => $g->level->name,
                'classroom' => $g->classroom ? ['id' => $g->classroom->id, 'code' => $g->classroom->code] : null,
            ]),
            'blocks' => ScheduleResource::collection($blocks),
            'pending' => $pending,
            'can_edit' => $request->user()->can('schedules.update') && $request->user()->can('schedules.create') && ! $period->isClosed(),
            'can_override' => $request->user()->can('schedules.override'),
        ]]);
    }
}
