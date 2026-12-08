<?php

namespace App\Services\Dashboard;

use Carbon\CarbonImmutable;

/** Filtros normalizados del dashboard (se amplían con sede, programa, grupo y periodo en fases posteriores). */
final readonly class DashboardFilters
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public ?int $campusId = null,
        public ?int $academicPeriodId = null,
    ) {}

    /** @param array<string, mixed> $input */
    public static function fromArray(array $input): self
    {
        $to = isset($input['to']) ? CarbonImmutable::parse($input['to'])->endOfDay() : CarbonImmutable::now()->endOfDay();
        $from = isset($input['from']) ? CarbonImmutable::parse($input['from'])->startOfDay() : $to->subDays(13)->startOfDay();

        return new self(
            $from,
            $to,
            isset($input['campus_id']) ? (int) $input['campus_id'] : null,
            isset($input['academic_period_id']) ? (int) $input['academic_period_id'] : null,
        );
    }
}
