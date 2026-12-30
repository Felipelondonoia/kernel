<?php

namespace Database\Seeders;

use App\Models\AcademicLevel;
use App\Models\Assessment;
use App\Models\LessonPlan;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\Resources\QuestionBankService;
use App\Services\Resources\ResourceService;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

/**
 * Recursos de demostración: biblioteca con archivos y enlaces de varios docentes, calificaciones,
 * un recurso destacado y uno retirado por coordinación, publicaciones para los estudiantes,
 * recursos en unidades de planeación y un banco de preguntas. Todo pasa por los servicios reales.
 */
class DemoResourcesSeeder extends Seeder
{
    /** [autor, asignatura, grado (secuencia), título, descripción, temas, visibilidad, archivo|enlace] */
    private const LIBRARY = [
        ['docente@sige.test', 'LEN', 9, 'Guía: el texto argumentativo', 'Estructura (tesis, argumentos, conclusión), conectores y un texto modelo para analizar en clase.', ['texto argumentativo', 'conectores'], 'institution', 'guia-texto-argumentativo.pdf'],
        ['docente@sige.test', 'LEN', 9, 'Taller de comprensión lectora: crónica', 'Lectura de una crónica corta con preguntas literales, inferenciales y críticas.', ['comprensión lectora', 'crónica'], 'area', 'taller-cronica.pdf'],
        ['docente@sige.test', 'LEN', 6, 'Mapa de tipologías textuales', 'Esquema de una página para repasar narrativo, descriptivo, expositivo y argumentativo.', ['tipologías textuales'], 'institution', 'mapa-tipologias.png'],
        ['docente@sige.test', 'LEN', 7, 'Rúbrica de exposición oral', 'Criterios para evaluar y autoevaluar exposiciones: contenido, organización, voz y apoyo visual.', ['oralidad', 'evaluación'], 'institution', 'rubrica-exposicion.pdf'],
        ['docente@sige.test', 'LEN', null, 'Mis apuntes de clase', 'Notas personales de preparación.', ['planeación'], 'private', 'apuntes.pdf'],
        ['docente.4@sige.test', 'ING', 7, 'Listening practice: daily routines', 'Audio corto con preguntas de comprensión sobre rutinas diarias.', ['listening', 'present simple'], 'institution', 'listening-routines.wav'],
        ['docente.1@sige.test', 'MAT', 6, 'Taller de fracciones equivalentes', 'Ejercicios graduados con material concreto y problemas de la vida diaria.', ['fracciones', 'números racionales'], 'area', 'taller-fracciones.pdf'],
        ['docente.2@sige.test', 'MAT', 9, 'Sistemas de ecuaciones 2×2', 'Métodos de igualación, sustitución y gráfico con ejemplos resueltos.', ['ecuaciones', 'álgebra'], 'institution', 'sistemas-ecuaciones.pdf'],
        ['docente.2@sige.test', 'MAT', 9, 'Simulador de funciones lineales', 'Simulador interactivo para explorar pendiente e intercepto.', ['funciones', 'pendiente'], 'institution', 'https://phet.colorado.edu/es/simulations/graphing-lines'],
        ['docente.5@sige.test', 'CNA', 7, 'Guía de laboratorio: la célula', 'Observación de células de cebolla al microscopio, con formato de informe.', ['célula', 'laboratorio'], 'institution', 'guia-celula.pdf'],
        ['docente.6@sige.test', 'SOC', 9, 'Línea de tiempo: independencia de Colombia', 'Hitos de 1781 a 1819 para trabajar en grupos.', ['independencia', 'historia de Colombia'], 'institution', 'linea-tiempo-independencia.pdf'],
        ['docente.6@sige.test', 'SOC', null, 'Contenidos educativos de Colombia Aprende', 'Portal del Ministerio de Educación con recursos por área y grado.', ['portal', 'MEN'], 'institution', 'https://www.colombiaaprende.edu.co/'],
        ['docente.7@sige.test', 'ART', null, 'Video promocional de una academia', 'Enlace con publicidad.', ['publicidad'], 'institution', 'https://www.youtube.com/watch?v=demo-publicidad'],
    ];

