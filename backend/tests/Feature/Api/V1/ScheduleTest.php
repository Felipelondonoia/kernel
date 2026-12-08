<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\Schedule;
use App\Models\TeacherAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAcademicStructure();
    }

    private function slot(int $offeringId, array $overrides = []): array
    {
        return ['subject_offering_id' => $offeringId, 'weekday' => 1, 'start_time' => '07:25', 'end_time' => '08:20', ...$overrides];
    }

    private function conflictTypes($response): array
    {
        return collect($response->json('conflicts'))->pluck('type')->sort()->values()->all();
    }

    public function test_coordinator_schedules_a_class_within_period_and_it_is_audited(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');
        $room = $this->makeClassroom();

        $this->postJson('/api/v1/schedules', $this->slot($offering->id, ['classroom_id' => $room->id]))
            ->assertCreated()
            ->assertJsonPath('data.start_time', '07:25')
            ->assertJsonPath('data.minutes', 55)
            ->assertJsonPath('data.classroom.code', 'A1')
            ->assertJsonPath('data.valid_from', $this->period->starts_on->toDateString())
            ->assertJsonPath('data.is_override', false);

        $this->assertTrue(AuditLog::where('event', 'schedule.created')->exists());
    }

    public function test_group_cannot_have_two_classes_at_the_same_time(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $group = $this->makeGroup();
        $this->scheduleDirectly($this->makeOffering($group, 'MAT'), 1, '07:00', '08:00');
        $lang = $this->makeOffering($group, 'LEN');

        $response = $this->postJson('/api/v1/schedules', $this->slot($lang->id))->assertStatus(409)->assertJsonPath('code', 'schedule_conflict');
        $this->assertSame(['group'], $this->conflictTypes($response));
        $this->assertFalse($response->json('conflicts.0.overridable'));

        // Franja contigua (termina cuando empieza la otra): no es choque.
        $this->postJson('/api/v1/schedules', $this->slot($lang->id, ['start_time' => '08:00', 'end_time' => '08:55']))->assertCreated();
    }

    public function test_teacher_cannot_be_in_two_groups_at_once_even_with_override(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT']);
        $a = $this->makeOffering($this->makeGroup('601'), 'MAT');
        $b = $this->makeOffering($this->makeGroup('602'), 'MAT');
        $this->assignDirectly($a, $teacher);
        $this->assignDirectly($b, $teacher);
        $this->scheduleDirectly($a, 2, '07:25', '08:20');

        $response = $this->postJson('/api/v1/schedules', $this->slot($b->id, ['weekday' => 2, 'override' => true, 'override_reason' => 'Intento de excepción no permitida']))
            ->assertStatus(409);
        $this->assertSame(['teacher'], $this->conflictTypes($response));
        $this->assertStringContainsString('601', $response->json('conflicts.0.message'));
    }

    public function test_classroom_conflict_can_be_overridden_with_permission_and_reason(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $court = $this->makeClassroom('POLI', 200);
        $this->scheduleDirectly($this->makeOffering($this->makeGroup('601'), 'EFI'), 3, '07:25', '08:20', $court);
        $other = $this->makeOffering($this->makeGroup('602'), 'EFI');
        $payload = $this->slot($other->id, ['weekday' => 3, 'classroom_id' => $court->id]);

        $this->assertSame(['classroom'], $this->conflictTypes($this->postJson('/api/v1/schedules', $payload)->assertStatus(409)));
        $this->postJson('/api/v1/schedules', [...$payload, 'override' => true, 'override_reason' => 'corto'])
            ->assertStatus(422)->assertJsonPath('code', 'override_reason_required');

        $this->postJson('/api/v1/schedules', [...$payload, 'override' => true, 'override_reason' => 'El polideportivo admite dos grupos a la vez'])
            ->assertCreated()->assertJsonPath('data.is_override', true);
        $log = AuditLog::where('event', 'schedule.created')->latest('id')->first();
        $this->assertNotEmpty($log->new_values['overridden_conflicts']);
    }

    public function test_roles_without_override_permission_cannot_authorize_exceptions(): void
    {
        $room = $this->makeClassroom();
        $this->scheduleDirectly($this->makeOffering($this->makeGroup('601'), 'MAT'), 1, '07:25', '08:20', $room);
        $other = $this->makeOffering($this->makeGroup('602'), 'LEN');
        $user = $this->makeUser(RoleName::AcademicCoordinator);
        $user->revokePermissionTo('schedules.override');
        $user->syncRoles([]);
        $user->givePermissionTo(['schedules.create', 'schedules.view']);
        Sanctum::actingAs($user->refresh());

        $this->postJson('/api/v1/schedules', $this->slot($other->id, ['classroom_id' => $room->id, 'override' => true, 'override_reason' => 'Necesito el aula igual']))
            ->assertStatus(403);
    }

    public function test_teacher_availability_and_shift_are_enforced(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT']);
        TeacherAvailability::create(['teacher_id' => $teacher->id, 'weekday' => 1, 'start_time' => '06:30', 'end_time' => '09:15']);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');
        $this->assignDirectly($offering, $teacher);

        // Martes: fuera de disponibilidad. 13:00: fuera de la jornada de la mañana (06:30–12:30).
        $types = $this->conflictTypes($this->postJson('/api/v1/schedules', $this->slot($offering->id, ['weekday' => 2, 'start_time' => '13:00', 'end_time' => '13:55']))->assertStatus(409));
        $this->assertSame(['availability', 'shift'], $types);

        $this->postJson('/api/v1/schedules', $this->slot($offering->id))->assertCreated();
    }

    public function test_classroom_capacity_below_group_size_is_flagged(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT'); // cupo 35
        $small = $this->makeClassroom('S1', 20);

        $types = $this->conflictTypes($this->postJson('/api/v1/schedules', $this->slot($offering->id, ['classroom_id' => $small->id]))->assertStatus(409));
        $this->assertSame(['capacity'], $types);
    }

    public function test_validity_must_be_inside_the_academic_period(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');

        $types = $this->conflictTypes($this->postJson('/api/v1/schedules', $this->slot($offering->id, ['valid_from' => '2025-12-01', 'valid_to' => '2026-03-01']))->assertStatus(409));
        $this->assertSame(['period'], $types);
    }

    public function test_check_endpoint_reports_conflicts_without_saving(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $group = $this->makeGroup();
        $this->scheduleDirectly($this->makeOffering($group, 'MAT'), 1, '07:25', '08:20');
        $lang = $this->makeOffering($group, 'LEN');

        $this->postJson('/api/v1/schedules/check', $this->slot($lang->id))
            ->assertOk()->assertJsonPath('data.conflicts.0.type', 'group')->assertJsonPath('data.can_override', true);
        $this->assertSame(1, Schedule::count());

        // Verificar el movimiento de una clase existente: basta con schedule_id (sin subject_offering_id).
        $existing = $this->scheduleDirectly($lang, 2, '07:25', '08:20');
        $this->postJson('/api/v1/schedules/check', ['schedule_id' => $existing->id, 'weekday' => 1, 'start_time' => '07:25', 'end_time' => '08:20'])
            ->assertOk()->assertJsonPath('data.conflicts.0.type', 'group');
        $this->postJson('/api/v1/schedules/check', ['schedule_id' => $existing->id, 'weekday' => 2, 'start_time' => '07:25', 'end_time' => '08:20'])
            ->assertOk()->assertJsonCount(0, 'data.conflicts');
    }

    public function test_moving_a_class_ignores_its_own_previous_slot_and_cancel_keeps_record(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $schedule = $this->scheduleDirectly($this->makeOffering($this->makeGroup(), 'MAT'), 1, '07:25', '08:20');

        $this->putJson("/api/v1/schedules/{$schedule->id}", ['start_time' => '07:50', 'end_time' => '08:45'])
            ->assertOk()->assertJsonPath('data.start_time', '07:50');
        $this->deleteJson("/api/v1/schedules/{$schedule->id}")->assertOk();

        $this->assertSame('cancelled', $schedule->fresh()->status);
        $this->assertTrue(AuditLog::where('event', 'schedule.cancelled')->exists());
    }

    public function test_reassigning_a_teacher_checks_their_timetable(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT']);
        $busy = $this->makeOffering($this->makeGroup('601'), 'MAT');
        $this->assignDirectly($busy, $teacher);
        $this->scheduleDirectly($busy, 4, '09:45', '10:40');
        $other = $this->makeOffering($this->makeGroup('602'), 'MAT');
        $this->scheduleDirectly($other, 4, '10:00', '10:55');

        $this->putJson("/api/v1/subject-offerings/{$other->id}/teacher", ['teacher_id' => $teacher->id])
            ->assertStatus(422)->assertJsonPath('code', 'teacher_schedule_conflict');
        $candidates = $this->getJson("/api/v1/subject-offerings/{$other->id}/candidates")->json('data');
        $this->assertStringContainsString('Cruce de horario', $candidates[0]['reason']);
    }

    public function test_timetable_views_by_group_teacher_and_classroom(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $group = $this->makeGroup();
        $teacher = $this->makeTeacher(['MAT']);
        $room = $this->makeClassroom();
        $offering = $this->makeOffering($group, 'MAT', 2);
        $this->assignDirectly($offering, $teacher);
        $this->scheduleDirectly($offering, 1, '06:30', '07:25', $room);
        // Segunda asignatura (sin horario): varias ofertas activan la detección de carga diferida.
        $this->makeOffering($group, 'LEN', 4);

        $this->getJson("/api/v1/schedules?view=group&id={$group->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonCount(2, 'meta.offerings')
            ->assertJsonPath('meta.offerings.0.scheduled_hours', 0)
            ->assertJsonPath('data.0.teacher.id', $teacher->id)
            ->assertJsonPath('meta.window.start', '06:30')
            ->assertJsonPath('meta.offerings.1.scheduled_hours', 1)
            ->assertJsonPath('meta.offerings.1.weekly_hours', 2)
            ->assertJsonPath('meta.class_minutes', 55);
        $this->getJson("/api/v1/schedules?view=teacher&id={$teacher->id}")->assertOk()->assertJsonPath('data.0.group.code', '601');
        $this->getJson("/api/v1/schedules?view=classroom&id={$room->id}")->assertOk()->assertJsonPath('data.0.subject.code', 'MAT');
    }

    public function test_teacher_sees_only_own_timetable(): void
    {
        $own = $this->makeTeacher(['LEN']);
        $other = $this->makeTeacher(['MAT']);
        $group = $this->makeGroup();
        Sanctum::actingAs($this->makeUser(RoleName::Teacher, ['person_id' => $own->person_id]));

        $this->getJson("/api/v1/schedules?view=teacher&id={$own->id}")->assertOk();
        $this->getJson("/api/v1/schedules?view=teacher&id={$other->id}")->assertStatus(403);
        $this->getJson("/api/v1/schedules?view=group&id={$group->id}")->assertStatus(403);
        $this->postJson('/api/v1/schedules', $this->slot($this->makeOffering($group, 'LEN')->id))->assertStatus(403);
    }

    public function test_other_institution_offerings_and_rooms_are_rejected(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator, ['institution_id' => Institution::factory()->create()->id]);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');

        $this->postJson('/api/v1/schedules', $this->slot($offering->id))->assertStatus(422)->assertJsonValidationErrors(['subject_offering_id']);
    }

    public function test_master_view_returns_teachers_groups_periods_and_pending_hours(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $group = $this->makeGroup('601');
        $teacher = $this->makeTeacher(['MAT']);
        $math = $this->makeOffering($group, 'MAT', 3);
        $this->assignDirectly($math, $teacher);
        $this->scheduleDirectly($math, 1, '06:30', '07:25');
        $this->makeOffering($group, 'LEN', 2);

        $data = $this->getJson('/api/v1/schedules/master')->assertOk()->json('data');

        $this->assertSame('Mañana', $data['shift']['name']);
        $this->assertCount(6, $data['class_periods']);
        $this->assertSame('06:30', $data['class_periods'][0]['start_time']);
        $this->assertSame([$teacher->id], array_column($data['teachers'], 'id'));
        $this->assertSame(['601'], array_column($data['groups'], 'code'));
        $this->assertCount(1, $data['blocks']);
        $remaining = collect($data['pending'])->pluck('remaining', 'subject.code')->all();
        $this->assertSame(['MAT' => 2, 'LEN' => 2], $remaining);
        $this->assertTrue($data['can_edit']);
    }

    public function test_master_view_requires_general_schedule_permission(): void
    {
        $this->actingAsRole(RoleName::Teacher);
        $this->getJson('/api/v1/schedules/master')->assertStatus(403);
    }

    public function test_swapping_two_classes_of_a_group_exchanges_their_slots_and_is_audited(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $group = $this->makeGroup();
        $a = $this->scheduleDirectly($this->makeOffering($group, 'MAT'), 1, '06:30', '07:25');
        $b = $this->scheduleDirectly($this->makeOffering($group, 'LEN'), 3, '09:45', '10:40');

        $this->postJson('/api/v1/schedules/swap', ['first_id' => $a->id, 'second_id' => $b->id])->assertOk();

        $this->assertSame([3, '09:45:00'], [$a->fresh()->weekday, $a->fresh()->start_time]);
        $this->assertSame([1, '06:30:00'], [$b->fresh()->weekday, $b->fresh()->start_time]);
        $this->assertTrue(AuditLog::where('event', 'schedule.swapped')->exists());
    }

    public function test_swap_is_rejected_when_a_teacher_would_be_double_booked(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT']);
        $g1 = $this->makeGroup('601');
        $g2 = $this->makeGroup('602');
        // El docente dicta en 602 el miércoles 09:45. Mover su clase de 601 al miércoles 09:45 lo duplicaría.
        $busy = $this->makeOffering($g2, 'MAT');
        $this->assignDirectly($busy, $teacher);
        $this->scheduleDirectly($busy, 3, '09:45', '10:40');
        $math601 = $this->makeOffering($g1, 'MAT');
        $this->assignDirectly($math601, $teacher);
        $a = $this->scheduleDirectly($math601, 1, '06:30', '07:25');
        $b = $this->scheduleDirectly($this->makeOffering($g1, 'LEN'), 3, '09:45', '10:40');

        $response = $this->postJson('/api/v1/schedules/swap', ['first_id' => $a->id, 'second_id' => $b->id])->assertStatus(409);

        $this->assertSame('teacher', $response->json('conflicts.0.type'));
        $this->assertSame(1, $a->fresh()->weekday);
    }

    public function test_swapping_two_classes_of_the_same_teacher_is_allowed(): void
    {
        $this->actingAsRole(RoleName::AcademicCoordinator);
        $teacher = $this->makeTeacher(['MAT']);
        $o1 = $this->makeOffering($this->makeGroup('601'), 'MAT');
        $o2 = $this->makeOffering($this->makeGroup('602'), 'MAT');
        $this->assignDirectly($o1, $teacher);
        $this->assignDirectly($o2, $teacher);
        $a = $this->scheduleDirectly($o1, 1, '06:30', '07:25');
        $b = $this->scheduleDirectly($o2, 2, '07:25', '08:20');

        $this->postJson('/api/v1/schedules/swap', ['first_id' => $a->id, 'second_id' => $b->id])->assertOk();
        $this->assertSame(2, $a->fresh()->weekday);
        $this->assertSame(1, $b->fresh()->weekday);
    }

    public function test_availability_update_reports_existing_classes_outside_new_blocks(): void
    {
        $this->actingAsRole(RoleName::InstitutionAdmin);
        $teacher = $this->makeTeacher(['MAT']);
        $offering = $this->makeOffering($this->makeGroup(), 'MAT');
        $this->assignDirectly($offering, $teacher);
        $this->scheduleDirectly($offering, 5, '07:25', '08:20');

        $this->putJson("/api/v1/teachers/{$teacher->id}/availability", ['blocks' => [['weekday' => 1, 'start_time' => '06:30', 'end_time' => '12:30']]])
            ->assertOk()->assertJsonCount(1, 'data.blocks')->assertJsonCount(1, 'data.outside_availability');
        $this->putJson("/api/v1/teachers/{$teacher->id}/availability", ['blocks' => [
            ['weekday' => 1, 'start_time' => '06:30', 'end_time' => '09:00'], ['weekday' => 1, 'start_time' => '08:00', 'end_time' => '10:00'],
        ]])->assertStatus(422);
    }
}
