<?php

namespace App\Services\Dashboard;

use App\Models\User;
use App\Services\Dashboard\Widgets\ActiveGroupsWidget;
use App\Services\Dashboard\Widgets\ActiveTeachersWidget;
use App\Services\Dashboard\Widgets\ActiveUsersWidget;
use App\Services\Dashboard\Widgets\AuditActivityWidget;
use App\Services\Dashboard\Widgets\FailedLoginsWidget;
use App\Services\Dashboard\Widgets\IncompleteSchedulesWidget;
use App\Services\Dashboard\Widgets\MyAccountWidget;
use App\Services\Dashboard\Widgets\MyTeachingLoadWidget;
use App\Services\Dashboard\Widgets\PendingAssignmentsWidget;
use App\Services\Dashboard\Widgets\TeacherLoadWidget;
use App\Services\Dashboard\Widgets\UsersByRoleWidget;

class DashboardService
{
    /** @var list<class-string<DashboardWidget>> Orden de presentación. */
    public const WIDGETS = [
        MyAccountWidget::class,
        MyTeachingLoadWidget::class,
        ActiveTeachersWidget::class,
        ActiveGroupsWidget::class,
        PendingAssignmentsWidget::class,
        IncompleteSchedulesWidget::class,
        ActiveUsersWidget::class,
        FailedLoginsWidget::class,
        TeacherLoadWidget::class,
        UsersByRoleWidget::class,
        AuditActivityWidget::class,
    ];

    /** @return list<array<string, mixed>> */
    public function summary(User $user, DashboardFilters $filters): array
    {
        $widgets = [];
        foreach (self::WIDGETS as $class) {
            $widget = app($class);
            if ($user->can($widget->permission())) {
                $widgets[] = ['key' => $widget->key(), ...$widget->resolve($user, $filters)];
            }
        }

        return $widgets;
    }
}
