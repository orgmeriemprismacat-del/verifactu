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
        private int $qrSizeMm = 35,
        private array $issuerAddress = []
    ) {
        $this->issuerNif = strtoupper(trim($this->issuerNif));
        $this->issuerName = trim($this->issuerName);
        $this->issuerAddress = $this->normalizeAddress($this->issuerAddress);

        if (
            $this->issuerName === ''
            || $this->issuerNif === ''
            || $this->qrSizeMm < 30
            || $this->qrSizeMm > 40
        ) {
            throw new \RuntimeException('Invalid VERI*FACTU PDF renderer configuration');
        }

        if (!$this->isCompleteAddress($this->issuerAddress)) {
            throw new \RuntimeException('Incomplete issuer fiscal domicile configuration');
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

        $billing = is_array($payload['billing'] ?? null) ? $payload['billing'] : [];
        $billingAddress = $this->normalizeAddress([
            'address' => $billing['address'] ?? null,
            'postal_code' => $billing['cp'] ?? $billing['postal_code'] ?? null,
            'city' => $billing['city'] ?? null,
            'province' => $billing['province'] ?? null,
            'country' => $billing['country'] ?? null,
        ]);
        if (!$this->isCompleteAddress($billingAddress)) {
            throw SifException::validation(
                'Invoice PDF requires complete recipient fiscal domicile'
            );
        }

        $issuer = $this->issuerFromSnapshot($payload);
        $total = (string) ($payload['totals']['total'] ?? '');
        $qr = $this->qrUrlBuilder->build(
            (string) $issuer['nif'],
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

        $html = $this->html($invoice, $payload, $qr, $png, $issuer, $billingAddress);
        $pdf = $this->pdf->renderHtml($html);
        if (!str_starts_with($pdf, '%PDF-')) {
            throw SifException::conflict('PDF engine returned invalid PDF bytes');
        }

        return ['contents' => $pdf, 'extension' => 'pdf'];
    }

    private function html(
        array $invoice,
        array $payload,
        array $qr,
        string $png,
        array $issuer,
        array $billingAddress
    ): string {
        $billing = is_array($payload['billing'] ?? null) ? $payload['billing'] : [];
        $lines = is_array($payload['lines'] ?? null) ? $payload['lines'] : [];
        $totals = is_array($payload['totals'] ?? null) ? $payload['totals'] : [];

        if (trim((string) ($billing['name'] ?? '')) === ''
            || trim((string) ($billing['nif'] ?? '')) === ''
        ) {
            throw SifException::validation('Invoice PDF requires recipient name and NIF');
        }

        $rows = '';
        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }

            $taxRegime = strtoupper(trim((string) ($line['iva_regim'] ?? '')));
            $taxRate = $this->money($line['iva_pct'] ?? '0.00');
            $taxLabel = $taxRegime === 'EXEMPT'
                ? 'Exempt'
                : $taxRate . ' %';

            $rows .= '<tr>'
                . '<td>' . $this->e((string) ($line['concept'] ?? '')) . '</td>'
                . '<td class="num">' . $this->e((string) ($line['quantity'] ?? '')) . '</td>'
                . '<td class="num">' . $this->e($this->money($line['unit_price'] ?? '0.00')) . ' €</td>'
                . '<td class="num">' . $this->e($this->money($line['discount_amount'] ?? '0.00')) . ' €</td>'
                . '<td class="num">' . $this->e($this->money($line['taxable_base'] ?? $line['base'] ?? '0.00')) . ' €</td>'
                . '<td class="num">' . $this->e($taxLabel) . '</td>'
                . '<td class="num">' . $this->e($this->money($line['total'] ?? '0.00')) . ' €</td>'
                . '</tr>';
        }

        if ($rows === '') {
            throw SifException::validation('Invoice PDF requires at least one renderable line');
        }

        $issuerAddressText = $this->formatAddress((array) $issuer['address']);
        $billingAddressText = $this->formatAddress($billingAddress);

        $taxRegime = strtoupper(trim((string) ($totals['iva_regim'] ?? '')));
        $taxRate = $this->money($totals['iva_pct'] ?? '0.00');
        $taxAmount = $this->money($totals['iva_import'] ?? '0.00');
        $exemptionReason = strtoupper(trim((string) ($totals['exemption_reason'] ?? '')));

        $taxNote = '';
        if ($taxRegime === 'EXEMPT') {
            $taxNote = '<p class="tax-note"><strong>IVA:</strong> Operació exempta d\'IVA'
                . ($exemptionReason === 'E1'
                    ? ' · Article 20 de la Llei 37/1992 de l\'IVA (E1)'
                    : ($exemptionReason !== ''
                        ? ' · Classificació fiscal ' . $this->e($exemptionReason)
                        : ''))
                . '.</p>';
        } else {
            $taxNote = '<p class="tax-note"><strong>IVA:</strong> Tipus '
                . $this->e($taxRate)
                . ' % · Quota '
                . $this->e($taxAmount)
                . ' €.</p>';
        }

        $operationDate = $this->operationDate($payload);
        $operationDateLine = $operationDate === ''
            ? ''
            : 'Data de l\'operació: ' . $this->e($operationDate) . '<br>';

        $qrData = 'data:image/png;base64,' . base64_encode($png);
        $size = $this->qrSizeMm . 'mm';
        $qrBlock = '<div class="qr">'
            . '<div class="qr-label">' . $this->e((string) $qr['label']) . '</div>'
            . '<div class="qr-code"><img alt="QR tributario VERI*FACTU" src="' . $qrData . '"></div>'
            . '<div class="vf">' . $this->e((string) $qr['verifactu_legend']) . '</div>'
            . '</div>';

        return '<!doctype html><html><head><meta charset="UTF-8"><style>'
            . '@page{margin:14mm}body{font-family:DejaVu Sans,sans-serif;font-size:9.5pt;color:#111}'
            . 'h1{font-size:17pt;margin:0 0 7mm}.grid,.totals{width:100%;border-collapse:collapse}'
            . '.grid th,.grid td,.totals td{border-bottom:1px solid #ddd;padding:2.2mm}'
            . '.grid th{font-size:8.5pt}.num{text-align:right;white-space:nowrap}'
            . '.meta{margin-bottom:6mm}.party{margin-bottom:4mm}.totals{margin-top:5mm;width:55%;margin-left:auto}'
            . '.totals td:first-child{font-weight:bold}.tax-note{margin-top:4mm}'
            . '.qr{margin:0 0 8mm;text-align:center;page-break-inside:avoid}'
            . '.qr-code{display:inline-block;background:#fff;padding:2mm}'
            . '.qr img{display:block;width:' . $size . ';height:' . $size . '}'
            . '.qr-label{font-weight:bold;font-size:10pt;margin-bottom:1mm}'
            . '.vf{font-weight:bold;font-size:11pt;margin-top:1mm}'
            . '</style></head><body>'
            . $qrBlock
            . '<h1>Factura ' . $this->e((string) ($invoice['num_visible'] ?? '')) . '</h1>'
            . '<div class="meta">'
            . 'Data d\'emissió: ' . $this->e((string) ($invoice['issued_at'] ?? '')) . '<br>'
            . $operationDateLine
            . 'Tipus: ' . $this->e((string) ($invoice['type'] ?? 'F1'))
            . '</div>'
            . '<div class="party"><strong>Emissor:</strong> '
            . $this->e((string) $issuer['name']) . ' — ' . $this->e((string) $issuer['nif']) . '<br>'
            . $this->e($issuerAddressText)
            . '</div>'
            . '<div class="party"><strong>Destinatari:</strong> '
            . $this->e((string) ($billing['name'] ?? '')) . ' — '
            . $this->e((string) ($billing['nif'] ?? '')) . '<br>'
            . $this->e($billingAddressText)
            . '</div>'
            . '<table class="grid"><thead><tr>'
            . '<th>Concepte</th><th>Quantitat</th><th>Preu unitari</th>'
            . '<th>Descompte</th><th>Base imposable</th><th>IVA</th><th>Total</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<table class="totals">'
            . '<tr><td>Import base</td><td class="num">' . $this->e($this->money($totals['import_base'] ?? '0.00')) . ' €</td></tr>'
            . '<tr><td>Descompte</td><td class="num">' . $this->e($this->money($totals['discount'] ?? '0.00')) . ' €</td></tr>'
            . '<tr><td>Base imposable</td><td class="num">' . $this->e($this->money($totals['taxable_base'] ?? '0.00')) . ' €</td></tr>'
            . '<tr><td>Quota IVA</td><td class="num">' . $this->e($taxAmount) . ' €</td></tr>'
            . '<tr><td>Total factura</td><td class="num"><strong>' . $this->e($this->money($totals['total'] ?? '0.00')) . ' €</strong></td></tr>'
            . '</table>'
            . $taxNote
            . '</body></html>';
    }

    private function issuerFromSnapshot(array $payload): array
    {
        $snapshot = is_array($payload['fiscal_snapshot'] ?? null)
            ? $payload['fiscal_snapshot']
            : [];
        $snapshotIssuer = is_array($snapshot['issuer'] ?? null)
            ? $snapshot['issuer']
            : [];

        $name = trim((string) ($snapshotIssuer['name'] ?? ''));
        $nif = strtoupper(trim((string) ($snapshotIssuer['nif'] ?? '')));

        $address = $this->normalizeAddress([
            'address' => $snapshotIssuer['address'] ?? $this->issuerAddress['address'],
            'postal_code' => $snapshotIssuer['postal_code'] ?? $this->issuerAddress['postal_code'],
            'city' => $snapshotIssuer['city'] ?? $this->issuerAddress['city'],
            'province' => $snapshotIssuer['province'] ?? $this->issuerAddress['province'],
            'country' => $snapshotIssuer['country'] ?? $this->issuerAddress['country'],
        ]);

        if (!$this->isCompleteAddress($address)) {
            $address = $this->issuerAddress;
        }

        return [
            'name' => $name !== '' ? $name : $this->issuerName,
            'nif' => $nif !== '' ? $nif : $this->issuerNif,
            'address' => $address,
        ];
    }

    private function operationDate(array $payload): string
    {
        $snapshot = is_array($payload['fiscal_snapshot'] ?? null)
            ? $payload['fiscal_snapshot']
            : [];
        $invoice = is_array($snapshot['invoice'] ?? null)
            ? $snapshot['invoice']
            : [];

        return trim((string) (
            $invoice['operation_date']
            ?? $payload['operation_date']
            ?? ''
        ));
    }

    private function normalizeAddress(array $address): array
    {
        return [
            'address' => trim((string) ($address['address'] ?? '')),
            'postal_code' => trim((string) ($address['postal_code'] ?? $address['cp'] ?? '')),
            'city' => trim((string) ($address['city'] ?? '')),
            'province' => trim((string) ($address['province'] ?? '')),
            'country' => strtoupper(trim((string) ($address['country'] ?? ''))),
        ];
    }

    private function isCompleteAddress(array $address): bool
    {
        return ($address['address'] ?? '') !== ''
            && ($address['postal_code'] ?? '') !== ''
            && ($address['city'] ?? '') !== ''
            && ($address['country'] ?? '') !== '';
    }

    private function formatAddress(array $address): string
    {
        $locality = trim(
            (string) ($address['postal_code'] ?? '')
            . ' '
            . (string) ($address['city'] ?? '')
        );

        return implode(' · ', array_values(array_filter([
            (string) ($address['address'] ?? ''),
            $locality,
            (string) ($address['province'] ?? ''),
            (string) ($address['country'] ?? ''),
        ], static fn (string $value): bool => trim($value) !== '')));
    }

    private function money(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw SifException::validation('Invalid monetary value for invoice PDF');
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
