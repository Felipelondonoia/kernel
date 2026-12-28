<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['institution_id', 'code', 'name', 'kind', 'is_optional', 'late_fee', 'sort', 'is_active'])]
class FeeConcept extends Model
{
    public const KINDS = ['enrollment' => 'Matrícula', 'tuition' => 'Pensión', 'service' => 'Servicio', 'other' => 'Otro cobro'];

    protected function casts(): array
    {
        return ['is_optional' => 'boolean', 'late_fee' => 'boolean', 'is_active' => 'boolean'];
    }
}
