<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Campus;
use App\Models\Classroom;
use App\Models\LoanItem;
use App\Models\User;
use App\Services\Resources\LoanService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/** Datos ficticios de inventario y reservas, relativos a la fecha en que se cargan. */
class DemoLoansSeeder extends Seeder
{
    /** [placa, nombre, tipo, sede, serie] */
    private const ITEMS = [
        ['VB-01', 'Video beam Epson PowerLite', 'video_beam', 'PRINCIPAL', 'X5JK001'], ['VB-02', 'Video beam Epson PowerLite', 'video_beam', 'PRINCIPAL', 'X5JK002'],
        ['VB-03', 'Video beam BenQ MS560', 'video_beam', 'PRINCIPAL', 'BQ56003'], ['VB-04', 'Video beam BenQ MS560', 'video_beam', 'NORTE', 'BQ56004'],
        ['PC-01', 'Portátil Lenovo IdeaPad', 'laptop', 'PRINCIPAL', null], ['PC-02', 'Portátil Lenovo IdeaPad', 'laptop', 'PRINCIPAL', null],
        ['PC-03', 'Portátil Lenovo IdeaPad', 'laptop', 'PRINCIPAL', null], ['PC-04', 'Portátil Lenovo IdeaPad', 'laptop', 'PRINCIPAL', null],
        ['PC-05', 'Portátil HP 240', 'laptop', 'PRINCIPAL', null], ['PC-06', 'Portátil HP 240', 'laptop', 'PRINCIPAL', null],
        ['TB-01', 'Tableta Samsung Galaxy Tab A', 'tablet', 'NORTE', null], ['TB-02', 'Tableta Samsung Galaxy Tab A', 'tablet', 'NORTE', null],
        ['TB-03', 'Tableta Samsung Galaxy Tab A', 'tablet', 'NORTE', null],
        ['PAR-01', 'Parlante portátil JBL', 'speaker', 'PRINCIPAL', null], ['CAM-01', 'Cámara de documentos', 'camera', 'PRINCIPAL', null],
        ['KIT-01', 'Carro de 20 portátiles', 'kit', 'PRINCIPAL', null],
    ];

    public function run(): void
    {
        $users = User::whereIn('email', ['docente@sige.test', 'docente.1@sige.test', 'docente.2@sige.test', 'docente.5@sige.test', 'docente.6@sige.test', 'administrativo@sige.test'])->get()->keyBy('email');
        $staff = $users['administrativo@sige.test'];
        $inst = $staff->institution_id;
        $campus = Campus::where('institution_id', $inst)->pluck('id', 'code');
        $item = [];
        foreach (self::ITEMS as [$code, $name, $cat, $camp, $serial]) {
            $item[$code] = LoanItem::create(['institution_id' => $inst, 'campus_id' => $campus[$camp] ?? null, 'code' => $code, 'name' => $name, 'category' => $cat, 'serial' => $serial,
                'description' => $cat === 'video_beam' ? 'Incluye control, cable HDMI y maletín.' : null, 'status' => 'available'])->id;
        }
        LoanItem::whereKey($item['PC-06'])->update(['status' => 'maintenance', 'status_note' => 'Pantalla con rayas; en revisión técnica.']);
        // Auditorio de la sede principal (espacio reservable).
        Classroom::firstOrCreate(['institution_id' => $inst, 'code' => 'AUD'], ['campus_id' => $campus['PRINCIPAL'], 'name' => 'Auditorio', 'classroom_type' => 'auditorium', 'capacity' => 180, 'is_active' => true]);
        $room = Classroom::where('institution_id', $inst)->pluck('id', 'code');

        $today = LoanService::now()->startOfDay();
        $school = function (int $offset) use ($today): string {
            $d = $today->copy();
            $step = $offset >= 0 ? 1 : -1;
            for ($n = 0; $n < abs($offset);) {
                $d->addDays($step);
                if (! $d->isSunday()) {
                    $n++;
                }
            }

            return $d->toDateString();
        };
        $book = function (string $email, string $date, string $start, string $end, ?string $roomCode, array $codes, ?string $purpose, array $extra = []) use ($users, $inst, $room, $item, $staff): Booking {
            $u = $users[$email];
            $b = Booking::create(['institution_id' => $inst, 'requested_by' => $u->id, 'created_by' => $u->id, 'classroom_id' => $roomCode ? $room[$roomCode] : null,
                'date' => $date, 'start_time' => $start, 'end_time' => $end, 'purpose' => $purpose, 'status' => 'reserved', ...$extra]);
            $b->items()->sync(array_map(fn ($c) => $item[$c], $codes));
            if (in_array($b->status, ['delivered', 'returned'], true)) {
                $b->forceFill(['delivered_by' => $staff->id, 'returned_by' => $b->status === 'returned' ? $staff->id : null])->save();
            }

            return $b;
        };
        $at = fn (string $date, string $time) => Carbon::parse("{$date} {$time}", Booking::TZ)->utc();

        // Historial: devueltos (uno con novedad) y una cancelación.
        foreach ([[-6, 'docente@sige.test', ['VB-01']], [-5, 'docente.1@sige.test', ['PC-01', 'PC-02', 'PC-03', 'PC-04']], [-4, 'docente.6@sige.test', ['VB-03', 'PAR-01']], [-3, 'docente@sige.test', ['VB-02']]] as [$o, $who, $codes]) {
            $d = $school($o);
            $book($who, $d, '07:25', '09:15', null, $codes, null, ['status' => 'returned', 'delivered_at' => $at($d, '07:20'), 'returned_at' => $at($d, '09:20'), 'return_condition' => 'ok']);
        }
        $d = $school(-2);
        $book('docente.5@sige.test', $d, '09:45', '11:35', null, ['CAM-01'], 'Observación de muestras', ['status' => 'returned', 'delivered_at' => $at($d, '09:40'), 'returned_at' => $at($d, '11:40'),
            'return_condition' => 'issue', 'return_notes' => 'La cámara no enciende; se envió a revisión.']);
        LoanItem::whereKey($item['CAM-01'])->update(['status' => 'maintenance', 'status_note' => 'Novedad en devolución: la cámara no enciende.']);
        $book('docente.2@sige.test', $school(-2), '12:45', '14:35', 'SIS1', [], 'Práctica de hoja de cálculo', ['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $users['docente.2@sige.test']->id]);

        // Vencido: se entregó ayer y no se ha devuelto.
        $d = $school(-1);
        $book('docente.6@sige.test', $d, '09:45', '10:40', null, ['VB-03'], 'Exposiciones de 901', ['status' => 'delivered', 'delivered_at' => $at($d, '09:40')]);

        // Hoy: una entrega pendiente y una reserva de sala.
        $now = $today->toDateString();
        $book('docente@sige.test', $now, '15:50', '17:40', null, ['VB-01'], 'Presentación de proyectos');
        $book('docente.1@sige.test', $now, '18:35', '19:30', 'SIS1', ['PC-01', 'PC-02'], 'Refuerzo de matemáticas');

        // Próximos días.
        $book('docente@sige.test', $school(1), '07:25', '09:15', 'AUD', ['VB-02', 'PAR-01'], 'Foro de argumentación de 901');
        $book('docente.2@sige.test', $school(1), '09:45', '11:35', 'SIS1', [], 'Práctica de funciones con GeoGebra');
        $book('docente.5@sige.test', $school(2), '07:25', '08:20', 'LAB1', ['TB-01', 'TB-02', 'TB-03'], 'Laboratorio de la célula');
        $book('docente.1@sige.test', $school(3), '12:45', '14:35', null, ['KIT-01'], 'Prueba en línea de 701');
    }
}
