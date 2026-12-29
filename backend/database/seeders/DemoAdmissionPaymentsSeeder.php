<?php

namespace Database\Seeders;

use App\Models\AcademicGroup;
use App\Models\Applicant;
use App\Models\User;
use App\Services\Admissions\AdmissionRouteService;
use App\Services\Admissions\ApplicantService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

/**
 * Último paso de la ruta de admisión en la demo: soportes de pago de la matrícula.
 * Corre después de Finanzas, que es donde se fija el valor de la matrícula 2027.
 */
class DemoAdmissionPaymentsSeeder extends Seeder
{
    public function run(AdmissionRouteService $route, ApplicantService $applicants): void
    {
        config(['mail.default' => 'array']);
        $coord = User::where('email', 'coordinacion@sige.test')->first();
        $secretary = User::where('email', 'secretaria@sige.test')->first() ?? $coord;
        if (! $coord) {
            return;
        }
        $pdf = Pdf::loadHTML('<p style="font-family: DejaVu Sans">Soporte de pago de ejemplo (datos ficticios).</p>')->output();
        $support = fn () => UploadedFile::fake()->createWithContent('soporte-pago.pdf', $pdf);
        $find = fn (string $doc) => Applicant::where('document_number', $doc)->where('status', 'admitted')->first();
        $due = fn (Applicant $a) => $route->paymentProgress($a)['expected'] ?? 350000;

        // Valeria: la familia cargó el soporte y secretaría aún no lo verifica.
        if ($a = $find('1104000001')) {
            $route->uploadPayment($a, $support(), $due($a), now()->subDay()->toDateString(), 'CONSIG-'.$a->code);
        }
        // Samuel: el primer soporte no coincide; la familia debe cargar otro.
        if ($a = $find('1104000002')) {
            $p = $route->uploadPayment($a, $support(), (int) round($due($a) / 2), now()->subDays(2)->toDateString(), 'TRX-55120');
            $route->reviewPayment($secretary, $a->fresh(), $p, 'rejected', 'El valor consignado no coincide con el de la matrícula.');
        }
        // Emilio: pago verificado y matriculado por coordinación; el pago queda en Finanzas.
        if ($a = $find('1104000008')) {
            $p = $route->uploadPayment($a, $support(), $due($a), now()->subDays(3)->toDateString(), 'PSE-88231');
            $route->reviewPayment($secretary, $a->fresh(), $p, 'verified', null);
            $group = AcademicGroup::where('academic_period_id', $a->academic_period_id)->where('academic_level_id', $a->academic_level_id)->orderBy('code')->first();
            if ($group) {
                $applicants->enroll($coord, $a->fresh(), $group->id);
            }
        }
    }
}
