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
    private bool $draft=false;

    public function render(\tFPDF $pdf, \DOMXPath $xpath, string $html): void
    {
        $body = $xpath->query('//body')->item(0);
        if (!$body instanceof \DOMElement
            || $body->getAttribute('data-prisma-fiscal') !== 'v2') {
            throw SifException::validation('Unknown invoice PDF layout');
        }
        $this->draft=$body->getAttribute('data-prisma-draft')==='1';
        if($this->draft&&($body->getAttribute('data-invoice-number')!=='MOSTRA NO EMESA'||$body->getAttribute('data-fiscal-qr')!=='0'))throw SifException::validation('Invalid draft PDF identity');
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
        // Unicode-compatible total-page alias for the compact footer.
        $pdf->AliasNbPages();
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->SetTextColor(...self::INK);
        // Shorten the header without shrinking the 30–40mm fiscal QR.
        // The minimum preserves room for three frozen date lines.
        $hasFiscalQr = $body->getAttribute('data-fiscal-qr') !== '0';
        $qrSize = $hasFiscalQr ? $this->qrSizeMm($html) : 0.0;
        $headerBottom = max($qrSize + 24.0, 54.5);
        $this->header($pdf, $type, $number, $dates, $headerBottom);
        if ($hasFiscalQr) {
            $this->qr($pdf, $xpath, $html, $qrSize, $headerBottom);
        }

        $top = $headerBottom + 8.0; // 8mm consistent handoff into issuer/recipient cards
        $leftHeight = $this->cardHeight($pdf, $issuer, 89.0);
        $rightHeight = $this->cardHeight($pdf, $recipient, 89.0);
        $cardsHeight = max(43.0, $leftHeight, $rightHeight);
        // Use a 4mm gutter (rather than 6mm) and matching 79mm inner widths.
        $this->card($pdf, 14.0, $top, 89.0, $cardsHeight, 'EMISSOR', $issuer);
        $this->card($pdf, 107.0, $top, 89.0, $cardsHeight, 'DESTINATARI', $recipient);
        $pdf->SetY($top + $cardsHeight + 9.0);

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

    /** Same private asset check for the worker preflight and the renderer. */
    public static function assertBrandLogoReady(string $applicationRoot): array
    {
        // Display the unchanged PNG supplied and approved by PrisMa.
        // Never substitute a generated logo, and never flatten its alpha
        // channel or attempt to remove text dynamically.
        $resourceRoot = $applicationRoot . '/resources';
        $assetDir = $resourceRoot . '/branding';
        $logoPath = $assetDir . '/logo_prisma_sense_subtitol.png';
        if (!is_dir($resourceRoot) || is_link($resourceRoot)
            || !is_dir($assetDir) || is_link($assetDir)
            || !is_file($logoPath) || is_link($logoPath)
            || !is_readable($logoPath) || realpath($logoPath) !== $logoPath
            || filesize($logoPath) === false || filesize($logoPath) > 1500000) {
            throw SifException::unavailable('Bundled PrisMa invoice logo is not deployed');
        }
        $logo = @getimagesize($logoPath);
        $pngHeader = @file_get_contents($logoPath, false, null, 0, 26);
        if (!is_array($logo) || ($logo['mime'] ?? '') !== 'image/png'
            || (int) ($logo[0] ?? 0) < 120 || (int) ($logo[1] ?? 0) < 35
            || !is_string($pngHeader) || strlen($pngHeader) !== 26
            || ord($pngHeader[25]) !== 6) {
            // Color type 6 is PNG RGBA, which is the explicitly approved
            // transparent wordmark, not a white-background image.
            throw SifException::validation('Bundled PrisMa logo must be a transparent RGBA PNG');
        }
        return [$logoPath, $logo];
    }

    private function header(\tFPDF $pdf, string $type, string $number,
        array $dates, float $headerBottom): void
    {
        // Quiet, solid PrisMa header. The previous two-tone Bézier wash
        // looked like an uneven gradient and is intentionally not painted.
        // Keep the A4 fill, the approved logo and the blue baseline intact.
        $pdf->SetFillColor(248, 250, 253);
        $pdf->Rect(0, 0, 210, $headerBottom, 'F');
        $pdf->SetDrawColor(...self::BLUE);
        $pdf->SetLineWidth(0.30);
        $pdf->Line(0, $headerBottom, 210, $headerBottom);

        [$logoPath, $logo] = self::assertBrandLogoReady(dirname(__DIR__, 2));
        // The original wordmark stays geometrically intact: no subtitle
        // or white box, proportionate to the title/date column.
        $ratio = (float) $logo[0] / (float) $logo[1];
        // Only the owner-provided transparent logo. The user explicitly
        // rejected the extra vertical bar. Preserve image bytes, ratio and
        // 52mm maximum width.
        $width = min(52.0, 20.8 * $ratio);
        $height = $width / $ratio;
        $logoY = 18.0 + (24.8 - $height) / 2;
        $pdf->Image($logoPath, 14.0, $logoY, $width, $height, 'PNG');

        $heading = match ($type) {
            'F2' => 'FACTURA SIMPLIFICADA',
            'R5' => 'FACTURA RECTIFICATIVA SIMPLIFICADA',
            'R1', 'R2', 'R3', 'R4' => 'FACTURA RECTIFICATIVA',
            default => 'FACTURA',
        };
        // A more prominent fiscal identity, centered in the free space
        // between the 52mm logo and the 40mm QR frame. Badge hugs the
        // text (4.5mm per side); dates remain sourced from frozen ALTA.
        $identityX = 76.5;
        $identityWidth = 72.0;
        // Lower the complete badge-number-date group up to 4.5mm. When
        // three fiscal dates must fit beside a 30mm QR, reduce the shift
        // rather than crossing the divider or dropping an immutable date.
        $verticalOffset = $this->headerVerticalOffset($headerBottom, count($dates));
        $pillY = 11.6 + $verticalOffset;
        $pillHeight = 10.6;
        $pdf->SetTextColor(...self::BLUE);
        $headingSize = $type === 'F1' ? 13.8 : 10.6;
        $pdf->SetFont('Roboto', 'B', $headingSize);
        while ($pdf->GetStringWidth($heading) > $identityWidth - 9.0
            && $headingSize > 7.0) {
            $headingSize = max(7.0, $headingSize - 0.4);
            $pdf->SetFont('Roboto', 'B', $headingSize);
        }
        $headingTextWidth = $pdf->GetStringWidth($heading);
        if ($headingTextWidth > $identityWidth - 9.0) {
            throw SifException::validation('Fiscal invoice heading exceeds centered badge width');
        }
        $pillWidth = $headingTextWidth + 9.0;
        $pillX = $identityX + ($identityWidth - $pillWidth) / 2;
        $pdf->SetFillColor(225, 234, 247);
        if ($pdf instanceof PrismaTfpdfCanvas) {
            $pdf->roundedRect($pillX, $pillY, $pillWidth, $pillHeight, 2.4, 'F');
        } else {
            $pdf->Rect($pillX, $pillY, $pillWidth, $pillHeight, 'F');
        }
        $pdf->SetXY($pillX, $pillY + 1.9);
        $pdf->Cell($pillWidth, 6.8, $heading, 0, 0, 'C');

        // The number is the principal header element; center it and shrink
        // only when a longer immutable series would exceed this column.
        $pdf->SetXY($identityX, 24.3 + $verticalOffset);
        $numberSize = 19.2;
        $pdf->SetFont('Roboto', 'B', $numberSize);
        while ($pdf->GetStringWidth($number) > $identityWidth - 1.0
            && $numberSize > 9.0) {
            $numberSize = max(9.0, $numberSize - 0.4);
            $pdf->SetFont('Roboto', 'B', $numberSize);
        }
        if ($pdf->GetStringWidth($number) > $identityWidth - 1.0) {
            throw SifException::validation('Fiscal invoice number exceeds centered header column');
        }
        $pdf->SetTextColor(...self::INK);
        $pdf->Cell($identityWidth, 8.4, $number, 0, 1, 'C');

        // Center every line separately. Retain the exact issue/operation
        // date text supplied by the frozen invoice: never duplicate a date
        // merely to fill blank space. All dates fit a 30mm QR header or fail
        // clearly rather than silently overflow the full-width separator.
        $dateY = max(34.1 + $verticalOffset, $pdf->GetY() + 1.4);
        foreach ($dates as $date) {
            if ($dateY + 5.0 > $headerBottom - 4.0) {
                throw SifException::validation('Fiscal invoice dates exceed available header height');
            }
            $dateSize = 10.8;
            $pdf->SetFont('Roboto', '', $dateSize);
            while ($pdf->GetStringWidth($date) > $identityWidth - 1.0
                && $dateSize > 7.5) {
                $dateSize = max(7.5, $dateSize - 0.3);
                $pdf->SetFont('Roboto', '', $dateSize);
            }
            if ($pdf->GetStringWidth($date) > $identityWidth - 1.0) {
                throw SifException::validation('Fiscal invoice date exceeds centered header column');
            }
            $pdf->SetTextColor(82, 100, 133);
            $pdf->SetXY($identityX, $dateY);
            $pdf->Cell($identityWidth, 5.0, $date, 0, 1, 'C');
            $dateY = $pdf->GetY() + 0.4;
        }
    }

    /**
     * Move the fiscal identity down without crossing the divider.
     * A 0.2mm safety tolerance accommodates floating-point layout math.
     * Dates that cannot fit still hit the original per-date overflow guard.
     */
    private function headerVerticalOffset(float $headerBottom, int $dateCount): float
    {
        $datesHeight = $dateCount > 0
            ? 5.0 * $dateCount + 0.4 * ($dateCount - 1)
            : 0.0;
        return max(0.0, min(4.5, $headerBottom - 4.2 - (34.1 + $datesHeight)));
    }

    /**
     * Use the same real QR size for header geometry and QR drawing. Never
     * infer it from image pixels or silently shrink an AEAT-required QR.
     */
    private function qrSizeMm(string $html): float
    {
        $size = 35.0;
        if (preg_match('/\.qr\s+img\s*\{[^}]*width\s*:\s*([0-9]+(?:\.[0-9]+)?)mm/iu',
            $html, $m) === 1) {
            $size = (float) $m[1];
        }
        if ($size < 30.0 || $size > 40.0) {
            throw SifException::validation('VERI*FACTU QR must be 30–40 mm');
        }
        return $size;
    }

    private function qr(\tFPDF $pdf, \DOMXPath $xpath, string $html,
        float $size, float $headerBottom): void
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
        // Opt-in soft-blue digital palette (#7B8FB6). The QR matrix, its
        // AEAT URL and pure white quiet zone remain pixel-for-pixel intact.
        $png = PrismaFiscalBlueQrPng::fromGrayscale(
            $png, PrismaFiscalBlueQrPng::DIGITAL_INVOICE_RGB
        );
        $x = 194.0 - $size;
        $pdf->SetDrawColor(210, 222, 241);
        $pdf->SetFillColor(255, 255, 255);
        // Keep the REAL 30–40 mm fiscal QR. The card grows with its
        // actual size and must remain above the proportional divider.
        // Symmetric card: 1.8mm above the caption and below the lower
        // legend; another 1.8mm between the caption and actual QR bitmap.
        // Keep the fiscal QR square untouched at its real 30–40mm size.
        $frameY = 5.8;
        $captionY = $frameY + 1.8;
        $qrY = $captionY + 4.2 + 1.8;
        $legendY = $qrY + $size + 0.4;
        $frameHeight = $legendY + 4.0 + 1.8 - $frameY;
        if ($frameY + $frameHeight > $headerBottom - 4.0) {
            throw SifException::validation('Fiscal QR frame would overlap the header divider');
        }
        $pdf->SetLineWidth(0.22);
        if ($pdf instanceof PrismaTfpdfCanvas) {
            $pdf->roundedRect($x - 2.0, $frameY, $size + 4.0,
                $frameHeight, 2.1, 'DF');
        } else {
            $pdf->Rect($x - 2.0, $frameY, $size + 4.0,
                $frameHeight, 'DF');
        }
        $pdf->SetXY($x, $captionY);
        $legend = $this->text($xpath, '//*[contains(concat(" ", normalize-space(@class), " "), " vf ")]');
        // The AEAT QR is genuinely scannable, so the demo-only legend
        // "MOSTRA / No escanejable" is intentionally NOT reproduced.
        $pdf->SetFont('Roboto', 'B', 8.0);
        $pdf->SetTextColor(140, 155, 179); // #8C9BB3
        $pdf->Cell($size, 4.2, 'QR TRIBUTARI', 0, 0, 'C');
        $tmp = tempnam(sys_get_temp_dir(), 'sif-prisma-qr-');
        if ($tmp === false) throw new \RuntimeException('Cannot allocate QR PNG');
        try {
            if (file_put_contents($tmp, $png, LOCK_EX) !== strlen($png)) {
                throw new \RuntimeException('Cannot stage QR PNG');
            }
            $pdf->Image($tmp, $x, $qrY, $size, $size, 'PNG');
        } finally {
            @unlink($tmp);
        }
        $pdf->SetXY($x, $legendY);
        $pdf->SetFont('Roboto', 'B', 8.1);
        $pdf->SetTextColor(140, 155, 179); // #8C9BB3
        $pdf->Cell($size, 4.0, $legend !== '' ? $legend : 'VERI*FACTU', 0, 0, 'C');
    }

    private function cardHeight(\tFPDF $pdf, array $lines, float $width): float
    {
        $rows = 0;
        foreach ($lines as $i => $line) {
            $pdf->SetFont('Roboto', $i === 0 ? 'B' : '', $i === 0 ? 11.0 : 10.0);
            $rows += $this->wrappedCount($pdf, $line, $width - 10.0);
        }
        // Match the 79mm print width, the larger 5.9mm text rhythm and
        // the 12mm title-to-data inset. Reserve at least 6mm at the bottom.
        return max(43.0, 19.4 + $rows * 5.9);
    }

    private function card(\tFPDF $pdf, float $x, float $y, float $width,
        float $height, string $label, array $lines): void
    {
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetDrawColor(213, 222, 238);
        $pdf->SetLineWidth(0.3);
        if ($pdf instanceof PrismaTfpdfCanvas) {
            $pdf->roundedRect($x, $y, $width, $height, 2.3, 'DF');
        } else {
            $pdf->Rect($x, $y, $width, $height, 'DF');
        }
        $pdf->SetTextColor(...self::BLUE);
        $pdf->SetFont('Roboto', 'B', 10.0);
        $pdf->SetXY($x + 5.0, $y + 4.8);
        $pdf->Cell($width - 10.0, 4.7, $label, 0, 1);

        $pdf->SetXY($x + 5.0, $y + 12.0);
        foreach ($lines as $i => $line) {
            if ($i === 0) {
                // Identity remains the exact immutable fiscal name.
                $pdf->SetFont('Roboto', 'B', 11.0);
                $pdf->SetTextColor(...self::INK);
            } else {
                $pdf->SetFont('Roboto', '', 10.0);
                $pdf->SetTextColor(...self::MUTED);
                if ($i === 1) $pdf->Ln(1.3);
            }
            $pdf->SetX($x + 5.0);
            $pdf->MultiCell($width - 10.0, 5.9, $line, 0, 'L');
        }
    }

    private function section(\tFPDF $pdf, string $title): void
    {
        $this->ensureSpace($pdf, 18);
        $pdf->SetFont('Roboto', 'B', 11.4);
        $pdf->SetTextColor(...self::BLUE);
        $pdf->Cell(0, 7, $title, 0, 1, 'L');
        $lineY = $pdf->GetY() + 0.3;
        $pdf->SetDrawColor(212, 223, 241);
        $pdf->SetLineWidth(0.25);
        $pdf->Line(14, $lineY, 196, $lineY);
        $pdf->Ln(3.7);
    }

    private function tableHeader(\tFPDF $pdf): void
    {
        // Draw actual internal padding; tFPDF's Cell() does not interpret CSS.
        // The approved table has a 5 mm concept inset, 4 mm right inset and
        // generous vertical space, with labels aligned to the fiscal values.
        $headerHeight = 11.0;
        $verticalPadding = 2.5;
        $labelHeight = $headerHeight - 2 * $verticalPadding;
        $this->ensureSpace($pdf, $headerHeight);
        $y = $pdf->GetY();
        $pdf->SetFillColor(234, 238, 246);
        $pdf->SetTextColor(...self::BLUE);
        $pdf->SetFont('Roboto', 'B', 9.3);
        if ($pdf instanceof PrismaTfpdfCanvas) {
            $pdf->roundedRect(14, $y, 182, $headerHeight, 1.8, 'F');
        } else {
            $pdf->Rect(14, $y, 182, $headerHeight, 'F');
        }
        $pdf->SetY($y + $verticalPadding);
        $pdf->SetX(19);
        // Exactly the same horizontal column boundaries as tableRow().
        $pdf->Cell(96, $labelHeight, 'CONCEPTE', 0, 0, 'L');
        $pdf->Cell(18, $labelHeight, 'Q.', 0, 0, 'C');
        $pdf->Cell(31, $labelHeight, 'PREU', 0, 0, 'R');
        $pdf->Cell(28, $labelHeight, 'IMPORT', 0, 0, 'R');
        $pdf->SetY($y + $headerHeight);
    }

    private function tableRow(\tFPDF $pdf, array $row): void
    {
        $isCourse = preg_match('/^Curs\s/iu', (string) ($row[0] ?? '')) === 1;
        $pdf->SetFont('Roboto', $isCourse ? 'B' : '', 9.7);
        // Larger concept insets and breathing room above/below each fiscal
        // line. Text and amounts still come only from the frozen ALTA.
        $height = max(15.0, $this->wrappedCount($pdf, (string) $row[0], 91.0) * 5.3 + 9.0);
        $pageBefore = $pdf->PageNo();
        $this->ensureSpace($pdf, $height + 4.0);
        if ($pdf->PageNo() !== $pageBefore) $this->tableHeader($pdf);
        $y = $pdf->GetY();
        $pdf->SetTextColor(...self::INK);
        $pdf->SetXY(19.0, $y + 4.0);
        $pdf->MultiCell(91.0, 5.3, (string) $row[0], 0, 'L');
        $pdf->SetXY(115.0, $y + 4.0);
        $quantity = trim((string) $row[1]);
        if (preg_match('/^(-?[0-9]+)\.00$/D', $quantity, $quantityParts) === 1) {
            $quantity = $quantityParts[1];
        }
        $pdf->Cell(18, 5.3, $quantity, 0, 0, 'C');
        $pdf->Cell(31, 5.3, $this->localeAmount((string) $row[2] . ' €'), 0, 0, 'R');
        // Keep amount flush with the IMPORT label, with 4 mm of right padding.
        $pdf->Cell(28, 5.3, $this->localeAmount((string) $row[3] . ' €'), 0, 0, 'R');
        $pdf->SetDrawColor(213, 222, 238);
        $pdf->SetLineWidth(0.22);
        $pdf->Line(19.0, $y + $height, 194.0, $y + $height);
        $pdf->SetY($y + $height + 1.5);
    }

    private function detailSection(\tFPDF $pdf, string $title, array $lines): void
    {
        if ($lines === []) return;
        $this->section($pdf, $title);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetFont('Roboto', '', 9.2);
        foreach ($lines as $line) {
            $height = $this->wrappedCount($pdf, $line, 178.0) * 5.2 + 1;
            $this->ensureSpace($pdf, $height);
            $pdf->SetX(17);
            $pdf->MultiCell(178, 5.2, $line, 0, 'L');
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
        $this->ensureSpace($pdf, 39.0);
        $x = 112.0;
        $y = $pdf->GetY() + 1.0;
        $summaryHeight = 36.0;
        $pdf->SetFillColor(247, 249, 252);
        if ($pdf instanceof PrismaTfpdfCanvas) {
            $pdf->roundedRect($x, $y, 84, $summaryHeight, 2.5, 'F');
        } else {
            $pdf->Rect($x, $y, 84, $summaryHeight, 'F');
        }
        $pdf->SetFont('Roboto', '', 9.4);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetXY($x + 5, $y + 4.0);
        $pdf->Cell(46, 5, 'Base imposable', 0, 0, 'L');
        $pdf->SetTextColor(...self::INK);
        $pdf->Cell(28, 5, $this->localeAmount($base), 0, 1, 'R');

        $pdf->SetXY($x + 5, $y + 11.8);
        $pdf->SetTextColor(...self::MUTED);
        // Presentation-only name: retain "Quota IVA:" in the frozen
        // source parser, but display the concise label requested by PrisMa.
        $vatLabel = $regime === 'EXEMPT'
            ? 'IVA (exempt' . ($exemption !== '' ? ' ' . $exemption : '') . ')'
            : 'IVA';
        $pdf->Cell(48, 5, $vatLabel, 0, 0, 'L');
        $pdf->SetTextColor(...self::INK);
        $pdf->Cell(26, 5, $this->localeAmount($iva), 0, 1, 'R');

        $pdf->SetDrawColor(211, 222, 239);
        $pdf->Line($x + 5, $y + 21.7, $x + 79, $y + 21.7);
        // Emphasize the total only through larger typography: no gradient
        // or additional blue bar. Keep long frozen amounts fully legible.
        $pdf->SetTextColor(...self::BLUE);
        $pdf->SetFont('Roboto', 'B', 12.0);
        $pdf->SetXY($x + 5, $y + 24.0);
        $pdf->Cell(48, 7, 'TOTAL FACTURA', 0, 0, 'L');
        $totalPrint = $this->localeAmount($totalValue);
        $totalSize = 12.0;
        while ($pdf->GetStringWidth($totalPrint) > 26.0 && $totalSize > 8.0) {
            $totalSize = max(8.0, $totalSize - 0.4);
            $pdf->SetFont('Roboto', 'B', $totalSize);
        }
        if ($pdf->GetStringWidth($totalPrint) > 26.0) {
            throw SifException::validation('Fiscal total cannot fit in the print area');
        }
        $pdf->Cell(26, 7, $totalPrint, 0, 1, 'R');
        $pdf->SetY($y + $summaryHeight + 1.5);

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
        // Same horizontal padding as the cards, balanced top/bottom space.
        // The height grows with a long statutory notice, never clipping it.
        $pdf->SetFont('Roboto', '', 9.0);
        $lineHeight = 5.0;
        $lines = $this->wrappedCount($pdf, $notice, 172.0);
        $needed = 11.5 + $lines * $lineHeight + 4.9;
        $this->ensureSpace($pdf, $needed + 3.0);
        $x = 14.0;
        $y = $pdf->GetY() + 3.0;
        $pdf->SetFillColor(247, 249, 252);
        if ($pdf instanceof PrismaTfpdfCanvas) {
            $pdf->roundedRect($x, $y, 182, $needed, 2.5, 'F');
        } else {
            $pdf->Rect($x, $y, 182, $needed, 'F');
        }
        $pdf->SetFont('Roboto', 'B', 9.7);
        $pdf->SetTextColor(...self::BLUE);
        $pdf->SetXY($x + 5.0, $y + 4.0);
        $pdf->Cell(172, 5.0, 'EXEMPCIÓ D’IVA', 0, 1, 'L');
        $pdf->SetFont('Roboto', '', 9.0);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->SetXY($x + 5.0, $y + 11.5);
        $pdf->MultiCell(172, $lineHeight, $notice, 0, 'L');
        $pdf->SetY($y + $needed + 3.0);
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
        // Minimal brand signature; fiscal issuer identity remains unchanged
        // in the EMISSOR card and the immutable ALTA snapshot.
        $x = $pdf->GetX();
        $y = $pdf->GetY();
        $pdf->SetAutoPageBreak(false);
        $pdf->SetDrawColor(165, 182, 214);
        $pdf->SetLineWidth(0.24);
        $pdf->Line(14, 280, 196, 280);
        if($this->draft){$pdf->SetFont('Roboto','B',8.5);$pdf->SetTextColor(...self::MUTED);$pdf->SetXY(14,274);$pdf->Cell(182,5,'MOSTRA NO EMESA · DOCUMENT NO FISCAL',0,0,'C');}

        // Two adjacent text runs, with precise glyph widths and no
        // tFPDF Cell() cMargin. The 0.8mm gap is between the actual glyphs,
        // not between invisible boxes. Both runs share one baseline.
        $brandX = 14.0;
        $footerBaseline = 286.5;
        $brandLabel = 'Associació PrisMa';
        $pdf->SetFont('Roboto', 'B', 8.6);
        $pdf->SetTextColor(...self::INK);
        $labelWidth = $pdf->GetStringWidth($brandLabel);
        $pdf->Text($brandX, $footerBaseline, $brandLabel);

        $subtitleX = $brandX + $labelWidth + 0.8;
        $subtitle = '— Formació psicopedagògica';
        $pdf->SetFont('Roboto', '', 8.3);
        $pdf->SetTextColor(...self::MUTED);
        if ($subtitleX + $pdf->GetStringWidth($subtitle) > 131.0) {
            throw SifException::validation('Invoice footer signature would overlap website');
        }
        $pdf->Text($subtitleX, $footerBaseline, $subtitle);

        $pdf->SetXY(134, 283.2);
        $pdf->SetFont('Roboto', 'B', 8.3);
        $pdf->SetTextColor(...self::BLUE);
        $pdf->Cell(35, 4.8, 'www.prisma.cat', 0, 0, 'R');
        $pdf->SetDrawColor(165, 182, 214);
        $pdf->Line(174, 284.0, 174, 287.2);
        $pdf->SetXY(176.5, 283.2);
        $pdf->SetFont('Roboto', '', 8.1);
        $pdf->SetTextColor(...self::MUTED);
        $pdf->Cell(19.5, 4.8, 'Pàg. ' . $pdf->PageNo() . ' de {nb}', 0, 0, 'R');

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
