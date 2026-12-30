<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['institution_id', 'owner_id', 'subject_id', 'knowledge_area_id', 'academic_level_id', 'type', 'prompt', 'options', 'accepted_answers', 'points',
    'topic', 'difficulty', 'visibility', 'fingerprint', 'uses', 'removed_at', 'removed_by', 'removed_reason'])]
class BankQuestion extends Model
{
    public const TYPES = ['single' => 'Selección múltiple', 'true_false' => 'Verdadero o falso', 'short' => 'Respuesta corta'];

    public const DIFFICULTY = ['easy' => 'Básica', 'medium' => 'Media', 'hard' => 'Avanzada'];

    protected function casts(): array
    {
        return ['options' => 'array', 'accepted_answers' => 'array', 'points' => 'float', 'uses' => 'integer', 'removed_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'academic_level_id');
    }

    /** Huella del contenido: mismo enunciado, tipo y respuestas = misma pregunta. */
    public static function fingerprintOf(string $type, string $prompt, ?array $options, ?array $accepted): string
    {
        $norm = fn ($s) => mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $s)));

        return hash('sha256', json_encode([$type, $norm($prompt), collect($options ?? [])->map(fn ($o) => [$norm($o['text'] ?? ''), (bool) ($o['correct'] ?? false)])->all(),
            collect($accepted ?? [])->map($norm)->all()]));
    }

    /** JSON con tildes legibles, para que la búsqueda por temas encuentre «números» y no «n\u00fameros». */
    protected function asJson($value, $flags = 0)
    {
        return parent::asJson($value, $flags | JSON_UNESCAPED_UNICODE);
    }
}
