<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\ListStudentsRequest;
use App\Http\Requests\V1\SaveGuardianRequest;
use App\Http\Requests\V1\SaveObservationRequest;
use App\Http\Requests\V1\SaveStudentRequest;
use App\Http\Resources\V1\StudentResource;
use App\Models\AcademicGroup;
use App\Models\AcademicPeriod;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\Person;
use App\Models\Student;
use App\Models\StudentObservation;
use App\Services\Students\EnrollmentService;
use App\Services\Students\StudentImportService;
use App\Services\Students\StudentRecordService;
use App\Services\Students\StudentService;
use App\Support\InstitutionContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Estudiantes: ficha única, acudientes, matrícula, observador, notas, línea de tiempo e importación. */
class StudentController extends Controller
{
    public function __construct(
        private readonly StudentService $students,
        private readonly EnrollmentService $enrollments,
        private readonly StudentRecordService $records,
        private readonly StudentImportService $importer,
    ) {}

    public function index(ListStudentsRequest $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $inst = InstitutionContext::idFor($user);
        $period = $this->period($request, $inst);
        $pid = $period?->id ?? 0;
        [$sort, $dir] = $request->sortSpec('name');
        $person = fn (string $col) => Person::select($col)->whereColumn('people.id', 'students.person_id');
        $groupCode = Enrollment::query()->join('academic_groups', 'academic_groups.id', '=', 'enrollments.academic_group_id')
            ->select('academic_groups.code')->whereColumn('enrollments.student_id', 'students.id')->where('enrollments.academic_period_id', $pid)->limit(1);

        $page = Student::query()
            ->with(['person', 'enrollments' => fn ($q) => $q->where('academic_period_id', $pid)->with('group.level')])
            ->where('students.institution_id', $inst)
            ->when(! $user->can('students.view'), fn ($q) => $q->linkedTo($user, $period?->id))
            ->when($request->validated('search'), function ($q, $s) {
                $terms = preg_split('/\s+/', trim($s));
                $q->where(function ($w) use ($s, $terms) {
                    $w->where('student_code', 'like', "%{$s}%")
                        ->orWhereHas('person', function ($p) use ($s, $terms) {
                            $p->where('document_number', 'like', "%{$s}%")->orWhere(function ($n) use ($terms) {
                                foreach ($terms as $t) {
                                    $n->where(fn ($x) => $x->where('first_name', 'like', "%{$t}%")->orWhere('middle_name', 'like', "%{$t}%")
                                        ->orWhere('last_name', 'like', "%{$t}%")->orWhere('second_last_name', 'like', "%{$t}%"));
                                }
                            });
                        });
                });
            })
            ->when($request->filter('status'), fn ($q, $st) => $q->where('status', $st))
            ->when($request->filter('group_id'), fn ($q, $g) => $q->whereHas('enrollments', fn ($e) => $e->where('academic_group_id', $g)->where('status', 'enrolled')))
            ->when($request->filter('level_id'), fn ($q, $l) => $q->whereHas('enrollments', fn ($e) => $e->where('academic_period_id', $pid)->where('status', 'enrolled')->whereHas('group', fn ($g) => $g->where('academic_level_id', $l))))
            ->when($request->filter('enrollment') === 'enrolled', fn ($q) => $q->whereHas('enrollments', fn ($e) => $e->where('academic_period_id', $pid)->where('status', 'enrolled')))
            ->when($request->filter('enrollment') === 'not_enrolled', fn ($q) => $q->whereDoesntHave('enrollments', fn ($e) => $e->where('academic_period_id', $pid)->where('status', 'enrolled')))
            ->when($sort === 'name', fn ($q) => $q->orderBy($person('last_name'), $dir)->orderBy($person('second_last_name'), $dir)->orderBy($person('first_name'), $dir))
            ->when($sort === 'student_code', fn ($q) => $q->orderBy('student_code', $dir))
            ->when($sort === 'group', fn ($q) => $q->orderByRaw('CHAR_LENGTH(('.$groupCode->toRawSql().')) '.$dir)->orderBy($groupCode, $dir)->orderBy($person('last_name')))
            ->paginate($request->perPage())
            ->withQueryString();

        $page->getCollection()->each(fn (Student $s) => $s->setAttribute('current_enrollment', $s->enrollments->first()));

        return StudentResource::collection($page)->additional(['meta' => [
            'academic_period' => $period ? ['id' => $period->id, 'name' => $period->name] : null,
            'can_create' => $user->can('create', Student::class),
            'can_import' => $user->can('students.import'),
        ]]);
    }

    public function store(SaveStudentRequest $request): JsonResponse
    {
        $student = $this->students->create(InstitutionContext::idFor($request->user()), $request->validated());

        return $this->detail($request, $student)->response()->setStatusCode(201);
    }

    public function show(Request $request, Student $student): StudentResource
    {
        Gate::authorize('view', $student);

        return $this->detail($request, $student);
    }

    public function update(SaveStudentRequest $request, Student $student): StudentResource
    {
        $this->students->update($student, $request->validated());

        return $this->detail($request, $student->refresh());
    }