    public function run(): void
    {
        $service = app(ResourceService::class);
        $bank = app(QuestionBankService::class);
        Storage::disk(ResourceService::DISK)->deleteDirectory('resources');
        $users = User::whereIn('email', array_merge(array_unique(array_column(self::LIBRARY, 0)), ['coordinacion@sige.test', 'docente.5@sige.test', 'docente.8@sige.test']))->get()->keyBy('email');
        $paula = $users['docente@sige.test'];
        $coord = $users['coordinacion@sige.test'];
        $inst = $paula->institution_id;
        $levels = AcademicLevel::whereHas('program', fn ($q) => $q->where('institution_id', $inst))->pluck('id', 'sequence');
        $subjects = Subject::where('institution_id', $inst)->pluck('id', 'code');

        $made = [];
        foreach (self::LIBRARY as $i => [$email, $subject, $grade, $title, $desc, $tags, $visibility, $source]) {
            $owner = $users[$email];
            $link = str_starts_with($source, 'https://');
            $this->actingAs($owner);
            $r = $service->create($owner, [
                'kind' => $link ? 'link' : 'file', 'title' => $title, 'description' => $desc, 'url' => $link ? $source : null, 'tags' => $tags,
                'subject_id' => $subjects[$subject] ?? null, 'academic_level_id' => $grade ? $levels[$grade] : null, 'visibility' => $visibility,
                'competence' => $subject === 'LEN' ? 'Comprende e interpreta textos con actitud crítica.' : null,
            ], $link ? null : $this->file($source, $title));
            $r->forceFill(['created_at' => Carbon::now()->subDays(40 - $i * 2)])->save();
            $made[$title] = $r;
        }

        // Calificaciones y usos entre docentes.
        $ratings = [
            'Guía: el texto argumentativo' => [['docente.4@sige.test', 5, 'La usé con 901 y funcionó muy bien el texto modelo.'], ['docente.6@sige.test', 5, null], ['coordinacion@sige.test', 4, 'Clara y bien organizada.']],
            'Mapa de tipologías textuales' => [['docente.4@sige.test', 4, null], ['docente.7@sige.test', 4, 'Útil para repaso rápido.']],
            'Taller de fracciones equivalentes' => [['docente.2@sige.test', 5, 'Excelente progresión de dificultad.'], ['docente.8@sige.test', 4, null]],
            'Sistemas de ecuaciones 2×2' => [['docente.1@sige.test', 4, null], ['docente.8@sige.test', 3, 'Faltan ejercicios de aplicación.']],
            'Simulador de funciones lineales' => [['docente.1@sige.test', 5, 'Los estudiantes lo disfrutan.']],
            'Guía de laboratorio: la célula' => [['docente@sige.test', 4, null], ['docente.6@sige.test', 5, null]],
            'Línea de tiempo: independencia de Colombia' => [['docente@sige.test', 5, 'La combiné con la lectura de crónicas.']],
            'Listening practice: daily routines' => [['docente@sige.test', 4, null]],
        ];
        $raters = User::whereIn('email', collect($ratings)->flatten(1)->pluck(0)->unique())->get()->keyBy('email');
        foreach ($ratings as $title => $list) {
            foreach ($list as [$email, $stars, $comment]) {
                $this->actingAs($raters[$email]);
                $service->rate($raters[$email], $made[$title], $stars, $comment);
            }
        }
        foreach (['Guía: el texto argumentativo' => 14, 'Taller de fracciones equivalentes' => 9, 'Sistemas de ecuaciones 2×2' => 6, 'Simulador de funciones lineales' => 11, 'Guía de laboratorio: la célula' => 5, 'Mapa de tipologías textuales' => 8] as $title => $uses) {
            $made[$title]->forceFill(['uses' => $uses])->save();
        }

        // Curaduría: coordinación destaca dos y retira uno.
        $this->actingAs($coord);
        $service->feature($coord, $made['Guía: el texto argumentativo'], true);
        $service->feature($coord, $made['Simulador de funciones lineales'], true);
        $service->remove($coord, $made['Video promocional de una academia'], 'El video contiene publicidad de una academia privada; no es material pedagógico.');

        // La docente demo publica recursos para sus estudiantes de Lengua.
        $this->actingAs($paula);
        $mine = $service->myOfferings($paula)->filter(fn (SubjectOffering $o) => $o->subject->code === 'LEN')->keyBy(fn ($o) => $o->group?->code);
        foreach (['601' => [['Mapa de tipologías textuales', 'Téngalo a mano para el taller del jueves.']], '701' => [['Mapa de tipologías textuales', null], ['Rúbrica de exposición oral', 'Revísela antes de preparar su exposición.']],
            '901' => [['Guía: el texto argumentativo', 'Leer el texto modelo antes de la próxima clase.'], ['Línea de tiempo: independencia de Colombia', 'Para el ensayo argumentativo sobre la independencia.']]] as $group => $items) {
            foreach ($items as [$title, $note]) {
                if ($o = $mine[$group] ?? null) {
                    $service->share($paula, $made[$title], $o->id, $note);
                }
            }
        }

        // Recursos en las unidades del plan en borrador de 901.
        if ($o = $mine['901'] ?? null) {
            $plan = LessonPlan::with('units', 'assessmentPeriod')->where('subject_offering_id', $o->id)->where('status', 'draft')->latest('id')->first();
            if ($plan && ! $plan->assessmentPeriod->isClosed() && $plan->units->isNotEmpty()) {
                $service->attachToUnit($paula, $plan->units->first(), $made['Guía: el texto argumentativo']);
                $service->attachToUnit($paula, $plan->units->first(), $made['Taller de comprensión lectora: crónica']);
            }
        }

        // Banco de preguntas: las de la prueba de Lengua 701 y algunas de Matemáticas.
        $exam = Assessment::whereHas('quiz.questions')->whereIn('subject_offering_id', $mine->pluck('id'))->with('quiz')->first();
        if ($exam) {
            $bank->importFromQuiz($paula, $exam, 'area', 'Comprensión lectora', 'medium');
        }
        $math = $users['docente.1@sige.test'];
        $this->actingAs($math);
        $base = ['subject_id' => $subjects['MAT'], 'academic_level_id' => $levels[6], 'visibility' => 'institution', 'topic' => 'Fracciones'];
        foreach ([
            ['type' => 'single', 'prompt' => '¿Cuánto es 1/2 + 1/4?', 'options' => [['text' => '3/4', 'correct' => true], ['text' => '2/6', 'correct' => false], ['text' => '1/6', 'correct' => false]], 'difficulty' => 'easy'],
            ['type' => 'true_false', 'prompt' => 'Las fracciones 2/4 y 1/2 son equivalentes.', 'options' => [['text' => 'Verdadero', 'correct' => true]], 'difficulty' => 'easy'],
            ['type' => 'short', 'prompt' => 'Simplifique la fracción 6/8.', 'accepted_answers' => ['3/4'], 'difficulty' => 'medium'],
            ['type' => 'single', 'prompt' => 'Juan comió 3/8 de una pizza y Ana 2/8. ¿Qué fracción quedó?', 'options' => [['text' => '3/8', 'correct' => true], ['text' => '5/8', 'correct' => false], ['text' => '1/8', 'correct' => false]], 'difficulty' => 'medium'],
            ['type' => 'single', 'prompt' => '¿Cuál fracción es mayor?', 'options' => [['text' => '5/6', 'correct' => true], ['text' => '3/4', 'correct' => false], ['text' => '2/3', 'correct' => false]], 'difficulty' => 'hard', 'topic' => 'Orden de fracciones'],
        ] as $q) {
            $b = $bank->create($math, [...$base, 'points' => 1, ...$q]);
            $b->forceFill(['uses' => random_int(0, 6)])->save();
        }
        Auth::forgetGuards();
    }

