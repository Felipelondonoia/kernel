<?php

namespace App\Services\Dashboard\Widgets;

use App\Models\LoginAttempt;
use App\Models\User;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\DashboardWidget;

class FailedLoginsWidget implements DashboardWidget
{
    public function key(): string
    {
        return 'failed_logins';
    }

    public function permission(): string
    {
        return 'audit.view';
    }

    public function resolve(User $user, DashboardFilters $filters): array
    {
        $since = now()->subDay();
        $failed = LoginAttempt::where('successful', false)->where('created_at', '>=', $since)->count();
        $ips = LoginAttempt::where('successful', false)->where('created_at', '>=', $since)->distinct()->count('ip_address');

        return [
            'type' => 'kpi',
            'title' => 'Accesos fallidos (24 h)',
            'value' => $failed,
            'description' => $ips === 1 ? 'Desde 1 dirección IP' : "Desde {$ips} direcciones IP",
            'tone' => $failed >= 20 ? 'danger' : ($failed > 0 ? 'warning' : 'default'),
        ];
    }
}
