<?php

namespace App\Support;

use App\Enums\RoleName;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Resuelve la institución sobre la que actúa un usuario. Un superadministrador técnico
 * (sin institución) opera sobre la institución activa mientras exista una sola;
 * el selector de institución llegará con el soporte multi-institución.
 */
final class InstitutionContext
{
    public static function idFor(User $user): int
    {
        if ($user->institution_id !== null) {
            return $user->institution_id;
        }

        if ($user->hasRole(RoleName::SuperAdmin->value)) {
            $id = Institution::query()->where('is_active', true)->orderBy('id')->value('id');
            if ($id !== null) {
                return (int) $id;
            }
        }

        throw new AuthorizationException('Su cuenta no está asociada a una institución.');
    }

    public static function sameInstitution(User $user, ?int $institutionId): bool
    {
        if ($institutionId === null) {
            return false;
        }
        if ($user->institution_id === null && $user->hasRole(RoleName::SuperAdmin->value)) {
            return true;
        }

        return $user->institution_id === $institutionId;
    }
}
