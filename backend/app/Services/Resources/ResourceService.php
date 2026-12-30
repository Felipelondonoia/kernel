<?php

namespace App\Services\Resources;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicLevel;
use App\Models\AcademicPeriod;
use App\Models\BankQuestion;
use App\Models\LessonPlanUnit;
use App\Models\Resource;
use App\Models\ResourceRating;
use App\Models\ResourceShare;
use App\Models\Student;
use App\Models\StudentSubjectEnrollment;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use App\Services\Grading\GradebookService;
use App\Services\Planning\LessonPlanService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Biblioteca de recursos: materiales (archivos y enlaces) que los docentes aportan, califican,
 * enlazan a sus planeaciones y publican para sus estudiantes. Coordinación los destaca o retira.
 */
class ResourceService
{
    public const DISK = 'local';

    public function __construct(
        private readonly GradebookService $gradebook,
        private readonly LessonPlanService $plans,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {}

    // ── Acceso ───────────────────────────────────────────────────────────

    /** Áreas de conocimiento de las asignaturas que dicta el docente. */
    public function areasOf(User $user): array
    {
        $teacher = $user->teacherProfile();

        return $teacher ? $teacher->subjects()->whereNotNull('knowledge_area_id')->pluck('knowledge_area_id')->unique()->values()->all() : [];
    }

    /** Lo que el usuario puede ver: lo suyo, lo de toda la institución y lo de su área; quien cura ve todo menos lo privado. */
    public function scopeVisible(Builder $q, User $user, bool $withRemoved = false): Builder
    {
        $areas = $this->areasOf($user);
        $q->where('institution_id', $user->institution_id);
        if (! $withRemoved) {
            $q->whereNull('removed_at');
        }

        return $q->where(function ($w) use ($user, $areas) {
            $w->where('owner_id', $user->id)->orWhere('visibility', 'institution');
            if ($areas) {
                $w->orWhere(fn ($a) => $a->where('visibility', 'area')->whereIn('knowledge_area_id', $areas));
            }
            if ($user->can('resources.curate')) {
                $w->orWhere('visibility', '!=', 'private');
            }
        });
    }

    public function canSee(User $user, Resource|BankQuestion $item): bool
    {
        if ($item->institution_id !== $user->institution_id) {
            return false;
        }
        if ($item->owner_id === $user->id) {
            return true;
        }
        if ($item->removed_at && ! $user->can('resources.curate')) {
            return false;
        }

        return match ($item->visibility) {
            'institution' => true,
            'area' => $user->can('resources.curate') || in_array($item->knowledge_area_id, $this->areasOf($user), true),
            default => false,
        };
    }

    public function assertSee(User $user, Resource|BankQuestion $item): void
    {
        if (! $this->canSee($user, $item)) {
            throw new AuthorizationException('No tiene acceso a este recurso.');
        }
    }

    public function assertOwner(User $user, Resource|BankQuestion $item): void
    {
        if ($item->owner_id !== $user->id || $item->institution_id !== $user->institution_id) {
            throw new AuthorizationException('Solo quien lo aportó puede modificarlo.');
        }
    }

    /** Asignaturas del periodo actual en las que el usuario es docente titular. */
    public function myOfferings(User $user): Collection
    {
        $teacher = $user->teacherProfile();
        $period = AcademicPeriod::currentFor($user->institution_id);
        if (! $teacher || ! $period) {
            return collect();
        }

        return SubjectOffering::with(['subject', 'group.level'])->where('academic_period_id', $period->id)->where('status', 'active')
            ->whereHas('leadAssignment', fn ($q) => $q->where('teacher_id', $teacher->id))->get()
            ->sortBy(fn ($o) => [$o->group?->code, $o->subject->name])->values();
    }

    // ── Biblioteca ───────────────────────────────────────────────────────

    public function options(User $user): array
    {
        $inst = $user->institution_id;

        return [
            'subjects' => Subject::where('institution_id', $inst)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'knowledge_area_id'])
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values(),
            'levels' => AcademicLevel::whereHas('program', fn ($q) => $q->where('institution_id', $inst))->orderBy('sequence')->get(['id', 'name'])
                ->map(fn ($l) => ['id' => $l->id, 'name' => $l->name])->values(),
            'offerings' => $this->myOfferings($user)->map(fn ($o) => ['id' => $o->id, 'label' => "{$o->subject->name} · {$o->group?->code}",
                'subject_id' => $o->subject_id, 'level_id' => $o->group?->academic_level_id])->values(),
            'visibility' => collect(Resource::VISIBILITY)->map(fn ($l, $k) => ['value' => $k, 'label' => $l])->values(),
            'accept' => Resource::MIMES, 'max_kb' => Resource::MAX_KB,
            'can' => ['curate' => $user->can('resources.curate'), 'contribute' => $user->can('resources.use')],
        ];
    }

    /** @param array<string, mixed> $f */
    public function library(User $user, array $f): array
    {
        $scope = $f['scope'] ?? 'all';
        $q = Resource::with(['subject:id,name', 'level:id,name', 'owner:id,name']);
        if ($scope === 'removed') {
            abort_unless($user->can('resources.curate'), 403);
            $q->where('institution_id', $user->institution_id)->whereNotNull('removed_at');
        } else {
            $this->scopeVisible($q, $user);
        }
        match ($scope) {
            'mine' => $q->where('owner_id', $user->id),
            'featured' => $q->whereNotNull('featured_at'),
            default => null,
        };
        if ($s = trim((string) ($f['search'] ?? ''))) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%';
            $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('description', 'like', $like)->orWhereRaw('LOWER(CAST(tags AS CHAR)) LIKE ?', [mb_strtolower($like)])
                ->orWhere('competence', 'like', $like)->orWhere('dba', 'like', $like));
        }
        foreach (['subject_id' => 'subject_id', 'level_id' => 'academic_level_id'] as $param => $col) {
            if (! empty($f[$param])) {
                $q->where($col, (int) $f[$param]);
            }
        }
        if (! empty($f['kind'])) {
            $q->where('kind', $f['kind']);
        }
        match ($f['sort'] ?? 'recent') {
            'top' => $q->orderByDesc('rating_avg')->orderByDesc('rating_count'),
            'used' => $q->orderByDesc('uses'),
            default => $q->orderByRaw('featured_at is null')->latest('id'),
        };
        $page = $q->paginate(24);
        $mine = ResourceRating::where('user_id', $user->id)->whereIn('resource_id', $page->getCollection()->pluck('id'))->pluck('stars', 'resource_id');

        return [
            'rows' => $page->getCollection()->map(fn (Resource $r) => $this->row($r, $user, $mine[$r->id] ?? null))->values(),
            'total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage(),
        ];
    }

    public function row(Resource $r, User $user, ?int $myRating = null): array
    {
        $mine = $r->owner_id === $user->id;

        return [
            'id' => $r->id, 'title' => $r->title, 'description' => $r->description, 'kind' => $r->kind, 'format' => $r->format(),
            'file_name' => $r->file_name, 'size' => $r->size, 'url' => $r->kind === 'link' ? $r->url : null,
            'tags' => $r->tags ?? [], 'competence' => $r->competence, 'dba' => $r->dba,
            'visibility' => $r->visibility, 'visibility_label' => Resource::VISIBILITY[$r->visibility] ?? $r->visibility,
            'subject' => $r->subject ? ['id' => $r->subject->id, 'name' => $r->subject->name] : null,
            'level' => $r->level ? ['id' => $r->level->id, 'name' => $r->level->name] : null,
            'owner' => $r->owner?->name, 'is_mine' => $mine,
            'uses' => $r->uses, 'rating_avg' => round($r->rating_avg, 1), 'rating_count' => $r->rating_count, 'my_rating' => $myRating,
            'featured' => $r->featured_at !== null,
            'removed' => $r->removed_at ? ['at' => $r->removed_at->toIso8601String(), 'reason' => $r->removed_reason] : null,
            'created_at' => $r->created_at?->toIso8601String(),
            'can' => ['edit' => $mine, 'rate' => ! $mine && $r->removed_at === null, 'curate' => $user->can('resources.curate') && $r->visibility !== 'private',
                'share' => $r->removed_at === null && $user->can('resources.use')],
        ];
    }

    public function show(User $user, Resource $r): array
    {
        $this->assertSee($user, $r);
        $r->loadMissing(['subject:id,name', 'level:id,name', 'owner:id,name']);
        $ratings = $r->ratings()->with('user:id,name')->latest('updated_at')->get();
        $shares = $r->shares()->with(['offering.subject', 'offering.group'])->where('shared_by', $user->id)->get();

        return [
            ...$this->row($r, $user, $ratings->firstWhere('user_id', $user->id)?->stars),
            'my_comment' => $ratings->firstWhere('user_id', $user->id)?->comment,
            'ratings' => $ratings->filter(fn ($x) => $x->comment)->map(fn ($x) => ['user' => $x->user?->name, 'stars' => $x->stars, 'comment' => $x->comment,
                'at' => $x->updated_at->toIso8601String()])->values(),
            'shares' => $shares->map(fn ($s) => ['id' => $s->id, 'offering_id' => $s->subject_offering_id, 'label' => "{$s->offering->subject->name} · {$s->offering->group?->code}",
                'note' => $s->note, 'at' => $s->created_at->toIso8601String()])->values(),
            'units' => $r->units()->count(),
        ];
    }

    /** @param array<string, mixed> $data */
    public function create(User $user, array $data, ?UploadedFile $file): Resource
    {
        abort_unless($user->can('resources.use'), 403);
        $attrs = $this->attributes($user, $data);
        if ($data['kind'] === 'file') {
            if (! $file) {
                throw new BusinessRuleException('Adjunte el archivo del recurso.', 'file_required');
            }
            $attrs += $this->store($user, $file);
        } else {
            $attrs['url'] = $this->cleanUrl($data['url'] ?? '');
        }
        $r = Resource::create([...$attrs, 'institution_id' => $user->institution_id, 'owner_id' => $user->id, 'kind' => $data['kind']]);
        $this->audit->log('resource.created', $r, [], ['kind' => $r->kind, 'visibility' => $r->visibility]);

        return $r;
    }

    /** @param array<string, mixed> $data */
    public function update(User $user, Resource $r, array $data, ?UploadedFile $file): Resource
    {
        $this->assertOwner($user, $r);
        $attrs = $this->attributes($user, $data);
        if ($r->kind === 'file' && $file) {
            $old = $r->file_path;
            $attrs += $this->store($user, $file);
            DB::afterCommit(fn () => $old && Storage::disk(self::DISK)->delete($old));
        }
        if ($r->kind === 'link' && array_key_exists('url', $data)) {
            $attrs['url'] = $this->cleanUrl($data['url'] ?? '');
        }
        $r->fill($attrs)->save();
        $this->audit->log('resource.updated', $r, [], ['fields' => array_keys($r->getChanges())]);

        return $r;
    }

    public function delete(User $user, Resource $r): void
    {
        $this->assertOwner($user, $r);
        $path = $r->file_path;
        $r->delete();
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
        $this->audit->log('resource.deleted', null, [], ['id' => $r->id, 'title' => $r->title]);
    }

    public function download(User $user, Resource $r): StreamedResponse
    {
        $this->assertSee($user, $r);
        abort_unless($r->kind === 'file' && $r->file_path && Storage::disk(self::DISK)->exists($r->file_path), 404);
        if ($r->owner_id !== $user->id) {
            $r->increment('uses');
        }

        return Storage::disk(self::DISK)->download($r->file_path, $r->file_name);
    }

    /** Registra que el docente abrió un enlace (cuenta como uso). */
    public function open(User $user, Resource $r): string
    {
        $this->assertSee($user, $r);
        abort_unless($r->kind === 'link', 404);
        if ($r->owner_id !== $user->id) {
            $r->increment('uses');
        }

        return (string) $r->url;
    }

    public function rate(User $user, Resource $r, int $stars, ?string $comment): Resource
    {
        abort_unless($user->can('resources.use'), 403);
        $this->assertSee($user, $r);
        if ($r->owner_id === $user->id) {
            throw new BusinessRuleException('No puede calificar sus propios recursos.', 'own_resource');
        }
        if ($r->removed_at) {
            throw new BusinessRuleException('El recurso fue retirado.', 'removed');
        }
        DB::transaction(function () use ($user, $r, $stars, $comment) {
            ResourceRating::updateOrCreate(['resource_id' => $r->id, 'user_id' => $user->id], ['stars' => $stars, 'comment' => $comment ? trim($comment) : null]);
            $agg = ResourceRating::where('resource_id', $r->id)->selectRaw('avg(stars) a, count(*) n')->first();
            $r->forceFill(['rating_avg' => round((float) $agg->a, 2), 'rating_count' => (int) $agg->n])->save();
        });

        return $r->refresh();
    }

    // ── Curaduría ────────────────────────────────────────────────────────

    public function feature(User $user, Resource $r, bool $on): Resource
    {
        $this->assertCurate($user, $r);
        if ($on && $r->removed_at) {
            throw new BusinessRuleException('Restaure el recurso antes de destacarlo.', 'removed');
        }
        $r->forceFill(['featured_at' => $on ? now() : null, 'featured_by' => $on ? $user->id : null])->save();
        $this->audit->log($on ? 'resource.featured' : 'resource.unfeatured', $r);
        if ($on && $r->owner_id !== $user->id) {
            $this->notifications->safely(fn () => $this->notifications->notify($r->institution_id, [$r->owner_id], 'resource',
                'Su recurso fue destacado', "Coordinación destacó «{$r->title}» en la biblioteca.", '/recursos/'.$r->id));
        }

        return $r;
    }

    public function remove(User $user, Resource|BankQuestion $item, string $reason): void
    {
        $this->assertCurate($user, $item);
        $item->forceFill(['removed_at' => now(), 'removed_by' => $user->id, 'removed_reason' => trim($reason)] + ($item instanceof Resource ? ['featured_at' => null, 'featured_by' => null] : []))->save();
        $label = $item instanceof Resource ? "el recurso «{$item->title}»" : 'una pregunta del banco';
        $this->audit->log($item instanceof Resource ? 'resource.removed' : 'bank_question.removed', $item, [], ['reason' => $reason]);
        if ($item->owner_id !== $user->id) {
            $this->notifications->safely(fn () => $this->notifications->notify($item->institution_id, [$item->owner_id], 'resource',
                'Coordinación retiró un aporte', "Se retiró {$label}. Motivo: {$reason}", $item instanceof Resource ? '/recursos/'.$item->id : '/recursos?vista=banco'));
        }
    }

    public function restore(User $user, Resource|BankQuestion $item): void
    {
        $this->assertCurate($user, $item);
        $item->forceFill(['removed_at' => null, 'removed_by' => null, 'removed_reason' => null])->save();
        $this->audit->log($item instanceof Resource ? 'resource.restored' : 'bank_question.restored', $item);
    }

    private function assertCurate(User $user, Resource|BankQuestion $item): void
    {
        if (! $user->can('resources.curate') || $item->institution_id !== $user->institution_id || $item->visibility === 'private') {
            throw new AuthorizationException('Solo coordinación cura los recursos compartidos.');
        }
    }

    // ── Clases y planeación ──────────────────────────────────────────────

    public function share(User $user, Resource $r, int $offeringId, ?string $note): ResourceShare
    {
        abort_unless($user->can('resources.use'), 403);
        $this->assertSee($user, $r);
        $offering = $this->myOfferings($user)->firstWhere('id', $offeringId);
        if (! $offering) {
            throw new AuthorizationException('Solo puede publicar en las asignaturas que dicta este año.');
        }
        if ($r->removed_at) {
            throw new BusinessRuleException('El recurso fue retirado.', 'removed');
        }
        if (ResourceShare::where('resource_id', $r->id)->where('subject_offering_id', $offeringId)->exists()) {
            throw new BusinessRuleException('Este recurso ya está publicado para ese grupo.', 'already_shared');
        }
        $share = ResourceShare::create(['resource_id' => $r->id, 'subject_offering_id' => $offeringId, 'note' => $note ? trim($note) : null, 'shared_by' => $user->id]);
        if ($r->owner_id !== $user->id) {
            $r->increment('uses');
        }
        $this->audit->log('resource.shared', $r, [], ['offering_id' => $offeringId]);
        $students = $this->studentUsers($offering);
        $this->notifications->safely(fn () => $this->notifications->notify($user->institution_id, $students, 'resource',
            "Nuevo recurso de {$offering->subject->name}", $r->title, '/mis-recursos'));

        return $share;
    }

    public function unshare(User $user, ResourceShare $share): void
    {
        $share->loadMissing('offering');
        abort_unless($share->offering->institution_id === $user->institution_id, 404);
        if ($share->shared_by !== $user->id && ! $this->gradebook->isLeadTeacher($user, $share->offering)) {
            throw new AuthorizationException('Solo el docente de la asignatura puede retirar la publicación.');
        }
        $share->delete();
        $this->audit->log('resource.unshared', null, [], ['share_id' => $share->id, 'offering_id' => $share->subject_offering_id]);
    }

    /** Recursos que los docentes publicaron para el estudiante, agrupados por asignatura. */
    public function forStudent(User $user): array
    {
        abort_unless($user->can('resources.view_own'), 403);
        $offerings = $this->studentOfferings($user);
        $shares = ResourceShare::with(['resource.subject', 'offering.subject', 'sharer:id,name'])->whereIn('subject_offering_id', $offerings)
            ->whereHas('resource', fn ($q) => $q->whereNull('removed_at'))->latest('id')->get();

        return $shares->groupBy(fn ($s) => $s->offering->subject->name)->map(fn ($items, $subject) => [
            'subject' => $subject,
            'items' => $items->map(fn (ResourceShare $s) => [
                'share_id' => $s->id, 'title' => $s->resource->title, 'description' => $s->resource->description, 'kind' => $s->resource->kind,
                'format' => $s->resource->format(), 'file_name' => $s->resource->file_name, 'size' => $s->resource->size,
                'url' => $s->resource->kind === 'link' ? $s->resource->url : null, 'note' => $s->note, 'teacher' => $s->sharer?->name,
                'at' => $s->created_at->toIso8601String(),
            ])->values(),
        ])->sortKeys()->values()->all();
    }

    public function studentDownload(User $user, ResourceShare $share): StreamedResponse
    {
        abort_unless($user->can('resources.view_own') && in_array($share->subject_offering_id, $this->studentOfferings($user), true), 403);
        $r = $share->resource;
        abort_unless($r && ! $r->removed_at && $r->kind === 'file' && $r->file_path && Storage::disk(self::DISK)->exists($r->file_path), 404);

        return Storage::disk(self::DISK)->download($r->file_path, $r->file_name);
    }

    /** Recursos enlazados a una unidad del plan y sugerencias de la misma asignatura y grado. */
    public function attachToUnit(User $user, LessonPlanUnit $unit, Resource $r): void
    {
        $this->assertUnitEdit($user, $unit);
        $this->assertSee($user, $r);
        if ($r->removed_at) {
            throw new BusinessRuleException('El recurso fue retirado.', 'removed');
        }
        if ($unit->resources()->whereKey($r->id)->exists()) {
            return;
        }
        $unit->resources()->attach($r->id, ['added_by' => $user->id]);
        if ($r->owner_id !== $user->id) {
            $r->increment('uses');
        }
        $this->audit->log('resource.attached_to_unit', $r, [], ['unit_id' => $unit->id]);
    }

    public function detachFromUnit(User $user, LessonPlanUnit $unit, Resource $r): void
    {
        $this->assertUnitEdit($user, $unit);
        $unit->resources()->detach($r->id);
    }

    public function suggestions(User $user, SubjectOffering $offering): Collection
    {
        abort_unless($this->plans->canView($user, $offering), 403);
        $offering->loadMissing('group');
        $q = Resource::with(['subject:id,name', 'level:id,name', 'owner:id,name'])->where('subject_id', $offering->subject_id);
        $this->scopeVisible($q, $user);

        return $q->where(fn ($w) => $w->whereNull('academic_level_id')->orWhere('academic_level_id', $offering->group?->academic_level_id))
            ->orderByRaw('featured_at is null')->orderByDesc('rating_avg')->orderByDesc('uses')->limit(8)->get()
            ->map(fn ($r) => $this->row($r, $user))->values();
    }

    private function assertUnitEdit(User $user, LessonPlanUnit $unit): void
    {
        $unit->loadMissing('plan.offering', 'plan.assessmentPeriod');
        $offering = $unit->plan->offering;
        if (! $this->plans->canEdit($user, $offering) || $unit->plan->assessmentPeriod->isClosed()) {
            throw new AuthorizationException('Solo el docente titular puede enlazar recursos a su plan.');
        }
    }

    // ── Apoyos ───────────────────────────────────────────────────────────

    /** @param array<string, mixed> $data */
    private function attributes(User $user, array $data): array
    {
        $out = [];
        foreach (['title', 'description', 'competence', 'dba', 'visibility'] as $k) {
            if (array_key_exists($k, $data)) {
                $out[$k] = is_string($data[$k]) ? (trim($data[$k]) ?: null) : $data[$k];
            }
        }
        if (array_key_exists('tags', $data)) {
            $out['tags'] = collect($data['tags'] ?? [])->map(fn ($t) => Str::limit(trim((string) $t), 40, ''))->filter()->unique(fn ($t) => mb_strtolower($t))->take(8)->values()->all();
        }
        if (array_key_exists('subject_id', $data)) {
            $subject = $data['subject_id'] ? Subject::where('institution_id', $user->institution_id)->find($data['subject_id']) : null;
            if ($data['subject_id'] && ! $subject) {
                throw new BusinessRuleException('Elija una asignatura válida.', 'invalid_subject');
            }
            $out['subject_id'] = $subject?->id;
            $out['knowledge_area_id'] = $subject?->knowledge_area_id;
        }
        if (array_key_exists('academic_level_id', $data)) {
            $ok = ! $data['academic_level_id'] || AcademicLevel::whereKey($data['academic_level_id'])->whereHas('program', fn ($q) => $q->where('institution_id', $user->institution_id))->exists();
            if (! $ok) {
                throw new BusinessRuleException('Elija un grado válido.', 'invalid_level');
            }
            $out['academic_level_id'] = $data['academic_level_id'] ?: null;
        }

        return $out;
    }

    private function store(User $user, UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs("resources/{$user->institution_id}", Str::uuid().'.'.$ext, self::DISK);

        return ['file_path' => $path, 'file_name' => Str::limit($file->getClientOriginalName(), 190, ''), 'mime' => (string) $file->getMimeType(), 'size' => (int) $file->getSize()];
    }

    private function cleanUrl(string $url): string
    {
        $url = trim($url);
        if (! preg_match('~^https?://~i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new BusinessRuleException('Escriba un enlace válido que empiece por https://', 'invalid_url');
        }

        return $url;
    }

    /** @return int[] ids de las asignaturas activas del estudiante */
    private function studentOfferings(User $user): array
    {
        $student = $user->person_id ? Student::where('person_id', $user->person_id)->first() : null;
        if (! $student) {
            return [];
        }

        return StudentSubjectEnrollment::where('status', 'active')
            ->whereHas('enrollment', fn ($q) => $q->where('student_id', $student->id)->where('status', 'enrolled'))
            ->pluck('subject_offering_id')->map(fn ($id) => (int) $id)->all();
    }

    private function studentUsers(SubjectOffering $offering): array
    {
        $personIds = StudentSubjectEnrollment::where('subject_offering_id', $offering->id)->where('status', 'active')
            ->with('enrollment.student:id,person_id')->get()->pluck('enrollment.student.person_id')->filter()->all();

        return User::whereIn('person_id', $personIds)->where('is_active', true)->pluck('id')->all();
    }
}
