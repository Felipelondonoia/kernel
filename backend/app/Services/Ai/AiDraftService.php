<?php

namespace App\Services\Ai;

use App\Models\AcademicGroup;
use App\Models\Assessment;
use App\Models\AssessmentPeriod;
use App\Models\Enrollment;
use App\Models\GradingScale;
use App\Models\LessonPlan;
use App\Models\Piar;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use App\Services\Ai\Templates\CommissionMinutes;
use App\Services\Ai\Templates\PiarEasyRead;
use App\Services\Ai\Templates\PlanDraft;
use App\Services\Ai\Templates\QuizQuestions;
use App\Services\Ai\Templates\ReportComment;
use App\Services\Ai\Templates\SubmissionFeedback;
use App\Services\Analytics\AnalyticsScope;
use App\Services\Analytics\CommissionService;
use App\Services\AuditLogger;
use App\Services\Documents\DocumentService;
use App\Services\Evaluation\EvaluationGuard;
use App\Services\Inclusion\PiarService;
use App\Services\Planning\LessonPlanService;
use App\Support\InstitutionContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Arma el contexto de cada función de IA desde los datos del módulo, con los mismos permisos del módulo,
 * y entrega un borrador listo para el formulario. Nada se guarda sin la aprobación de la persona,
 * salvo la lectura fácil del PIAR, que se guarda solo cuando orientación la acepta (acceptPiarEasyRead).
 */
class AiDraftService
{
    public function __construct(
        private readonly AiEngine $engine,
        private readonly LessonPlanService $plans,
        private readonly EvaluationGuard $evaluation,
        private readonly DocumentService $documents,
        private readonly CommissionService $commission,
        private readonly PiarService $piars,
        private readonly AuditLogger $audit,
    ) {}

    // ── Planear ──────────────────────────────────────────────────────────

    public function planDraft(User $user, LessonPlan $plan, ?string $focus): array
    {
        $plan->loadMissing(['offering.subject.area', 'offering.group.level', 'assessmentPeriod']);
        $offering = $plan->offering;
        if (! $this->plans->canEdit($user, $offering)) {
            throw new AuthorizationException('Solo el docente titular de la asignatura puede usar el copiloto en este plan.');
        }
        $corte = $plan->assessmentPeriod;
        $weeks = $this->weeks($corte->starts_on, $corte->ends_on);
        $levels = GradingScale::defaultFor($offering->institution_id)->levels->sortByDesc('min_score')->values();

        // Contenidos del propio colegio como contexto: los planes más recientes de la misma asignatura y grado.
        $previous = LessonPlan::with(['units', 'assessmentPeriod.academicPeriod', 'offering.group'])
            ->where('institution_id', $offering->institution_id)->where('id', '!=', $plan->id)
            ->whereHas('offering', fn ($q) => $q->where('subject_id', $offering->subject_id)
                ->whereHas('group', fn ($g) => $g->where('academic_level_id', $offering->group->academic_level_id)))
            ->where(fn ($q) => $q->whereNotNull('competencies')->orWhereHas('units'))
            ->orderByRaw("status = 'approved' desc")->latest('updated_at')->limit(2)->get();

        $lines = [
            "Asignatura: {$offering->subject->name}".($offering->subject->area ? " (área: {$offering->subject->area->name})" : ''),
            'Grado: '.($offering->group->level?->name ?? $offering->group->code).' · Intensidad: '.($offering->weekly_hours ?? '—').' horas semanales',
            "Corte: {$corte->name} ({$corte->starts_on->toDateString()} a {$corte->ends_on->toDateString()})",
            "Semanas disponibles: {$weeks}",
            'Escala institucional (de mayor a menor):',
            ...$levels->map(fn ($l) => "- Nivel: {$l->name}")->all(),
        ];
        if ($focus) {
            $lines[] = "Indicaciones del docente: {$focus}";
        }
        foreach ($previous as $i => $p) {
            $lines[] = "\nPlan anterior ".($i + 1)." ({$p->assessmentPeriod->name}, {$p->assessmentPeriod->academicPeriod?->name}):";
            foreach (LessonPlan::CONTENT as $f) {
                if ($f !== 'performance_levels' && filled($p->{$f})) {
                    $lines[] = "  {$f}: ".Str::limit((string) $p->{$f}, 600);
                }
            }
            foreach ($p->units as $u) {
                $lines[] = "  unidad: {$u->title} — ".Str::limit((string) $u->topics, 200);
            }
        }

        $r = $this->engine->generate($user, new PlanDraft, implode("\n", $lines), new Anonymizer, $plan);
        $d = $r['draft'];

        // Fechas de cada unidad repartidas en el corte según las semanas propuestas.
        $units = [];
        $cursor = $corte->starts_on->copy();
        $list = array_values(array_filter($d['units'] ?? [], fn ($u) => filled($u['title'] ?? null)));
        foreach (array_slice($list, 0, 12) as $k => $u) {
            $w = max(1, (int) ($u['weeks'] ?? 1));
            $end = $k === count($list) - 1 || $k === 11 ? $corte->ends_on->copy() : $cursor->copy()->addWeeks($w)->subDay();
            $end = $end->greaterThan($corte->ends_on) ? $corte->ends_on->copy() : $end;
            if ($cursor->greaterThan($corte->ends_on)) {
                $cursor = $corte->ends_on->copy();
            }
            $units[] = ['title' => Str::limit(trim($u['title']), 150, ''), 'topics' => trim((string) ($u['topics'] ?? '')), 'starts_on' => $cursor->toDateString(), 'ends_on' => $end->toDateString()];
            $cursor = $end->copy()->addDay();
        }
        $byLevel = collect($d['performance_levels'] ?? [])->mapWithKeys(fn ($x) => [mb_strtolower(trim($x['level'] ?? '')) => trim($x['description'] ?? '')]);

        return [
            'generation_id' => $r['generation_id'],
            'draft' => [
                ...collect(['competencies', 'standards', 'dba', 'criteria', 'evidences', 'methodology', 'resources'])
                    ->mapWithKeys(fn ($f) => [$f => Str::limit(trim((string) ($d[$f] ?? '')), $f === 'resources' ? 3000 : 5000, '')])->all(),
                'performance_levels' => $levels->mapWithKeys(fn ($l) => [$l->name => Str::limit($byLevel[mb_strtolower($l->name)] ?? '', 1000, '')])->all(),
                'units' => $units,
            ],
            'context' => ['previous_plans' => $previous->count()],
        ];
    }

