<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RoleName;
use App\Models\Booking;
use App\Models\Classroom;
use App\Models\LoanItem;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Resources\LoanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAcademicStructure;
use Tests\TestCase;

class LoansTest extends TestCase
{
    use BuildsAcademicStructure, RefreshDatabase;

    private User $teacher;

    private User $teacher2;

    private User $staff;

    private Classroom $lab;

    private SubjectOffering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-10-13 07:00', 'America/Bogota')); // martes
        $this->seedAcademicStructure();
        $group = $this->makeGroup('601');
        $this->offering = $this->makeOffering($group, 'TEC', 2);
        $t = $this->makeTeacher(['TEC']);
        $this->assignDirectly($this->offering, $t);
        $this->lab = $this->makeClassroom('SIS1');
        $this->lab->update(['classroom_type' => 'computer_lab', 'name' => 'Sala de sistemas']);
        $this->scheduleDirectly($this->offering, 3, '08:20', '09:15', $this->lab); // miércoles
        $this->teacher = $this->makeUser(RoleName::Teacher, ['person_id' => $t->person_id]);
        $this->teacher2 = $this->makeUser(RoleName::Teacher, ['person_id' => $this->makeTeacher(['MAT'])->person_id]);
        $this->staff = $this->makeUser(RoleName::AdministrativeStaff);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function items(): array
    {
        Sanctum::actingAs($this->staff);
        $vb = $this->postJson('/api/v1/loans/items', ['code' => 'vb-01', 'name' => 'Video beam Epson', 'category' => 'video_beam'])->assertCreated()->json('data');
        $this->postJson('/api/v1/loans/items', ['code' => 'VB-01', 'name' => 'Otro', 'category' => 'video_beam'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $pc = $this->postJson('/api/v1/loans/items', ['code' => 'PC-01', 'name' => 'Portátil Lenovo', 'category' => 'laptop'])->assertCreated()->json('data');
        $this->assertSame('VB-01', $vb['code']);

        return [$vb['id'], $pc['id']];
    }

    public function test_booking_rooms_and_equipment_without_conflicts(): void
    {
        [$vb, $pc] = $this->items();
        Sanctum::actingAs($this->teacher);
        $base = ['date' => '2026-10-14', 'start_time' => '09:45', 'end_time' => '10:40'];

        // Validaciones de franja.
        $this->postJson('/api/v1/loans/bookings', [...$base, 'item_ids' => []])->assertUnprocessable()->assertJsonValidationErrors('item_ids');
        $this->postJson('/api/v1/loans/bookings', [...$base, 'date' => '2026-10-12', 'item_ids' => [$vb]])->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->postJson('/api/v1/loans/bookings', [...$base, 'date' => '2026-10-18', 'item_ids' => [$vb]])->assertUnprocessable()->assertJsonValidationErrors('date'); // domingo
        $this->postJson('/api/v1/loans/bookings', [...$base, 'date' => '2027-01-20', 'item_ids' => [$vb]])->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->postJson('/api/v1/loans/bookings', [...$base, 'end_time' => '09:00', 'item_ids' => [$vb]])->assertUnprocessable()->assertJsonValidationErrors('end_time');

        // La sala tiene clase a las 8:20 los miércoles.
        $this->postJson('/api/v1/loans/bookings', [...$base, 'start_time' => '08:30', 'classroom_id' => $this->lab->id])
            ->assertUnprocessable()->assertJsonPath('code', 'booking_conflict')->assertJsonPath('message', fn ($m) => str_contains($m, 'tiene clase de'));
        $aula = $this->makeClassroom('A1');
        $this->postJson('/api/v1/loans/bookings', [...$base, 'classroom_id' => $aula->id])->assertUnprocessable()->assertJsonValidationErrors('classroom_id');

        $b1 = $this->postJson('/api/v1/loans/bookings', [...$base, 'classroom_id' => $this->lab->id, 'item_ids' => [$vb], 'subject_offering_id' => $this->offering->id, 'purpose' => 'Taller de ofimática'])
            ->assertCreated()->assertJsonPath('data.room.name', 'Sala de sistemas')->json('data');

        // Otro docente: la sala y el video beam están ocupados; el portátil no.
        Sanctum::actingAs($this->teacher2);
        $this->postJson('/api/v1/loans/bookings', [...$base, 'start_time' => '10:00', 'end_time' => '11:00', 'item_ids' => [$vb, $pc]])
            ->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'VB-01') && ! str_contains($m, 'PC-01'));
        $av = $this->getJson('/api/v1/loans/availability?date=2026-10-14&start_time=10:00&end_time=11:00')->assertOk()->json('data');
        $this->assertStringContainsString('Reservada por', collect($av['rooms'])->firstWhere('id', $this->lab->id)['busy']);
        $this->assertNull(collect($av['items'])->firstWhere('id', $pc)['busy']);
        $this->postJson('/api/v1/loans/bookings', [...$base, 'start_time' => '10:40', 'end_time' => '11:35', 'item_ids' => [$vb]])->assertCreated(); // justo después
        $this->postJson("/api/v1/loans/bookings/{$b1['id']}/cancel")->assertForbidden();

        // Agenda del día: reservas y clase del horario en la sala.
        $agenda = $this->getJson('/api/v1/loans/agenda?date=2026-10-14')->assertOk()->json('data');
        $this->assertCount(2, $agenda['bookings']);
        $this->assertSame('08:20', $agenda['classes'][0]['start']);

        // El docente cancela su reserva y libera la franja.
        Sanctum::actingAs($this->teacher);
        $this->assertCount(1, $this->getJson('/api/v1/loans/mine')->json('data.upcoming'));
        $this->postJson("/api/v1/loans/bookings/{$b1['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson('/api/v1/loans/bookings', [...$base, 'classroom_id' => $this->lab->id])->assertCreated();

        // Equipo en mantenimiento: no se reserva.
        Sanctum::actingAs($this->staff);
        $this->putJson("/api/v1/loans/items/{$pc}", ['code' => 'PC-01', 'name' => 'Portátil Lenovo', 'category' => 'laptop', 'status' => 'maintenance', 'status_note' => 'Teclado dañado'])->assertOk();
        Sanctum::actingAs($this->teacher);
        $this->postJson('/api/v1/loans/bookings', [...$base, 'item_ids' => [$pc]])->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'mantenimiento'));
    }

    public function test_delivery_return_and_overdue(): void
    {
        [$vb, $pc] = $this->items();
        Sanctum::actingAs($this->teacher);
        $today = $this->postJson('/api/v1/loans/bookings', ['date' => '2026-10-13', 'start_time' => '09:45', 'end_time' => '10:40', 'item_ids' => [$vb, $pc]])->assertCreated()->json('data');
        $tomorrow = $this->postJson('/api/v1/loans/bookings', ['date' => '2026-10-14', 'start_time' => '07:00', 'end_time' => '08:00', 'item_ids' => [$vb]])->assertCreated()->json('data');
        $this->postJson("/api/v1/loans/bookings/{$today['id']}/deliver")->assertForbidden();
        $this->getJson('/api/v1/loans/desk')->assertForbidden();
        $this->getJson('/api/v1/loans/items')->assertForbidden();

        Sanctum::actingAs($this->staff);
        $desk = $this->getJson('/api/v1/loans/desk')->assertOk()->json('data');
        $this->assertSame([$today['id']], array_column($desk['to_deliver'], 'id'));
        $this->postJson("/api/v1/loans/bookings/{$tomorrow['id']}/deliver")->assertUnprocessable()->assertJsonPath('code', 'wrong_day');
        $this->postJson("/api/v1/loans/bookings/{$today['id']}/deliver")->assertOk()->assertJsonPath('data.status', 'delivered');
        $this->assertSame($this->teacher->name, collect($this->getJson('/api/v1/loans/items')->json('data'))->firstWhere('id', $vb)['holder']['name']);

        // Pasada la hora: vencido, aviso y no se puede entregar a otro.
        Carbon::setTestNow(Carbon::parse('2026-10-14 07:00', 'America/Bogota'));
        $this->assertSame([$today['id']], array_column($this->getJson('/api/v1/loans/desk')->json('data.overdue'), 'id'));
        $this->assertSame(1, app(LoanService::class)->remindOverdue($this->institution->id));
        $this->assertTrue(UserNotification::where('user_id', $this->teacher->id)->where('title', 'Tiene equipos por devolver')->exists());
        $this->postJson("/api/v1/loans/bookings/{$tomorrow['id']}/deliver")->assertUnprocessable()->assertJsonPath('code', 'still_out');

        // Devolución con novedad: requiere descripción; el portátil pasa a mantenimiento.
        $this->postJson("/api/v1/loans/bookings/{$today['id']}/receive", ['condition' => 'issue'])->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->postJson("/api/v1/loans/bookings/{$today['id']}/receive", ['condition' => 'issue', 'notes' => 'El portátil llegó sin cargador.', 'maintenance_item_ids' => [$pc]])
            ->assertOk()->assertJsonPath('data.status', 'returned');
        $this->assertSame('maintenance', LoanItem::find($pc)->status);
        $this->assertSame('available', LoanItem::find($vb)->status);
        $this->assertTrue(UserNotification::where('user_id', $this->teacher->id)->where('title', 'Novedad en la devolución')->exists());
        $this->postJson("/api/v1/loans/bookings/{$tomorrow['id']}/deliver")->assertOk();

        // Cancelación por administración: exige motivo y avisa.
        Carbon::setTestNow(Carbon::parse('2026-10-14 06:00', 'America/Bogota'));
        Sanctum::actingAs($this->teacher2);
        $other = $this->postJson('/api/v1/loans/bookings', ['date' => '2026-10-15', 'start_time' => '07:00', 'end_time' => '08:00', 'classroom_id' => $this->lab->id])->assertCreated()->json('data');
        Sanctum::actingAs($this->staff);
        $this->postJson("/api/v1/loans/bookings/{$other['id']}/cancel")->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson("/api/v1/loans/bookings/{$other['id']}/cancel", ['reason' => 'Mantenimiento eléctrico de la sala'])->assertOk();
        $this->assertTrue(UserNotification::where('user_id', $this->teacher2->id)->where('title', 'Se canceló su reserva')->exists());

        // Reservar a nombre de un docente.
        $this->postJson('/api/v1/loans/bookings', ['date' => '2026-10-16', 'start_time' => '07:00', 'end_time' => '08:00', 'classroom_id' => $this->lab->id, 'requested_by' => $this->teacher2->id])
            ->assertCreated()->assertJsonPath('data.requester.id', $this->teacher2->id);
        $this->assertSame(1, Booking::where('requested_by', $this->teacher2->id)->where('status', 'reserved')->count());
    }

    public function test_access_by_role(): void
    {
        Sanctum::actingAs($this->teacher);
        $this->postJson('/api/v1/loans/bookings', ['date' => '2026-10-14', 'start_time' => '07:00', 'end_time' => '08:00', 'classroom_id' => $this->lab->id, 'requested_by' => $this->teacher2->id])->assertForbidden();
        $this->postJson('/api/v1/loans/items', ['code' => 'X1', 'name' => 'Equipo', 'category' => 'other'])->assertForbidden();
        Sanctum::actingAs($this->makeUser(RoleName::Student));
        $this->getJson('/api/v1/loans/options')->assertForbidden();
        Sanctum::actingAs($this->makeUser(RoleName::Guardian));
        $this->getJson('/api/v1/loans/mine')->assertForbidden();
        Sanctum::actingAs($this->makeUser(RoleName::AcademicCoordinator));
        $this->getJson('/api/v1/loans/options')->assertOk()->assertJsonPath('data.can.manage', true);
        Sanctum::actingAs($this->makeUser(RoleName::AcademicSecretary));
        $this->getJson('/api/v1/loans/options')->assertOk()->assertJsonPath('data.can.manage', false);
    }
}
