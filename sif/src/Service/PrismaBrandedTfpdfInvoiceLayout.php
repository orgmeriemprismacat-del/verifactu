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
    // Canonical original/intranet/css/variables.css: --blauPrisma #496BAA.
    private const BLUE = [73, 107, 170];
    private const INK = [42, 59, 82];
    private const MUTED = [96, 117, 154];

    public function render(\tFPDF $pdf, \DOMXPath $xpath, string $html): void
    {
        $body = $xpath->query('//body')->item(0);
        if (!$body instanceof \DOMElement
            || $body->getAttribute('data-prisma-fiscal') !== 'v2') {
            throw SifException::validation('Unknown invoice PDF layout');
        }
        $printMode = $body->getAttribute('data-invoice-print-mode');
        if ($printMode === '') $printMode = PrismaFiscalInvoicePrintMode::STANDARD;
        if (!in_array($printMode, [PrismaFiscalInvoicePrintMode::STANDARD,
            PrismaFiscalInvoicePrintMode::SCHOOL_CONCEPT_AMOUNT], true)) {
            throw SifException::validation('Unknown fiscal PDF presentation mode');
        }
        $schoolMode = $printMode === PrismaFiscalInvoicePrintMode::SCHOOL_CONCEPT_AMOUNT;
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
        $exemptionNotice = $this->text($xpath, '//*[contains(concat(" ", normalize-space(@class), " "), " invoice-exemption-law ")]');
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
        if ($schoolMode) {
            $this->tableHeaderSchool($pdf);
            foreach ($rows as $row) {
                $this->tableRowSchool($pdf, $row);
            }
        } else {
            $this->tableHeader($pdf);
            foreach ($rows as $row) {
                $this->tableRow($pdf, $row);
            }
        }
        $pdf->Ln(5);

        if ($rectification !== []) {
            $this->detailSection($pdf, 'DADES DE RECTIFICACIÓ', $rectification);
        }
        $this->detailSection($pdf, 'DESGLOSSAMENT FISCAL', $tax);
        $this->ensureSpace($pdf, 25);
        $y = $pdf->GetY() + 5;
        $pdf->SetFillColor(234, 238, 246);
        $pdf->Rect(108, $y, 88, 18, 'F');
        $pdf->SetFillColor(...self::BLUE);
        $pdf->Rect(108, $y, 2.3, 18, 'F');
        $pdf->SetFont('Roboto', 'B', 12.2);
        $pdf->SetTextColor(...self::INK);
        $pdf->SetXY(112, $y + 4.0);
        $pdf->MultiCell(80, 6.0, $total, 0, 'R');
        $pdf->SetY(max($pdf->GetY(), $y + 18.0) + 5.0);
        if ($exemptionNotice !== '') {
            $this->legalNote($pdf, $exemptionNotice);
        }
        $this->footer($pdf);
    }

    private function header(\tFPDF $pdf, string $type, string $number, array $dates): void
    {
        $pdf->SetFillColor(248, 250, 253);
        $pdf->Rect(0, 0, 210, 61, 'F');
        $pdf->SetFillColor(...self::BLUE);
        $pdf->Rect(14, 14, 2.5, 25, 'F');

        // Use the actual "PrisMa Formació Psicopedagògica" invoice logo.
        // A missing/misconfigured private asset blocks the branded PDF rather
        // than silently falling back to a different visual identity.
        // The exact original PNG blob is packaged under resources/branding
        // by the PAY manifest, outside public/. No HTTP asset lookup.
        $resourceRoot = dirname(__DIR__, 2) . '/resources';
        $assetDir = $resourceRoot . '/branding';
        $logoPath = $assetDir . '/logo_factura.png';
        if (!is_dir($resourceRoot) || is_link($resourceRoot)
            || !is_dir($assetDir) || is_link($assetDir)
            || !is_file($logoPath) || is_link($logoPath)
            || !is_readable($logoPath) || realpath($logoPath) !== $logoPath
            || filesize($logoPath) === false || filesize($logoPath) > 1500000) {
            throw SifException::unavailable('Bundled PrisMa invoice logo is not deployed');
        }
        $logo = @getimagesize($logoPath);
        if (!is_array($logo) || ($logo['mime'] ?? '') !== 'image/png'
            || (int) ($logo[0] ?? 0) < 120 || (int) ($logo[1] ?? 0) < 35) {
            throw SifException::validation('Bundled PrisMa invoice logo is not a valid PNG');
        }
        // Preserve the actual logo aspect ratio, including its subtitle.
        $ratio = (float) $logo[0] / (float) $logo[1];
        $width = min(52.0, 27.0 * $ratio);
        $height = $width / $ratio;
        $pdf->Image($logoPath, 19.0, 15.5, $width, $height, 'PNG');

        $heading = match ($type) {
            'F2' => 'FACTURA SIMPLIFICADA',
            'R5' => 'FACTURA RECTIFICATIVA SIMPLIFICADA',
            'R1', 'R2', 'R3', 'R4' => 'FACTURA RECTIFICATIVA',
            default => 'FACTURA',
        };
        $pdf->SetXY(83, 16);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetFont('Roboto', 'B', 8.4);
        $pdf->MultiCell(73, 4.2, $heading, 0, 'L');
        $pdf->SetX(83);
        $pdf->SetFont('Roboto', 'B', 13.5);
        $pdf->SetTextColor(...self::INK);
        $pdf->MultiCell(73, 5.8, $number, 0, 'L');
        $pdf->SetFont('Roboto', '', 7.9);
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
        $pdf->SetFont('Roboto', 'B', 7.4);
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
        $pdf->SetFont('Roboto', 'B', 8.6);
        $pdf->Cell($size, 5.0, $legend !== '' ? $legend : 'VERI*FACTU', 0, 0, 'C');
    }

    private function cardHeight(\tFPDF $pdf, array $lines, float $width): float
    {
        $pdf->SetFont('Roboto', '', 8.8);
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
        $pdf->SetDrawColor(213, 222, 238);
        $pdf->Rect($x, $y, $width, $height, 'DF');
        $pdf->SetTextColor(...self::BLUE);
        $pdf->SetFont('Roboto', 'B', 8);
        $pdf->SetXY($x + 4, $y + 4);
        $pdf->Cell($width - 8, 4, $label, 0, 1);
        $pdf->SetFont('Roboto', '', 8.8);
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
        $pdf->SetFont('Roboto', 'B', 10);
        $pdf->SetTextColor(...self::INK);
        $pdf->Cell(0, 7, $title, 0, 1, 'L');
        $pdf->Ln(1);
    }

    private function tableHeader(\tFPDF $pdf): void
    {
        $pdf->SetFillColor(234, 238, 246);
        $pdf->SetTextColor(...self::INK);
        $pdf->SetFont('Roboto', 'B', 8.4);
        $pdf->Cell(101, 8, 'CONCEPTE', 0, 0, 'L', true);
        $pdf->Cell(18, 8, 'QUANT.', 0, 0, 'C', true);
        $pdf->Cell(31, 8, 'PREU', 0, 0, 'R', true);
        $pdf->Cell(32, 8, 'IMPORT', 0, 1, 'R', true);
    }

    private function tableHeaderSchool(\tFPDF $pdf): void
    {
        $pdf->SetFillColor(234, 238, 246);
        $pdf->SetTextColor(...self::BLUE);
        $pdf->SetFont('Roboto', 'B', 8.4);
        $pdf->Cell(141, 8, 'CONCEPTE', 0, 0, 'L', true);
        $pdf->Cell(41, 8, 'IMPORT', 0, 1, 'R', true);
    }

    /**
     * Two-column print variant for an explicitly frozen INTRANET F1 invoice.
     * A very long school description may span pages. We split it into
     * measured physical lines, repeating the table header after page breaks.
     * The fiscal line amounts are NEVER recalculated or recombined here.
     */
    private function tableRowSchool(\tFPDF $pdf, array $row): void
    {
        $concept = (string) ($row[0] ?? '');
        // In the 2-column HTML, the second cell is the immutable line total.
        $amount = (string) ($row[1] ?? '');
        if ($concept === '' || $amount === '') {
            throw SifException::conflict('Manual PDF row missing original fiscal concept or amount');
        }
        $pdf->SetFont('Roboto', '', 8.9);
        $wrapped = $this->wrapSchoolConcept($pdf, $concept, 132.0);
        $pdf->SetTextColor(...self::INK);
        $amountPrinted = false;
        foreach ($wrapped as $line) {
            $beforePage = $pdf->PageNo();
            $this->ensureSpace($pdf, 6.5);
            if ($pdf->PageNo() !== $beforePage) {
                $this->tableHeaderSchool($pdf);
            }
            $y = $pdf->GetY();
            $pdf->SetXY(16, $y + 0.5);
            $pdf->Cell(137, 5.1, $line, 0, 0, 'L');
            if (!$amountPrinted) {
                $pdf->SetFont('Roboto', 'B', 9.3);
                $pdf->SetXY(154, $y + 0.5);
                $pdf->Cell(42, 5.1, $amount, 0, 0, 'R');
                $amountPrinted = true;
                $pdf->SetFont('Roboto', '', 8.9);
            }
            $pdf->SetY($y + 5.7);
        }
        $this->ensureSpace($pdf, 8);
        $y = $pdf->GetY();
        $pdf->SetDrawColor(213, 222, 238);
        $pdf->Line(14, $y + 1, 196, $y + 1);
        $pdf->SetY($y + 5);
    }

    /** @return list<string> */
    private function wrapSchoolConcept(\tFPDF $pdf, string $value, float $width): array
    {
        $out = [];
        foreach (preg_split('/\R/u', $value) ?: [] as $paragraph) {
            if (trim($paragraph) === '') {
                $out[] = '';
                continue;
            }
            $current = '';
            $words = preg_split('/\s+/u', trim($paragraph)) ?: [];
            foreach ($words as $word) {
                if ($word === '') continue;
                $candidate = $current === '' ? $word : $current . ' ' . $word;
                if ($pdf->GetStringWidth($candidate) <= $width) {
                    $current = $candidate;
                    continue;
                }
                if ($current !== '') {
                    $out[] = $current;
                    $current = '';
                }
                if ($pdf->GetStringWidth($word) <= $width) {
                    $current = $word;
                    continue;
                }
                // Split a long unbroken school identifier without truncating
                // or drawing beyond the concept column.
                $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                foreach ($chars as $char) {
                    if ($pdf->GetStringWidth($current . $char) > $width) {
                        if ($current !== '') $out[] = $current;
                        $current = $char;
                    } else {
                        $current .= $char;
                    }
                }
            }
            if ($current !== '') $out[] = $current;
        }
        return $out === [] ? [''] : $out;
    }

    private function tableRow(\tFPDF $pdf, array $row): void
    {
        $pdf->SetFont('Roboto', '', 8.9);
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
        $pdf->SetFont('Roboto', '', 8.2);
        foreach ($lines as $line) {
            $height = $this->wrappedCount($pdf, $line, 178.0) * 4.7 + 1;
            $this->ensureSpace($pdf, $height);
            $pdf->SetX(17);
            $pdf->MultiCell(178, 4.7, $line, 0, 'L');
        }
        $pdf->Ln(2);
    }

    /**
     * The statutory note is part of the printable PDF, not just HTML/CSS.
     * It is emitted only when the verified fiscal breakdown is wholly E1
     * exempt, as decided by PrismaInvoiceExemptionLegalNotice.
     */
    private function legalNote(\tFPDF $pdf, string $notice): void
    {
        $pdf->SetFont('Roboto', '', 7.3);
        $pdf->SetTextColor(...self::MUTED);
        $needed = $this->wrappedCount($pdf, $notice, 180.0) * 4.2 + 5.0;
        $this->ensureSpace($pdf, $needed);
        $pdf->SetX(15);
        $pdf->MultiCell(180, 4.2, $notice, 0, 'L');
        $pdf->Ln(2);
    }

    private function ensureSpace(\tFPDF $pdf, float $height): void
    {
        if ($pdf->GetY() + $height <= 271.0) return;
        $this->footer($pdf);
        $pdf->AddPage();
        $pdf->SetFont('Roboto', 'B', 8.5);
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
        $pdf->SetFont('Roboto', '', 7.3);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Cell(154, 5, 'PrisMa · Document fiscal', 0, 0);
        $pdf->Cell(28, 5, 'Pàgina ' . $pdf->PageNo(), 0, 0, 'R');
        $pdf->SetXY($x, $y);
        $pdf->SetAutoPageBreak(true, 18);
    }

    private function wrappedCount(\tFPDF $pdf, string $text, float $width): int
    {
        $count = 0;
        foreach (preg_split('/\R/u', $text) ?: [''] as $paragraph) {
            $lineWidth = 0.0;
            ++$count; // Preserve deliberate line breaks from school concepts.
            foreach (preg_split('/[ \t]+/u', trim($paragraph)) ?: [] as $word) {
                if ($word === '') continue;
                $w = $pdf->GetStringWidth($word . ' ');
                if ($lineWidth > 0.0 && $lineWidth + $w > $width) {
                    ++$count;
                    $lineWidth = 0.0;
                }
                // tFPDF itself may split an excessively long unbroken word.
                if ($w > $width) {
                    $count += max(0, (int) ceil($w / $width) - 1);
                    $lineWidth = 0.0;
                } else {
                    $lineWidth += $w;
                }
            }
        }
        return max(1, $count);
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

    private function cleanMultiline(string $text): string
    {
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $paragraphs = preg_split('/\R/u', $text) ?: [];
        return trim(implode("\n", array_map(
            static fn (string $line): string =>
                trim(preg_replace('/[\x{00A0}\t ]+/u', ' ', $line) ?? $line),
            $paragraphs
        )));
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
                    $cells[] = count($cells) === 0
                        ? $this->cleanMultiline($this->textWithBreaks($td))
                        : $this->clean((string) $td->textContent);
                }
            }
            if ($cells !== []) {
                $rows[] = [$cells[0] ?? '', $cells[1] ?? '', $cells[2] ?? '', $cells[3] ?? ''];
            }
        }
        return $rows;
    }
}
