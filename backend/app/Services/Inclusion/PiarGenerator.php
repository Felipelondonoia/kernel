<?php

namespace App\Services\Inclusion;

use App\Models\AssessmentPeriod;
use App\Models\Enrollment;
use App\Models\Guardian;
use App\Models\LessonPlan;
use App\Models\Student;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Support\Inclusion\PiarCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Genera los formatos del PIAR (Decreto 1421 de 2017) a partir del diagnóstico y de los datos que ya tiene la plataforma:
 * Anexo 1 (información general), Anexo 2 (ajustes razonables por asignatura) y Anexo 3 (acta de acuerdo).
 * El docente no diligencia los formatos: solo escribe el diagnóstico.
 */
class PiarGenerator
{
    /**
     * @param  list<string>  $categories  claves del catálogo
     * @param  array{diagnosis: string, diagnosis_source?: ?string, diagnosis_date?: ?string, has_medical_support?: bool}  $diagnosis
     * @return array{content: array<string, mixed>, accommodations: array<string, mixed>}
     */
    public function build(Student $student, Enrollment $enrollment, array $categories, array $diagnosis, User $author): array
    {
        $catalog = PiarCatalog::profiles();
        $profiles = collect($categories)->map(fn ($k) => ['key' => $k, ...$catalog[$k]])->values();
        $student->loadMissing(['person', 'profile', 'guardians.person']);
        $enrollment->loadMissing(['group.level', 'group.campus', 'group.shift', 'group.homeroomTeacher.person', 'period']);
        $group = $enrollment->group;
        $person = $student->person;
        $period = $enrollment->period;
        $now = now();
        $flexible = $profiles->contains(fn ($p) => $p['curricular_flexibility']);
        $disabilities = $profiles->where('kind', PiarCatalog::DISABILITY)->reject(fn ($p) => $p['key'] === 'talentos');

        $accommodations = [
            'extra_time_pct' => (int) $profiles->max(fn ($p) => $p['accommodations']['extra_time_pct']),
            'extra_days' => (int) $profiles->max(fn ($p) => $p['accommodations']['extra_days']),
            'read_aloud' => $profiles->contains(fn ($p) => $p['accommodations']['read_aloud']),
            'large_text' => $profiles->contains(fn ($p) => $p['accommodations']['large_text']),
        ];

        $guardians = $student->guardians->sortByDesc(fn (Guardian $g) => (int) $g->pivot->is_primary)->values();
        $history = Enrollment::with(['period:id,name', 'group:id,code'])->where('student_id', $student->id)->orderBy('enrolled_at')->get()
            ->map(fn (Enrollment $e) => ['year' => $e->period?->name, 'group' => $e->group?->code, 'status' => $e->status === 'enrolled' ? 'Matriculado' : ($e->status === 'withdrawn' ? 'Retirado' : $e->status)])->values()->all();
        $attendance = DB::table('attendance_records as r')->join('student_subject_enrollments as s', 's.id', '=', 'r.student_subject_enrollment_id')
            ->where('s.enrollment_id', $enrollment->id)->selectRaw("count(*) as total, sum(r.status = 'absent') as absent")->first();

        $corte = AssessmentPeriod::where('academic_period_id', $period->id)->where('starts_on', '<=', $now->toDateString())->orderByDesc('sequence')->first()
            ?? AssessmentPeriod::where('academic_period_id', $period->id)->orderBy('sequence')->first();
        $offerings = SubjectOffering::with(['subject.area', 'leadAssignment.teacher.person'])
            ->whereIn('id', DB::table('student_subject_enrollments')->where('enrollment_id', $enrollment->id)->where('status', 'active')->pluck('subject_offering_id'))
            ->get()->sortBy(fn ($o) => $o->subject->name)->values();
        $plans = LessonPlan::whereIn('subject_offering_id', $offerings->pluck('id'))->get()->groupBy('subject_offering_id');

        $subjects = $offerings->map(function (SubjectOffering $o) use ($profiles, $plans, $corte, $flexible) {
            $planSet = $plans[$o->id] ?? collect();
            $plan = $planSet->firstWhere('assessment_period_id', $corte?->id) ?? $planSet->sortByDesc('assessment_period_id')->first();
            $base = trim((string) ($plan?->competencies ?: $plan?->dba));
            $objectives = $base === ''
                ? 'Los definidos en el plan de área de '.$o->subject->name.' para el grado.'
                : ($flexible ? 'Se priorizan los aprendizajes esenciales del periodo: ' : 'Los mismos del grupo, con los ajustes de este plan: ').$this->clip($base, 420);
            // Lo propio de la asignatura (p. ej. Inglés) prevalece sobre lo del área (Humanidades).
            $area = $profiles->flatMap(fn ($p) => $p['by_area'][$o->subject->code] ?? ($p['by_area'][$o->subject->area?->code] ?? []))->unique()->values()->all();

            return [
                'offering_id' => $o->id, 'subject' => $o->subject->name, 'area' => $o->subject->area?->name,
                'teacher' => $o->leadAssignment?->teacher->person->full_name, 'objectives' => $objectives,
                'plan_source' => $plan ? ($plan->status === 'approved' ? 'Plan aprobado' : 'Plan en elaboración') : null,
                'area_adjustments' => $area,
            ];
        })->all();

        $platform = array_values(array_filter([
            $accommodations['extra_time_pct'] > 0 ? "Pruebas en línea: {$accommodations['extra_time_pct']} % más del tiempo límite." : null,
            $accommodations['extra_days'] > 0 ? "Entregas de tareas: {$accommodations['extra_days']} ".($accommodations['extra_days'] === 1 ? 'día adicional' : 'días adicionales').' sin marcarse como tarde.' : null,
            $accommodations['read_aloud'] ? 'Lectura en voz alta de los enunciados en las pruebas en línea.' : null,
            $accommodations['large_text'] ? 'Letra ampliada en las actividades y pruebas en línea.' : null,
            'Marca «PIAR» junto a su nombre en las planillas y listas de clase de sus docentes.',
        ]));

        $merge = fn (string $k) => $profiles->flatMap(fn ($p) => $p[$k])->unique()->values()->all();
        $age = $person->birth_date ? Carbon::parse($person->birth_date)->diffInYears($now) : null;

        return [
            'accommodations' => $accommodations,
            'content' => [
                'generated_at' => $now->toIso8601String(),
                'institution' => DB::table('institutions')->where('id', $student->institution_id)->value('name'),
                'academic_period' => $period->name,
                'annex1' => [
                    'student' => [
                        'name' => $person->full_name, 'document' => trim(($person->document_type?->value ?? '').' '.($person->document_number ?? '')),
                        'birth_date' => $person->birth_date ? Carbon::parse($person->birth_date)->toDateString() : null, 'age' => $age === null ? null : (int) floor($age),
                        'sex' => ['F' => 'Femenino', 'M' => 'Masculino'][$person->sex] ?? null, 'code' => $student->student_code,
                        'grade' => $group?->level?->name, 'group' => $group?->code, 'campus' => $group?->campus?->name, 'shift' => $group?->shift?->name,
                        'homeroom_teacher' => $group?->homeroomTeacher?->person->full_name, 'admission_date' => $student->admission_date?->toDateString(), 'previous_school' => $student->previous_school,
                    ],
                    'guardians' => $guardians->map(fn (Guardian $g) => [
                        'name' => $g->person->full_name, 'relationship' => Guardian::RELATIONSHIPS[$g->pivot->relationship] ?? $g->pivot->relationship,
                        'phone' => $g->person->mobile ?: $g->person->phone, 'primary' => (bool) $g->pivot->is_primary, 'lives_with' => (bool) $g->pivot->lives_with_student,
                    ])->all(),
                    'health' => [
                        'insurer' => $student->profile?->health_insurer, 'diagnosis' => $diagnosis['diagnosis'],
                        'source' => $diagnosis['diagnosis_source'] ?? null, 'date' => $diagnosis['diagnosis_date'] ?? null,
                        'has_medical_support' => (bool) ($diagnosis['has_medical_support'] ?? false),
                        'categories' => $profiles->map(fn ($p) => ['key' => $p['key'], 'label' => $p['label'], 'disability' => $p['kind'] === PiarCatalog::DISABILITY])->all(),
                        'multiple' => $disabilities->count() >= 2,
                    ],
                    'education' => [
                        'history' => $history,
                        'attendance_pct' => $attendance && $attendance->total ? round(100 - $attendance->absent * 100 / $attendance->total, 1) : null,
                    ],
                    'reported_by' => $author->name,
                ],
                'annex2' => [
                    'characterization' => $profiles->map(fn ($p) => ['label' => $p['label'], 'text' => $p['description']])->all(),
                    'curricular_flexibility' => $flexible,
                    'barriers' => $merge('barriers'),
                    'supports' => $merge('supports'),
                    'curricular' => $merge('curricular'),
                    'didactic' => $merge('didactic'),
                    'evaluative' => $merge('evaluative'),
                    'subjects' => $subjects,
                    'home' => $merge('home'),
                    'platform' => $platform,
                    'review' => 'El PIAR se revisa al cierre de cada periodo con el seguimiento por asignatura y se actualiza al iniciar cada año lectivo.',
                ],
                'annex3' => [
                    'commitments' => [
                        'institution' => PiarCatalog::INSTITUTION_COMMITMENTS,
                        'family' => array_values(array_unique([...PiarCatalog::FAMILY_COMMITMENTS, ...$merge('family')])),
                        'student' => PiarCatalog::STUDENT_COMMITMENTS,
                    ],
                    'participants' => array_values(array_filter([
                        ['role' => 'Docente que reporta', 'name' => $author->name],
                        $group?->homeroomTeacher ? ['role' => 'Director de grupo', 'name' => $group->homeroomTeacher->person->full_name] : null,
                        ...$guardians->take(2)->map(fn (Guardian $g) => ['role' => 'Acudiente ('.mb_strtolower(Guardian::RELATIONSHIPS[$g->pivot->relationship] ?? 'acudiente').')', 'name' => $g->person->full_name])->all(),
                        ['role' => 'Estudiante', 'name' => $person->full_name],
                    ])),
                ],
            ],
        ];
    }

    private function clip(string $text, int $max): string
    {
        $text = preg_replace('/\s+/', ' ', $text);

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max - 1)).'…' : $text;
    }
}
