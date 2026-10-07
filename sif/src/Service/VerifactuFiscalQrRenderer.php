<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;

final class VerifactuFiscalQrRenderer implements FiscalDocumentRendererInterface
{
    public function __construct(
        private QrCodePngEncoderInterface $qrEncoder,
        private AeatInvoiceQrUrlBuilder $qrUrlBuilder,
        private string $issuerNif
    ) {
        $this->issuerNif = strtoupper(trim($this->issuerNif));
    }

    public function render(array $snapshot, array $job): array
    {
        if (strtoupper(trim((string) ($job['DOCUMENT_TYPE'] ?? ''))) !== 'QR') {
            throw SifException::validation('VERI*FACTU QR renderer only accepts QR jobs');
        }

        $invoice = $snapshot['invoice'] ?? null;
        $payload = $snapshot['payload'] ?? null;
        if (!is_array($invoice) || !is_array($payload)) {
            throw SifException::validation('Invalid immutable invoice snapshot for QR');
        }

        $qr = $this->qrUrlBuilder->build(
            $this->issuerNif,
            (string) ($invoice['num_visible'] ?? ''),
            (string) ($invoice['issued_at'] ?? ''),
            (string) (($payload['totals']['total'] ?? null))
        );

        if (($qr['error_correction'] ?? null) !== 'M') {
            throw SifException::conflict('QR configuration must use error correction level M');
        }

        $png = $this->qrEncoder->encode((string) $qr['url'], 'M');
        if (!str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw SifException::conflict('QR encoder returned invalid PNG bytes');
        }

        return [
            'contents' => $png,
            'extension' => 'png',
        ];
    }
}
