<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * Print-native layout for immutable PrisMa fiscal invoice HTML.
 * Do not depend on CSS in the bundled tFPDF engine.
 */
final class PrismaBrandedTfpdfInvoiceLayout
{
    private const INK = [34, 55, 70];
    private const ORANGE = [219, 111, 50];
    private const MUTED = [92, 109, 121];

    public function render(\tFPDF $pdf, \DOMXPath $xpath, string $html): void
    {
        $body = $xpath->query('//body')->item(0);
        if (!$body instanceof \DOMElement
            || $body->getAttribute('data-prisma-fiscal') !== 'v2') {
            throw SifException::validation('Unknown invoice PDF layout');
        }
        $number = trim($body->getAttribute('data-invoice-number'));
        $type = strtoupper(trim($body->getAttribute('data-invoice-type')));
        if ($number === '' || !in_array($type,
            ['F1','F2','R1','R2','R3','R4','R5'], true)) {
            throw SifException::validation('Invoice layout identity is incomplete');
        }
        $issuer = $this->lines($xpath, 'invoice-issuer');
        $recipient = $this->lines($xpath, 'invoice-recipient');
        $dates = $this->lines($xpath, 'invoice-dates');
        $tax = $this->lines($xpath, 'invoice-tax');
        $rectification = $this->lines($xpath, 'invoice-rectification');
        $rows = $this->tableRows($xpath);
        $total = $this->text($xpath, '//strong[contains(., "Total factura:")]');
        if ($issuer === [] || $dates === [] || $tax === [] || $rows === [] || $total === '') {
            throw SifException::validation('Invoice PDF is missing required printable sections');
        }

        $pdf->SetMargins(14, 14, 14);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetTextColor(...self::INK);
        $this->header($pdf, $type, $number, $dates);
        $this->qr($pdf, $xpath, $html);

        $top = 65.0;
        $leftHeight = $this->cardHeight($pdf, $issuer, 84.0);
        $rightHeight = $this->cardHeight($pdf, $recipient, 84.0);
        $cardsHeight = max(38.0, $leftHeight, $rightHeight);
        $this->card($pdf, 14.0, $top, 88.0, $cardsHeight, 'EMISSOR', $issuer);
        $this->card($pdf, 108.0, $top, 88.0, $cardsHeight, 'DESTINATARI', $recipient);
        $pdf->SetY($top + $cardsHeight + 8);

        $this->section($pdf, 'DETALL DE LA FACTURA');
        $this->tableHeader($pdf);
        foreach ($rows as $row) {
            $this->tableRow($pdf, $row);
        }
        $pdf->Ln(5);

        if ($rectification !== []) {
            $this->detailSection($pdf, 'DADES DE RECTIFICACIÓ', $rectification);
        }
        $this->detailSection($pdf, 'DESGLOSSAMENT FISCAL', $tax);
        $this->ensureSpace($pdf, 25);
        $y = $pdf->GetY() + 5;
        $pdf->SetFillColor(244, 246, 247);
        $pdf->Rect(108, $y, 88, 18, 'F');
        $pdf->SetFillColor(...self::ORANGE);
        $pdf->Rect(108, $y, 2.3, 18, 'F');
        $pdf->SetFont('DejaVu', 'B', 12.2);
        $pdf->SetTextColor(...self::INK);
        $pdf->SetXY(112, $y + 4.0);
        $pdf->MultiCell(80, 6.0, $total, 0, 'R');
        $this->footer($pdf);
    }

    private function header(\tFPDF $pdf, string $type, string $number, array $dates): void
    {
        $pdf->SetFillColor(247, 249, 250);
        $pdf->Rect(0, 0, 210, 61, 'F');
        $pdf->SetFillColor(...self::ORANGE);
        $pdf->Rect(14, 14, 2.5, 25, 'F');

        // Optional original PrisMa invoice logo. No external URL or public path.
        $logoPath = dirname(__DIR__, 2) . '/private/assets/logo_factura.png';
        $logo = is_file($logoPath) && is_readable($logoPath) && !is_link($logoPath)
            ? @getimagesize($logoPath) : false;
        if (is_array($logo) && ($logo['mime'] ?? '') === 'image/png') {
            $pdf->Image($logoPath, 19.0, 17.0, 44.0, 0.0, 'PNG');
        } else {
            $pdf->SetXY(19, 18);
            $pdf->SetFont('DejaVu', 'B', 21);
            $pdf->SetTextColor(...self::INK);
            $pdf->Cell(50, 10, 'PrisMa', 0, 0, 'L');
        }
        $pdf->SetFont('DejaVu', '', 7.3);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetXY(19, 39);
        $pdf->Cell(70, 4, 'FORMACIÓ I DESENVOLUPAMENT', 0, 0, 'L');

        $heading = match ($type) {
            'F2' => 'FACTURA SIMPLIFICADA',
            'R5' => 'FACTURA RECTIFICATIVA SIMPLIFICADA',
            'R1', 'R2', 'R3', 'R4' => 'FACTURA RECTIFICATIVA',
            default => 'FACTURA',
        };
        $pdf->SetXY(83, 16);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetFont('DejaVu', 'B', 8.4);
        $pdf->MultiCell(73, 4.2, $heading, 0, 'L');
        $pdf->SetX(83);
        $pdf->SetFont('DejaVu', 'B', 13.5);
        $pdf->SetTextColor(...self::INK);
        $pdf->MultiCell(73, 5.8, $number, 0, 'L');
        $pdf->SetFont('DejaVu', '', 7.9);
        $pdf->SetTextColor(...self::MUTED);
        foreach ($dates as $date) {
            $pdf->SetX(83);
            $pdf->MultiCell(73, 4.2, $date, 0, 'L');
        }
    }

