<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;

final class VerifactuFiscalPdfRenderer implements FiscalDocumentRendererInterface
{
    public function __construct(
        private PdfEngineInterface $pdf,
        private QrCodePngEncoderInterface $qrEncoder,
        private AeatInvoiceQrUrlBuilder $qrUrlBuilder,
        private string $issuerNif,
        private string $issuerName,
        private int $qrSizeMm = 35
    ) {
        $this->issuerNif = strtoupper(trim($this->issuerNif));
        $this->issuerName = trim($this->issuerName);
        if ($this->issuerName === '' || $this->qrSizeMm < 30 || $this->qrSizeMm > 40) {
            throw new \RuntimeException('Invalid VERI*FACTU PDF renderer configuration');
        }
    }

    public function render(array $snapshot, array $job): array
    {
        if (strtoupper(trim((string) ($job['DOCUMENT_TYPE'] ?? ''))) !== 'PDF') {
            throw SifException::validation('VERI*FACTU PDF renderer only accepts PDF jobs');
        }

        $invoice = $snapshot['invoice'] ?? null;
        $payload = $snapshot['payload'] ?? null;
        if (!is_array($invoice) || !is_array($payload)) {
            throw SifException::validation('Invalid immutable invoice snapshot for PDF');
        }

        $total = (string) ($payload['totals']['total'] ?? '');
        $qr = $this->qrUrlBuilder->build(
            $this->issuerNif,
            (string) ($invoice['num_visible'] ?? ''),
            (string) ($invoice['issued_at'] ?? ''),
            $total
        );

        if (($qr['error_correction'] ?? null) !== 'M') {
            throw SifException::conflict('QR configuration must use error correction level M');
        }

        $png = $this->qrEncoder->encode((string) $qr['url'], 'M');
        if (!str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw SifException::conflict('QR encoder returned invalid PNG bytes');
        }

        $html = $this->html($invoice, $payload, $qr, $png);
        $pdf = $this->pdf->renderHtml($html);
        if (!str_starts_with($pdf, '%PDF-')) {
            throw SifException::conflict('PDF engine returned invalid PDF bytes');
        }

        return ['contents' => $pdf, 'extension' => 'pdf'];
    }

    private function html(array $invoice, array $payload, array $qr, string $png): string
    {
        $billing = is_array($payload['billing'] ?? null) ? $payload['billing'] : [];
        $lines = is_array($payload['lines'] ?? null) ? $payload['lines'] : [];
        $rows = '';
        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $rows .= '<tr><td>' . $this->e((string) ($line['concept'] ?? '')) . '</td>'
                . '<td class="num">' . $this->e((string) ($line['quantity'] ?? '')) . '</td>'
                . '<td class="num">' . $this->e((string) ($line['unit_price'] ?? '')) . '</td>'
                . '<td class="num">' . $this->e((string) ($line['total'] ?? '')) . '</td></tr>';
        }

        $address = array_filter([
            trim((string) ($billing['address'] ?? '')),
            trim((string) ($billing['cp'] ?? '')) . ' ' . trim((string) ($billing['city'] ?? '')),
            trim((string) ($billing['province'] ?? '')),
            trim((string) ($billing['country'] ?? '')),
        ], static fn (string $v): bool => trim($v) !== '');

        $qrData = 'data:image/png;base64,' . base64_encode($png);
        $size = $this->qrSizeMm . 'mm';

        return '<!doctype html><html><head><meta charset="UTF-8"><style>'
            . '@page{margin:14mm}body{font-family:DejaVu Sans,sans-serif;font-size:10pt;color:#111}'
            . 'h1{font-size:17pt;margin:0 0 8mm}.grid{width:100%;border-collapse:collapse}'
            . '.grid th,.grid td{border-bottom:1px solid #ddd;padding:2.5mm}.num{text-align:right}'
            . '.meta{margin-bottom:7mm}.qr{margin-top:9mm}.qr img{width:' . $size . ';height:' . $size . '}'
            . '.qr-label{font-weight:bold}.vf{font-weight:bold;font-size:11pt;margin-top:2mm}'
            . '</style></head><body>'
            . '<h1>Factura ' . $this->e((string) ($invoice['num_visible'] ?? '')) . '</h1>'
            . '<div class="meta"><strong>' . $this->e($this->issuerName) . '</strong> — '
            . $this->e($this->issuerNif) . '<br>'
            . 'Data d’emissió: ' . $this->e((string) ($invoice['issued_at'] ?? '')) . '<br><br>'
            . '<strong>Destinatari:</strong> ' . $this->e((string) ($billing['name'] ?? '')) . ' — '
            . $this->e((string) ($billing['nif'] ?? '')) . '<br>'
            . $this->e(implode(' · ', $address)) . '</div>'
            . '<table class="grid"><thead><tr><th>Concepte</th><th>Quantitat</th><th>Preu unitari</th><th>Total</th></tr></thead><tbody>'
            . $rows . '</tbody></table>'
            . '<p style="text-align:right;font-size:13pt"><strong>Total factura: '
            . $this->e((string) ($payload['totals']['total'] ?? '')) . ' €</strong></p>'
            . '<div class="qr"><div class="qr-label">' . $this->e((string) $qr['label']) . '</div>'
            . '<img alt="QR tributario VERI*FACTU" src="' . $qrData . '">'
            . '<div class="vf">' . $this->e((string) $qr['verifactu_legend']) . '</div></div>'
            . '</body></html>';
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