    public function updateStatus(Request $request, Student $student): StudentResource
    {
        Gate::authorize('changeStatus', $student);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Student::STATUSES))]], [], ['status' => 'el estado']);
        $this->students->setStatus($student, $data['status']);

        return $this->detail($request, $student->refresh());
    }

    // ── Matrícula ───────────────────────────────────────────

    public function enroll(Request $request, Student $student): StudentResource
    {
        Gate::authorize('enroll', $student);
        $inst = InstitutionContext::idFor($request->user());
        $data = $request->validate([
            'academic_group_id' => ['required', 'integer', Rule::exists('academic_groups', 'id')->where('institution_id', $inst)],
            'enrolled_at' => ['nullable', 'date', 'before_or_equal:today'],
        ], [], ['academic_group_id' => 'el grupo', 'enrolled_at' => 'la fecha de matrícula']);
        $this->enrollments->enroll($student, AcademicGroup::with('period')->findOrFail($data['academic_group_id']), $data['enrolled_at'] ?? null);

        return $this->detail($request, $student->refresh());
    }

    public function transfer(Request $request, Student $student, Enrollment $enrollment): StudentResource
    {
        Gate::authorize('enroll', $student);
        abort_unless($enrollment->student_id === $student->id, 404);
        $inst = InstitutionContext::idFor($request->user());
        $data = $request->validate([
            'academic_group_id' => ['required', 'integer', Rule::exists('academic_groups', 'id')->where('institution_id', $inst)],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [], ['academic_group_id' => 'el grupo', 'reason' => 'el motivo']);
        $this->enrollments->transfer($enrollment, AcademicGroup::with('period')->findOrFail($data['academic_group_id']), $data['reason']);

        return $this->detail($request, $student->refresh());
    }

    public function withdraw(Request $request, Student $student, Enrollment $enrollment): StudentResource
    {
        Gate::authorize('enroll', $student);
        abort_unless($enrollment->student_id === $student->id, 404);
        $data = $request->validate([
            'withdrawn_at' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$enrollment->enrolled_at->toDateString()],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ], ['withdrawn_at.after_or_equal' => 'La fecha de retiro no puede ser anterior a la matrícula.'], ['withdrawn_at' => 'la fecha de retiro', 'reason' => 'el motivo']);
        $this->enrollments->withdraw($enrollment, $data['withdrawn_at'], $data['reason']);

        return $this->detail($request, $student->refresh());
    }

    /** Grupos del periodo con cupos libres, para matricular o trasladar. */
    public function groupOptions(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['enrollments.create', 'enrollments.update', 'students.view', 'students.import']), 403);
        $inst = InstitutionContext::idFor($request->user());
        $period = $this->period($request, $inst);
        $groups = AcademicGroup::with(['level:id,name,sequence', 'campus:id,name', 'shift:id,name'])
            ->withCount(['enrollments' => fn ($q) => $q->where('status', 'enrolled')])
            ->where('institution_id', $inst)->where('academic_period_id', $period?->id ?? 0)->where('is_active', true)
            ->orderByRaw('CHAR_LENGTH(code)')->orderBy('code')->get();

        return response()->json(['data' => [
            'academic_period' => $period ? ['id' => $period->id, 'name' => $period->name, 'is_closed' => $period->isClosed()] : null,
            'groups' => $groups->map(fn ($g) => [
                'id' => $g->id, 'code' => $g->code, 'name' => $g->name, 'level' => ['id' => $g->level->id, 'name' => $g->level->name],
                'campus' => $g->campus->name, 'shift' => $g->shift->name, 'capacity' => $g->capacity, 'enrolled' => $g->enrollments_count,
            ])->values(),
        ]]);
    }

    // ── Acudientes ──────────────────────────────────────────

    public function storeGuardian(SaveGuardianRequest $request, Student $student): StudentResource
    {
        $this->students->linkGuardian($student, $request->validated());

        return $this->detail($request, $student->refresh());
    }

    public function updateGuardian(SaveGuardianRequest $request, Student $student, Guardian $guardian): StudentResource
    {
        abort_unless($student->guardians()->whereKey($guardian->id)->exists(), 404);
        $data = $request->validated();
        if (isset($data['person']['document_number'])) {
            // El documento identifica a la persona en toda la institución: no se cambia desde una ficha.
            unset($data['person']['document_number'], $data['person']['document_type']);
        }
        $this->students->updateGuardian($student, $guardian, $data);

        return $this->detail($request, $student->refresh());
    }

    public function destroyGuardian(Request $request, Student $student, Guardian $guardian): StudentResource
    {
        Gate::authorize('update', $student);
        abort_unless($student->guardians()->whereKey($guardian->id)->exists(), 404);
        $this->students->unlinkGuardian($student, $guardian);

        return $this->detail($request, $student->refresh());
    }

    /** Busca una persona por documento para reutilizarla como acudiente (hermanos). */
    public function lookupGuardian(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['students.create', 'students.update']), 403);
        $data = $request->validate(['document_type' => ['required', 'string', 'max:10'], 'document_number' => ['required', 'string', 'max:30']]);
        $person = Person::with('guardian.students.person')->where('institution_id', InstitutionContext::idFor($request->user()))
            ->where('document_type', $data['document_type'])->where('document_number', preg_replace('/[\s.]/', '', $data['document_number']))->first();

        return response()->json(['data' => $person ? [
            'first_name' => $person->first_name, 'middle_name' => $person->middle_name, 'last_name' => $person->last_name,
            'second_last_name' => $person->second_last_name, 'mobile' => $person->mobile, 'phone' => $person->phone, 'email' => $person->email,
            'address' => $person->address, 'city' => $person->city,
            'students' => $person->guardian?->students->map(fn ($s) => $s->person->full_name)->values() ?? [],
        ] : null]);
    }

    // ── Observador ──────────────────────────────────────────

    public function observations(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('viewObservations', $student);
        $user = $request->user();
        $rows = $student->observations()->with('author:id,name')->latest('observed_on')->latest('id')->get()
            ->filter(fn ($o) => $user->can('seeObservation', $o))->values();

        return response()->json(['data' => $rows->map(fn (StudentObservation $o) => $this->observationJson($request, $o))]);
    }

    public function storeObservation(SaveObservationRequest $request, Student $student): JsonResponse
    {
        $obs = $this->students->addObservation($request->user(), $student, $request->validated(), AcademicPeriod::currentFor($student->institution_id)?->id);

        return response()->json(['data' => $this->observationJson($request, $obs->load('author:id,name'))], 201);
    }

    public function updateObservation(SaveObservationRequest $request, Student $student, StudentObservation $observation): JsonResponse
    {
        $obs = $this->students->updateObservation($observation, $request->validated());

        return response()->json(['data' => $this->observationJson($request, $obs->load('author:id,name'))]);
    }

    // ── Notas, línea de tiempo, importación ─────────────────

    public function grades(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('view', $student);
        abort_unless($request->user()->canAny(['grades.view', 'grades.create', 'grades.view_own']), 403);
        $enrollments = $student->enrollments()->with(['period:id,name,starts_on', 'group:id,code'])->get()->sortByDesc(fn ($e) => $e->period->starts_on)->values();
        $selected = $request->integer('academic_period_id')
            ? $enrollments->firstWhere('academic_period_id', $request->integer('academic_period_id'))
            : $enrollments->first();

        return response()->json(['data' => [
            'enrollments' => $enrollments->map(fn ($e) => ['academic_period_id' => $e->academic_period_id, 'period' => $e->period->name, 'group' => $e->group?->code, 'status' => $e->status])->values(),
            'report' => $selected ? $this->records->grades($request->user(), $selected) : null,
        ]]);
    }

    public function timeline(Request $request, Student $student): JsonResponse
    {
        Gate::authorize('view', $student);
        abort_unless($request->user()->can('students.view') || $request->user()->can('viewContact', $student), 403);

        return response()->json(['data' => $this->records->timeline($request->user(), $student)]);
    }

    public function import(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('students.import') && $request->user()->can('students.create'), 403);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel'],
            'dry_run' => ['sometimes', 'boolean'],
        ], ['file.mimetypes' => 'El archivo debe ser CSV (en Excel: Archivo → Guardar como → CSV UTF-8).'], ['file' => 'el archivo']);
        $inst = InstitutionContext::idFor($request->user());
        $period = AcademicPeriod::currentFor($inst);
        abort_if($period === null, 422, 'No hay un periodo académico vigente.');
        $dry = $request->boolean('dry_run', true);
        $result = $this->importer->import($inst, $period->id, $data['file']->getRealPath(), $dry);

        return response()->json(['data' => [...$result, 'dry_run' => $dry, 'academic_period' => $period->name]], ($result['errors'] && ! $dry) ? 422 : 200);
    }

    private function detail(Request $request, Student $student): StudentResource
    {
        $student->load(['person', 'profile', 'guardians.person', 'guardians.students.person']);
        $period = AcademicPeriod::currentFor($student->institution_id);
        $current = $student->enrollments()->with('group.level')
            ->orderByRaw('academic_period_id = ? DESC', [$period?->id ?? 0])->orderByDesc('id')->first();
        $student->setAttribute('current_enrollment', $current);

        return (new StudentResource($student))->detailed()->additional(['meta' => [
            'academic_period' => $period ? ['id' => $period->id, 'name' => $period->name] : null,
        ]]);
    }

    /** @return array<string, mixed> */
    private function observationJson(Request $request, StudentObservation $o): array
    {
        return [
            'id' => $o->id, 'type' => $o->type, 'type_label' => StudentObservation::TYPES[$o->type],
            'observed_on' => $o->observed_on->toDateString(), 'description' => $o->description, 'actions_taken' => $o->actions_taken,
            'is_confidential' => $o->is_confidential, 'author' => $o->author?->name, 'created_at' => $o->created_at->toIso8601String(),
            'can_update' => $request->user()->can('updateObservation', $o),
        ];
    }

    private function period(Request $request, int $inst): ?AcademicPeriod
    {
        $id = $request->integer('academic_period_id');

        return $id ? AcademicPeriod::where('institution_id', $inst)->find($id) : AcademicPeriod::currentFor($inst);
    }
}
