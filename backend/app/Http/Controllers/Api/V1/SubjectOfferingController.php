<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\AssignTeacherRequest;
use App\Http\Requests\V1\UpdateOfferingRequest;
use App\Http\Resources\V1\OfferingResource;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Services\Academic\GroupService;
use App\Services\Academic\TeachingAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/** Asignatura dentro de un grupo y su docente titular. */
class SubjectOfferingController extends Controller
{
    public function __construct(
        private readonly TeachingAssignmentService $assignments,
        private readonly GroupService $groups,
    ) {}

    /** Docentes habilitados para la asignatura, con su carga y si pueden recibirla. */
    public function candidates(SubjectOffering $offering): JsonResponse
    {
        Gate::authorize('assignTeacher', $offering);

        return response()->json(['data' => $this->assignments->candidates($offering)]);
    }

    public function assignTeacher(AssignTeacherRequest $request, SubjectOffering $offering): OfferingResource
    {
        $this->assignments->assign($request->user(), $offering, Teacher::findOrFail($request->validated('teacher_id')));

        return $this->resource($offering);
    }

    public function removeTeacher(SubjectOffering $offering): OfferingResource
    {
        Gate::authorize('assignTeacher', $offering);
        $this->assignments->unassign($offering);

        return $this->resource($offering);
    }

    public function update(UpdateOfferingRequest $request, SubjectOffering $offering): OfferingResource
    {
        $this->groups->updateOfferingHours($offering, (float) $request->validated('weekly_hours'));

        return $this->resource($offering);
    }

    /** Retira la asignatura del grupo (con historial queda marcada como retirada). */
    public function destroy(SubjectOffering $offering): JsonResponse
    {
        Gate::authorize('update', $offering);
        $this->groups->removeOffering($offering->load(['subject', 'group']));

        return response()->json(['data' => ['message' => 'Asignatura retirada del grupo.']]);
    }

    private function resource(SubjectOffering $offering): OfferingResource
    {
        return new OfferingResource($offering->fresh()->load(['subject.area:id,name', 'leadAssignment.teacher.person']));
    }
}
