<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['institution_id', 'name', 'description', 'level_ids', 'is_required', 'sort', 'is_active'])]
class AdmissionRequirement extends Model
{
    protected function casts(): array
    {
        return ['level_ids' => 'array', 'is_required' => 'boolean', 'is_active' => 'boolean'];
    }

    public function appliesTo(int $levelId): bool
    {
        return empty($this->level_ids) || in_array($levelId, array_map('intval', $this->level_ids), true);
    }
}
