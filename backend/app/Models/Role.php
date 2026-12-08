<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'is_active' => 'boolean'];
    }

    /**
     * Relación explícita: la de Spatie resuelve el modelo desde el guard actual y las
     * peticiones API usan el guard `sanctum`, que no tiene proveedor de usuarios.
     */
    public function users(): BelongsToMany
    {
        return $this->morphedByMany(User::class, 'model', config('permission.table_names.model_has_roles'), 'role_id', config('permission.column_names.model_morph_key'));
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
