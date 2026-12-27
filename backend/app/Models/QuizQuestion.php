<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['quiz_id', 'type', 'prompt', 'options', 'accepted_answers', 'points', 'position'])]
class QuizQuestion extends Model
{
    protected function casts(): array
    {
        return ['options' => 'array', 'accepted_answers' => 'array', 'points' => 'float', 'position' => 'integer'];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(Quiz::class);
    }
}
