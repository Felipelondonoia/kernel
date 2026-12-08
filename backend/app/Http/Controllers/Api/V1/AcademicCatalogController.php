<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContractType;
use App\Enums\DocumentType;
use App\Enums\TeacherStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\SaveTeacherRequest;
use App\Models\AcademicPeriod;
use App\Models\Campus;
use App\Models\KnowledgeArea;
use App\Models\Program;
use App\Models\Shift;
use App\Services\Scheduling\ScheduleService;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Catálogos de referencia para formularios y filtros (periodos, programas y niveles, sedes,
 * jornadas, áreas y listas de valores). Una sola petición evita N llamadas desde web y móvil.
 */
class AcademicCatalogController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny([
            'academic_structure.view', 'groups.view', 'teachers.view', 'teachers.view_own', 'teaching_assignments.view',
        ]), 403);

        $inst = InstitutionContext::idFor($request->user());
        $current = AcademicPeriod::currentFor($inst);

        return response()->json(['data' => [
            'academic_periods' => AcademicPeriod::with('year:id,name')->where('institution_id', $inst)->orderByDesc('starts_on')->get()
                ->map(fn (AcademicPeriod $p) => [
                    'id' => $p->id, 'name' => $p->name, 'year' => $p->year->name, 'period_type' => $p->period_type,
                    'starts_on' => $p->starts_on->toDateString(), 'ends_on' => $p->ends_on->toDateString(),
                    'status' => $p->status->value, 'status_label' => $p->status->label(), 'is_current' => $p->id === $current?->id,
                ]),
            'programs' => Program::with(['levels' => fn ($q) => $q->where('is_active', true)])->where('institution_id', $inst)->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Program $p) => ['id' => $p->id, 'name' => $p->name, 'levels' => $p->levels->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'sequence' => $l->sequence])->values()]),
            'campuses' => Campus::where('institution_id', $inst)->where('is_active', true)->orderByDesc('is_main')->orderBy('name')->get(['id', 'name']),
            'shifts' => Shift::where('institution_id', $inst)->where('is_active', true)->orderBy('start_time')->get(['id', 'name']),
            'knowledge_areas' => KnowledgeArea::where('institution_id', $inst)->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'contract_types' => collect(ContractType::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()]),
            'teacher_statuses' => collect(TeacherStatus::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()]),
            'document_types' => collect(DocumentType::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->value]),
            'education_levels' => SaveTeacherRequest::EDUCATION_LEVELS,
            'current_period_id' => $current?->id,
            'class_minutes' => ScheduleService::classMinutes($inst),
        ]]);
    }
}
