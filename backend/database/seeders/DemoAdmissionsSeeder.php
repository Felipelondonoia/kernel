<?php

namespace Database\Seeders;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AdmissionRequirement;
use App\Models\Applicant;
use App\Models\Institution;
use App\Models\Renewal;
use App\Models\Student;
use App\Models\SubjectOffering;
use App\Models\TeachingAssignment;
use App\Models\User;
use App\Services\Admissions\AdmissionContext;
use App\Services\Admissions\AdmissionRouteService;
use App\Services\Admissions\ApplicantService;
use App\Services\Admissions\RenewalService;
use App\Services\Admissions\YearSetupService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/** Matrícula 2027 de demostración: año preparado, renovaciones en varios estados y aspirantes ficticios en cada paso de la ruta de admisión. */
class DemoAdmissionsSeeder extends Seeder
{
    public function run(AdmissionContext $ctx, YearSetupService $setup, RenewalService $renewals, ApplicantService $applicants, AdmissionRouteService $route): void
    {
        // Los correos de la demo no salen del servidor, aunque haya SMTP configurado.
        config(['mail.default' => 'array']);
        $coord = User::where('email', 'coordinacion@sige.test')->first();
        $secretary = User::where('email', 'secretaria@sige.test')->first() ?? $coord;
        if (! $coord || ! $ctx->target($coord->institution_id)) {
            return;
        }
        $inst = Institution::find($coord->institution_id);
        $ctx->saveSettings($inst->id, ['open' => true, 'access' => 'invitation', 'message' => 'Inscripciones abiertas hasta el 31 de enero. Cupos limitados.',
            'payment_instructions' => 'Consigne el valor de la matrícula en la cuenta de ahorros 000-000000-00 del Banco Demo a nombre del colegio, con el código del aspirante como referencia, y cargue aquí el soporte.'], $coord->id);
        $setup->copy($coord, true);
        // Los dos sextos de 2026 no caben en un solo séptimo: el colegio abre «Séptimo B» para 2027.
        $target = $ctx->target($inst->id);
        $g701 = AcademicGroup::with('offerings.leadAssignment')->where('academic_period_id', $target->id)->where('code', '701')->first();
        if ($g701 && ! AcademicGroup::where('academic_period_id', $target->id)->where('code', '702')->exists()) {
            $g702 = AcademicGroup::create([...$g701->only(['institution_id', 'academic_period_id', 'academic_level_id', 'campus_id', 'shift_id', 'capacity']),
                'code' => '702', 'name' => 'Séptimo B', 'is_active' => true]);
            foreach ($g701->offerings as $o) {
                $no = SubjectOffering::create([...$o->only(['institution_id', 'academic_period_id', 'subject_id', 'weekly_hours']), 'academic_group_id' => $g702->id, 'status' => 'active']);
                if ($o->leadAssignment) {
                    TeachingAssignment::create([...$o->leadAssignment->only(['teacher_id', 'role', 'starts_on', 'status']), 'subject_offering_id' => $no->id,
                        'assigned_hours' => $o->weekly_hours, 'assigned_by' => $coord->id]);
                }
            }
        }
        $renewals->generate($coord);

        // Renovaciones: la mayoría confirmadas, algunas sin respuesta y tres familias que no continúan.
        // Los hijos de acudiente@sige.test quedan pendientes para que la familia los confirme.
        $guardian = User::where('email', 'acudiente@sige.test')->first();
        $mine = $guardian ? Student::whereHas('guardians', fn ($q) => $q->where('guardians.person_id', $guardian->person_id))->pluck('id')->all() : [];
        $list = Renewal::with('fromEnrollment.group')->where('status', 'pending')->orderBy('id')->get()->reject(fn ($r) => in_array($r->student_id, $mine, true))->values();
        foreach ($list as $i => $r) {
            if ($i % 9 === 4) {
                continue; // sin respuesta
            }
            if (in_array($i, [7, 41, 88], true)) {
                $renewals->setStatus($secretary, $r, 'declined', $i === 7 ? 'Traslado de ciudad' : 'Cambio a colegio cercano a la vivienda');

                continue;
            }
            $renewals->setStatus($secretary, $r, 'confirmed', null);
        }
        // Coordinación resuelve parte de los pendientes de nivelación; los demás quedan por resolver.
        foreach (Renewal::where('promotion', 'pending')->orderBy('id')->get() as $i => $r) {
            if ($i % 2 === 0) {
                $renewals->resolve($coord, $r, $i % 4 === 0 ? 'promoted' : 'not_promoted');
            }
        }
        // Secretaría ya matriculó a los que vienen de sexto.
        $ids = Renewal::where('status', 'confirmed')->where('promotion', '!=', 'pending')
            ->whereHas('fromEnrollment.group', fn ($q) => $q->whereIn('code', ['601', '602']))->pluck('id')->all();
        $renewals->enroll($secretary, $ids, null);

        // Aspirantes nuevos con datos ficticios. Cada familia entra con el enlace que le envió secretaría.
        $pdf = Pdf::loadHTML('<p style="font-family: DejaVu Sans">Documento de ejemplo (datos ficticios).</p>')->output();
        $file = fn (string $name) => UploadedFile::fake()->createWithContent($name, $pdf);
        $level = fn (string $code) => AcademicLevel::where('code', $code)->value('id');
        $reqs = AdmissionRequirement::where('institution_id', $inst->id)->where('is_active', true)->orderBy('sort')->get();
        $counselor = User::where('email', 'orientacion@sige.test')->first() ?? $coord;
        $template = $route->testTemplate($inst->id);
        $people = [
            ['G6', 'Valeria', 'Ospina', 'Ríos', '1104000001', '2015-03-12', 'F', 'Martha', 'Ríos', 'madre', 'all', 'admitted'],
            ['G6', 'Samuel', 'Cárdenas', 'Lozano', '1104000002', '2015-07-30', 'M', 'Jorge', 'Cárdenas', 'padre', 'all', 'admitted'],
            ['G7', 'Mariana', 'Quintero', 'Gil', '1104000003', '2014-01-21', 'F', 'Claudia', 'Gil', 'madre', 'all', 'commitments'],
            ['G8', 'Tomás', 'Herrera', 'Mejía', '1104000004', '2013-05-05', 'M', 'Lucía', 'Mejía', 'madre', 'some', 'submitted'],
            ['G6', 'Isabella', 'Rendón', 'Vargas', '1104000005', '2015-10-02', 'F', 'Andrés', 'Rendón', 'padre', 'none', 'submitted'],
            ['G9', 'Juan José', 'Arango', 'Pérez', '1104000006', '2012-08-17', 'M', 'Patricia', 'Pérez', 'madre', 'all', 'rejected'],
            ['G11', 'Daniela', 'Mesa', 'Correa', '1104000007', '2009-12-09', 'F', 'Gloria', 'Correa', 'abuela', 'all', 'waitlisted'],
            ['G7', 'Emilio', 'Zapata', 'Úsuga', '1104000008', '2014-04-14', 'M', 'Sandra', 'Úsuga', 'madre', 'all', 'admitted'],
            ['G6', 'Antonia', 'Bedoya', 'Restrepo', '1104000009', '2015-02-27', 'F', 'Felipe', 'Bedoya', 'padre', 'rejected_doc', 'submitted'],
            ['G8', 'Lucas', 'Giraldo', 'Henao', '1104000010', '2013-09-08', 'M', 'Carolina', 'Henao', 'madre', 'all', 'appointments'],
            ['G6', 'Sara', 'Montoya', 'Ruiz', '1104000011', '2015-06-19', 'F', 'Diego', 'Montoya', 'padre', 'all', 'interviewed'],
        ];
        foreach ($people as $n => [$lv, $first, $last, $last2, $doc, $birth, $sex, $gFirst, $gLast, $rel, $docs, $stage]) {
            $email = 'aspirante'.($n + 1).'@familia.test';
            Carbon::setTestNow(now()->subDays(24 - $n * 2));
            $inv = $route->invite($secretary, ['guardian_name' => "{$gFirst} {$gLast}", 'email' => $email, 'academic_level_id' => $level($lv)]);
            parse_str((string) parse_url($inv['url'], PHP_URL_QUERY), $q);
            Carbon::setTestNow(now()->addDay());
            $res = $applicants->submit($inst, [
                'academic_level_id' => $level($lv), 'document_type' => 'TI', 'document_number' => $doc, 'first_name' => $first, 'last_name' => $last,
                'second_last_name' => $last2, 'birth_date' => $birth, 'sex' => $sex, 'address' => 'Calle '.(10 + $n).' # '.(20 + $n).'-'.(30 + $n),
                'previous_school' => 'Colegio Demo '.chr(65 + $n), 'health_insurer' => 'Nueva EPS', 'has_disability' => false,
                'guardian_document_type' => 'CC', 'guardian_document_number' => '4300000'.$n, 'guardian_first_name' => $gFirst, 'guardian_last_name' => $gLast,
                'guardian_relationship' => $rel, 'guardian_email' => $email, 'guardian_mobile' => '30010000'.str_pad((string) $n, 2, '0', STR_PAD_LEFT),
            ], $q['invitacion']);
            Carbon::setTestNow();
            $a = Applicant::where('code', $res['code'])->first();
            $toUpload = match ($docs) {
                'all' => $reqs, 'some', 'rejected_doc' => $reqs->take(3), default => collect()
            };
            foreach ($toUpload as $r) {
                $applicants->upload($a, $r->id, $file(Str::slug($r->name).'.pdf'));
            }
            if ($docs === 'all') {
                $a->documents()->each(fn ($d) => $applicants->reviewDocument($secretary, $a, $d, 'approved', null));
            }
            if ($docs === 'rejected_doc') {
                $applicants->reviewDocument($secretary, $a, $a->documents()->first(), 'rejected', 'La copia está borrosa; cárguela de nuevo.');
            }
            if ($stage === 'submitted') {
                continue;
            }
            // 1. Secretaría agenda la entrevista con psicología y la cita con coordinación.
            $route->scheduleAppointments($secretary, $a->fresh(), [
                'interview_at' => now()->addDays(2 + $n % 5)->setTime(7 + $n % 4, 30)->toDateTimeString(), 'interview_place' => 'Oficina de psicología', 'interviewer_id' => $counselor->id,
                'coord_at' => now()->addDays(3 + $n % 5)->setTime(9 + $n % 3, 0)->toDateTimeString(), 'coord_place' => 'Coordinación académica', 'coordinator_id' => $coord->id,
            ]);
            if ($stage === 'appointments') {
                continue;
            }
            // 2. Psicología registra el test de la entrevista.
            $answers = collect($template)->mapWithKeys(fn ($t) => [$t['key'] => $t['type'] === 'scale' ? 3 + ($n + strlen($t['key'])) % 3 : 'Respuesta de ejemplo (datos ficticios).'])->all();
            $concept = in_array($stage, ['commitments', 'rejected'], true) ? 'favorable_with_notes' : 'favorable';
            $route->saveInterview($counselor, $a->fresh(), $answers, $concept,
                $concept === 'favorable' ? null : 'Acompañar la adaptación con orientación escolar durante el primer periodo.', 'Notas reservadas de psicología (ficticias).');
            if ($stage === 'interviewed') {
                continue;
            }
            // 3. Coordinación valida y fija compromisos.
            match ($stage) {
                'commitments' => $route->validate($coord, $a->fresh(), 'with_commitments', null, ['Asistir a la escuela de padres', 'Nivelación en matemáticas durante el primer periodo'], false),
                'rejected' => $route->validate($coord, $a->fresh(), 'not_approved', 'El proceso de nivelación requerido no se ofrece en la jornada solicitada.', [], false),
                default => $route->validate($coord, $a->fresh(), $n % 2 ? 'with_commitments' : 'approved', null, $n % 2 ? ['Asistir a la escuela de padres'] : [], true),
            };
            // 4. Coordinación cambia el estado.
            try {
                match ($stage) {
                    'admitted' => $applicants->decide($coord, $a->fresh(), 'admitted', null),
                    'rejected' => $applicants->decide($coord, $a->fresh(), 'rejected', 'No cumple la validación de coordinación.'),
                    'waitlisted' => $applicants->decide($coord, $a->fresh(), 'waitlisted', 'Grado sin cupo por ahora.'),
                    default => null,
                };
            } catch (BusinessRuleException) {
                $applicants->decide($coord, $a->fresh(), 'waitlisted', 'Grado sin cupo por ahora.');
            }
        }
        // Enlaces enviados que la familia aún no usa.
        $route->invite($secretary, ['guardian_name' => 'Ricardo Salinas', 'email' => 'aspirante12@familia.test', 'academic_level_id' => $level('G10')]);
        $route->invite($secretary, ['guardian_name' => 'Yolanda Patiño', 'email' => 'aspirante13@familia.test']);
    }
}
