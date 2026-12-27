<?php

namespace App\Services\Inclusion;

use App\Support\Inclusion\PiarCatalog;
use Illuminate\Support\Str;

/**
 * Reconoce en el diagnóstico escrito por el docente los perfiles del catálogo, por nombre o por código CIE-10.
 * Ignora las menciones negadas («se descarta TDAH», «sin autismo»).
 */
class PiarDetector
{
    /** @return list<array{key: string, label: string, kind: string, matches: list<string>}> */
    public function detect(string $text): array
    {
        $plain = ' '.Str::lower(Str::ascii($text)).' ';
        $codes = [];
        preg_match_all('/\b([A-Z]\d{2}(?:\.\d{1,2})?)\b/', Str::upper(Str::ascii($text)), $m, PREG_OFFSET_CAPTURE);
        foreach ($m[1] as [$code, $offset]) {
            if (! $this->negated($plain, $offset + 1)) {
                $codes[] = $code;
            }
        }

        $found = [];
        foreach (PiarCatalog::profiles() as $key => $p) {
            $matches = [];
            foreach ($p['patterns'] as $pattern) {
                if (preg_match_all('/\b'.preg_quote($pattern, '/').'\b/', $plain, $hits, PREG_OFFSET_CAPTURE)) {
                    foreach ($hits[0] as [, $offset]) {
                        if (! $this->negated($plain, $offset)) {
                            $matches[] = $pattern;
                            break;
                        }
                    }
                }
            }
            foreach ($codes as $code) {
                foreach ($p['cie10'] as $prefix) {
                    if (str_starts_with($code, $prefix)) {
                        $matches[] = 'CIE-10 '.$code;
                    }
                }
            }
            if ($matches) {
                $found[$key] = ['key' => $key, 'label' => $p['label'], 'kind' => $p['kind'], 'matches' => array_values(array_unique($matches))];
            }
        }
        // La sordoceguera ya incluye las limitaciones auditiva y visual.
        if (isset($found['sordoceguera'])) {
            unset($found['auditiva'], $found['visual']);
        }

        return array_values($found);
    }

    /** Hay una negación en la misma frase, poco antes de la mención. */
    private function negated(string $plain, int $offset): bool
    {
        $before = substr($plain, max(0, $offset - 40), min(40, $offset));
        $clause = preg_split('/[.;,:\n]/', $before);

        return (bool) preg_match('/\b(no|sin|descarta\w*|descartado|niega\w*|negativo para|ausencia de)\b/', (string) end($clause));
    }
}
