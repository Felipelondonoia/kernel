<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AcademicGroup;
use App\Models\Announcement;
use App\Models\Guardian;
use App\Models\Message;
use App\Models\Person;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class CommunicationTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private const TODAY = '2026-10-14';

    private AcademicGroup $g601;

    private AcademicGroup $g701;

    private SubjectOffering $mat;

    private Schedule $wednesday;

    private Teacher $teacher;

    private User $teacherUser;

    private User $otherTeacherUser;

    /** @var list<StudentSubjectEnrollment> */
    private array $sses;

    private Student $kid;

    private Student $foreignKid;

    private User $family;

    private User $foreignFamily;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse(self::TODAY.' 10:00', 'America/Bogota'));
        $this->seedAcademicStructure();
        $this->g601 = $this->makeGroup('601');
        $this->g701 = $this->makeGroup('701');
        $this->mat = $this->makeOffering($this->g601, 'MAT', 5);
        $mat7 = $this->makeOffering($this->g701, 'MAT', 5);
        $this->teacher = $this->makeTeacher(['MAT']);
        $other = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->mat, $this->teacher);
        $this->assignDirectly($mat7, $other);
        $this->g701->update(['homeroom_teacher_id' => $other->id]);
        $this->wednesday = $this->scheduleDirectly($this->mat, 3, '07:00', '07:55', $this->makeClassroom());
        $this->scheduleDirectly($this->mat, 3, '09:00', '09:55');
        $this->sses = $this->enrollStudents($this->g601, 2, $this->mat);
        $foreign = $this->enrollStudents($this->g701, 1, $mat7);
        $this->kid = StudentSubjectEnrollment::with('enrollment.student')->find($this->sses[0]->id)->enrollment->student;
        $this->foreignKid = StudentSubjectEnrollment::with('enrollment.student')->find($foreign[0]->id)->enrollment->student;
        $this->teacherUser = $this->makeUser(RoleName::Teacher, ['person_id' => $this->teacher->person_id, 'name' => 'Docente Titular']);
        $this->otherTeacherUser = $this->makeUser(RoleName::Teacher, ['person_id' => $other->person_id, 'name' => 'Docente Otro']);
        $this->family = $this->guardianOf($this->kid);
        $this->foreignFamily = $this->guardianOf($this->foreignKid);
    }

    private function guardianOf(Student $student): User
    {
        $person = Person::factory()->create(['institution_id' => $this->institution->id, 'document_type' => 'CC']);
        $g = Guardian::create(['institution_id' => $this->institution->id, 'person_id' => $person->id]);
        $student->guardians()->attach($g->id, ['relationship' => 'madre', 'is_primary' => true]);

        return $this->makeUser(RoleName::Guardian, ['person_id' => $person->id]);
    }

    public function test_family_and_teacher_exchange_messages_with_read_receipts(): void
    {
        Sanctum::actingAs($this->family);
        $contacts = $this->getJson("/api/v1/messages/contacts?student_id={$this->kid->id}")->assertOk()->assertJsonPath('data.side', 'family')->json('data.contacts');
        $teacher = collect($contacts)->firstWhere('user_id', $this->teacherUser->id);
        $this->assertSame('Matemáticas', $teacher['detail']);
        // El número personal y el correo del docente no se exponen.
        $this->assertArrayNotHasKey('email', $teacher);
        $this->assertArrayNotHasKey('phone', $teacher);
        $this->assertNull(collect($contacts)->firstWhere('user_id', $this->otherTeacherUser->id), 'el docente de otro grupo no es contacto');

        // No puede escribirle a un docente que no le dicta a su hijo.
        $this->postJson('/api/v1/messages/conversations', ['student_id' => $this->kid->id, 'recipient_id' => $this->otherTeacherUser->id, 'body' => 'Hola'])
            ->assertUnprocessable()->assertJsonValidationErrors('recipient_id');
        // Ni escribir sobre un estudiante que no es suyo.
        $this->postJson('/api/v1/messages/conversations', ['student_id' => $this->foreignKid->id, 'recipient_id' => $this->otherTeacherUser->id, 'body' => 'Hola'])
            ->assertForbidden();

        $id = $this->postJson('/api/v1/messages/conversations', ['student_id' => $this->kid->id, 'recipient_id' => $this->teacherUser->id, 'body' => '¿Cómo va mi hija?'])
            ->assertCreated()->json('data.id');
        $this->assertNotSame('¿Cómo va mi hija?', DB::table('messages')->value('body'), 'el mensaje se guarda cifrado');
        $this->getJson("/api/v1/messages/conversations/{$id}")->assertOk()->assertJsonPath('data.messages.0.read', false);

        // El docente lo ve sin leer y con aviso; al abrirlo queda leído.
        Sanctum::actingAs($this->teacherUser);
        $this->getJson('/api/v1/communication/counters')->assertOk()->assertJsonPath('data.messages', 1)->assertJsonPath('data.notifications', 1);
        $this->getJson('/api/v1/messages/conversations')->assertOk()->assertJsonPath('data.0.unread', 1)->assertJsonPath('data.0.other.id', $this->family->id);
        $this->getJson("/api/v1/messages/conversations/{$id}")->assertOk()->assertJsonPath('data.side', 'staff')->assertJsonPath('data.can_send', true);
        $this->getJson('/api/v1/communication/counters')->assertJsonPath('data.messages', 0)->assertJsonPath('data.notifications', 0);
        $this->postJson("/api/v1/messages/conversations/{$id}/messages", ['body' => 'Muy bien, va al día.'])->assertCreated();

        // La familia ve su mensaje como leído.
        Sanctum::actingAs($this->family);
        $this->getJson("/api/v1/messages/conversations/{$id}")->assertOk()
            ->assertJsonPath('data.messages.0.read', true)->assertJsonPath('data.messages.1.mine', false);

        // Un tercero no puede leer la conversación.
        Sanctum::actingAs($this->otherTeacherUser);
        $this->getJson("/api/v1/messages/conversations/{$id}")->assertForbidden();
        // Ni el docente escribirle a familias de estudiantes que no tiene.
        Sanctum::actingAs($this->teacherUser);
        $this->getJson("/api/v1/messages/contacts?student_id={$this->foreignKid->id}")->assertForbidden();
        $this->assertSame(2, Message::count());
    }

    public function test_office_hours_are_shown_to_families(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $this->putJson('/api/v1/messages/settings', ['office_hours' => [['day' => 1, 'start' => '14:00', 'end' => '12:00']]])
            ->assertUnprocessable()->assertJsonValidationErrors('office_hours.0.end');
        $this->putJson('/api/v1/messages/settings', ['office_hours' => array_map(fn ($d) => ['day' => $d, 'start' => '12:00', 'end' => '14:00'], [1, 2, 3, 4, 5])])
            ->assertOk()->assertJsonPath('data.text', 'Lunes a viernes, 12:00 a 14:00');

        Sanctum::actingAs($this->family);
        $this->putJson('/api/v1/messages/settings', ['office_hours' => []])->assertForbidden();
        $contact = collect($this->getJson("/api/v1/messages/contacts?student_id={$this->kid->id}")->json('data.contacts'))->firstWhere('user_id', $this->teacherUser->id);
        $this->assertSame('Lunes a viernes, 12:00 a 14:00', $contact['office_hours']);
        $id = $this->postJson('/api/v1/messages/conversations', ['student_id' => $this->kid->id, 'recipient_id' => $this->teacherUser->id, 'body' => 'Hola'])->json('data.id');
        // Son las 10:00 del miércoles: fuera del horario.
        $this->getJson("/api/v1/messages/conversations/{$id}")->assertJsonPath('data.staff_hours.within', false);
    }

    public function test_teacher_publishes_circulars_only_to_own_groups_and_tracks_reading(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $body = ['title' => 'Salida pedagógica', 'body' => 'Autorice la salida.', 'requires_ack' => true];
        $this->postJson('/api/v1/announcements', [...$body, 'audience' => ['targets' => ['guardians'], 'group_ids' => [$this->g701->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('audience.group_ids');
        $this->postJson('/api/v1/announcements', [...$body, 'audience' => ['targets' => ['teachers'], 'group_ids' => [$this->g601->id]]])
            ->assertUnprocessable()->assertJsonValidationErrors('audience.targets');
        $id = $this->postJson('/api/v1/announcements', [...$body, 'audience' => ['targets' => ['guardians'], 'group_ids' => [$this->g601->id]]])
            ->assertCreated()->assertJsonPath('data.stats.recipients', 1)->assertJsonPath('data.audience', 'Acudientes · 601')->json('data.id');

        // Solo la familia de 601 la recibe.
        Sanctum::actingAs($this->foreignFamily);
        $this->getJson("/api/v1/announcements/{$id}")->assertForbidden();
        $this->getJson('/api/v1/announcements')->assertOk()->assertJsonCount(0, 'data');

        Sanctum::actingAs($this->family);
        $this->getJson('/api/v1/communication/counters')->assertJsonPath('data.announcements', 1);
        $this->getJson("/api/v1/announcements/{$id}")->assertOk()->assertJsonPath('data.stats', null)->assertJsonPath('data.body', 'Autorice la salida.');
        $this->getJson('/api/v1/communication/counters')->assertJsonPath('data.announcements', 0)->assertJsonPath('data.notifications', 0);
        $this->getJson("/api/v1/announcements/{$id}/recipients")->assertForbidden();
        $this->postJson("/api/v1/announcements/{$id}/acknowledge")->assertOk();

        Sanctum::actingAs($this->teacherUser);
        $this->getJson("/api/v1/announcements/{$id}")->assertJsonPath('data.stats.read', 1)->assertJsonPath('data.stats.acknowledged', 1);
        $this->getJson("/api/v1/announcements/{$id}/recipients?filter=unacknowledged")->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/v1/announcements/{$id}/withdraw", ['reason' => 'corto'])->assertUnprocessable();
        $this->postJson("/api/v1/announcements/{$id}/withdraw", ['reason' => 'Se aplazó la salida por lluvia.'])->assertOk();
        $this->assertSame('withdrawn', Announcement::find($id)->status);
    }

    public function test_institution_wide_circular_reaches_every_audience(): void
    {
        $coord = $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->postJson('/api/v1/announcements', ['title' => 'Comisión', 'body' => 'Reunión.', 'audience' => ['targets' => ['teachers', 'staff']]])
            ->assertCreated()->assertJsonPath('data.stats.recipients', 3); // dos docentes y coordinación
        $this->postJson('/api/v1/announcements', ['title' => 'Matrícula', 'body' => 'Fechas.', 'audience' => ['targets' => ['guardians']]])
            ->assertCreated()->assertJsonPath('data.stats.recipients', 2);
        $this->getJson('/api/v1/announcements?box=sent')->assertOk()->assertJsonCount(2, 'data');
        $this->assertTrue($coord->can('announcements.update'));
    }

    public function test_agenda_events_are_visible_by_audience(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $this->postJson('/api/v1/events', ['title' => 'Salida', 'type' => 'salida', 'starts_at' => '2026-10-20 07:00', 'ends_at' => '2026-10-20 12:00',
            'audience' => ['targets' => ['guardians'], 'group_ids' => [$this->g601->id]]])->assertCreated();
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->postJson('/api/v1/events', ['title' => 'Comisión', 'type' => 'reunion_docentes', 'starts_at' => '2026-10-21 14:00',
            'audience' => ['targets' => ['teachers']]])->assertCreated();
        $this->getJson('/api/v1/events?from=2026-10-01&to=2026-10-31')->assertOk()->assertJsonCount(2, 'data');

        Sanctum::actingAs($this->family);
        $this->getJson('/api/v1/events?from=2026-10-01&to=2026-10-31')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Salida');
        $this->postJson('/api/v1/events', ['title' => 'X', 'type' => 'otro', 'starts_at' => '2026-10-21', 'audience' => ['targets' => ['guardians']]])->assertForbidden();
        Sanctum::actingAs($this->foreignFamily);
        $this->getJson('/api/v1/events?from=2026-10-01&to=2026-10-31')->assertOk()->assertJsonCount(0, 'data');
        Sanctum::actingAs($this->otherTeacherUser);
        $this->getJson('/api/v1/events?from=2026-10-01&to=2026-10-31')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Comisión');
    }

    public function test_absences_of_a_day_arrive_in_one_notification_and_disappear_when_corrected(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $sessions = Schedule::where('subject_offering_id', $this->mat->id)->orderBy('start_time')->get()
            ->map(fn ($s) => $this->postJson('/api/v1/class-sessions', ['schedule_id' => $s->id, 'date' => self::TODAY])->assertSuccessful()->json('data.id'));
        foreach ($sessions as $id) {
            $this->putJson("/api/v1/class-sessions/{$id}/attendance", ['records' => [['sse_id' => $this->sses[0]->id, 'status' => 'absent']]])->assertOk();
        }
        $n = UserNotification::where('user_id', $this->family->id)->where('type', 'absence')->sole();
        $this->assertStringContainsString('no asistió a 2 clases el miércoles 14 de octubre', $n->title);
        $this->assertSame("/estudiantes/{$this->kid->id}?tab=asistencia", $n->url);

        foreach ($sessions as $id) {
            $this->putJson("/api/v1/class-sessions/{$id}/attendance", ['records' => [['sse_id' => $this->sses[0]->id, 'status' => 'present']]])->assertOk();
        }
        $this->assertSame(0, UserNotification::where('user_id', $this->family->id)->where('type', 'absence')->count());
    }

    public function test_weekly_summary_is_only_for_the_family_and_staff(): void
    {
        Sanctum::actingAs($this->teacherUser);
        $id = $this->postJson('/api/v1/class-sessions', ['schedule_id' => $this->wednesday->id, 'date' => self::TODAY])->json('data.id');
        $this->putJson("/api/v1/class-sessions/{$id}/attendance", ['records' => [['sse_id' => $this->sses[0]->id, 'status' => 'late']]])->assertOk();
        $this->putJson("/api/v1/class-sessions/{$id}/journal", ['topic' => 'Fracciones', 'homework' => 'Taller página 40', 'homework_due_on' => '2026-10-16'])->assertOk();

        Sanctum::actingAs($this->family);
        $this->getJson("/api/v1/students/{$this->kid->id}/weekly-summary")->assertOk()
            ->assertJsonPath('data.week.start', '2026-10-12')->assertJsonPath('data.week.next', null)
            ->assertJsonPath('data.attendance.classes', 1)->assertJsonPath('data.attendance.late', 1)
            ->assertJsonPath('data.homework.0.text', 'Taller página 40')->assertJsonPath('data.homework.0.due_on', '2026-10-16');
        $this->getJson("/api/v1/students/{$this->foreignKid->id}/weekly-summary")->assertForbidden();
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->getJson("/api/v1/students/{$this->kid->id}/weekly-summary?week=2026-10-05")->assertOk()
            ->assertJsonPath('data.attendance.classes', 0)->assertJsonPath('data.week.next', '2026-10-12');
    }
}
