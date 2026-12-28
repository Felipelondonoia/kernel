<?php

namespace App\Services\Finance;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicPeriod;
use App\Models\Charge;
use App\Models\FeeConcept;
use App\Models\FeeSchedule;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Conceptos de cobro y tarifas por año y grado. */
class FinanceConfigService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function concepts(int $inst): array
    {
        return FeeConcept::where('institution_id', $inst)->orderBy('sort')->orderBy('id')->get()
            ->map(fn (FeeConcept $c) => [...$c->only(['id', 'code', 'name', 'kind', 'is_optional', 'late_fee', 'is_active']), 'kind_label' => FeeConcept::KINDS[$c->kind]])->values()->all();
    }

    /** @param list<array{id?: ?int, name: string, kind: string, is_optional: bool, late_fee: bool, is_active: bool}> $items */
    public function saveConcepts(User $user, array $items): array
    {
        $inst = $user->institution_id;
        DB::transaction(function () use ($inst, $items) {
            foreach ($items as $i => $item) {
                $data = ['name' => trim($item['name']), 'kind' => $item['kind'], 'is_optional' => (bool) $item['is_optional'], 'late_fee' => (bool) $item['late_fee'],
                    'is_active' => (bool) $item['is_active'], 'sort' => $i];
                if (! empty($item['id'])) {
                    FeeConcept::where('institution_id', $inst)->findOrFail($item['id'])->update($data);
                } else {
                    $code = Str::upper(Str::limit(Str::slug($item['name'], ''), 20, ''));
                    while (FeeConcept::where('institution_id', $inst)->where('code', $code)->exists()) {
                        $code = Str::limit($code, 16, '').random_int(10, 99);
                    }
                    FeeConcept::create([...$data, 'institution_id' => $inst, 'code' => $code]);
                }
            }
        });
        $this->audit->log('finance.concepts_saved', null, [], ['count' => count($items)]);

        return $this->concepts($inst);
    }

    public function schedules(int $inst, int $periodId): array
    {
        return FeeSchedule::with(['concept:id,name,kind', 'level:id,name,sequence'])->where('institution_id', $inst)->where('academic_period_id', $periodId)->get()
            ->sortBy(fn ($s) => [$s->concept?->id, $s->level?->sequence ?? 0])->map(fn (FeeSchedule $s) => [
                'id' => $s->id, 'fee_concept_id' => $s->fee_concept_id, 'concept' => $s->concept->name, 'academic_level_id' => $s->academic_level_id,
                'level' => $s->level?->name, 'amount' => $s->amount, 'installments' => $s->installments, 'first_due_on' => $s->first_due_on->toDateString(),
                'charges' => Charge::where('fee_schedule_id', $s->id)->count(),
            ])->values()->all();
    }

    /**
     * Guarda las tarifas del año. Las cuotas ya generadas y sin pagos toman el valor nuevo;
     * no se puede quitar una tarifa que ya generó cuotas ni cambiar su número de cuotas.
     *
     * @param  list<array{id?: ?int, fee_concept_id: int, academic_level_id: ?int, amount: int, installments: int, first_due_on: string}>  $items
     */
    public function saveSchedules(User $user, int $periodId, array $items): array
    {
        $inst = $user->institution_id;
        AcademicPeriod::where('institution_id', $inst)->findOrFail($periodId);
        DB::transaction(function () use ($inst, $periodId, $items) {
            $keep = [];
            foreach ($items as $item) {
                FeeConcept::where('institution_id', $inst)->findOrFail($item['fee_concept_id']);
                $data = ['fee_concept_id' => $item['fee_concept_id'], 'academic_level_id' => $item['academic_level_id'] ?: null, 'amount' => $item['amount'],
                    'installments' => $item['installments'], 'first_due_on' => $item['first_due_on']];
                if (! empty($item['id'])) {
                    $s = FeeSchedule::where('institution_id', $inst)->where('academic_period_id', $periodId)->findOrFail($item['id']);
                    if ($s->installments !== (int) $item['installments'] && Charge::where('fee_schedule_id', $s->id)->exists()) {
                        throw new BusinessRuleException("La tarifa de {$s->concept->name} ya generó cuotas: no se puede cambiar el número de cuotas.", 'schedule_in_use');
                    }
                    $s->update($data);
                    Charge::where('fee_schedule_id', $s->id)->where('status', 'pending')->where('paid', 0)->get()
                        ->groupBy('student_id')->each(fn ($cs, $sid) => app(ChargeGenerator::class)->refreshUnpaid((int) $sid, $periodId));
                } else {
                    $s = FeeSchedule::create([...$data, 'institution_id' => $inst, 'academic_period_id' => $periodId]);
                }
                $keep[] = $s->id;
            }
            $gone = FeeSchedule::where('academic_period_id', $periodId)->where('institution_id', $inst)->whereNotIn('id', $keep)->get();
            foreach ($gone as $s) {
                if (Charge::where('fee_schedule_id', $s->id)->where('status', '!=', 'void')->exists()) {
                    throw new BusinessRuleException("La tarifa de {$s->concept->name} ya generó cuotas: anúlelas antes de quitarla.", 'schedule_in_use');
                }
                $s->delete();
            }
        });
        $this->audit->log('finance.schedules_saved', null, [], ['academic_period_id' => $periodId, 'count' => count($items)]);

        return $this->schedules($inst, $periodId);
    }
}