    private function actingAs(User $user): void
    {
        Auth::setUser($user);
    }

    /** Archivo de demostración pequeño (PDF de una página, imagen o audio corto) con datos ficticios. */
    private function file(string $name, string $title): UploadedFile
    {
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $path = tempnam(sys_get_temp_dir(), 'res');
        file_put_contents($path, match ($ext) {
            'pdf' => $this->pdf($title),
            'png' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='),
            default => $this->wav(),
        });

        return new UploadedFile($path, $name, null, null, true);
    }

    private function pdf(string $title): string
    {
        $text = $title;
        $esc = fn (string $s) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
        $content = "BT /F1 20 Tf 60 760 Td ({$esc($text)}) Tj ET\nBT /F1 11 Tf 60 730 Td (".$esc('Material de demostración - Kernel Aula. Datos ficticios.').') Tj ET';
        $content = iconv('UTF-8', 'Windows-1252//TRANSLIT', $content) ?: $content;
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($content)." >>\nstream\n{$content}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];
        $out = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $obj) {
            $offsets[] = strlen($out);
            $out .= ($i + 1)." 0 obj\n{$obj}\nendobj\n";
        }
        $xref = strlen($out);
        $out .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $out .= sprintf("%010d 00000 n \n", $o);
        }

        return $out.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    /** Un segundo de silencio en WAV, como muestra de audio. */
    private function wav(): string
    {
        $samples = str_repeat("\x00\x00", 8000);

        return 'RIFF'.pack('V', 36 + strlen($samples)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16).'data'.pack('V', strlen($samples)).$samples;
    }
}
