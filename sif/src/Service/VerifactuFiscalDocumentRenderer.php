<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Exception\SifException;

final class VerifactuFiscalDocumentRenderer implements FiscalDocumentRendererInterface
{
    public function __construct(
        private FiscalDocumentRendererInterface $pdf,
        private FiscalDocumentRendererInterface $xml,
        private FiscalDocumentRendererInterface $qr
    ) {
    }

    public function render(array $snapshot, array $job): array
    {
        return match (strtoupper(trim((string) ($job['DOCUMENT_TYPE'] ?? '')))) {
            'PDF' => $this->pdf->render($snapshot, $job),
            'XML' => $this->xml->render($snapshot, $job),
            'QR' => $this->qr->render($snapshot, $job),
            default => throw SifException::validation('Unsupported fiscal document job type'),
        };
    }
}
