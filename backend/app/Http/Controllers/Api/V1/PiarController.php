<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Piar;
use App\Models\Student;
use App\Services\AuditLogger;
use App\Services\Inclusion\PiarService;
use App\Support\Inclusion\PiarCatalog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Inclusión: PIAR generado a partir del diagnóstico (Decreto 1421 de 2017). */
class PiarController extends Controller
{
    public function __construct(private readonly PiarService $piars, private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'status' => ['nullable', Rule::in(['in_review', 'approved', 'returned', 'none'])]]);

        return response()->json(['data' => $this->piars->index($request->user(), $f)]);
    }

    /** Vista previa: qué reconoce la plataforma en el diagnóstico mientras el docente escribe. */
    public function analyze(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('inclusion.create'), 403);
        $data = $request->validate(['diagnosis' => ['required', 'string', 'max:2000']]);

        return response()->json(['data' => $this->piars->analyze($data['diagnosis'])]);
    }

    public function show(Request $request, Student $student): JsonResponse
    {
        return response()->json(['data' => $this->piars->show($request->user(), $student)]);
    }

    public function store(Request $request, Student $student): JsonResponse
    {
        $data = $request->validate([
            'diagnosis' => ['required', 'string', 'min:4', 'max:2000'],
            'diagnosis_source' => ['nullable', 'string', 'max:200'],
            'diagnosis_date' => ['nullable', 'date', 'before_or_equal:today'],
            'has_medical_support' => ['boolean'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['string', Rule::in(array_keys(PiarCatalog::profiles()))],
        ], [], ['diagnosis' => 'el diagnóstico', 'diagnosis_source' => 'quién emite el diagnóstico', 'diagnosis_date' => 'la fecha del diagnóstico']);
        $this->piars->generate($request->user(), $student, $data);

        return response()->json(['data' => $this->piars->show($request->user(), $student)], 201);
    }

    public function review(Request $request, Piar $piar): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'return'])], 'comment' => ['nullable', 'string', 'max:1000']]);
        $this->piars->review($request->user(), $piar, $data['decision'], $data['comment'] ?? null);

        return response()->json(['data' => $this->piars->show($request->user(), $piar->student)]);
    }

    public function acknowledge(Request $request, Piar $piar): JsonResponse
    {
        $this->piars->acknowledge($request->user(), $piar);

        return response()->json(['data' => $this->piars->show($request->user(), $piar->student)]);
    }

    public function pdf(Request $request, Student $student): Response
    {
        $data = $this->piars->show($request->user(), $student);
        abort_if($data['piar'] === null, 404, 'El estudiante no tiene PIAR.');
        $this->audit->log('piar.downloaded', null, [], ['student_id' => $student->id, 'version' => $data['piar']['version']]);
        $pdf = Pdf::loadView('inclusion.piar', ['d' => $data])->setPaper('letter')->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])->output();

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.Str::slug('piar '.$data['student']['name']).'.pdf"']);
    }
}
