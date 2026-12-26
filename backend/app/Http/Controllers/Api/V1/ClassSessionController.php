<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AcademicPeriod;
use App\Models\AttendanceRecord;
use App\Models\ClassSession;
use App\Models\ClassSessionNote;
use App\Models\Schedule;
use App\Models\Student;
use App\Services\Classes\ClassSessionService;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Mis clases: «Mi día», sesión de clase, asistencia, novedades, diario y vista de coordinación. */
class ClassSessionController extends Controller
{
    public function __construct(private readonly ClassSessionService $sessions) {}

    public function myDay(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']], [], ['date' => 'la fecha']);

        return response()->json(['data' => $this->sessions->myDay($request->user(), $data['date'] ?? null)]);
    }

    public function overview(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']], [], ['date' => 'la fecha']);

        return response()->json(['data' => $this->sessions->overview($request->user(), $data['date'] ?? null)]);
    }

    /** Abre la sesión de una clase del horario (idempotente). */
    public function open(Request $request): JsonResponse
    {
        $inst = InstitutionContext::idFor($request->user());
        $data = $request->validate([
            'schedule_id' => ['required', 'integer', Rule::exists('schedules', 'id')->where('institution_id', $inst)],
            'date' => ['required', 'date_format:Y-m-d'],
        ], [], ['schedule_id' => 'la clase', 'date' => 'la fecha']);
        $session = $this->sessions->open($request->user(), Schedule::findOrFail($data['schedule_id']), $data['date']);

        return response()->json(['data' => $this->sessions->detail($request->user(), $session)], $session->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, ClassSession $classSession): JsonResponse
    {
        return response()->json(['data' => $this->sessions->detail($request->user(), $classSession)]);
    }

    public function saveAttendance(Request $request, ClassSession $classSession): JsonResponse
    {
        $data = $request->validate([
            'records' => ['present', 'array', 'max:200'],
            'records.*.sse_id' => ['required', 'integer', 'distinct'],
            'records.*.status' => ['required', Rule::in(array_keys(AttendanceRecord::STATUSES))],
            'records.*.note' => ['nullable', 'string', 'max:255'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [], ['records.*.status' => 'el estado', 'records.*.note' => 'la nota', 'reason' => 'el motivo']);
        $result = $this->sessions->saveAttendance($request->user(), $classSession, $data['records'], $data['reason'] ?? null);

        return response()->json(['data' => $result, 'message' => $result['first_time'] ? 'Asistencia registrada.' : 'Asistencia actualizada.']);
    }

    public function saveJournal(Request $request, ClassSession $classSession): JsonResponse
    {
        $data = $request->validate([
            'topic' => ['nullable', 'string', 'max:255'],
            'diary' => ['nullable', 'string', 'max:5000'],
            'homework' => ['nullable', 'string', 'max:2000'],
            'homework_due_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$classSession->session_date->toDateString()],
            'create_assessment' => ['sometimes', 'boolean'],
            'assessment_title' => ['nullable', 'string', 'max:150'],
            'assessment_weight' => ['required_if_accepted:create_assessment', 'nullable', 'numeric', 'min:1', 'max:100'],
        ], [
            'homework_due_on.after_or_equal' => 'La fecha de entrega no puede ser anterior a la clase.',
        ], ['topic' => 'el tema', 'diary' => 'el diario de campo', 'homework' => 'la tarea', 'homework_due_on' => 'la fecha de entrega', 'assessment_weight' => 'el porcentaje']);
        $this->sessions->saveJournal($request->user(), $classSession, $data);

        return response()->json(['data' => $this->sessions->detail($request->user(), $classSession->fresh()), 'message' => 'Diario de clase guardado.']);
    }

    public function storeNote(Request $request, ClassSession $classSession): JsonResponse
    {
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(array_keys(ClassSessionNote::TYPES))],
            'description' => ['nullable', 'string', 'max:500', 'required_if:type,otra'],
            'to_observer' => ['sometimes', 'boolean'],
            'client_uuid' => ['nullable', 'uuid'],
        ], ['description.required_if' => 'Describa la novedad.'], ['type' => 'el tipo de novedad', 'description' => 'la descripción']);
        $note = $this->sessions->addNote($request->user(), $classSession, $data);
        $note->load('author:id,name');

        return response()->json(['data' => $this->sessions->noteJson($request->user(), $note, true)], $note->wasRecentlyCreated ? 201 : 200);
    }

    public function destroyNote(Request $request, ClassSessionNote $classSessionNote): JsonResponse
    {
        $this->sessions->deleteNote($request->user(), $classSessionNote);

        return response()->json(['message' => 'Novedad eliminada.']);
    }

    /** Asistencia y novedades del estudiante en el periodo (ficha). */
    public function student(Request $request, Student $student): JsonResponse
    {
        $user = $request->user();
        Gate::authorize('view', $student);
        abort_unless($user->canAny(['attendance.view', 'attendance.view_own']), 403, 'No tiene permiso para consultar la asistencia.');
        $period = $request->integer('academic_period_id')
            ? AcademicPeriod::where('institution_id', $student->institution_id)->findOrFail($request->integer('academic_period_id'))
            : AcademicPeriod::currentFor($student->institution_id);
        abort_if(! $period, 404, 'No hay periodo académico vigente.');

        return response()->json(['data' => [
            'academic_period' => ['id' => $period->id, 'name' => $period->name],
            ...$this->sessions->studentSummary($student, $period->id),
        ]]);
    }
}