    // ── Evaluar ──────────────────────────────────────────────────────────

    public function quizQuestions(User $user, Assessment $assessment, array $input): array
    {
        $assessment->loadMissing(['offering.subject', 'offering.group.level']);
        $this->evaluation->assertManage($user, $assessment->offering);
        $types = array_values(array_intersect(['single', 'true_false', 'short'], $input['types']));
        $lines = [
            "Asignatura: {$assessment->offering->subject->name} · Grado: ".($assessment->offering->group->level?->name ?? ''),
            "Actividad: {$assessment->title}".($assessment->description ? " — {$assessment->description}" : ''),
            "Tema: {$input['topic']}",
            "Número de preguntas: {$input['count']}",
            'Tipos: '.implode(', ', $types),
            'Dificultad: '.['basic' => 'básica', 'medium' => 'media', 'advanced' => 'avanzada'][$input['difficulty']],
        ];
        $r = $this->engine->generate($user, new QuizQuestions, implode("\n", $lines), new Anonymizer, $assessment);

        $questions = collect($r['draft']['questions'] ?? [])->filter(fn ($q) => in_array($q['type'] ?? null, $types, true) && filled($q['prompt'] ?? null))
            ->take((int) $input['count'])->map(function ($q) {
                $base = ['type' => $q['type'], 'prompt' => Str::limit(trim($q['prompt']), 2000, ''), 'points' => 1];

                return match ($q['type']) {
                    'true_false' => $base + ['options' => [['text' => 'Verdadero', 'correct' => (bool) $q['is_true']], ['text' => 'Falso', 'correct' => ! $q['is_true']]], 'accepted_answers' => null],
                    'short' => $base + ['options' => null, 'accepted_answers' => array_values(array_slice(array_filter(array_map('trim', $q['accepted_answers'] ?? [])), 0, 10))],
                    default => $base + ['options' => $this->singleOptions($q['options'] ?? []), 'accepted_answers' => null],
                };
            })->filter(fn ($q) => $q['type'] !== 'single' || count($q['options']) >= 2)->values()->all();

        return ['generation_id' => $r['generation_id'], 'draft' => ['questions' => $questions]];
    }

