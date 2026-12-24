<?php

namespace App\Services\Students;

use App\Enums\DocumentType;
use App\Exceptions\BusinessRuleException;
use App\Models\AcademicGroup;
use App\Models\Guardian;
use App\Models\Student;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Importación masiva desde CSV (Excel → «Guardar como CSV»). Se valida el archivo completo y,
 * si hay un solo error, no se importa nada: el colegio corrige el archivo y lo vuelve a cargar.
 */
class StudentImportService
{
    public const MAX_ROWS = 2000;

    /** Columna del archivo => clave interna. Encabezados sin tildes ni mayúsculas. */
    public const COLUMNS = [
        'tipo_documento' => 'document_type', 'numero_documento' => 'document_number',
        'primer_nombre' => 'first_name', 'segundo_nombre' => 'middle_name',
        'primer_apellido' => 'last_name', 'segundo_apellido' => 'second_last_name',
        'fecha_nacimiento' => 'birth_date', 'sexo' => 'sex', 'codigo' => 'student_code', 'grupo' => 'group',
        'direccion' => 'address', 'ciudad' => 'city',
        'acudiente_tipo_documento' => 'g_document_type', 'acudiente_documento' => 'g_document_number',
        'acudiente_nombres' => 'g_first_name', 'acudiente_apellidos' => 'g_last_name',
        'acudiente_parentesco' => 'g_relationship', 'acudiente_celular' => 'g_mobile', 'acudiente_correo' => 'g_email',
    ];

    public const REQUIRED = ['tipo_documento', 'numero_documento', 'primer_nombre', 'primer_apellido'];

