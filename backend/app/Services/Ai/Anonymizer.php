<?php

namespace App\Services\Ai;

/**
 * Regla de la propuesta: «La IA nunca recibe nombres ni documentos de estudiantes sin anonimizar».
 * - Cada nombre y documento conocido se reemplaza por una etiqueta («[ESTUDIANTE_1]») antes de enviar
 *   y se restaura en la respuesta, en el servidor.
 * - Además se borran correos, teléfonos y números largos (posibles documentos) que el texto traiga.
 */
class Anonymizer
{
    /** @var array<string, string> valor real → etiqueta */
    private array $map = [];

    public function add(?string $value, string $label): string
    {
        $value = trim((string) $value);
        if (mb_strlen($value) < 3) {
            return $label;
        }
        $this->map[$value] = $label;

        return $label;
    }

    /** Nombre completo, cada parte de dos o más palabras y documento de una persona. */
    public function person(string $label, ?string $fullName, ?string $document = null, array $parts = []): string
    {
        foreach (array_filter([$fullName, ...$parts]) as $n) {
            $this->add($n, $label);
        }
        if ($document) {
            $this->add($document, '[DOCUMENTO]');
        }

        return $label;
    }

    public function mask(string $text): string
    {
        $keys = array_keys($this->map);
        usort($keys, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a)); // primero las cadenas más largas
        foreach ($keys as $k) {
            $text = preg_replace('/(?<![\p{L}\d])'.preg_quote($k, '/').'(?![\p{L}\d])/iu', $this->map[$k], $text);
        }
        $text = preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/u', '[CORREO]', $text);
        $text = preg_replace('/(?<!\d)(?:\+?57\s?)?3\d{2}[\s-]?\d{3}[\s-]?\d{4}(?!\d)/', '[TELÉFONO]', $text);

        return preg_replace('/(?<![\d.,])\d{6,12}(?![\d.,])/', '[NÚMERO]', $text);
    }

    /** Restaura los nombres en la respuesta (recursivo sobre arreglos). Los documentos no se restauran. */
    public function unmask(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($v) => $this->unmask($v), $value);
        }
        if (! is_string($value)) {
            return $value;
        }
        $back = [];
        foreach ($this->map as $real => $label) {
            if ($label !== '[DOCUMENTO]' && ! isset($back[$label])) {
                $back[$label] = $real;
            }
        }

        return strtr($value, $back);
    }

    public function labels(): array
    {
        return array_values(array_diff(array_unique($this->map), ['[DOCUMENTO]']));
    }
}
