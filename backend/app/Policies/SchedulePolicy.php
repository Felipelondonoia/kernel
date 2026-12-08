<?php

namespace App\Policies;

use App\Models\Schedule;
use App\Models\User;
use App\Support\InstitutionContext;

class SchedulePolicy
{
    public function create(User $actor): bool
    {
        return $actor->can('schedules.create');
    }

    public function update(User $actor, Schedule $schedule): bool
    {
        return $actor->can('schedules.update') && InstitutionContext::sameInstitution($actor, $schedule->institution_id);
    }

    public function delete(User $actor, Schedule $schedule): bool
    {
        return $actor->can('schedules.delete') && InstitutionContext::sameInstitution($actor, $schedule->institution_id);
    }
}
