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
    private string $footerIssuerPostal = '';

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
        $this->footerIssuerPostal = implode(' · ', array_slice($issuer, 2));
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
        $this->tableHeader($pdf);
        foreach ($rows as $row) {
            $this->tableRow($pdf, $row);
        }
        $pdf->Ln(5);

        if ($rectification !== []) {
            $this->detailSection($pdf, 'DADES DE RECTIFICACIÓ', $rectification);
        }
        // Original approved PrisMa composition: compact totals card on the
        // right, statutory exemption panel below and plenty of whitespace.
        // The numbers are display-formatted, never used for fiscal math.
        $this->totalsCard($pdf, $tax, $total);
        if ($exemptionNotice !== '') {
            $this->legalNote($pdf, $exemptionNotice);
        }
        $this->footer($pdf);
    }

    private function header(\tFPDF $pdf, string $type, string $number, array $dates): void
    {
        $pdf->SetFillColor(248, 250, 253);
        $pdf->Rect(0, 0, 210, 61, 'F');
        $pdf->SetDrawColor(...self::BLUE);
        $pdf->SetLineWidth(0.35);
        $pdf->Line(14, 60.5, 196, 60.5);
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
        $pdf->SetTextColor(...self::BLUE);
        $pdf->SetFont('Roboto', 'B', 8.8);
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
        // Print the identical fiscal QR matrix in high-contrast corporate
        // dark blue, with a white quiet zone. It does not change its AEAT URL.
        $png = PrismaFiscalBlueQrPng::fromGrayscale($png);
        $x = 194.0 - $size;
        $pdf->SetDrawColor(210, 222, 241);
        $pdf->SetFillColor(255, 255, 255);
        if ($pdf instanceof PrismaTfpdfCanvas) {
            $pdf->roundedRect($x - 2.0, 7.5, $size + 4.0, 49.5, 2.3, 'DF');
        } else {
            $pdf->Rect($x - 2.0, 7.5, $size + 4.0, 49.5, 'DF');
        }
        $pdf->SetFont('Roboto', 'B', 7.4);
        $pdf->SetTextColor(...self::INK);
        $pdf->SetXY($x, 9.0);
        $label = $this->text($xpath, '//*[contains(concat(" ", normalize-space(@class), " "), " qr-label ")]');
        $legend = $this->text($xpath, '//*[contains(concat(" ", normalize-space(@class), " "), " vf ")]');
        $pdf->Cell($size, 5.0, $label !== '' ? $label : 'QR TRIBUTARI', 0, 0, 'C');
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
        if ($pdf instanceof PrismaTfpdfCanvas) {
            $pdf->roundedRect($x, $y, $width, $height, 2.3, 'DF');
        } else {
            $pdf->Rect($x, $y, $width, $height, 'DF');
        }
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
        $pdf->SetTextColor(...self::BLUE);
        $pdf->Cell(0, 7, $title, 0, 1, 'L');
        $lineY = $pdf->GetY() + 0.3;
        $pdf->SetDrawColor(212, 223, 241);
        $pdf->SetLineWidth(0.25);
        $pdf->Line(14, $lineY, 196, $lineY);
        $pdf->Ln(3.0);
    }

    private function tableHeader(\tFPDF $pdf): void
    {
        $pdf->SetFillColor(234, 238, 246);
        $pdf->SetTextColor(...self::BLUE);
        $pdf->SetFont('Roboto', 'B', 8.4);
        if ($pdf instanceof PrismaTfpdfCanvas) {
            $pdf->roundedRect(14, $pdf->GetY(), 182, 8, 1.8, 'F');
        } else {
            $pdf->Rect(14, $pdf->GetY(), 182, 8, 'F');
        }
        $pdf->Cell(101, 8, 'CONCEPTE', 0, 0, 'L');
        $pdf->Cell(18, 8, 'Q.', 0, 0, 'C');
        $pdf->Cell(31, 8, 'PREU', 0, 0, 'R');
        $pdf->Cell(32, 8, 'IMPORT', 0, 1, 'R');
    }

    private function tableRow(\tFPDF $pdf, array $row): void
    {
        // Make the course line visually primary, discounts secondary,
        // without altering or inventing any frozen commercial description.
        $isCourse = preg_match('/^Curs\\s/iu', (string) ($row[0] ?? '')) === 1;
        $pdf->SetFont('Roboto', $isCourse ? 'B' : '', 8.9);
        $height = max(9.0, $this->wrappedCount($pdf, $row[0], 96.0) * 5.0 + 3.0);
        $pageBefore = $pdf->PageNo();
        $this->ensureSpace($pdf, $height + 4);
        if ($pdf->PageNo() !== $pageBefore) $this->tableHeader($pdf);
        $y = $pdf->GetY();
        $pdf->SetTextColor(...self::INK);
        $pdf->SetXY(14, $y + 2);
        $pdf->MultiCell(98, 5.0, $row[0], 0, 'L');
        $pdf->SetXY(115, $y + 2);
        $quantity = trim((string) $row[1]);
        if (preg_match('/^(-?[0-9]+)\\.00$/D', $quantity, $quantityParts) === 1) {
            $quantity = $quantityParts[1];
        }
        $pdf->Cell(18, 5, $quantity, 0, 0, 'C');
        $pdf->Cell(31, 5, $this->localeAmount((string) $row[2] . ' €'), 0, 0, 'R');
        $pdf->Cell(32, 5, $this->localeAmount((string) $row[3] . ' €'), 0, 0, 'R');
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
    /**
     * Compact summary matching the previously approved PrisMa invoice:
     * base, VAT/exemption and a single highlighted final amount.
     * Fiscal breakdown details remain readable in a secondary line when
     * needed; all values originate in the validated immutable ALTA.
     *
     * @param list<string> $tax
     */
    private function totalsCard(\tFPDF $pdf, array $tax, string $total): void
    {
        $base = null;
        $iva = null;
        $regime = '';
        $exemption = '';
        $breakdown = [];
        foreach ($tax as $line) {
            if (str_starts_with($line, 'Base imposable:')) {
                $base = trim(substr($line, strlen('Base imposable:')));
            } elseif (str_starts_with($line, 'Quota IVA:')) {
                $iva = trim(substr($line, strlen('Quota IVA:')));
            } elseif (str_starts_with($line, 'Règim IVA:')) {
                $regime = trim(substr($line, strlen('Règim IVA:')));
            } elseif (str_starts_with($line, 'Exempció:')) {
                $exemption = trim(substr($line, strlen('Exempció:')));
            } elseif (str_starts_with($line, 'Impost ')) {
                $breakdown[] = $line;
            }
        }
        if ($base === null || $iva === null
            || !str_starts_with($total, 'Total factura:')) {
            throw SifException::conflict('Missing frozen fiscal amounts for printable totals');
        }
        $totalValue = trim(substr($total, strlen('Total factura:')));
        $this->ensureSpace($pdf, 43);
        $x = 112.0;
        $y = $pdf->GetY() + 1.0;
        $pdf->SetFillColor(247, 249, 252);
        if ($pdf instanceof PrismaTfpdfCanvas) {
            $pdf->roundedRect($x, $y, 84, 39, 2.5, 'F');
        } else {
            $pdf->Rect($x, $y, 84, 39, 'F');
        }
        $pdf->SetFont('Roboto', '', 8.1);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetXY($x + 5, $y + 5);
        $pdf->Cell(46, 5, 'Base imposable', 0, 0, 'L');
        $pdf->SetTextColor(...self::INK);
        $pdf->Cell(28, 5, $this->localeAmount($base), 0, 1, 'R');

        $pdf->SetXY($x + 5, $y + 13);
        $pdf->SetTextColor(...self::MUTED);
        $vatLabel = $regime === 'EXEMPT'
            ? 'Quota IVA (exempt' . ($exemption !== '' ? ' ' . $exemption : '') . ')'
            : 'Quota IVA';
        $pdf->Cell(48, 5, $vatLabel, 0, 0, 'L');
        $pdf->SetTextColor(...self::INK);
        $pdf->Cell(26, 5, $this->localeAmount($iva), 0, 1, 'R');

        $pdf->SetDrawColor(211, 222, 239);
        $pdf->Line($x + 5, $y + 25, $x + 79, $y + 25);
        $pdf->SetTextColor(...self::BLUE);
        $pdf->SetFont('Roboto', 'B', 10.2);
        $pdf->SetXY($x + 5, $y + 28);
        $pdf->Cell(48, 7, 'TOTAL FACTURA', 0, 0, 'L');
        $pdf->Cell(26, 7, $this->localeAmount($totalValue), 0, 1, 'R');
        $pdf->SetY($y + 42);

        // For mixed regimes preserve the tax details as readable output;
        // for a sole E1 the summary and the statutory text communicate it.
        if (count($breakdown) > 1 || ($regime !== 'EXEMPT' && $breakdown !== [])) {
            $this->detailSection($pdf, 'DESGLOSSAMENT FISCAL', $breakdown);
        }
    }

    private function localeAmount(string $amount): string
    {
        if (preg_match('/^(-?)([0-9]+)\.([0-9]{2})\s*€$/uD', $amount, $m) !== 1) {
            return $amount; // Printed text only; no floating point arithmetic.
        }
        return $m[1] . (preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $m[2]) ?? $m[2])
            . ',' . $m[3] . ' €';
    }

    private function legalNote(\tFPDF $pdf, string $notice): void
    {
        $pdf->SetFont('Roboto', '', 7.3);
        $needed = $this->wrappedCount($pdf, $notice, 172.0) * 3.9 + 17.0;
        $this->ensureSpace($pdf, $needed);
        $x = 14.0;
        $y = $pdf->GetY() + 3.0;
        $pdf->SetFillColor(247, 249, 252);
        if ($pdf instanceof PrismaTfpdfCanvas) {
            $pdf->roundedRect($x, $y, 182, $needed, 2.5, 'F');
        } else {
            $pdf->Rect($x, $y, 182, $needed, 'F');
        }
        $pdf->SetFont('Roboto', 'B', 8.3);
        $pdf->SetTextColor(...self::BLUE);
        $pdf->SetXY($x + 5, $y + 3);
        $pdf->Cell(170, 5, 'EXEMPCIÓ D’IVA', 0, 1, 'L');
        $pdf->SetFont('Roboto', '', 7.3);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetXY($x + 5, $y + 10);
        $pdf->MultiCell(172, 3.9, $notice, 0, 'L');
        $pdf->SetY($y + $needed + 3);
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
        // Full institutional identity is a corporate footer label, not an
        // override of the immutable AEAT issuer in the EMISSOR card.
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        $pdf->SetAutoPageBreak(false);
        $pdf->SetDrawColor(210, 221, 239);
        $pdf->Line(14, 280, 196, 280);
        $pdf->SetFont('Roboto', '', 6.65);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetXY(14, 282);
        $pdf->MultiCell(154, 3.6, 'Associació per al Desenvolupament Infantil i Familiar PrisMa', 0, 'L');
        $pdf->SetXY(14, 287);
        $pdf->SetFont('Roboto', '', 6.3);
        $pdf->Cell(149, 3.2, $this->footerIssuerPostal, 0, 0, 'L');
        $pdf->SetXY(165, 282);
        $pdf->Cell(31, 4.1, 'www.prisma.cat', 0, 0, 'R');
        $pdf->SetXY(165, 287);
        $pdf->Cell(31, 4.1, 'Pàgina ' . $pdf->PageNo(), 0, 0, 'R');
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
