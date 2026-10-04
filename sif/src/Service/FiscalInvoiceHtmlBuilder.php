<?php

namespace Prisma\Sif\Service;

/** Builds a deterministic fiscal invoice HTML exclusively from persisted immutable invoice rows. */
final class FiscalInvoiceHtmlBuilder
{
    public function __construct(
        private ?string $issuerName = null,
        private ?string $issuerNif = null
    ) {
    }

    public function build(array $invoice, array $lines, string $qrPng): string
    {
        if (!str_starts_with($qrPng, "\x89PNG\r\n\x1a\n")) {
            throw new \InvalidArgumentException('Fiscal PDF requires a valid QR PNG.');
        }

        $number = $this->required($invoice, 'NUM_VISIBLE');
        $date = $this->formatDate($this->required($invoice, 'DATA_EMISSIO'));
        $issuerName = trim((string) (
            $this->issuerName ?? (getenv('SIF_ISSUER_NAME') ?: 'Associacio PrisMa')
        ));
        $issuerNif = strtoupper(trim((string) (
            $this->issuerNif ?? (getenv('SIF_ISSUER_NIF') ?: '')
        )));
        if ($issuerNif === '') {
            throw new \RuntimeException('Fiscal PDF requires configured issuer NIF.');
        }

        $rows = '';
        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $rows .= '<tr>'
                . '<td>' . $this->e($line['CONCEPTE'] ?? '') . '</td>'
                . '<td class="num">' . $this->e($line['QUANTITAT'] ?? '1.00') . '</td>'
                . '<td class="num">' . $this->money($line['PREU_UNITARI'] ?? 0) . ' €</td>'
                . '<td class="num">' . $this->money($line['TOTAL'] ?? 0) . ' €</td>'
                . '</tr>';
        }
        if ($rows === '') {
            throw new \RuntimeException('Fiscal PDF requires persisted invoice lines.');
        }

        $qr = base64_encode($qrPng);
        $recipient = $this->e($invoice['BILLING_NOM_RAO'] ?? '');
        $recipientNif = $this->e($invoice['BILLING_NIF_CIF'] ?? '');
        $address = trim(implode(' ', array_filter([
            (string) ($invoice['BILLING_ADRECA'] ?? ''),
            (string) ($invoice['BILLING_CP'] ?? ''),
            (string) ($invoice['BILLING_POBLACIO'] ?? ''),
            (string) ($invoice['BILLING_PROVINCIA'] ?? ''),
            (string) ($invoice['BILLING_PAIS'] ?? ''),
        ], static fn (string $v): bool => trim($v) !== '')));

        return '<!doctype html><html><head><meta charset="UTF-8"><style>'
            . '@page{size:A4;margin:12mm;}body{font-family:Arial,sans-serif;font-size:10pt;color:#111;}'
            . '.top{display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:8mm;}'
            . '.qr{text-align:center;white-space:nowrap;}.qr-label,.verifactu{font-weight:bold;font-size:10pt;}'
            . '.qr-frame{display:inline-block;padding:6mm;background:#fff;}'
            . '.qr img{display:block;width:35mm;height:35mm;}'
            . 'h1{font-size:16pt;margin:0 0 4mm 0;}table{width:100%;border-collapse:collapse;margin-top:6mm;}'
            . 'th,td{border-bottom:1px solid #bbb;padding:2.5mm 1.5mm;text-align:left;vertical-align:top;}'
            . '.num{text-align:right;white-space:nowrap;}.totals{margin-top:7mm;margin-left:auto;width:70mm;}'
            . '.totals td{border:0;padding:1.5mm;}.grand{font-weight:bold;font-size:12pt;}'
            . '.muted{color:#444;font-size:9pt;}'
            . '</style></head><body>'
            . '<div class="top"><div>'
            . '<h1>Factura ' . $this->e($number) . '</h1>'
            . '<div><strong>Data:</strong> ' . $this->e($date) . '</div>'
            . '<div><strong>Emissor:</strong> ' . $this->e($issuerName) . '</div>'
            . '<div><strong>NIF:</strong> ' . $this->e($issuerNif) . '</div>'
            . '</div><div class="qr">'
            . '<div class="qr-label">QR tributario:</div>'
            . '<div class="qr-frame"><img alt="QR tributario" src="data:image/png;base64,' . $qr . '"></div>'
            . '<div class="verifactu">VERI*FACTU</div>'
            . '</div></div>'
            . '<div><strong>Destinatari:</strong> ' . $recipient . '</div>'
            . '<div><strong>NIF/CIF:</strong> ' . $recipientNif . '</div>'
            . ($address !== '' ? '<div><strong>Adreça:</strong> ' . $this->e($address) . '</div>' : '')
            . '<table><thead><tr><th>Concepte</th><th class="num">Quantitat</th>'
            . '<th class="num">Preu</th><th class="num">Total</th></tr></thead><tbody>'
            . $rows . '</tbody></table>'
            . '<table class="totals"><tbody>'
            . '<tr><td>Base imposable</td><td class="num">' . $this->money($invoice['BASE_IMPOSABLE'] ?? 0) . ' €</td></tr>'
            . '<tr><td>IVA</td><td class="num">' . $this->money($invoice['IVA_IMPORT'] ?? 0) . ' €</td></tr>'
            . '<tr class="grand"><td>Total</td><td class="num">' . $this->money($invoice['TOTAL'] ?? 0) . ' €</td></tr>'
            . '</tbody></table>'
            . '<p class="muted">Document generat a partir del snapshot fiscal immutable del SIF.</p>'
            . '</body></html>';
    }

    private function required(array $invoice, string $key): string
    {
        $value = trim((string) ($invoice[$key] ?? ''));
        if ($value === '') {
            throw new \RuntimeException("Fiscal PDF missing {$key}.");
        }
        return $value;
    }

    private function formatDate(string $value): string
    {
        $date = new \DateTimeImmutable($value);
        return $date->format('d/m/Y');
    }

    private function money(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw new \RuntimeException('Fiscal PDF contains invalid monetary value.');
        }
        return number_format((float) $value, 2, ',', '.');
    }

    private function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