    private function singleOptions(array $options): array
    {
        $opts = array_values(array_slice(array_filter($options, fn ($o) => filled($o['text'] ?? null)), 0, 6));
        $first = array_search(true, array_column($opts, 'correct'), true);

        return array_map(fn ($o, $i) => ['text' => Str::limit(trim($o['text']), 500, ''), 'correct' => $i === ($first === false ? 0 : $first)], $opts, array_keys($opts));
    }

    public function submissionFeedback(User $user, Submission $submission): array
    {
        $submission->loadMissing(['assessment.offering.subject', 'assessment.offering.group.level', 'assessment.rubric.criteria', 'sse.enrollment.student.person']);
        $assessment = $submission->assessment;
        $this->evaluation->assertManage($user, $assessment->offering);
        $person = $submission->sse->enrollment->student->person;
        $anon = new Anonymizer;
        $anon->person('[ESTUDIANTE]', $person->full_name, $person->document_number, array_filter([$person->first_name ?? null, trim(($person->first_name ?? '').' '.($person->last_name ?? ''))]));

        $lines = [
            "Asignatura: {$assessment->offering->subject->name} · Grado: ".($assessment->offering->group->level?->name ?? ''),
            "Actividad: {$assessment->title}",
            'Instrucciones de la actividad: '.($assessment->description ?: 'sin instrucciones escritas'),
        ];
        $rubric = $assessment->rubric;
        if ($rubric) {
            $names = collect($rubric->levels)->pluck('name');
            $lines[] = 'Rúbrica:';
            foreach ($rubric->criteria as $c) {
                $desc = collect($c->descriptors ?? [])->map(fn ($d, $i) => ($names[$i] ?? 'Nivel '.($i + 1)).': '.$d)->implode(' / ');
                $lines[] = "- Criterio: {$c->title} | Niveles: ".$names->reverse()->implode(', ')." | Descriptores: {$desc}";
            }
        }
        $body = trim((string) $submission->body);
        $lines[] = "\nEntrega del estudiante:";
        $lines[] = $body !== '' ? Str::limit($body, 12000) : '(sin texto escrito)';
        if ($submission->file_name) {
            $lines[] = '(Adjuntó un archivo que no se envía a la IA; el docente debe revisarlo.)';
        }

        $r = $this->engine->generate($user, new SubmissionFeedback, implode("\n", $lines), $anon, $submission);
        $suggestions = [];
        if ($rubric) {
            $names = collect($rubric->levels)->pluck('name')->map(fn ($n) => mb_strtolower($n));
            foreach ($r['draft']['suggested_levels'] ?? [] as $s) {
                $c = $rubric->criteria->first(fn ($c) => mb_strtolower(trim($c->title)) === mb_strtolower(trim($s['criterion'] ?? '')));
                $idx = $names->search(mb_strtolower(trim($s['level'] ?? '')));
                if ($c && $idx !== false) {
                    $suggestions[] = ['criterion_id' => $c->id, 'criterion' => $c->title, 'level_index' => $idx, 'level' => $rubric->levels[$idx]['name'], 'reason' => trim($s['reason'] ?? '')];
                }
            }
        }

        return ['generation_id' => $r['generation_id'], 'draft' => [
            'feedback' => Str::limit(str_replace('[ESTUDIANTE]', $person->first_name ?? 'estudiante', trim($r['draft']['feedback'] ?? '')), 3000, ''),
            'suggested_levels' => $suggestions,
            'has_file' => (bool) $submission->file_name,
        ]];
    }

    // ── Documentos ───────────────────────────────────────────────────────

