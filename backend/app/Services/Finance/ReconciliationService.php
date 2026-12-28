<?php

namespace App\Services\Finance;

use App\Exceptions\BusinessRuleException;
use App\Models\BankLine;
use App\Models\BankStatement;
use App\Models\Student;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Conciliación bancaria: lee el extracto (CSV o Excel), toma solo los abonos y sugiere el estudiante por la referencia
 * (código estudiantil o documento). Tesorería confirma cada línea y la plataforma registra el pago.
 */
class ReconciliationService
{
    private const COLUMNS = [
        'date' => ['fecha'],
        'description' => ['descrip', 'detalle', 'concepto', 'transacc'],
        'reference' => ['refer', 'ref.', 'ref ', 'documento'],
        'amount' => ['valor', 'monto', 'credito', 'crédito', 'abono', 'importe'],
    ];

    public function __construct(private readonly LedgerService $ledger, private readonly AuditLogger $audit) {}

    public function import(User $user, UploadedFile $file): BankStatement
    {
        $this->ledger->assertStaff($user, $user->institution_id, 'finance.collect');
        $rows = $this->read($file);
        $map = null;
        $lines = [];
        foreach ($rows as $row) {
            $cells = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : trim((string) $v), $row);
            if ($map === null) {
                $map = $this->header($cells);

                continue;
            }
            if (count(array_filter($cells, fn ($c) => $c !== '')) === 0) {
                continue;
            }
            $amount = self::amount($cells[$map['amount']] ?? '');
            $date = self::date($cells[$map['date']] ?? '');
            if ($amount === null || $amount <= 0 || ! $date) {
                continue; // débitos, saldos y filas que no son movimientos
            }
            $lines[] = ['posted_on' => $date, 'amount' => $amount,
                'description' => isset($map['description']) ? Str::limit($cells[$map['description']] ?? '', 195, '') : null,
                'reference' => isset($map['reference']) ? Str::limit($cells[$map['reference']] ?? '', 78, '') : null];
        }
        if ($map === null) {
            throw new BusinessRuleException('El archivo está vacío.', 'empty_file');
        }
        if (! $lines) {
            throw new BusinessRuleException('No se encontraron abonos en el archivo. Revise que tenga columnas de fecha y valor.', 'no_lines');
        }
        $codes = Student::where('institution_id', $user->institution_id)->with('person:id,document_number')->get(['id', 'student_code', 'person_id']);
        $byCode = $codes->keyBy(fn ($s) => Str::upper((string) $s->student_code));
        $byDoc = $codes->filter(fn ($s) => $s->person?->document_number)->keyBy(fn ($s) => $s->person->document_number);

        $statement = DB::transaction(function () use ($user, $file, $lines, $byCode, $byDoc) {
            $st = BankStatement::create(['institution_id' => $user->institution_id, 'file_name' => Str::limit($file->getClientOriginalName(), 195, ''), 'lines' => count($lines), 'uploaded_by' => $user->id]);
            foreach ($lines as $l) {
                $text = $l['reference'].' '.$l['description'];
                $student = null;
                // Cualquier palabra de la referencia o la descripción que sea un código estudiantil o un documento.
                foreach (array_unique(preg_split('/[^A-Za-z0-9]+/', Str::upper($text), -1, PREG_SPLIT_NO_EMPTY)) as $token) {
                    $student = strlen($token) >= 3 ? ($byCode[$token] ?? $byDoc[$token] ?? null) : null;
                    if ($student) {
                        break;
                    }
                }
                BankLine::create([...$l, 'bank_statement_id' => $st->id, 'suggested_student_id' => $student?->id]);
            }

            return $st;
        });
        $this->audit->log('finance.statement_imported', $statement, [], ['lines' => $statement->lines]);

