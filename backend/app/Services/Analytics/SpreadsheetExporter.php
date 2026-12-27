<?php

namespace App\Services\Analytics;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/** Genera un libro de Excel (.xlsx) con una o varias hojas: título, notas, encabezado y filas. */
class SpreadsheetExporter
{
    /**
     * @param  list<array{name: string, title: string, notes?: list<string>, header: list<string>, rows: list<list<string|int|float|null>>}>  $sheets
     */
    public function xlsx(array $sheets): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($path);
        $title = new Style(fontBold: true, fontSize: 13);
        $head = new Style(fontBold: true, backgroundColor: 'E5E7EB');
        $muted = new Style(fontItalic: true, fontColor: '6B7280');
        foreach ($sheets as $i => $sheet) {
            $current = $i === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $current->setName(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', ' ', $sheet['name']), 0, 31));
            $writer->addRow(Row::fromValuesWithStyle([$sheet['title']], $title));
            foreach ($sheet['notes'] ?? [] as $note) {
                $writer->addRow(Row::fromValuesWithStyle([$note], $muted));
            }
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValuesWithStyle($sheet['header'], $head));
            foreach ($sheet['rows'] as $row) {
                $writer->addRow(Row::fromValues(array_map(fn ($v) => $v ?? '', $row)));
            }
        }
        $writer->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }
}
