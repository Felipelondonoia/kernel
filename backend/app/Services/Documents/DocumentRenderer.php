<?php

namespace App\Services\Documents;

use App\Models\IssuedDocument;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Collection;

/** Genera el PDF de los documentos a partir de su snapshot. */
class DocumentRenderer
{
    public function __construct(private readonly DocumentService $documents) {}

    public function single(IssuedDocument $doc): string
    {
        return $this->pdf([$this->page($doc)]);
    }

    /** @param Collection<int, IssuedDocument> $docs Un solo PDF con una hoja por estudiante (descarga del grupo). */
    public function many(Collection $docs): string
    {
        return $this->pdf($docs->map(fn ($d) => $this->page($d))->all());
    }

    /** Vista previa del boletín: sin consecutivo ni código, con marca de agua. */
    public function preview(array $snapshot): string
    {
        return $this->pdf([['view' => 'documents.report-card', 'data' => ['d' => $snapshot, 'number' => null, 'code' => null, 'qr' => null, 'url' => null, 'preview' => true, 'revoked' => false]]]);
    }

    private function page(IssuedDocument $doc): array
    {
        $url = $this->documents->verificationUrl($doc);

        return [
            'view' => 'documents.'.str_replace('_', '-', $doc->type),
            'data' => ['d' => $doc->snapshot, 'number' => $doc->number, 'code' => $doc->verification_code, 'qr' => $this->qr($url), 'url' => $url,
                'preview' => false, 'revoked' => $doc->isRevoked()],
        ];
    }

    /** @param list<array{view: string, data: array<string, mixed>}> $pages */
    private function pdf(array $pages): string
    {
        $html = view('documents.layout', ['pages' => $pages])->render();

        return Pdf::loadHTML($html)->setPaper('letter')->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])->output();
    }

    private function qr(string $url): string
    {
        $options = new QROptions(['outputInterface' => QRGdImagePNG::class, 'scale' => 4, 'outputBase64' => true, 'addQuietzone' => true, 'quietzoneSize' => 1]);

        return (new QRCode($options))->render($url);
    }
}
