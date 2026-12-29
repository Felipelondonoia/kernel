<?php

namespace App\Services\Admissions;

use App\Models\AcademicGroup;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\Applicant;
use App\Models\Enrollment;
use App\Models\InstitutionSetting;
use App\Models\Renewal;
use Illuminate\Support\Collection;

/**
 * Año que se cursa (origen) y año al que se matricula (destino), cupos por grado y la configuración de inscripciones.
 * El año destino se deja en «planeación» durante la matrícula para que el resto de la plataforma siga en el año en curso.
 */
class AdmissionContext
{
    public const SETTINGS_KEY = 'admissions';

    public function source(int $inst): ?AcademicPeriod
    {
        return AcademicPeriod::currentFor($inst);
    }

    public function target(int $inst): ?AcademicPeriod
    {
        $source = $this->source($inst);

        return AcademicPeriod::where('institution_id', $inst)->where('status', '!=', 'closed')
            ->when($source, fn ($q) => $q->where('starts_on', '>', $source->starts_on))
            ->orderBy('starts_on')->first();
    }

    /**
     * open: se reciben inscripciones; access: «invitation» (solo con el enlace que envía secretaría) u «open» (enlace público);
     * payment_instructions: cómo pagar la matrícula (cuenta, referencia), que la familia ve al ser admitido.
     *
     * @return array{open: bool, message: ?string, access: string, payment_instructions: ?string}
     */
    public function settings(int $inst): array
    {
        $v = InstitutionSetting::where('institution_id', $inst)->where('key', self::SETTINGS_KEY)->value('value') ?? [];

        return ['open' => (bool) ($v['open'] ?? false), 'message' => $v['message'] ?? null,
            'access' => ($v['access'] ?? 'invitation') === 'open' ? 'open' : 'invitation', 'payment_instructions' => $v['payment_instructions'] ?? null];
    }

    public function saveSettings(int $inst, array $data, int $userId): array
    {
        $current = $this->settings($inst);
        InstitutionSetting::updateOrCreate(['institution_id' => $inst, 'key' => self::SETTINGS_KEY], [
            'value' => ['open' => (bool) $data['open'], 'message' => $data['message'] ?? null, 'access' => $data['access'] ?? $current['access'],
                'payment_instructions' => array_key_exists('payment_instructions', $data) ? $data['payment_instructions'] : $current['payment_instructions']],
            'description' => 'Inscripciones en línea de aspirantes', 'updated_by' => $userId,
        ]);

        return $this->settings($inst);
    }

    /** Grado siguiente del mismo programa, o null si es el último (se gradúa). */
    public function nextLevel(AcademicLevel $level): ?AcademicLevel
    {
        return AcademicLevel::where('program_id', $level->program_id)->where('is_active', true)->where('sequence', '>', $level->sequence)->orderBy('sequence')->first();
    }

    /**
     * Cupos por grado en el año destino: capacidad de sus grupos menos los antiguos que renuevan (mientras la familia
     * no diga que no continúa), los aspirantes admitidos y otras matrículas hechas a mano.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function seats(int $inst, AcademicPeriod $target): Collection
    {
        $groups = AcademicGroup::where('academic_period_id', $target->id)->where('is_active', true)->get()->groupBy('academic_level_id');
        $renewals = Renewal::where('academic_period_id', $target->id)->whereNotNull('proposed_level_id')->get()->groupBy('proposed_level_id');
        $applicants = Applicant::where('academic_period_id', $target->id)->get()->groupBy('academic_level_id');
        $enrolled = Enrollment::where('enrollments.academic_period_id', $target->id)->where('enrollments.status', 'enrolled')
            ->join('academic_groups', 'academic_groups.id', '=', 'enrollments.academic_group_id')
            ->selectRaw('academic_groups.academic_level_id as level_id, count(*) as n')->groupBy('academic_groups.academic_level_id')->pluck('n', 'level_id');

        return AcademicLevel::whereHas('program', fn ($q) => $q->where('institution_id', $inst))->where('is_active', true)->orderBy('sequence')->get()
            ->map(function (AcademicLevel $l) use ($groups, $renewals, $applicants, $enrolled) {
                $r = $renewals->get($l->id, collect());
                $a = $applicants->get($l->id, collect());
                $capacity = (int) $groups->get($l->id, collect())->sum('capacity');
                $renewing = $r->whereIn('status', ['pending', 'confirmed', 'enrolled'])->count();
                $admitted = $a->whereIn('status', ['admitted', 'enrolled'])->count();
                $other = max(0, (int) ($enrolled[$l->id] ?? 0) - $r->where('status', 'enrolled')->count() - $a->where('status', 'enrolled')->count());

                return [
                    'level_id' => $l->id, 'level' => $l->name, 'groups' => $groups->get($l->id, collect())->count(), 'capacity' => $capacity,
                    'renewals' => ['pending' => $r->where('status', 'pending')->count(), 'confirmed' => $r->where('status', 'confirmed')->count(), 'enrolled' => $r->where('status', 'enrolled')->count()],
                    'applicants' => ['open' => $a->whereIn('status', Applicant::OPEN)->where('status', '!=', 'waitlisted')->count(), 'admitted' => $a->where('status', 'admitted')->count(),
                        'waitlisted' => $a->where('status', 'waitlisted')->count(), 'enrolled' => $a->where('status', 'enrolled')->count()],
                    'other_enrolled' => $other,
                    'free' => $capacity - $renewing - $admitted - $other,
                ];
            })->values();
    }

    public function freeSeats(int $inst, AcademicPeriod $target, int $levelId): int
    {
        return (int) ($this->seats($inst, $target)->firstWhere('level_id', $levelId)['free'] ?? 0);
    }
}
