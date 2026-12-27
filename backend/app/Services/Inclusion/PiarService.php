<?php

namespace App\Services\Inclusion;

use App\Exceptions\BusinessRuleException;
use App\Models\AcademicPeriod;
use App\Models\Enrollment;
use App\Models\Piar;
use App\Models\PiarEvent;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Communication\NotificationService;
use App\Services\Students\StudentRecordService;
use App\Support\Inclusion\PiarCatalog;
use App\Support\InstitutionContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** PIAR: el docente escribe el diagnóstico y la plataforma genera y mantiene los formatos del Decreto 1421 de 2017. */
class PiarService
{
    /** @var array<int, array<string, mixed>|null> */
    private static array $accommodationCache = [];

    /** @var array<int, array<int, bool>> */
    private static array $withPiarCache = [];

    public function __construct(
        private readonly PiarDetector $detector,
        private readonly PiarGenerator $generator,
        private readonly StudentRecordService $records,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    // ── Acceso ────────────────────────────────────────────────────────────

    public function period(User $user): AcademicPeriod
    {
        return AcademicPeriod::currentFor(InstitutionContext::idFor($user)) ?? abort(404, 'No hay un año lectivo configurado.');
    }

    public function canSee(User $user, Student $student): bool
    {
        if (! InstitutionContext::sameInstitution($user, $student->institution_id)) {
            return false;
        }
        if ($user->can('inclusion.view')) {
            return true;
        }

        return $user->can('inclusion.view_own') && Student::whereKey($student->id)->linkedTo($user, $this->period($user)->id)->exists();
    }

    public function canCreate(User $user, Student $student): bool
    {
        return $user->can('inclusion.create') && $this->canSee($user, $student) && ($user->can('inclusion.view') || $user->teacherProfile() !== null);
    }

    /** El texto del diagnóstico lo ven quien lo escribió, quienes revisan y la familia; los demás docentes ven la categoría y los ajustes. */
    public function canSeeDiagnosis(User $user, Piar $piar): bool
    {
        return $user->can('inclusion.view') || $piar->created_by === $user->id || $this->isFamily($user, $piar->student);
    }

    public function isFamily(User $user, Student $student): bool
    {
        return $user->person_id !== null && $student->guardians()->where('guardians.person_id', $user->person_id)->exists();
    }

    // ── Consultas ─────────────────────────────────────────────────────────

    /** Lista de PIAR (todo el colegio) o de los estudiantes del docente o de la familia, con búsqueda para crear uno nuevo. */
    public function index(User $user, array $f): array
    {
        abort_unless($user->canAny(['inclusion.view', 'inclusion.view_own']), 403);
        $inst = InstitutionContext::idFor($user);
        $period = $this->period($user);
        $all = $user->can('inclusion.view');
        $mode = $all ? 'all' : ($user->teacherProfile() ? 'teacher' : 'family');
        $piars = Piar::where('academic_period_id', $period->id)->where('institution_id', $inst)->get()->keyBy('student_id');

        $students = Student::with(['person', 'enrollments' => fn ($q) => $q->where('academic_period_id', $period->id)->with('group:id,code')])
            ->where('institution_id', $inst)
            ->whereHas('enrollments', fn ($q) => $q->where('academic_period_id', $period->id)->where('status', 'enrolled'))
            ->when(! $all, fn ($q) => $q->linkedTo($user, $period->id))
            ->when($all && empty($f['search']), fn ($q) => $q->whereIn('id', $piars->keys()))
            ->get();
        if ($search = Str::lower(Str::ascii(trim($f['search'] ?? '')))) {
            $students = $students->filter(fn ($s) => str_contains(Str::lower(Str::ascii($s->person->full_name.' '.$s->student_code.' '.($s->enrollments->first()?->group?->code ?? ''))), $search));
        }
        $rows = $students->map(fn (Student $s) => [
            'student_id' => $s->id, 'name' => $s->person->full_name, 'sort' => $s->person->last_name.' '.$s->person->first_name, 'code' => $s->student_code,
            'group' => $s->enrollments->first()?->group?->code,
            'piar' => isset($piars[$s->id]) ? $this->summary($piars[$s->id]) : null,
        ]);
        if (! empty($f['status'])) {
            $rows = $rows->filter(fn ($r) => $f['status'] === 'none' ? $r['piar'] === null : ($r['piar']['status'] ?? null) === $f['status']);
        }
        $rows = $rows->sortBy(fn ($r) => [$r['piar'] ? 0 : 1, $r['group'], $r['sort']])->values();
        $mine = $all ? $piars : $piars->only($students->pluck('id')->all());

        return [
            'mode' => $mode, 'academic_period' => ['id' => $period->id, 'name' => $period->name],
            'counts' => ['total' => $mine->count(), 'in_review' => $mine->where('status', 'in_review')->count(), 'approved' => $mine->where('status', 'approved')->count(),
                'returned' => $mine->where('status', 'returned')->count(), 'pending_family' => $mine->where('status', 'approved')->whereNull('family_ack_at')->count()],
            'rows' => $rows->take($all && ! empty($f['search']) ? 30 : 400)->values(),
            'can_create' => $user->can('inclusion.create'),
        ];
    }

    public function analyze(string $text): array
    {
        return ['detected' => $this->detector->detect($text), 'categories' => $this->categoryList()];
    }

    public function categoryList(): array
    {
        return collect(PiarCatalog::profiles())->map(fn ($p, $k) => ['key' => $k, 'label' => $p['label'], 'disability' => $p['kind'] === PiarCatalog::DISABILITY])->values()->all();
    }

    /** PIAR del estudiante en el año lectivo actual (o null), con el seguimiento por corte. */
    public function show(User $user, Student $student): array
    {
        abort_unless($this->canSee($user, $student), 403, 'No tiene acceso al PIAR de este estudiante.');
        $period = $this->period($user);
        $enrollment = $student->enrollmentFor($period->id);
        $piar = Piar::with(['author:id,name', 'reviewer:id,name', 'familyAcknowledger:id,name', 'events.user:id,name'])
            ->where('student_id', $student->id)->where('academic_period_id', $period->id)->first();
        $student->loadMissing('person');
        $family = $this->isFamily($user, $student);

        $data = [
            'student' => ['id' => $student->id, 'name' => $student->person->full_name, 'code' => $student->student_code, 'group' => $enrollment?->group?->code],
            'academic_period' => ['id' => $period->id, 'name' => $period->name],
            'enrolled' => $enrollment?->status === 'enrolled',
            'categories' => $this->categoryList(),
            'piar' => null,
            'followup' => null,
            'can' => [
                'create' => $enrollment?->status === 'enrolled' && $this->canCreate($user, $student),
                'review' => false, 'acknowledge' => false, 'see_diagnosis' => false,
            ],
        ];
        if (! $piar) {
            return $data;
        }
        $seeDiagnosis = $this->canSeeDiagnosis($user, $piar);
        $content = $piar->content;
        if (! $seeDiagnosis) {
            $content['annex1']['health']['diagnosis'] = null;
            $content['annex1']['health']['source'] = null;
        }
        $data['piar'] = [
            ...$this->summary($piar),
            'diagnosis' => $seeDiagnosis ? $piar->diagnosis : null,
            'diagnosis_source' => $seeDiagnosis ? $piar->diagnosis_source : null,
            'diagnosis_date' => $piar->diagnosis_date?->toDateString(),
            'has_medical_support' => $piar->has_medical_support,
            'accommodations' => $piar->accommodations,
            'content' => $content,
            'author' => $piar->author?->name,
            'reviewer' => $piar->reviewer?->name, 'reviewed_at' => $piar->reviewed_at?->toIso8601String(), 'review_comment' => $piar->review_comment,
            'family_ack_by' => $piar->familyAcknowledger?->name,
            'events' => $piar->events->sortByDesc('id')->map(fn (PiarEvent $e) => ['action' => PiarEvent::ACTIONS[$e->action] ?? $e->action, 'comment' => $e->comment, 'by' => $e->user?->name, 'at' => $e->created_at?->toIso8601String()])->values(),
        ];
        $data['followup'] = $enrollment ? $this->followup($user, $enrollment, collect($content['annex2']['subjects'])->pluck('offering_id')->all()) : null;
        $data['can'] = [
            'create' => $data['can']['create'],
            'review' => $piar->status === 'in_review' && $user->can('inclusion.review') && InstitutionContext::sameInstitution($user, $piar->institution_id),
            'acknowledge' => $family && $user->can('inclusion.acknowledge') && $piar->isApproved() && $piar->family_ack_at === null,
            'see_diagnosis' => $seeDiagnosis,
        ];

        return $data;
    }

    /** Seguimiento por corte: nota de cada asignatura y valoración automática del efecto de los ajustes. */
    public function followup(User $user, Enrollment $enrollment, array $offeringIds): ?array
    {
        $report = $this->records->grades($user, $enrollment);
        if (! $report) {
            return null;
        }
        $passing = (float) $report['scale']['passing_score'];

        return [
            'assessment_periods' => $report['assessment_periods'],
            'published_only' => $report['published_only'],
            'subjects' => collect($report['subjects'])->where('status', 'active')->map(fn ($s) => [
                'subject' => $s['subject']['name'], 'teacher' => $s['teacher'],
                'periods' => collect($s['periods'])->map(fn ($p) => [
                    'assessment_period_id' => $p['assessment_period_id'], 'score' => $p['score'], 'level' => $p['level'], 'hidden' => $p['hidden'],
                    'valuation' => $p['hidden'] || $p['score'] === null ? null : ($p['score'] >= $passing ? 'Avanza con los ajustes' : 'Revisar los ajustes'),
                ])->values(),
            ])->values(),
            'scale' => $report['scale'],
        ];
    }

    // ── Acciones ──────────────────────────────────────────────────────────

    /**
     * Genera (o regenera) el PIAR a partir del diagnóstico. Si el diagnóstico no se reconoce, el docente elige la categoría;
     * nunca diligencia los formatos.
     *
     * @param  array{diagnosis: string, diagnosis_source?: ?string, diagnosis_date?: ?string, has_medical_support?: bool, categories?: list<string>}  $data
     */
    public function generate(User $user, Student $student, array $data): Piar
    {
        abort_unless($this->canCreate($user, $student), 403, 'No puede generar el PIAR de este estudiante.');
        $period = $this->period($user);
        $enrollment = Enrollment::where('student_id', $student->id)->where('academic_period_id', $period->id)->where('status', 'enrolled')->first();
        if (! $enrollment) {
            throw new BusinessRuleException('El estudiante no está matriculado en el año lectivo actual.', 'not_enrolled');
        }
        $categories = array_column($this->detector->detect($data['diagnosis']), 'key');
        if (! $categories) {
            $categories = array_values(array_intersect($data['categories'] ?? [], array_keys(PiarCatalog::profiles())));
        }
        if (! $categories) {
            throw new BusinessRuleException('No se reconoce el diagnóstico. Escriba el nombre del diagnóstico o su código CIE-10, o elija la categoría.', 'diagnosis_not_recognized');
        }
        $built = $this->generator->build($student, $enrollment, $categories, $data, $user);
        $existing = Piar::where('student_id', $student->id)->where('academic_period_id', $period->id)->first();

        $piar = DB::transaction(function () use ($user, $student, $period, $data, $categories, $built, $existing) {
            $fields = [
                'diagnosis' => trim($data['diagnosis']), 'diagnosis_source' => $data['diagnosis_source'] ?? null, 'diagnosis_date' => $data['diagnosis_date'] ?? null,
                'has_medical_support' => (bool) ($data['has_medical_support'] ?? false), 'categories' => $categories,
                'accommodations' => $built['accommodations'], 'content' => $built['content'], 'status' => 'in_review',
                'review_comment' => null, 'reviewed_by' => null, 'reviewed_at' => null, 'family_ack_by' => null, 'family_ack_at' => null,
                'updated_by' => $user->id, 'generated_at' => now(),
            ];
            if ($existing) {
                $existing->update([...$fields, 'version' => $existing->version + 1]);
                $piar = $existing;
            } else {
                $piar = Piar::create([...$fields, 'institution_id' => $student->institution_id, 'student_id' => $student->id, 'academic_period_id' => $period->id, 'created_by' => $user->id]);
            }
            PiarEvent::create(['piar_id' => $piar->id, 'action' => $existing ? 'regenerated' : 'generated', 'user_id' => $user->id]);
            // La auditoría no guarda el diagnóstico (dato de salud).
            $this->audit->log($existing ? 'piar.regenerated' : 'piar.generated', $piar, [], ['student_id' => $student->id, 'categories' => $categories, 'version' => $piar->version]);

            return $piar;
        });
        self::$accommodationCache = [];
        self::$withPiarCache = [];

        $this->notifications->safely(fn () => $this->notifications->notify(
            $student->institution_id, $this->reviewers($student->institution_id)->reject(fn ($id) => $id === $user->id),
            'piar', 'PIAR para revisar: '.$student->person->full_name, 'Generado a partir del diagnóstico registrado por '.$user->name.'.',
            '/inclusion/'.$student->id, $student->id,
        ));

        return $piar;
    }

    public function review(User $user, Piar $piar, string $decision, ?string $comment): Piar
    {
        abort_unless($user->can('inclusion.review') && InstitutionContext::sameInstitution($user, $piar->institution_id), 403);
        if ($piar->status !== 'in_review') {
            throw new BusinessRuleException('Este PIAR ya fue revisado.', 'already_reviewed');
        }
        if ($decision === 'return' && trim((string) $comment) === '') {
            throw new BusinessRuleException('Escriba qué debe corregirse en el diagnóstico.', 'comment_required');
        }
        $piar->update(['status' => $decision === 'approve' ? 'approved' : 'returned', 'review_comment' => $comment ? trim($comment) : null,
            'reviewed_by' => $user->id, 'reviewed_at' => now()]);
        PiarEvent::create(['piar_id' => $piar->id, 'action' => $decision === 'approve' ? 'approved' : 'returned', 'comment' => $comment, 'user_id' => $user->id]);
        $this->audit->log('piar.'.($decision === 'approve' ? 'approved' : 'returned'), $piar, [], ['student_id' => $piar->student_id]);
        self::$accommodationCache = [];
        self::$withPiarCache = [];

        $student = $piar->student()->with('person')->first();
        $to = collect([$piar->created_by]);
        if ($decision === 'approve') {
            $to = $to->merge($this->familyUsers($student));
        }
        $this->notifications->safely(fn () => $this->notifications->notify(
            $piar->institution_id, $to->filter()->reject(fn ($id) => $id === $user->id),
            'piar', ($decision === 'approve' ? 'PIAR aprobado: ' : 'PIAR devuelto: ').$student->person->full_name,
            $decision === 'approve' ? 'Los ajustes razonables ya se aplican en la plataforma. La familia debe confirmar el acta de acuerdo.' : $comment,
            '/inclusion/'.$student->id, $student->id,
        ));

        return $piar;
    }

    public function acknowledge(User $user, Piar $piar): Piar
    {
        abort_unless($user->can('inclusion.acknowledge') && $this->isFamily($user, $piar->student), 403);
        if (! $piar->isApproved()) {
            throw new BusinessRuleException('El PIAR aún no está aprobado.', 'not_approved');
        }
        if ($piar->family_ack_at) {
            return $piar;
        }
        $piar->update(['family_ack_by' => $user->id, 'family_ack_at' => now()]);
        PiarEvent::create(['piar_id' => $piar->id, 'action' => 'acknowledged', 'user_id' => $user->id]);
        $this->audit->log('piar.acknowledged', $piar, [], ['student_id' => $piar->student_id]);

        return $piar;
    }

    // ── Ajustes que se aplican solos ──────────────────────────────────────

    /**
     * Ajustes vigentes del estudiante (PIAR aprobado del año lectivo de la matrícula), o null.
     *
     * @return array{extra_time_pct: int, extra_days: int, read_aloud: bool, large_text: bool}|null
     */
    public static function accommodationsFor(int $studentId): ?array
    {
        if (! array_key_exists($studentId, self::$accommodationCache)) {
            $piar = Piar::where('student_id', $studentId)->where('status', 'approved')
                ->whereIn('academic_period_id', Enrollment::where('student_id', $studentId)->where('status', 'enrolled')->select('academic_period_id'))
                ->latest('id')->first();
            self::$accommodationCache[$studentId] = $piar?->accommodations;
        }

        return self::$accommodationCache[$studentId];
    }

    /** Fecha de entrega para el estudiante: la de la actividad más los días adicionales de su PIAR. */
    public static function dueFor(?CarbonInterface $due, ?array $acc): ?string
    {
        return $due?->copy()->addDays((int) ($acc['extra_days'] ?? 0))->toDateString();
    }

    /** Estudiantes (ids) con PIAR aprobado en el año lectivo indicado: para la marca en planillas y listas. */
    public static function studentsWithPiar(int $academicPeriodId): array
    {
        return self::$withPiarCache[$academicPeriodId] ??= Piar::where('academic_period_id', $academicPeriodId)->where('status', 'approved')
            ->pluck('student_id')->flip()->map(fn () => true)->all();
    }

    public static function flushCache(): void
    {
        self::$accommodationCache = [];
        self::$withPiarCache = [];
    }

    // ── Apoyo ─────────────────────────────────────────────────────────────

    public function summary(Piar $piar): array
    {
        $catalog = PiarCatalog::profiles();

        return [
            'id' => $piar->id, 'status' => $piar->status, 'status_label' => Piar::STATUSES[$piar->status] ?? $piar->status, 'version' => $piar->version,
            'categories' => collect($piar->categories)->map(fn ($k) => $catalog[$k]['label'] ?? $k)->values(),
            'generated_at' => $piar->generated_at?->toIso8601String(), 'family_ack_at' => $piar->family_ack_at?->toIso8601String(),
        ];
    }

    /** @return Collection<int, int> */
    private function reviewers(int $inst): Collection
    {
        return User::where('institution_id', $inst)->where('is_active', true)->get()->filter(fn (User $u) => $u->can('inclusion.review'))->pluck('id');
    }

    /** @return Collection<int, int> */
    private function familyUsers(Student $student): Collection
    {
        $persons = $student->guardians()->pluck('guardians.person_id');

        return User::whereIn('person_id', $persons)->where('is_active', true)->pluck('id');
    }
}
