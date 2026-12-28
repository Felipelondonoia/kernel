<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\AcademicGroup;
use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\AssessmentPeriod;
use App\Models\AttendanceRecord;
use App\Models\Guardian;
use App\Models\IssuedDocument;
use App\Models\Role;
use App\Models\Student;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Communication\AnnouncementService;
use App\Services\Communication\MessagingService;
use App\Services\Communication\NotificationService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Comunicar de demostración (todo ficticio):
 * - cuentas para los acudientes principales (familia.{id}@sige.test, misma contraseña demo) para medir lectura de circulares;
 * - horario de atención de la docente y de coordinación; conversaciones con el acudiente demo;
 * - circulares de noviembre de 2026 con lectura parcial, eventos de la agenda y avisos (inasistencias, notas, boletines).
 * Requiere los seeders demo anteriores.
 */
class DemoCommunicationSeeder extends Seeder
{
    public function run(MessagingService $messaging, AnnouncementService $announcements, NotificationService $notifications): void
    {
        if (app()->isProduction()) {
            return;
        }
        $rector = User::where('email', 'rectoria@sige.test')->firstOrFail();
        $coord = User::where('email', 'coordinacion@sige.test')->firstOrFail();
        $secretary = User::where('email', 'secretaria@sige.test')->firstOrFail();
        $teacher = User::where('email', 'docente@sige.test')->firstOrFail();
        $family = User::where('email', 'acudiente@sige.test')->firstOrFail();
        $institutionId = $family->institution_id;
        mt_srand(2026);

        $this->guardianAccounts($institutionId);

        // Fechas coherentes con los datos demo: los cortes cerrados se publicaron el lunes siguiente a su fin.
        foreach (AssessmentPeriod::whereNotNull('closed_at')->get() as $p) {
            $p->forceFill(['closed_at' => $p->ends_on->copy()->next(Carbon::MONDAY)->setTime(16, 0)])->save();
        }

        // Horario de atención.
        $this->as($teacher, '2026-11-01 08:00', fn () => $messaging->saveSettings($teacher, [
            'office_hours' => collect([1, 2, 3, 4, 5])->map(fn ($d) => ['day' => $d, 'start' => '12:00', 'end' => '14:00'])->all(),
            'away_message' => 'Gracias por escribir. Respondo los mensajes en mi horario de atención.',
        ]));
        $this->as($coord, '2026-11-01 08:00', fn () => $messaging->saveSettings($coord, [
            'office_hours' => collect([1, 2, 3, 4, 5])->map(fn ($d) => ['day' => $d, 'start' => '07:00', 'end' => '15:00'])->all(),
        ]));

        // Conversaciones del acudiente demo.
        $children = Student::whereHas('guardians', fn ($g) => $g->where('guardians.person_id', $family->person_id))->orderBy('id')->get();
        $paola = $children->first();
        if ($paola) {
            $c = $this->as($family, '2026-11-17 19:42', fn () => $messaging->start($family, $paola, $teacher->id,
                'Buenas noches, profesora. Paola dice que no entendió el taller de comprensión lectora para el jueves. ¿Puede repasarlo en clase?'));
            $this->as($teacher, '2026-11-18 12:15', fn () => $messaging->send($teacher, $c,
                'Buenas tardes. Claro que sí: mañana dedicamos los primeros 20 minutos a resolver dudas del taller. Que traiga las preguntas marcadas.'));
            $this->as($family, '2026-11-18 18:03', fn () => $messaging->send($family, $c, 'Muchas gracias, profesora. Así le digo.'));
            $this->as($teacher, '2026-11-19 12:40', fn () => $messaging->thread($teacher, $c));
            $this->as($family, '2026-11-25 20:10', fn () => $messaging->send($family, $c,
                '¿El taller de recuperación también se entrega el viernes? Paola tuvo cita médica el martes.'));

            $c2 = $this->as($coord, '2026-11-23 09:30', fn () => $messaging->start($coord, $paola, $family->id,
                'Buenos días. Le escribimos para confirmar la reunión del jueves a las 7:00 a. m. en coordinación. Si no puede asistir, por favor avísenos para reprogramarla.'));
        }
        $other = Student::whereHas('enrollments', fn ($e) => $e->where('status', 'enrolled')->whereHas('group', fn ($g) => $g->where('code', '701')))
            ->whereHas('guardians')->orderBy('id')->first();
        $otherFamily = $other ? collect($messaging->familyContacts($other))->firstWhere('has_account', true) : null;
        if ($otherFamily) {
            $c3 = $this->as($teacher, '2026-11-20 12:20', fn () => $messaging->start($teacher, $other, $otherFamily['user_id'],
                'Buenas tardes. Como directora de grupo le cuento que esta semana el estudiante faltó dos días. ¿Todo está bien en casa? Quedo atenta.'));
            $otherUser = User::find($otherFamily['user_id']);
            $this->as($otherUser, '2026-11-20 21:05', fn () => $messaging->send($otherUser, $c3,
                'Buenas noches. Estuvo enfermo con gripa, mañana le llevo la excusa médica a coordinación. Gracias por estar pendiente.'));
            $this->as($teacher, '2026-11-21 12:05', fn () => $messaging->thread($teacher, $c3));
        }

        // Circulares.
        $circulars = [
            [$rector, '2026-11-03 07:30', 'Ceremonia de clausura y entrega de informes finales',
                "Apreciadas familias:\n\nLes invitamos a la ceremonia de clausura del año lectivo 2026, el viernes 4 de diciembre a las 8:00 a. m. en el coliseo de la sede principal. Ese mismo día se entregan los informes finales por grupo.\n\nPor favor confirme que recibió esta circular.\n\nCordialmente,\nRectoría",
                ['targets' => ['guardians']], true, [0.82, 0.68]],
            [$coord, '2026-11-10 07:15', 'Semana de evaluaciones finales del cuarto periodo',
                "Del 23 al 27 de noviembre se realizan las evaluaciones finales del cuarto periodo. Recomendamos acompañar el repaso en casa y revisar la plataforma para conocer las fechas de cada asignatura.\n\nCoordinación académica",
                ['targets' => ['guardians', 'students']], false, [0.71, 0]],
            [$teacher, '2026-11-17 13:00', 'Salida pedagógica al Jardín Botánico — grupo 701',
                "Familias del grupo 701:\n\nEl viernes 27 de noviembre realizaremos una salida pedagógica al Jardín Botánico. Salimos a las 7:00 a. m. y regresamos a las 12:30 p. m. Los estudiantes deben llevar uniforme de educación física, gorra, agua y refrigerio.\n\nConfirme en la plataforma que autoriza la salida.",
                ['targets' => ['guardians'], 'group_ids' => [AcademicGroup::where('code', '701')->value('id')]], true, [0.77, 0.6]],
            [$coord, '2026-11-20 10:00', 'Comisión de evaluación y promoción',
                'La comisión de evaluación y promoción se reúne el 1 de diciembre a las 2:00 p. m. en la sala de profesores. Por favor tengan al día las notas del cuarto periodo.',
                ['targets' => ['teachers', 'staff']], false, [0.9, 0]],
            [$secretary, '2026-11-24 08:00', 'Proceso de matrícula 2027',
                "La matrícula de estudiantes antiguos para 2027 se realiza del 9 al 11 de diciembre en secretaría académica, de 7:00 a. m. a 1:00 p. m. Traiga el documento del estudiante y el paz y salvo.\n\nSecretaría académica",
                ['targets' => ['guardians']], false, [0.4, 0]],
        ];
        foreach ($circulars as $i => [$author, $at, $title, $body, $audience, $ack, [$readRate, $ackRate]]) {
            $a = $this->as($author, $at, fn () => $announcements->publish($author, ['title' => $title, 'body' => $body, 'audience' => $audience, 'requires_ack' => $ack]));
            $this->simulateReading($a, $readRate, $ackRate, $family->id, $i < 2);
        }

        // Agenda.
        $events = [
            [$coord, ['title' => 'Comisión de evaluación y promoción', 'type' => 'reunion_docentes', 'starts_at' => '2026-12-01 14:00', 'ends_at' => '2026-12-01 16:00', 'location' => 'Sala de profesores', 'audience' => ['targets' => ['teachers', 'staff']]]],
            [$teacher, ['title' => 'Salida pedagógica al Jardín Botánico', 'type' => 'salida', 'starts_at' => '2026-11-27 07:00', 'ends_at' => '2026-11-27 12:30', 'location' => 'Jardín Botánico', 'description' => 'Uniforme de educación física, gorra, agua y refrigerio.', 'audience' => ['targets' => ['guardians', 'students'], 'group_ids' => [AcademicGroup::where('code', '701')->value('id')]]]],
            [$coord, ['title' => 'Evaluaciones finales del cuarto periodo', 'type' => 'academico', 'all_day' => true, 'starts_at' => '2026-11-23', 'ends_at' => '2026-11-27', 'audience' => ['targets' => ['guardians', 'students', 'teachers']]]],
            [$rector, ['title' => 'Ceremonia de clausura y entrega de informes finales', 'type' => 'entrega_boletines', 'starts_at' => '2026-12-04 08:00', 'ends_at' => '2026-12-04 11:00', 'location' => 'Coliseo, sede principal', 'audience' => ['targets' => ['guardians', 'students', 'teachers', 'staff']]]],
            [$secretary, ['title' => 'Matrícula de estudiantes antiguos 2027', 'type' => 'institucional', 'all_day' => true, 'starts_at' => '2026-12-09', 'ends_at' => '2026-12-11', 'location' => 'Secretaría académica', 'audience' => ['targets' => ['guardians']]]],
            [$coord, ['title' => 'Vacaciones de fin de año', 'type' => 'sin_clases', 'all_day' => true, 'starts_at' => '2026-12-07', 'ends_at' => '2027-01-22', 'audience' => ['targets' => ['guardians', 'students', 'teachers', 'staff']]]],
            [$coord, ['title' => 'Reunión de familias de inicio de año', 'type' => 'reunion_familias', 'starts_at' => '2027-01-30 08:00', 'ends_at' => '2027-01-30 10:00', 'location' => 'Aulas de cada grupo', 'audience' => ['targets' => ['guardians']]]],
        ];
        foreach ($events as [$author, $data]) {
            $this->as($author, '2026-11-02 09:00', fn () => $announcements->saveEvent($author, $data));
        }

        // Avisos: notas publicadas al cerrar cada corte y boletines emitidos (con su fecha real).
        UserNotification::whereIn('type', ['report_card', 'grades_published'])->delete();
        foreach (AssessmentPeriod::whereNotNull('closed_at')->orderBy('sequence')->get() as $p) {
            $this->at($p->closed_at, fn () => $notifications->gradesPublished($p));
        }
        IssuedDocument::where('type', 'report_card')->whereNull('revoked_at')->orderBy('issued_at')->get()
            ->groupBy(fn ($d) => $d->issued_at->toDateTimeString())
            ->each(fn ($docs, $at) => $this->at(CarbonImmutable::parse($at), fn () => $notifications->reportCardsIssued($docs)));
        // Inasistencias de los hijos del acudiente demo en noviembre.
        foreach ($children as $child) {
            AttendanceRecord::query()->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
                ->where('attendance_records.student_id', $child->id)->where('attendance_records.status', 'absent')
                ->distinct()->pluck('class_sessions.session_date')
                ->each(fn ($d) => $this->at(CarbonImmutable::parse(substr((string) $d, 0, 10).' 15:30'), fn () => $notifications->refreshAbsences($child, substr((string) $d, 0, 10))));
        }
        // Los avisos de hace más de una semana ya se habían leído.
        UserNotification::where('user_id', $family->id)->where('updated_at', '<', '2026-11-20')->update(['read_at' => DB::raw('updated_at')]);
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    private function at(\DateTimeInterface $when, callable $fn): mixed
    {
        Carbon::setTestNow($when);
        CarbonImmutable::setTestNow($when);

        return $fn();
    }

    private function as(User $user, string $when, callable $fn): mixed
    {
        auth()->setUser($user);

        return $this->at(CarbonImmutable::parse($when, 'America/Bogota')->utc(), $fn);
    }

    /** Lectura simulada: una parte de los destinatarios abre la circular y, si se pide, confirma. */
    private function simulateReading(Announcement $a, float $readRate, float $ackRate, int $demoFamilyId, bool $demoReads): void
    {
        $published = CarbonImmutable::parse($a->published_at);
        foreach (AnnouncementRecipient::where('announcement_id', $a->id)->get() as $r) {
            if ($r->user_id === $demoFamilyId) {
                if ($demoReads) {
                    $r->forceFill(['read_at' => $published->addHours(5), 'acknowledged_at' => $a->requires_ack ? $published->addHours(5) : null])->save();
                    UserNotification::where('user_id', $r->user_id)->where('dedupe_key', "announcement:{$a->id}")->update(['read_at' => $published->addHours(5)]);
                }

                continue;
            }
            if (mt_rand() / mt_getrandmax() > $readRate) {
                continue;
            }
            $read = $published->addMinutes(mt_rand(10, 60 * 72));
            $ack = $a->requires_ack && mt_rand() / mt_getrandmax() <= $ackRate / $readRate ? $read->addMinutes(mt_rand(0, 30)) : null;
            $r->forceFill(['read_at' => $read, 'acknowledged_at' => $ack])->save();
            UserNotification::where('user_id', $r->user_id)->where('dedupe_key', "announcement:{$a->id}")->update(['read_at' => $read]);
        }
    }

    /** Cuentas de los acudientes principales que aún no tienen usuario. */
    private function guardianAccounts(int $institutionId): void
    {
        $roleId = Role::where('name', RoleName::Guardian->value)->value('id');
        $hash = Hash::make(config('app.seed_demo_password') ?: Str::password(16, symbols: false));
        $existing = User::whereNotNull('person_id')->pluck('person_id')->flip();
        $guardians = Guardian::with('person')->whereHas('students', fn ($s) => $s->where('student_guardian.is_primary', true))->orderBy('id')->get()
            ->reject(fn ($g) => isset($existing[$g->person_id]));
        $now = now();
        DB::transaction(function () use ($guardians, $institutionId, $hash, $now, $roleId) {
            foreach ($guardians as $g) {
                $user = User::forceCreate([
                    'institution_id' => $institutionId, 'person_id' => $g->person_id, 'name' => $g->person->full_name,
                    'email' => "familia.{$g->id}@sige.test", 'password' => $hash, 'is_active' => true, 'must_change_password' => false,
                    'email_verified_at' => $now,
                ]);
                DB::table('model_has_roles')->insert(['role_id' => $roleId, 'model_type' => $user->getMorphClass(), 'model_id' => $user->id]);
            }
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