    public function reportComment(User $user, Enrollment $enrollment, AssessmentPeriod $period, ?string $notes): array
    {
        $enrollment->loadMissing(['group', 'student.person']);
        $group = $enrollment->group;
        if (! $this->documents->canComment($user, $group)) {
            throw new AuthorizationException('Solo el director del grupo o coordinación escriben las observaciones del boletín.');
        }
        abort_unless($period->academic_period_id === $group->academic_period_id, 422, 'El corte no pertenece al año del grupo.');
        $scope = AnalyticsScope::for($user, $group->academic_period_id, ['analytics.view', 'analytics.reports', 'documents.comment']);
        $data = $this->commission->consolidated($scope, $group->id, $period);
        $row = collect($data['students'])->firstWhere('student_id', $enrollment->student_id);
        if (! $row || collect($row['scores'])->filter(fn ($v) => $v !== null)->isEmpty()) {
            throw new AiException('not_enough_context', 'El estudiante aún no tiene notas en este corte para redactar la observación.');
        }
        $scale = GradingScale::defaultFor($group->institution_id);
        $level = fn (?float $v) => $v === null ? 'sin nota' : ($scale->levels->first(fn ($l) => $v >= (float) $l->min_score && $v <= (float) $l->max_score)?->name ?? '');
        $person = $enrollment->student->person;
        $anon = new Anonymizer;
        $anon->person('[ESTUDIANTE]', $person->full_name, $person->document_number, array_filter([$person->first_name ?? null]));

        $lines = ["Grado: {$group->code} · Corte: {$period->name}", 'Notas del corte por asignatura:'];
        foreach ($data['subjects'] as $s) {
            $v = $row['scores'][$s['offering_id']] ?? null;
            $lines[] = "- {$s['name']}: ".($v === null ? 'sin nota' : number_format($v, 1).' ('.$level($v).')');
        }
        $lines[] = 'Promedio: '.($row['average'] === null ? '—' : number_format($row['average'], 2)).' · Asignaturas en desempeño bajo: '.$row['failing'];
        if ($notes) {
            $lines[] = "Notas del director de grupo: {$notes}";
        }

        $r = $this->engine->generate($user, new ReportComment, implode("\n", $lines), $anon, $enrollment);
        $comment = str_replace('[ESTUDIANTE]', $person->first_name ?? 'El estudiante', trim($r['draft']['comment'] ?? ''));

        return ['generation_id' => $r['generation_id'], 'draft' => ['comment' => Str::limit($comment, 1000, '')]];
    }

    // ── Analítica ────────────────────────────────────────────────────────

    public function commissionMinutes(User $user, AnalyticsScope $scope, int $groupId, ?AssessmentPeriod $corte): array
    {
        $data = $this->commission->consolidated($scope, $groupId, $corte);
        if (collect($data['students'])->isEmpty()) {
            throw new AiException('not_enough_context', 'El grupo no tiene notas para redactar el acta.');
        }
        $students = collect($data['students']);
        $subjects = collect($data['subjects'])->keyBy('offering_id');
        $passing = $data['rule']['passing_score'];
        $anon = new Anonymizer;
        $ids = Student::with('person')->whereIn('id', $students->pluck('student_id'))->get()->keyBy('id');

        $lines = [
            "Grupo: {$data['group']['code']} ({$data['group']['level']}) · Año: {$data['academic_period']['name']}",
            $data['final'] ? 'Comisión de cierre de año (promoción).' : "Comisión del corte: {$data['assessment_period']['name']}.",
            "Nota mínima aprobatoria: {$passing}. Regla de no promoción: {$data['rule']['fail_year_subjects']} o más asignaturas perdidas.",
            "Estudiantes: {$students->count()}. Promedio del grupo: ".($students->pluck('average')->filter()->avg() ? number_format($students->pluck('average')->filter()->avg(), 2) : '—'),
            'Asignaturas con más desempeños bajos:',
            ...collect($data['by_subject'])->sortByDesc('failing')->take(5)->map(fn ($b) => "- {$subjects[$b['offering_id']]['name']}: {$b['failing']} en Bajo, promedio ".($b['average'] ?? '—'))->all(),
            'Estudiantes con desempeño bajo:',
        ];
        $n = 0;
        foreach ($students->where('failing', '>', 0)->sortByDesc('failing') as $s) {
            $label = '[ESTUDIANTE_'.(++$n).']';
            $p = $ids[$s['student_id']]?->person;
            $anon->person($label, $p?->full_name, $p?->document_number, array_filter([$s['student']]));
            $low = collect($s['scores'])->filter(fn ($v) => $v !== null && $v < $passing)->keys()->map(fn ($k) => $subjects[$k]['name'] ?? '')->implode(', ');
            $lines[] = "- {$label}: promedio {$s['average']}".($s['status_label'] ? ", {$s['status_label']}" : '').". Bajo en: {$low}";
        }
        if ($n === 0) {
            $lines[] = '- Ninguno.';
        }

        $r = $this->engine->generate($user, new CommissionMinutes, implode("\n", $lines), $anon, AcademicGroup::find($groupId));
        $d = $r['draft'];

        return ['generation_id' => $r['generation_id'], 'draft' => [
            'introduction' => $d['introduction'] ?? '', 'general_analysis' => $d['general_analysis'] ?? '',
            'cases' => array_values($d['cases'] ?? []), 'commitments' => array_values($d['commitments'] ?? []), 'closing' => $d['closing'] ?? '',
        ]];
    }

