<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'user_id', 'feature', 'template_version', 'model', 'status', 'error_code', 'subject_type', 'subject_id',
    'input_tokens', 'output_tokens', 'cost_usd', 'duration_ms', 'anonymized_count', 'decision', 'decided_at'])]
class AiGeneration extends Model
{
    public const DECISIONS = ['pending' => 'Sin decidir', 'accepted' => 'Usado', 'discarded' => 'Descartado'];

    protected function casts(): array
    {
        return ['cost_usd' => 'float', 'input_tokens' => 'integer', 'output_tokens' => 'integer', 'duration_ms' => 'integer', 'decided_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
