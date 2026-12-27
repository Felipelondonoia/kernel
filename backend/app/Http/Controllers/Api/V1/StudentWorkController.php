<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Assessment;
use App\Services\Evaluation\QuizService;
use App\Services\Evaluation\StudentWorkService;
use App\Services\Evaluation\SubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** «Mis actividades» del estudiante: entregar trabajos y presentar pruebas en línea. */
class StudentWorkController extends Controller
{
    public function __construct(
        private readonly StudentWorkService $work,
        private readonly SubmissionService $submissions,
        private readonly QuizService $quizzes,
    ) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->work->activities($request->user())]);
    }

    public function show(Request $request, Assessment $assessment): JsonResponse
    {
        return response()->json(['data' => $this->work->activity($request->user(), $assessment)]);
    }

    public function submit(Request $request, Assessment $assessment): JsonResponse
    {
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:10000'],
            'file' => ['nullable', 'file', 'max:'.SubmissionService::MAX_KB, 'mimes:'.implode(',', SubmissionService::MIMES)],
        ], ['file.mimes' => 'El archivo debe ser PDF, Word, texto, imagen, presentación u hoja de cálculo.', 'file.max' => 'El archivo no puede superar 10 MB.'], ['body' => 'la respuesta', 'file' => 'el archivo']);
        $this->submissions->submit($request->user(), $assessment, $data['body'] ?? null, $request->file('file'));

        return response()->json(['data' => $this->work->activity($request->user(), $assessment)]);
    }

    public function start(Request $request, Assessment $assessment): JsonResponse
    {
        $this->quizzes->start($request->user(), $assessment);

        return response()->json(['data' => $this->work->activity($request->user(), $assessment->fresh())]);
    }

    public function answer(Request $request, Assessment $assessment): JsonResponse
    {
        $data = $request->validate(['answers' => ['present', 'array'], 'submit' => ['boolean']]);
        $this->quizzes->answer($request->user(), $assessment, $data['answers'], (bool) ($data['submit'] ?? false));

        return response()->json(['data' => $this->work->activity($request->user(), $assessment->fresh())]);
    }
}
