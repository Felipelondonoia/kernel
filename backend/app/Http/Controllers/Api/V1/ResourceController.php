<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Models\BankQuestion;
use App\Models\LessonPlanUnit;
use App\Models\Resource;
use App\Models\ResourceShare;
use App\Models\SubjectOffering;
use App\Services\Resources\QuestionBankService;
use App\Services\Resources\ResourceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Recursos: biblioteca de materiales y banco de preguntas compartidos. */
class ResourceController extends Controller
{
    public function __construct(
        private readonly ResourceService $resources,
        private readonly QuestionBankService $bank,
    ) {}

    // ── Biblioteca ───────────────────────────────────────────────────────

    public function options(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('resources.use'), 403);

        return response()->json(['data' => $this->resources->options($request->user())]);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('resources.use'), 403);
        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'subject_id' => ['nullable', 'integer'], 'level_id' => ['nullable', 'integer'],
            'kind' => ['nullable', Rule::in(array_keys(Resource::KINDS))], 'sort' => ['nullable', Rule::in(['recent', 'top', 'used'])],
            'scope' => ['nullable', Rule::in(['all', 'mine', 'featured', 'removed'])], 'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json(['data' => $this->resources->library($request->user(), $f)]);
    }

    public function show(Request $request, Resource $resource): JsonResponse
    {
        abort_unless($request->user()->can('resources.use'), 403);

        return response()->json(['data' => $this->resources->show($request->user(), $resource)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validateResource($request, true);
        $r = $this->resources->create($request->user(), $data, $request->file('file'));

        return response()->json(['data' => $this->resources->show($request->user(), $r)], 201);
    }

    public function update(Request $request, Resource $resource): JsonResponse
    {
        $data = $this->validateResource($request, false);
        $r = $this->resources->update($request->user(), $resource, $data, $request->file('file'));

        return response()->json(['data' => $this->resources->show($request->user(), $r)]);
    }

    public function destroy(Request $request, Resource $resource): JsonResponse
    {
        $this->resources->delete($request->user(), $resource);

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function download(Request $request, Resource $resource): StreamedResponse
    {
        abort_unless($request->user()->can('resources.use'), 403);

        return $this->resources->download($request->user(), $resource);
    }

    public function open(Request $request, Resource $resource): JsonResponse
    {
        abort_unless($request->user()->can('resources.use'), 403);

        return response()->json(['data' => ['url' => $this->resources->open($request->user(), $resource)]]);
    }

    public function rate(Request $request, Resource $resource): JsonResponse
    {
        $d = $request->validate(['stars' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']], [], ['stars' => 'la calificación']);
        $this->resources->rate($request->user(), $resource, $d['stars'], $d['comment'] ?? null);

        return response()->json(['data' => $this->resources->show($request->user(), $resource->fresh())]);
    }

    public function feature(Request $request, Resource $resource): JsonResponse
    {
        $d = $request->validate(['featured' => ['required', 'boolean']]);
        $this->resources->feature($request->user(), $resource, $d['featured']);

        return response()->json(['data' => $this->resources->show($request->user(), $resource->fresh())]);
    }

    public function remove(Request $request, Resource $resource): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], [], ['reason' => 'el motivo']);
        $this->resources->remove($request->user(), $resource, $d['reason']);

        return response()->json(['data' => $this->resources->show($request->user(), $resource->fresh())]);
    }

    public function restore(Request $request, Resource $resource): JsonResponse
    {
        $this->resources->restore($request->user(), $resource);

        return response()->json(['data' => $this->resources->show($request->user(), $resource->fresh())]);
    }

    // ── Clases y planeación ──────────────────────────────────────────────

    public function share(Request $request, Resource $resource): JsonResponse
    {
        $d = $request->validate(['subject_offering_id' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:300']], [], ['subject_offering_id' => 'la asignatura']);
        $this->resources->share($request->user(), $resource, $d['subject_offering_id'], $d['note'] ?? null);

        return response()->json(['data' => $this->resources->show($request->user(), $resource->fresh())], 201);
    }

    public function unshare(Request $request, ResourceShare $share): JsonResponse
    {
        $this->resources->unshare($request->user(), $share);

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function attachToUnit(Request $request, LessonPlanUnit $unit): JsonResponse
    {
        $d = $request->validate(['resource_id' => ['required', 'integer']]);
        $this->resources->attachToUnit($request->user(), $unit, Resource::findOrFail($d['resource_id']));

        return response()->json(['data' => $this->unitResources($request, $unit)]);
    }

    public function detachFromUnit(Request $request, LessonPlanUnit $unit, Resource $resource): JsonResponse
    {
        $this->resources->detachFromUnit($request->user(), $unit, $resource);

        return response()->json(['data' => $this->unitResources($request, $unit)]);
    }

    public function suggestions(Request $request, SubjectOffering $offering): JsonResponse
    {
        return response()->json(['data' => $this->resources->suggestions($request->user(), $offering)]);
    }

    public function mine(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->resources->forStudent($request->user())]);
    }

    public function studentDownload(Request $request, ResourceShare $share): StreamedResponse
    {
        return $this->resources->studentDownload($request->user(), $share);
    }

    // ── Banco de preguntas ───────────────────────────────────────────────

    public function questions(Request $request): JsonResponse
    {
        $f = $request->validate([
            'search' => ['nullable', 'string', 'max:100'], 'subject_id' => ['nullable', 'integer'], 'level_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(array_keys(BankQuestion::TYPES))], 'difficulty' => ['nullable', Rule::in(array_keys(BankQuestion::DIFFICULTY))],
            'scope' => ['nullable', Rule::in(['all', 'mine', 'removed'])], 'page' => ['nullable', 'integer', 'min:1'],
        ]);

        return response()->json(['data' => $this->bank->list($request->user(), $f)]);
    }

    public function storeQuestion(Request $request): JsonResponse
    {
        $b = $this->bank->create($request->user(), $this->validateQuestion($request));

        return response()->json(['data' => $this->bank->row($b->load(['subject', 'level', 'owner']), $request->user())], 201);
    }

    public function updateQuestion(Request $request, BankQuestion $question): JsonResponse
    {
        $b = $this->bank->update($request->user(), $question, $this->validateQuestion($request));

        return response()->json(['data' => $this->bank->row($b->load(['subject', 'level', 'owner']), $request->user())]);
    }

    public function destroyQuestion(Request $request, BankQuestion $question): JsonResponse
    {
        $this->bank->delete($request->user(), $question);

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function pickQuestions(Request $request): JsonResponse
    {
        $d = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:60'], 'ids.*' => ['integer']]);

        return response()->json(['data' => $this->bank->pick($request->user(), $d['ids'])]);
    }

    public function importQuiz(Request $request, Assessment $assessment): JsonResponse
    {
        $d = $request->validate(['visibility' => ['required', Rule::in(array_keys(Resource::VISIBILITY))], 'topic' => ['nullable', 'string', 'max:120'],
            'difficulty' => ['required', Rule::in(array_keys(BankQuestion::DIFFICULTY))]]);

        return response()->json(['data' => $this->bank->importFromQuiz($request->user(), $assessment, $d['visibility'], $d['topic'] ?? null, $d['difficulty'])]);
    }

    public function removeQuestion(Request $request, BankQuestion $question): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], [], ['reason' => 'el motivo']);
        $this->resources->remove($request->user(), $question, $d['reason']);

        return response()->json(['data' => $this->bank->row($question->fresh(['subject', 'level', 'owner']), $request->user())]);
    }

    public function restoreQuestion(Request $request, BankQuestion $question): JsonResponse
    {
        $this->resources->restore($request->user(), $question);

        return response()->json(['data' => $this->bank->row($question->fresh(['subject', 'level', 'owner']), $request->user())]);
    }

    // ── Apoyos ───────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function validateResource(Request $request, bool $creating): array
    {
        if (is_string($request->input('tags'))) {
            $request->merge(['tags' => array_filter(array_map('trim', explode(',', $request->input('tags'))))]);
        }

        return $request->validate([
            'kind' => [$creating ? 'required' : 'prohibited', Rule::in(array_keys(Resource::KINDS))],
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'min:3', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'url' => ['nullable', 'required_if:kind,link', 'string', 'max:500'],
            'file' => ['nullable', 'file', 'mimes:'.implode(',', Resource::MIMES), 'max:'.Resource::MAX_KB],
            'subject_id' => ['nullable', 'integer'], 'academic_level_id' => ['nullable', 'integer'],
            'tags' => ['nullable', 'array', 'max:8'], 'tags.*' => ['string', 'max:40'],
            'competence' => ['nullable', 'string', 'max:200'], 'dba' => ['nullable', 'string', 'max:300'],
            'visibility' => [$creating ? 'required' : 'sometimes', Rule::in(array_keys(Resource::VISIBILITY))],
        ], [], ['title' => 'el título', 'url' => 'el enlace', 'file' => 'el archivo', 'visibility' => 'quién lo ve', 'tags' => 'los temas']);
    }

    /** @return array<string, mixed> */
    private function validateQuestion(Request $request): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(array_keys(BankQuestion::TYPES))], 'prompt' => ['required', 'string', 'min:5', 'max:2000'],
            'points' => ['nullable', 'numeric', 'min:0.5', 'max:100'],
            'options' => ['nullable', 'array', 'max:6'], 'options.*.text' => ['nullable', 'string', 'max:500'], 'options.*.correct' => ['boolean'],
            'accepted_answers' => ['nullable', 'array', 'max:5'], 'accepted_answers.*' => ['nullable', 'string', 'max:200'],
            'subject_id' => ['nullable', 'integer'], 'academic_level_id' => ['nullable', 'integer'], 'topic' => ['nullable', 'string', 'max:120'],
            'difficulty' => ['required', Rule::in(array_keys(BankQuestion::DIFFICULTY))], 'visibility' => ['required', Rule::in(array_keys(Resource::VISIBILITY))],
        ], [], ['prompt' => 'el enunciado', 'difficulty' => 'la dificultad', 'visibility' => 'quién la ve']);
    }

    private function unitResources(Request $request, LessonPlanUnit $unit): array
    {
        return $unit->resources()->with(['subject:id,name', 'level:id,name', 'owner:id,name'])->get()
            ->map(fn ($r) => $this->resources->row($r, $request->user()))->values()->all();
    }
}