    // ── Inclusión (PIAR) ─────────────────────────────────────────────────

    public function piarEasyRead(User $user, Piar $piar): array
    {
        $piar->loadMissing('student.person');
        $this->assertPiarEditor($user, $piar);
        $c = $piar->content ?? [];
        $a2 = $c['annex2'] ?? [];
        $person = $piar->student->person;
        $anon = new Anonymizer;
        $anon->person('[ESTUDIANTE]', $person->full_name, $person->document_number, array_filter([$person->first_name ?? null]));

        // Solo los textos de ajustes del PIAR; no se envían el diagnóstico, la EPS ni los datos de contacto.
        $list = fn (string $title, array $items) => $items ? "{$title}:\n".collect($items)->map(fn ($x) => '- '.(is_array($x) ? ($x['text'] ?? implode(' ', $x)) : $x))->implode("\n") : null;
        $subjects = collect($a2['subjects'] ?? [])->filter(fn ($s) => ! empty($s['area_adjustments']))->map(fn ($s) => ($s['subject'] ?? 'Asignatura').': '.collect($s['area_adjustments'])->take(3)->implode('; '))->take(10)->all();
        $lines = array_filter([
            'Estudiante: [ESTUDIANTE]. Año: '.($c['academic_period'] ?? ''),
            $list('Barreras', $a2['barriers'] ?? []),
            $list('Apoyos', $a2['supports'] ?? []),
            $list('Ajustes curriculares', $a2['curricular'] ?? []),
            $list('Ajustes didácticos', $a2['didactic'] ?? []),
            $list('Ajustes en la evaluación', $a2['evaluative'] ?? []),
            $list('Ajustes por asignatura', $subjects),
            $list('Ajustes en la plataforma', $a2['platform'] ?? []),
            $list('Recomendaciones para el hogar', $a2['home'] ?? []),
            $list('Compromisos de la familia', $c['annex3']['commitments']['family'] ?? []),
            $list('Compromisos del estudiante', $c['annex3']['commitments']['student'] ?? []),
        ]);

        $r = $this->engine->generate($user, new PiarEasyRead, implode("\n\n", $lines), $anon, $piar);
        $name = $person->first_name ?? 'el estudiante';
        $fix = fn ($v) => is_array($v) ? array_values(array_map(fn ($x) => str_replace('[ESTUDIANTE]', $name, trim((string) $x)), $v)) : str_replace('[ESTUDIANTE]', $name, trim((string) $v));

        return ['generation_id' => $r['generation_id'], 'draft' => [
            'summary' => $fix($r['draft']['summary'] ?? ''), 'school_actions' => $fix($r['draft']['school_actions'] ?? []),
            'family_actions' => $fix($r['draft']['family_actions'] ?? []), 'student_actions' => $fix($r['draft']['student_actions'] ?? []),
        ]];
    }

    /** Guarda en el PIAR la versión en lectura fácil que la persona revisó (y pudo editar). */
    public function acceptPiarEasyRead(User $user, Piar $piar, array $data): Piar
    {
        $piar->loadMissing('student');
        $this->assertPiarEditor($user, $piar);
        $content = $piar->content ?? [];
        $content['easy_read'] = [
            'summary' => $data['summary'],
            'school_actions' => array_values(array_filter($data['school_actions'])),
            'family_actions' => array_values(array_filter($data['family_actions'])),
            'student_actions' => array_values(array_filter($data['student_actions'] ?? [])),
            'approved_by' => $user->name, 'approved_at' => now()->toIso8601String(), 'ai_assisted' => true,
        ];
        $piar->update(['content' => $content, 'updated_by' => $user->id]);
        $this->audit->log('piar.easy_read_saved', $piar, [], ['student_id' => $piar->student_id]);

        return $piar;
    }

    private function assertPiarEditor(User $user, Piar $piar): void
    {
        if (! InstitutionContext::sameInstitution($user, $piar->institution_id) || ! $this->piars->canCreate($user, $piar->student)) {
            throw new AuthorizationException('No puede preparar la lectura fácil de este PIAR.');
        }
    }

    private function weeks(Carbon $from, Carbon $to): int
    {
        return max(1, (int) ceil(($from->diffInDays($to) + 1) / 7));
    }
}
