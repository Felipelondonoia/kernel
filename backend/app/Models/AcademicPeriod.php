<?php

namespace App\Models;

use App\Enums\AcademicPeriodStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'academic_year_id', 'name', 'period_type', 'sequence', 'starts_on', 'ends_on', 'status', 'closed_at'])]
class AcademicPeriod extends Model
{
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'closed_at' => 'datetime',
            'status' => AcademicPeriodStatus::class,
        ];
    }

    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function isClosed(): bool
    {
        return $this->status === AcademicPeriodStatus::Closed;
    }

    /** Periodo vigente: el que está en curso (o en matrículas); si no hay, el más reciente no cerrado. */
    public static function currentFor(int $institutionId): ?self
    {
        $query = static::query()->where('institution_id', $institutionId);

        return (clone $query)->whereIn('status', [AcademicPeriodStatus::InProgress, AcademicPeriodStatus::Enrollment, AcademicPeriodStatus::Grading])
            ->orderByDesc('starts_on')->first()
            ?? (clone $query)->where('status', '!=', AcademicPeriodStatus::Closed)->orderBy('starts_on')->first()
            ?? $query->orderByDesc('starts_on')->first();
    }
}