    private function qr(\tFPDF $pdf, \DOMXPath $xpath, string $html): void
    {
        $nodes = $xpath->query("//img[starts-with(@src, 'data:image/png;base64,')]");
        $image = $nodes instanceof \DOMNodeList ? $nodes->item(0) : null;
        if (!$image instanceof \DOMElement) {
            throw SifException::validation('Invoice QR is missing');
        }
        $src = $image->getAttribute('src');
        $comma = strpos($src, ',');
        $png = $comma === false ? false : base64_decode(substr($src, $comma + 1), true);
        if (!is_string($png) || !str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw SifException::validation('Invoice QR PNG is invalid');
        }
        $size = 35.0;
        if (preg_match('/\.qr\s+img\s*\{[^}]*width\s*:\s*([0-9]+(?:\.[0-9]+)?)mm/iu',
            $html, $m) === 1) {
            $size = (float) $m[1];
        }
        if ($size < 30.0 || $size > 40.0) {
            throw SifException::validation('VERI*FACTU QR must be 30–40 mm');
        }
        $x = 196.0 - $size;
        $pdf->SetFont('DejaVu', 'B', 7.4);
        $pdf->SetTextColor(...self::INK);
        $pdf->SetXY($x, 9.0);
        $label = $this->text($xpath, '//*[contains(concat(" ", normalize-space(@class), " "), " qr-label ")]');
        $legend = $this->text($xpath, '//*[contains(concat(" ", normalize-space(@class), " "), " vf ")]');
        $pdf->Cell($size, 5.0, $label !== '' ? $label : 'QR tributario:', 0, 0, 'C');
        $tmp = tempnam(sys_get_temp_dir(), 'sif-prisma-qr-');
        if ($tmp === false) throw new \RuntimeException('Cannot allocate QR PNG');
        try {
            if (file_put_contents($tmp, $png, LOCK_EX) !== strlen($png)) {
                throw new \RuntimeException('Cannot stage QR PNG');
            }
            $pdf->Image($tmp, $x, 15.0, $size, $size, 'PNG');
        } finally {
            @unlink($tmp);
        }
        $pdf->SetXY($x, 50.5);
        $pdf->SetFont('DejaVu', 'B', 8.6);
        $pdf->Cell($size, 5.0, $legend !== '' ? $legend : 'VERI*FACTU', 0, 0, 'C');
    }

    private function cardHeight(\tFPDF $pdf, array $lines, float $width): float
    {
        $pdf->SetFont('DejaVu', '', 8.8);
        $rows = 0;
        foreach ($lines as $line) {
            $rows += $this->wrappedCount($pdf, $line, $width);
        }
        return 12 + $rows * 4.8 + 3;
    }

    private function card(\tFPDF $pdf, float $x, float $y, float $width,
        float $height, string $label, array $lines): void
    {
        $pdf->SetFillColor(250, 251, 251);
        $pdf->SetDrawColor(224, 229, 231);
        $pdf->Rect($x, $y, $width, $height, 'DF');
        $pdf->SetTextColor(...self::ORANGE);
        $pdf->SetFont('DejaVu', 'B', 8);
        $pdf->SetXY($x + 4, $y + 4);
        $pdf->Cell($width - 8, 4, $label, 0, 1);
        $pdf->SetFont('DejaVu', '', 8.8);
        $pdf->SetTextColor(...self::INK);
        $pdf->SetXY($x + 4, $y + 11);
        foreach ($lines as $line) {
            $pdf->SetX($x + 4);
            $pdf->MultiCell($width - 8, 4.8, $line, 0, 'L');
        }
    }

    private function section(\tFPDF $pdf, string $title): void
    {
        $this->ensureSpace($pdf, 18);
        $pdf->SetFont('DejaVu', 'B', 10);
        $pdf->SetTextColor(...self::INK);
        $pdf->Cell(0, 7, $title, 0, 1, 'L');
        $pdf->Ln(1);
    }

    private function tableHeader(\tFPDF $pdf): void
    {
        $pdf->SetFillColor(240, 243, 244);
        $pdf->SetTextColor(...self::INK);
        $pdf->SetFont('DejaVu', 'B', 8.4);
        $pdf->Cell(101, 8, 'CONCEPTE', 0, 0, 'L', true);
        $pdf->Cell(18, 8, 'QUANT.', 0, 0, 'C', true);
        $pdf->Cell(31, 8, 'PREU', 0, 0, 'R', true);
        $pdf->Cell(32, 8, 'IMPORT', 0, 1, 'R', true);
    }