        return $statement;
    }

    /** Concilia una línea con un estudiante: registra el pago por el valor de la consignación. */
    public function match(User $user, BankLine $line, int $studentId): BankLine
    {
        $line->loadMissing('statement');
        $this->ledger->assertStaff($user, $line->statement->institution_id, 'finance.collect');
        if ($line->status !== 'unmatched') {
            throw new BusinessRuleException('La línea ya fue conciliada o descartada.', 'invalid_status');
        }
        $student = Student::where('institution_id', $line->statement->institution_id)->findOrFail($studentId);
        $payment = $this->ledger->pay($user, $student, [
            'paid_on' => $line->posted_on->toDateString(), 'amount' => $line->amount, 'method' => 'deposit',
            'bank_reference' => $line->reference ?: Str::limit((string) $line->description, 78, ''), 'notes' => 'Conciliación del extracto '.$line->statement->file_name,
        ]);
        $line->update(['status' => 'matched', 'payment_id' => $payment->id, 'suggested_student_id' => $student->id]);

        return $line;
    }

    public function ignore(User $user, BankLine $line, bool $ignore = true): BankLine
    {
        $line->loadMissing('statement');
        $this->ledger->assertStaff($user, $line->statement->institution_id, 'finance.collect');
        if ($line->status === 'matched') {
            throw new BusinessRuleException('La línea ya está conciliada: anule el pago si fue un error.', 'invalid_status');
        }
        $line->update(['status' => $ignore ? 'ignored' : 'unmatched']);

        return $line;
    }

    /** Concilia de una vez las líneas con estudiante sugerido cuyo valor no supera el saldo. */
    public function matchSuggested(User $user, BankStatement $st): array
    {
        $this->ledger->assertStaff($user, $st->institution_id, 'finance.collect');
        $ok = 0;
        $errors = [];
        foreach ($st->bankLines()->where('status', 'unmatched')->whereNotNull('suggested_student_id')->get() as $line) {
            try {
                $this->match($user, $line, $line->suggested_student_id);
                $ok++;
            } catch (BusinessRuleException $e) {
                $errors[] = ['line_id' => $line->id, 'message' => $e->getMessage()];
            }
        }

        return ['matched' => $ok, 'errors' => $errors];
    }

    // ── Lectura del archivo ──

    /** @return iterable<array<int, mixed>> */
    private function read(UploadedFile $file): iterable
    {
        $ext = strtolower($file->getClientOriginalExtension());
        try {
            if ($ext === 'xlsx') {
                $reader = new XlsxReader;
            } else {
                $first = (string) fgets(fopen($file->getRealPath(), 'r'));
                $delimiter = substr_count($first, ';') > substr_count($first, ',') ? ';' : (substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',');
                $reader = new CsvReader(new CsvOptions(FIELD_DELIMITER: $delimiter));
            }
            $reader->open($file->getRealPath());
            $out = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $out[] = $row->toArray();
                    if (count($out) > 5000) {
                        throw new BusinessRuleException('El extracto tiene más de 5.000 filas: divídalo por mes.', 'too_many_rows');
                    }
                }
                break;
            }
            $reader->close();

            return $out;
        } catch (BusinessRuleException $e) {
            throw $e;
        } catch (Throwable) {
            throw new BusinessRuleException('No fue posible leer el archivo. Use CSV o Excel (.xlsx).', 'unreadable_file');
        }
    }

    private function header(array $cells): array
    {
        $map = [];
        foreach ($cells as $i => $c) {
            $h = Str::lower(Str::ascii($c)).' ';
            foreach (self::COLUMNS as $key => $words) {
                if (! isset($map[$key]) && collect($words)->contains(fn ($w) => str_contains($h, Str::ascii($w)))) {
                    $map[$key] = $i;
                    break;
                }
            }
        }
        if (! isset($map['date'], $map['amount'])) {
            throw new BusinessRuleException('El archivo debe tener columnas «Fecha» y «Valor» (o «Crédito»/«Abono») en la primera fila.', 'missing_columns');
        }

        return $map;
    }

    /** "1.250.000", "1.250.000,00", "1250000.00", "$ 1,250,000" → 1250000. */
    public static function amount(string $raw): ?int
    {
        $v = preg_replace('/[^0-9.,\-]/', '', $raw);
        if ($v === '' || $v === '-') {
            return null;
        }
        $lastDot = strrpos($v, '.');
        $lastComma = strrpos($v, ',');
        if ($lastDot !== false && $lastComma !== false) {
            $dec = $lastDot > $lastComma ? '.' : ',';
        } elseif ($lastDot !== false || $lastComma !== false) {
            $sep = $lastDot !== false ? '.' : ',';
            $after = strlen($v) - strrpos($v, $sep) - 1;
            $dec = (substr_count($v, $sep) === 1 && $after !== 3) ? $sep : null;
        } else {
            $dec = null;
        }
        $thousands = $dec === '.' ? ',' : '.';
        $v = str_replace($thousands, '', $v);
        if ($dec === ',') {
            $v = str_replace(',', '.', $v);
        } elseif ($dec === null) {
            $v = str_replace([',', '.'], '', $v);
        }

        return (int) round((float) $v);
    }

    public static function date(string $raw): ?string
    {
        $raw = trim($raw);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'd/m/y', 'Ymd'] as $fmt) {
            try {
                $d = Carbon::createFromFormat('!'.$fmt, $raw);
                if ($d && $d->format($fmt) === $raw) {
                    return $d->toDateString();
                }
            } catch (Throwable) {
            }
        }

        return null;
    }
}
