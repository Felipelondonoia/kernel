<?php

namespace App\Http\Resources\V1;

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Perfil del usuario autenticado. Es el contrato que usan web y móvil para construir
 * menú y vistas; el backend vuelve a autorizar cada operación.
 *
 * @mixin User
 */
class AuthUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $institution = $this->institution;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'must_change_password' => $this->must_change_password,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'institution' => $institution ? [
                'id' => $institution->id,
                'name' => $institution->name,
                'institution_type' => $institution->institution_type,
                'primary_color' => $institution->primary_color,
                'secondary_color' => $institution->secondary_color,
            ] : null,
            'person' => $this->person ? [
                'id' => $this->person->id,
                'full_name' => $this->person->full_name,
            ] : null,
            // Perfil docente vinculado (para "Mi carga académica" en web y móvil).
            'teacher_id' => $this->person_id ? Teacher::where('person_id', $this->person_id)->value('id') : null,
            'roles' => RoleSummaryResource::collection($this->roles),
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values(),
        ];
    }
}