    public function __construct(
        private readonly StudentService $students,
        private readonly EnrollmentService $enrollments,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{total: int, valid: int, errors: list<array{row: int, column: string, message: string}>, created: int, preview: list<array<string, mixed>>}
     */
    public function import(int $institutionId, int $academicPeriodId, string $path, bool $dryRun): array
    {
        $rows = $this->read($path);
        $groups = AcademicGroup::where('academic_period_id', $academicPeriodId)->where('institution_id', $institutionId)->where('is_active', true)->get()->keyBy(fn ($g) => mb_strtoupper($g->code));
        $errors = [];
        $seenDocs = [];
        $seenCodes = [];
        $perGroup = [];
        $clean = [];

        foreach ($rows as $i => $raw) {
            $line = $i + 2; // fila 1 = encabezados
            $r = $this->normalize($raw);
            $v = Validator::make($r, [
                'document_type' => ['required', Rule::enum(DocumentType::class)],
                'document_number' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/'],
                'first_name' => ['required', 'string', 'max:80'],
                'middle_name' => ['nullable', 'string', 'max:80'],
                'last_name' => ['required', 'string', 'max:80'],
                'second_last_name' => ['nullable', 'string', 'max:80'],
                'birth_date' => ['nullable', 'date', 'before:today', 'after:-30 years'],
                'sex' => ['nullable', Rule::in(['F', 'M', 'X'])],
                'student_code' => ['nullable', 'string', 'max:30'],
                'address' => ['nullable', 'string', 'max:200'],
                'city' => ['nullable', 'string', 'max:100'],
                'g_document_type' => ['nullable', 'required_with:g_document_number', Rule::enum(DocumentType::class)],
                'g_document_number' => ['nullable', 'required_with:g_first_name', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/'],
                'g_first_name' => ['nullable', 'required_with:g_document_number', 'string', 'max:80'],
                'g_last_name' => ['nullable', 'required_with:g_document_number', 'string', 'max:80'],
                'g_relationship' => ['nullable', 'required_with:g_document_number', Rule::in(array_keys(Guardian::RELATIONSHIPS))],
                'g_mobile' => ['nullable', 'string', 'max:30'],
                'g_email' => ['nullable', 'email', 'max:150'],
            ], [
                'document_type.enum' => 'Tipo de documento no válido (use CC, TI, RC, CE, PA o PPT).',
                'g_relationship.in' => 'Parentesco no válido (madre, padre, abuela, abuelo, tia, tio, hermana, hermano, tutor_legal, otro…).',
                'sex.in' => 'Use F, M o X.',
                'birth_date.date' => 'Fecha no válida (use AAAA-MM-DD o DD/MM/AAAA).',
            ]);
            foreach ($v->errors()->messages() as $field => $msgs) {
                $errors[] = ['row' => $line, 'column' => array_search($field, self::COLUMNS, true) ?: $field, 'message' => $msgs[0]];
            }

            $docKey = ($r['document_type'] ?? '').':'.($r['document_number'] ?? '');
            if (isset($seenDocs[$docKey])) {
                $errors[] = ['row' => $line, 'column' => 'numero_documento', 'message' => "Documento repetido en el archivo (fila {$seenDocs[$docKey]})."];
            } elseif (! empty($r['document_number']) && Student::whereHas('person', fn ($p) => $p->where('institution_id', $institutionId)
                ->where('document_type', $r['document_type'])->where('document_number', $r['document_number']))->exists()) {
                $errors[] = ['row' => $line, 'column' => 'numero_documento', 'message' => 'Ya existe un estudiante con este documento.'];
            }
            $seenDocs[$docKey] ??= $line;

            if (! empty($r['student_code'])) {
                if (isset($seenCodes[$r['student_code']])) {
                    $errors[] = ['row' => $line, 'column' => 'codigo', 'message' => "Código repetido en el archivo (fila {$seenCodes[$r['student_code']]})."];
                } elseif (Student::withTrashed()->where('institution_id', $institutionId)->where('student_code', $r['student_code'])->exists()) {
                    $errors[] = ['row' => $line, 'column' => 'codigo', 'message' => 'El código ya está en uso.'];
                }
                $seenCodes[$r['student_code']] ??= $line;
            }

            if (! empty($r['group'])) {
                $g = $groups[mb_strtoupper($r['group'])] ?? null;
                if (! $g) {
                    $errors[] = ['row' => $line, 'column' => 'grupo', 'message' => "No existe el grupo «{$r['group']}» en el periodo actual."];
                } else {
                    $perGroup[$g->id] = ($perGroup[$g->id] ?? 0) + 1;
                }
            }
            $clean[] = $r;
        }

        foreach ($perGroup as $gid => $count) {
            $g = $groups->firstWhere('id', $gid);
            $free = $g->capacity - $this->enrollments->enrolledCount($g);
            if ($count > $free) {
                $errors[] = ['row' => 0, 'column' => 'grupo', 'message' => "El grupo {$g->code} tiene {$free} cupos libres y el archivo matricula {$count} estudiantes."];
            }
        }

        $result = ['total' => count($clean), 'valid' => count($clean) - count(array_unique(array_column(array_filter($errors, fn ($e) => $e['row'] > 0), 'row'))),
            'errors' => array_slice($errors, 0, 500), 'created' => 0,
            'preview' => array_map(fn ($r) => ['document' => ($r['document_type'] ?? '').' '.($r['document_number'] ?? ''), 'name' => trim(($r['last_name'] ?? '').' '.($r['second_last_name'] ?? '').', '.($r['first_name'] ?? '')), 'group' => $r['group'] ?? null, 'guardian' => isset($r['g_first_name']) ? trim($r['g_first_name'].' '.($r['g_last_name'] ?? '')) : null], array_slice($clean, 0, 20))];
        if ($errors || $dryRun) {
            return $result;
        }

        DB::transaction(function () use ($clean, $institutionId, $groups, &$result) {
            foreach ($clean as $r) {
                $student = $this->students->create($institutionId, [
                    'person' => array_intersect_key($r, array_flip(['document_type', 'document_number', 'first_name', 'middle_name', 'last_name', 'second_last_name', 'birth_date', 'sex', 'address', 'city'])),
                    'student_code' => $r['student_code'] ?? null,
                    'admission_date' => now()->toDateString(),
                    'guardians' => empty($r['g_document_number']) ? [] : [[
                        'person' => ['document_type' => $r['g_document_type'], 'document_number' => $r['g_document_number'], 'first_name' => $r['g_first_name'],
                            'last_name' => $r['g_last_name'], 'mobile' => $r['g_mobile'] ?? null, 'email' => $r['g_email'] ?? null],
                        'relationship' => $r['g_relationship'], 'is_primary' => true,
                    ]],
                    'academic_group_id' => empty($r['group']) ? null : $groups[mb_strtoupper($r['group'])]->id,
                ]);
                $result['created']++;
            }
            $this->audit->log('students.imported', null, [], ['count' => $result['created']]);
        });

        return $result;
    }

    /** @return list<array<string, string>> */
    private function read(string $path): array
    {
        $content = (string) file_get_contents($path);
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252'); // Excel en español guarda CSV en ANSI.
        }
        $lines = preg_split('/\r\n|\n|\r/', trim($content));
        if (! $lines || $lines[0] === '') {
            throw new BusinessRuleException('El archivo está vacío.', 'import_empty');
        }
        $delimiter = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : ',';
        $headers = array_map(fn ($h) => Str::of($h)->ascii()->lower()->trim()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString(), str_getcsv($lines[0], $delimiter, '"', ''));
        $missing = array_diff(self::REQUIRED, $headers);
        if ($missing) {
            throw new BusinessRuleException('Faltan columnas obligatorias: '.implode(', ', $missing).'. Descargue la plantilla.', 'import_columns', 422, ['missing' => array_values($missing)]);
        }
        $rows = [];
        foreach (array_slice($lines, 1) as $line) {
            if (trim(str_replace($delimiter, '', $line)) === '') {
                continue;
            }
            $values = str_getcsv($line, $delimiter, '"', '');
            $row = [];
            foreach ($headers as $k => $h) {
                if (isset(self::COLUMNS[$h])) {
                    $row[$h] = trim((string) ($values[$k] ?? ''));
                }
            }
            $rows[] = $row;
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new BusinessRuleException('El archivo supera el máximo de '.self::MAX_ROWS.' estudiantes por carga.', 'import_too_large');
        }
        if ($rows === []) {
            throw new BusinessRuleException('El archivo no tiene filas de estudiantes.', 'import_empty');
        }

        return $rows;
    }

    /** @param array<string, string> $raw @return array<string, mixed> */
    private function normalize(array $raw): array
    {
        $r = [];
        foreach ($raw as $col => $value) {
            $r[self::COLUMNS[$col]] = $value === '' ? null : $value;
        }
        foreach (['document_type', 'g_document_type', 'sex'] as $k) {
            if (isset($r[$k])) {
                $r[$k] = mb_strtoupper($r[$k]);
            }
        }
        foreach (['document_number', 'g_document_number'] as $k) {
            if (isset($r[$k])) {
                $r[$k] = preg_replace('/[\s.]/', '', $r[$k]);
            }
        }
        if (isset($r['g_relationship'])) {
            $r['g_relationship'] = Str::of($r['g_relationship'])->ascii()->lower()->replace(' ', '_')->toString();
        }
        if (isset($r['birth_date']) && preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $r['birth_date'], $m)) {
            $r['birth_date'] = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }
        if (isset($r['birth_date']) && ! checkdate((int) substr($r['birth_date'], 5, 2), (int) substr($r['birth_date'], 8, 2), (int) substr($r['birth_date'], 0, 4))) {
            $r['birth_date'] = 'invalida';
        }
        if (isset($r['g_email'])) {
            $r['g_email'] = mb_strtolower($r['g_email']);
        }
        unset($r['__']);

        return $r;
    }
}