    private function tableRow(\tFPDF $pdf, array $row): void
    {
        $pdf->SetFont('DejaVu', '', 8.9);
        $height = max(9.0, $this->wrappedCount($pdf, $row[0], 96.0) * 5.0 + 3.0);
        $pageBefore = $pdf->PageNo();
        $this->ensureSpace($pdf, $height + 4);
        if ($pdf->PageNo() !== $pageBefore) $this->tableHeader($pdf);
        $y = $pdf->GetY();
        $pdf->SetTextColor(...self::INK);
        $pdf->SetXY(14, $y + 2);
        $pdf->MultiCell(98, 5.0, $row[0], 0, 'L');
        $pdf->SetXY(115, $y + 2);
        $pdf->Cell(18, 5, $row[1], 0, 0, 'C');
        $pdf->Cell(31, 5, $row[2], 0, 0, 'R');
        $pdf->Cell(32, 5, $row[3], 0, 0, 'R');
        $pdf->SetDrawColor(229, 232, 234);
        $pdf->Line(14, $y + $height, 196, $y + $height);
        $pdf->SetY($y + $height + 1.5);
    }

    private function detailSection(\tFPDF $pdf, string $title, array $lines): void
    {
        if ($lines === []) return;
        $this->section($pdf, $title);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetFont('DejaVu', '', 8.2);
        foreach ($lines as $line) {
            $height = $this->wrappedCount($pdf, $line, 178.0) * 4.7 + 1;
            $this->ensureSpace($pdf, $height);
            $pdf->SetX(17);
            $pdf->MultiCell(178, 4.7, $line, 0, 'L');
        }
        $pdf->Ln(2);
    }

    private function ensureSpace(\tFPDF $pdf, float $height): void
    {
        if ($pdf->GetY() + $height <= 271.0) return;
        $this->footer($pdf);
        $pdf->AddPage();
        $pdf->SetFont('DejaVu', 'B', 8.5);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetXY(14, 12);
        $pdf->Cell(182, 5, 'PrisMa · Continuació de factura', 0, 1);
        $pdf->SetY(22);
    }

    private function footer(\tFPDF $pdf): void
    {
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        $pdf->SetAutoPageBreak(false);
        $pdf->SetDrawColor(226, 232, 233);
        $pdf->Line(14, 281, 196, 281);
        $pdf->SetXY(14, 283);
        $pdf->SetFont('DejaVu', '', 7.3);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Cell(154, 5, 'PrisMa · Document fiscal', 0, 0);
        $pdf->Cell(28, 5, 'Pàgina ' . $pdf->PageNo(), 0, 0, 'R');
        $pdf->SetXY($x, $y);
        $pdf->SetAutoPageBreak(true, 18);
    }

    private function wrappedCount(\tFPDF $pdf, string $text, float $width): int
    {
        if ($text === '') return 1;
        $count = 1;
        $length = 0.0;
        foreach (preg_split('/\s+/u', $text) ?: [] as $word) {
            $size = $pdf->GetStringWidth($word . ' ');
            if ($length > 0.0 && $length + $size > $width) {
                ++$count;
                $length = $size;
            } else {
                $length += $size;
            }
        }
        return $count;
    }

    /** @return list<string> */
    private function lines(\DOMXPath $xpath, string $class): array
    {
        $nodes = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " ' . $class . ' ")]');
        $node = $nodes instanceof \DOMNodeList ? $nodes->item(0) : null;
        if (!$node instanceof \DOMNode) return [];
        $text = $this->textWithBreaks($node);
        $lines = preg_split('/\R/u', $text) ?: [];
        return array_values(array_filter(array_map(
            fn (string $line): string => $this->clean($line), $lines
        ), static fn (string $line): bool => $line !== ''));
    }

    private function textWithBreaks(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) return $node->wholeText;
        if ($node instanceof \DOMElement && strtolower($node->tagName) === 'br') return "\n";
        $result = '';
        foreach ($node->childNodes as $child) $result .= $this->textWithBreaks($child);
        return $result;
    }

    private function clean(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\x{00A0}\t ]+/u', ' ', $text) ?? $text;
        return trim($text);
    }

    private function text(\DOMXPath $xpath, string $query): string
    {
        $nodes = $xpath->query($query);
        return $nodes instanceof \DOMNodeList && $nodes->length > 0
            ? $this->clean((string) $nodes->item(0)?->textContent) : '';
    }

    /** @return list<array{0:string,1:string,2:string,3:string}> */
    private function tableRows(\DOMXPath $xpath): array
    {
        $rows = [];
        $nodes = $xpath->query('//table//tbody/tr');
        if (!$nodes instanceof \DOMNodeList) return [];
        foreach ($nodes as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $td) {
                if ($td instanceof \DOMElement && strtolower($td->tagName) === 'td') {
                    $cells[] = $this->clean((string) $td->textContent);
                }
            }
            if ($cells !== []) {
                $rows[] = [$cells[0] ?? '', $cells[1] ?? '', $cells[2] ?? '', $cells[3] ?? ''];
            }
        }
        return $rows;
    }
}
