<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Asignatura ofertada en un grupo durante un periodo. */
#[Fillable(['institution_id', 'academic_period_id', 'subject_id', 'academic_group_id', 'weekly_hours', 'status'])]
class SubjectOffering extends Model
{
    protected function casts(): array
    {
        return ['weekly_hours' => 'decimal:1'];
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class)->withTrashed();
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(AcademicGroup::class, 'academic_group_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'academic_period_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class)->where('schedules.status', 'active')->orderBy('weekday')->orderBy('start_time');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(TeachingAssignment::class);
    }

    /** Docente titular vigente. */
    public function leadAssignment(): HasOne
    {
        return $this->hasOne(TeachingAssignment::class)->where('role', 'lead')->where('status', 'active');
    }
}
