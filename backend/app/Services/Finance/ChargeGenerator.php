<?php

namespace App\Services\Finance;

use App\Models\AcademicPeriod;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\FeeSchedule;
use App\Models\FeeSubscription;
use App\Models\StudentBenefit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Genera las cuotas de cada estudiante a partir de las tarifas del año. Es idempotente: una cuota por
 * (estudiante, tarifa, número de cuota). Quien se matricula a mitad de año no paga las cuotas ya vencidas.
 */
class ChargeGenerator
{
    /** @return int cuotas creadas */
    public function forEnrollment(Enrollment $e, ?int $userId = null): int
    {
        if ($e->status !== 'enrolled') {
            return 0;
        }
        $e->loadMissing('group');
        $schedules = $this->schedulesFor($e->academic_period_id, $e->group->academic_level_id);
        if ($schedules->isEmpty()) {
            return 0;
        }
        $subs = FeeSubscription::where('student_id', $e->student_id)->where('academic_period_id', $e->academic_period_id)->pluck('fee_concept_id')->all();
        $benefits = StudentBenefit::where('student_id', $e->student_id)->where('academic_period_id', $e->academic_period_id)->get();
        $from = Carbon::parse($e->enrolled_at ?? now())->startOfMonth();
        $year = AcademicPeriod::whereKey($e->academic_period_id)->value('name');
        $created = 0;
        foreach ($schedules as $s) {
            if ($s->concept->is_optional && ! in_array($s->fee_concept_id, $subs, true)) {
                continue;
            }
            for ($i = 1; $i <= $s->installments; $i++) {
                $due = $s->first_due_on->copy()->addMonthsNoOverflow($i - 1);
                if ($s->concept->kind !== 'enrollment' && $due->lt($from)) {
                    continue; // matrícula tardía: no se cobran meses ya vencidos
                }
                $charge = Charge::firstOrCreate(
                    ['student_id' => $e->student_id, 'fee_schedule_id' => $s->id, 'installment' => $i],
                    [
                        'institution_id' => $s->institution_id, 'academic_period_id' => $s->academic_period_id, 'fee_concept_id' => $s->fee_concept_id,
                        'description' => $this->describe($s, $i, $due, (string) $year), 'amount' => $s->amount,
                        'discount' => $this->discount($benefits, $s->fee_concept_id, $s->amount), 'due_on' => $due->toDateString(), 'created_by' => $userId,
                    ],
                );
                $created += $charge->wasRecentlyCreated ? 1 : 0;
            }
        }

        return $created;
    }

    /** @return array{students: int, created: int} */
    public function forPeriod(int $inst, int $periodId, ?int $userId = null): array
    {
        $created = 0;
        $students = 0;
        Enrollment::with('group')->where('institution_id', $inst)->where('academic_period_id', $periodId)->where('status', 'enrolled')
            ->chunkById(200, function ($rows) use (&$created, &$students, $userId) {
                foreach ($rows as $e) {
                    $students++;
                    $created += $this->forEnrollment($e, $userId);
                }
            });

        return ['students' => $students, 'created' => $created];
    }

    /** Aplica a las cuotas aún no pagadas un cambio de tarifa o de beneficios del estudiante. */
    public function refreshUnpaid(int $studentId, int $periodId): int
    {
        $benefits = StudentBenefit::where('student_id', $studentId)->where('academic_period_id', $periodId)->get();
        $n = 0;
        Charge::with('schedule')->where('student_id', $studentId)->where('academic_period_id', $periodId)->where('status', 'pending')->where('paid', 0)
            ->whereNotNull('fee_schedule_id')->get()->each(function (Charge $c) use ($benefits, &$n) {
                $amount = $c->schedule?->amount ?? $c->amount;
                $discount = $this->discount($benefits, $c->fee_concept_id, $amount);
                if ($amount !== $c->amount || $discount !== $c->discount) {
                    $c->update(['amount' => $amount, 'discount' => $discount]);
                    $n++;
                }
            });

        return $n;
    }

    /** Tarifas del grado: la específica del grado reemplaza a la general del mismo concepto. */
    private function schedulesFor(int $periodId, ?int $levelId): Collection
    {
        return FeeSchedule::with('concept')->where('academic_period_id', $periodId)
            ->where(fn ($q) => $q->whereNull('academic_level_id')->orWhere('academic_level_id', $levelId))
            ->whereHas('concept', fn ($q) => $q->where('is_active', true))->get()
            ->sortByDesc(fn ($s) => $s->academic_level_id !== null)->unique('fee_concept_id')->values();
    }

    private function discount(Collection $benefits, ?int $conceptId, int $amount): int
    {
        $total = $benefits->filter(fn ($b) => $b->fee_concept_id === null || $b->fee_concept_id === $conceptId)->sum(fn ($b) => $b->discountOn($amount));

        return (int) min($amount, $total);
    }

    private function describe(FeeSchedule $s, int $i, Carbon $due, string $year): string
    {
        if ($s->installments === 1) {
            return $s->concept->name.' '.Str::lower(str_replace('Año lectivo ', '', $year));
        }

        return $s->concept->name.' '.$due->locale('es')->translatedFormat('F Y');
    }
}
