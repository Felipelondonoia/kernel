<?php

namespace App\Services\Dashboard;

use App\Models\User;

/**
 * Proveedor de un indicador del dashboard. Cada módulo registra los suyos en
 * DashboardService::WIDGETS; el servicio solo ejecuta los autorizados para el usuario.
 *
 * Tipos admitidos por el frontend: kpi, series, distribution, list.
 */
interface DashboardWidget
{
    public function key(): string;

    /** Permiso requerido para ver el indicador. */
    public function permission(): string;

    /** @return array<string, mixed> Estructura según el tipo (ver docs/03_API_V1.md). */
    public function resolve(User $user, DashboardFilters $filters): array;
}
