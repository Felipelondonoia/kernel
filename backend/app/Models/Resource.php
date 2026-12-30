<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['institution_id', 'owner_id', 'subject_id', 'knowledge_area_id', 'academic_level_id', 'title', 'description', 'kind', 'file_path', 'file_name', 'mime', 'size',
    'url', 'tags', 'competence', 'dba', 'visibility', 'uses', 'rating_avg', 'rating_count', 'featured_at', 'featured_by', 'removed_at', 'removed_by', 'removed_reason'])]
class Resource extends Model
{
    public const VISIBILITY = ['private' => 'Solo yo', 'area' => 'Mi área', 'institution' => 'Toda la institución'];

    public const KINDS = ['file' => 'Archivo', 'link' => 'Enlace'];

    /** Formatos de archivo aceptados (documentos, presentaciones, imágenes y audio). */
    public const MIMES = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'gif', 'mp3', 'm4a', 'wav', 'ogg'];

    public const MAX_KB = 20480;

    protected function casts(): array
    {
        return ['tags' => 'array', 'size' => 'integer', 'uses' => 'integer', 'rating_avg' => 'float', 'rating_count' => 'integer',
            'featured_at' => 'datetime', 'removed_at' => 'datetime'];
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

    public function ratings(): HasMany
    {
        return $this->hasMany(ResourceRating::class);
    }

    public function shares(): HasMany
    {
        return $this->hasMany(ResourceShare::class);
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(LessonPlanUnit::class, 'lesson_plan_unit_resource')->withTimestamps();
    }

    /** Tipo para mostrar: video, audio, imagen, documento o enlace. */
    public function format(): string
    {
        if ($this->kind === 'link') {
            return preg_match('~(youtube\.com|youtu\.be|vimeo\.com)~i', (string) $this->url) ? 'video' : 'link';
        }
        $ext = strtolower(pathinfo((string) $this->file_name, PATHINFO_EXTENSION));

        return match (true) {
            in_array($ext, ['mp3', 'm4a', 'wav', 'ogg'], true) => 'audio',
            in_array($ext, ['jpg', 'jpeg', 'png', 'gif'], true) => 'image',
            in_array($ext, ['ppt', 'pptx'], true) => 'presentation',
            in_array($ext, ['xls', 'xlsx'], true) => 'spreadsheet',
            default => 'document',
        };
    }

    /** JSON con tildes legibles, para que la búsqueda por temas encuentre «números» y no «n\u00fameros». */
    protected function asJson($value, $flags = 0)
    {
        return parent::asJson($value, $flags | JSON_UNESCAPED_UNICODE);
    }
}
