<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Área de formación (Ley 115: matemáticas, humanidades, ciencias naturales…). */
#[Fillable(['institution_id', 'code', 'name', 'is_active'])]
class KnowledgeArea extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }
}
