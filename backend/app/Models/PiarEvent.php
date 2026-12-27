<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['piar_id', 'action', 'comment', 'user_id'])]
class PiarEvent extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = [
        'generated' => 'Generó el PIAR', 'regenerated' => 'Actualizó el diagnóstico y regeneró el PIAR', 'approved' => 'Aprobó el PIAR',
        'returned' => 'Devolvió el PIAR', 'acknowledged' => 'La familia confirmó el acta de acuerdo',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
