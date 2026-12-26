<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Assessment;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\ClassSessionNote;
use App\Models\Schedule;
use App\Models\StudentObservation;
use App\Models\StudentSubjectEnrollment;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class ClassSessionsTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private SubjectOffering $mat;

    private SubjectOffering $cna;

    private Teacher $teacher;

    private User $teacherUser;

    private Schedule $wednesday;

    /** @var list<StudentSubjectEnrollment> */
    private array $students;

    /** Miércoles 14 de octubre de 2026, 10:00 en Bogotá: dentro del cuarto corte. */
    private const TODAY = '2026-10-14';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse(self::TODAY.' 10:00', 'America/Bogota'));
        $this->seedAcademicStructure();
        $group = $this->makeGroup();
        $this->mat = $this->makeOffering($group, 'MAT', 5);
        $this->cna = $this->makeOffering($group, 'CNA', 4);
        $this->teacher = $this->makeTeacher(['MAT']);
        $this->assignDirectly($this->mat, $this->teacher);
        $this->assignDirectly($this->cna, $this->makeTeacher(['CNA']));
        $this->wednesday = $this->scheduleDirectly($this->mat, 3, '07:00', '07:55', $this->makeClassroom());
        $this->scheduleDirectly($this->mat, 1, '08:00', '08:55');
        $this->scheduleDirectly($this->cna, 3, '09:00', '09:55');
        $this->students = $this->enrollStudents($group, 3, $this->mat);
        $this->teacherUser = $this->makeUser(RoleName::Teacher, ['person_id' => $this->teacher->person_id]);
    }

    private function asTeacher(): void
    {
        Sanctum::actingAs($this->teacherUser);
    }

    private function openSession(string $date = self::TODAY): ClassSession
    {
        $this->asTeacher();
        $id = $this->postJson('/api/v1/class-sessions', ['schedule_id' => $this->wednesday->id, 'date' => $date])->assertSuccessful()->json('data.id');

        return ClassSession::findOrFail($id);
    }

    public function test_my_day_lists_only_the_teachers_classes_of_the_day(): void
    {
        $this->asTeacher();
        $res = $this->getJson('/api/v1/my-day')->assertOk()
            ->assertJsonPath('data.date', self::TODAY)
            ->assertJsonPath('data.is_today', true)
            ->assertJsonCount(1, 'data.classes')
            ->assertJsonPath('data.classes.0.offering.subject.code', 'MAT')
            ->assertJsonPath('data.classes.0.start_time', '07:00')
            ->assertJsonPath('data.classes.0.students_count', 3)
            ->assertJsonPath('data.classes.0.session', null)
            ->assertJsonPath('data.classes.0.can_record', true)
            ->assertJsonPath('data.previous_class_date', '2026-10-12')
            ->assertJsonPath('data.next_class_date', '2026-10-19');

        // El lunes anterior quedó sin asistencia: aparece como pendiente.
        $this->assertContains('2026-10-12', array_column($res->json('data.pending'), 'date'));

        // Un día futuro se ve, pero no se puede registrar.
        $this->getJson('/api/v1/my-day?date=2026-10-21')->assertOk()
            ->assertJsonPath('data.classes.0.can_record', false);
    }

    public function test_my_day_is_only_for_teachers(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->getJson('/api/v1/my-day')->assertForbidden();
    }

    public function test_attendance_defaults_to_present_and_is_audited(): void
    {
        $session = $this->openSession();
        // Abrir dos veces devuelve la misma sesión.
        $this->postJson('/api/v1/class-sessions', ['schedule_id' => $this->wednesday->id, 'date' => self::TODAY])->assertOk()->assertJsonPath('data.id', $session->id);
        $this->getJson("/api/v1/class-sessions/{$session->id}")->assertOk()
            ->assertJsonCount(3, 'data.students')
            ->assertJsonPath('data.students.0.status', 'present')
            ->assertJsonPath('data.students.0.recorded', false)
            ->assertJsonPath('data.can_record', true);

        $this->putJson("/api/v1/class-sessions/{$session->id}/attendance", ['records' => [
            ['sse_id' => $this->students[1]->id, 'status' => 'absent'],
        ]])->assertOk()->assertJsonPath('data.first_time', true)
            ->assertJsonPath('data.summary', ['present' => 2, 'absent' => 1, 'late' => 0, 'excused' => 0]);

        $this->assertNotNull($session->fresh()->attendance_taken_at);
        $this->assertSame(3, AttendanceRecord::where('class_session_id', $session->id)->count());
        $this->assertTrue(AuditLog::where('event', 'attendance.taken')->exists());

        // Llega tarde el ausente: el cambio queda auditado con el detalle.
        $this->putJson("/api/v1/class-sessions/{$session->id}/attendance", ['records' => [
            ['sse_id' => $this->students[1]->id, 'status' => 'late', 'note' => 'Llegó 7:20'],
        ]])->assertOk()->assertJsonPath('data.changed', 1);
        $log = AuditLog::where('event', 'attendance.updated')->firstOrFail();
        $this->assertSame('late', $log->new_values['changes'][0]['to']);
    }

    public function test_attendance_rejects_invalid_status_and_foreign_students(): void
    {
        $session = $this->openSession();
        $g602 = $this->makeGroup('602');
        $foreign = $this->enrollStudents($g602, 1, $this->makeOffering($g602, 'MAT'))[0];
        $this->putJson("/api/v1/class-sessions/{$session->id}/attendance", ['records' => [['sse_id' => $this->students[0]->id, 'status' => 'dormido']]])
            ->assertUnprocessable()->assertJsonValidationErrors('records.0.status');
        $this->putJson("/api/v1/class-sessions/{$session->id}/attendance", ['records' => [['sse_id' => $foreign->id, 'status' => 'absent']]])
            ->assertUnprocessable()->assertJsonValidationErrors('records.0.sse_id');
    }

    public function test_future_dates_and_unscheduled_days_are_rejected(): void
    {
        $this->asTeacher();
        $this->postJson('/api/v1/class-sessions', ['schedule_id' => $this->wednesday->id, 'date' => '2026-10-21'])->assertForbidden();
        $this->postJson('/api/v1/class-sessions', ['schedule_id' => $this->wednesday->id, 'date' => '2026-10-13'])
            ->assertUnprocessable()->assertJsonPath('code', 'not_scheduled');
    }

    public function test_only_the_lead_teacher_records_the_class(): void
    {
        $other = $this->makeUser(RoleName::Teacher, ['person_id' => $this->makeTeacher(['MAT'])->person_id]);
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/class-sessions', ['schedule_id' => $this->wednesday->id, 'date' => self::TODAY])->assertForbidden();

        $session = $this->openSession();
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/class-sessions/{$session->id}")->assertForbidden();
        $this->putJson("/api/v1/class-sessions/{$session->id}/attendance", ['records' => []])->assertForbidden();
    }

    public function test_closed_corte_blocks_the_teacher_and_coordination_corrects_with_reason(): void
    {
        $this->travelTo(Carbon::parse('2026-08-12 10:00', 'America/Bogota'));
        $session = $this->openSession('2026-08-12');
        $this->putJson("/api/v1/class-sessions/{$session->id}/attendance", ['records' => []])->assertOk();
        $this->travelTo(Carbon::parse(self::TODAY.' 10:00', 'America/Bogota'));
        $this->corte(3)->update(['status' => 'closed', 'closed_at' => now()]);

        $this->asTeacher();
        $this->getJson("/api/v1/class-sessions/{$session->id}")->assertOk()->assertJsonPath('data.can_record', false);
        $this->putJson("/api/v1/class-sessions/{$session->id}/attendance", ['records' => [['sse_id' => $this->students[0]->id, 'status' => 'absent']]])->assertForbidden();

        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->getJson("/api/v1/class-sessions/{$session->id}")->assertOk()->assertJsonPath('data.can_correct', true);
        $this->putJson("/api/v1/class-sessions/{$session->id}/attendance", ['records' => [['sse_id' => $this->students[0]->id, 'status' => 'excused']]])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->putJson("/api/v1/class-sessions/{$session->id}/attendance", [
            'records' => [['sse_id' => $this->students[0]->id, 'status' => 'excused']], 'reason' => 'Presentó incapacidad médica',
        ])->assertOk();
        $this->assertSame('excused', AttendanceRecord::where('student_subject_enrollment_id', $this->students[0]->id)->value('status'));
        $this->assertSame('Presentó incapacidad médica', AuditLog::where('event', 'attendance.corrected')->firstOrFail()->new_values['reason']);
    }

    public function test_notes_are_idempotent_and_can_go_to_the_observer(): void
    {
        $session = $this->openSession();
        $studentId = StudentSubjectEnrollment::with('enrollment')->find($this->students[0]->id)->enrollment->student_id;
        $uuid = (string) Str::uuid();

        $this->postJson("/api/v1/class-sessions/{$session->id}/notes", ['student_id' => $studentId, 'type' => 'sin_tarea', 'client_uuid' => $uuid])
            ->assertCreated()->assertJsonPath('data.label', 'No trajo la tarea')->assertJsonPath('data.in_observer', false);
        // Reenvío desde el dispositivo (sin conexión): no se duplica.
        $this->postJson("/api/v1/class-sessions/{$session->id}/notes", ['student_id' => $studentId, 'type' => 'sin_tarea', 'client_uuid' => $uuid])->assertOk();
        $this->assertSame(1, ClassSessionNote::count());

        $this->postJson("/api/v1/class-sessions/{$session->id}/notes", ['student_id' => $studentId, 'type' => 'indisciplina', 'description' => 'Usó el celular', 'to_observer' => true])
            ->assertCreated()->assertJsonPath('data.in_observer', true);
        $obs = StudentObservation::firstOrFail();
        $this->assertSame('convivencia', $obs->type);
        $this->assertSame(self::TODAY, $obs->observed_on->toDateString());
        $this->assertStringContainsString('Usó el celular', $obs->description);

        $this->postJson("/api/v1/class-sessions/{$session->id}/notes", ['student_id' => $studentId, 'type' => 'otra'])
            ->assertUnprocessable()->assertJsonValidationErrors('description');
        $g602 = $this->makeGroup('602');
        $foreign = $this->enrollStudents($g602, 1, $this->makeOffering($g602, 'MAT'))[0]->load('enrollment')->enrollment->student_id;
        $this->postJson("/api/v1/class-sessions/{$session->id}/notes", ['student_id' => $foreign, 'type' => 'sin_tarea'])
            ->assertUnprocessable()->assertJsonValidationErrors('student_id');

        $note = ClassSessionNote::firstOrFail();
        $this->deleteJson("/api/v1/class-session-notes/{$note->id}")->assertOk();
        $this->assertSame(1, ClassSessionNote::count());
    }

    public function test_homework_can_become_a_gradebook_activity(): void
    {
        $session = $this->openSession();
        $this->putJson("/api/v1/class-sessions/{$session->id}/journal", [
            'topic' => 'Fracciones equivalentes', 'diary' => 'Trabajo en parejas con material concreto.',
            'homework' => 'Ejercicios 1 a 10 de la página 45', 'homework_due_on' => '2026-10-19',
            'create_assessment' => true, 'assessment_weight' => 10,
        ])->assertOk()->assertJsonPath('data.topic', 'Fracciones equivalentes')
            ->assertJsonPath('data.assessment.weight', 10)
            ->assertJsonPath('data.can_create_assessment', false);

        $a = Assessment::firstOrFail();
        $this->assertSame($this->corte(4)->id, $a->assessment_period_id);
        $this->assertSame('2026-10-19', $a->due_date->toDateString());
        $this->assertStringStartsWith('Tarea 14/10', $a->title);

        // Repetir no crea otra actividad.
        $this->putJson("/api/v1/class-sessions/{$session->id}/journal", ['homework' => 'Ejercicios 1 a 10 de la página 45', 'create_assessment' => true, 'assessment_weight' => 10])->assertOk();
        $this->assertSame(1, Assessment::count());

        $this->putJson("/api/v1/class-sessions/{$session->id}/journal", ['homework_due_on' => '2026-10-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('homework_due_on');
    }

    public function test_homework_activity_respects_the_100_percent_limit(): void
    {
        Assessment::create(['institution_id' => $this->institution->id, 'subject_offering_id' => $this->mat->id,
            'assessment_period_id' => $this->corte(4)->id, 'title' => 'Examen', 'weight' => 95]);
        $session = $this->openSession();
        $this->getJson("/api/v1/class-sessions/{$session->id}")->assertJsonPath('data.assessment_weight_available', 5);
        $this->putJson("/api/v1/class-sessions/{$session->id}/journal", ['homework' => 'Taller', 'create_assessment' => true, 'assessment_weight' => 10])
            ->assertUnprocessable();
        $this->assertNull($session->fresh()->assessment_id);
        $this->assertNull($session->fresh()->homework);
    }

    public function test_student_attendance_summary_for_the_record(): void
    {
        $session = $this->openSession();
        $this->putJson("/api/v1/class-sessions/{$session->id}/attendance", ['records' => [['sse_id' => $this->students[0]->id, 'status' => 'absent']]])->assertOk();
        $student = StudentSubjectEnrollment::with('enrollment.student')->find($this->students[0]->id)->enrollment->student;

        Sanctum::actingAs($this->makeUser(RoleName::Student, ['person_id' => $student->person_id]));
        $this->getJson("/api/v1/students/{$student->id}/attendance")->assertOk()
            ->assertJsonPath('data.totals.sessions', 1)
            ->assertJsonPath('data.totals.absent', 1)
            ->assertJsonPath('data.by_subject.0.attendance_rate', 0)
            ->assertJsonPath('data.events.0.label', 'Ausente');
        $this->assertContains('attendance.absent', array_column($this->getJson("/api/v1/students/{$student->id}/timeline")->assertOk()->json('data'), 'event'));

        // Otro estudiante no ve la asistencia ajena.
        $otherStudent = StudentSubjectEnrollment::with('enrollment.student')->find($this->students[1]->id)->enrollment->student;
        $this->getJson("/api/v1/students/{$otherStudent->id}/attendance")->assertForbidden();
    }

    public function test_coordination_overview_shows_taken_and_pending_classes(): void
    {
        $session = $this->openSession();
        $this->putJson("/api/v1/class-sessions/{$session->id}/attendance", ['records' => [['sse_id' => $this->students[2]->id, 'status' => 'absent']]])->assertOk();

        $this->asTeacher();
        $this->getJson('/api/v1/attendance/overview')->assertForbidden();

        $this->actingAsRole(RoleName::AcademicCoordinator);
        $this->getJson('/api/v1/attendance/overview')->assertOk()
            ->assertJsonPath('data.totals.classes', 2)
            ->assertJsonPath('data.totals.taken', 1)
            ->assertJsonPath('data.totals.absent', 1)
            ->assertJsonPath('data.classes.0.attendance_taken', true)
            ->assertJsonPath('data.classes.1.attendance_taken', false);
    }
}
