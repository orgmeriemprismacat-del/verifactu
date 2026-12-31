<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Exception\SifException;

final class TfpdfPdfEngine implements PdfEngineInterface
{
    public function __construct(
        private string $libraryPath,
        private string $fontDirectory
    ) {
        $this->libraryPath = trim($this->libraryPath);
        $this->fontDirectory = rtrim(trim($this->fontDirectory), DIRECTORY_SEPARATOR);

        $ttfonts = $this->fontDirectory . DIRECTORY_SEPARATOR . 'ttfonts.php';
        $regular = $this->fontDirectory . DIRECTORY_SEPARATOR . 'DejaVuSans.ttf';
        $bold = $this->fontDirectory . DIRECTORY_SEPARATOR . 'DejaVuSans-Bold.ttf';

        foreach ([$this->libraryPath, $ttfonts, $regular, $bold] as $path) {
            if ($path === '' || !is_file($path) || !is_readable($path)) {
                throw new \RuntimeException('Bundled tFPDF runtime is incomplete');
            }
        }

        if (!class_exists('DOMDocument')) {
            throw new \RuntimeException('PHP DOM extension is required for bundled PDF generation');
        }
        if (!function_exists('mb_strlen') || !function_exists('mb_substr')) {
            throw new \RuntimeException('PHP mbstring extension is required for bundled PDF generation');
        }
        if (!function_exists('gzcompress')) {
            throw new \RuntimeException('PHP zlib support is required for bundled PDF generation');
        }

        require_once $ttfonts;
        require_once $this->libraryPath;

        if (!class_exists('tFPDF') || !class_exists('TTFontFile')) {
            throw new \RuntimeException('Bundled tFPDF classes are not available');
        }
    }

    public function renderHtml(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            throw SifException::validation('PDF HTML cannot be empty');
        }

        $dom = $this->parseHtml($html);
        $xpath = new \DOMXPath($dom);

        $pdf = new PrismaTfpdfCanvas('P', 'mm', 'A4');
        $pdf->SetMargins(14, 14, 14);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();
        $pdf->AddFont('DejaVu', '', 'DejaVuSans.ttf', true);
        $pdf->AddFont('DejaVu', 'B', 'DejaVuSans-Bold.ttf', true);
        $pdf->SetTextColor(17, 17, 17);

        // The existing lightweight renderer ignores CSS. The frozen fiscal
        // invoice now has a dedicated print-native layout; legacy probes and
        // historical HTML without its explicit marker keep the old fallback.
        $body = $xpath->query('//body')->item(0);
        if ($body instanceof \DOMElement
            && $body->getAttribute('data-prisma-fiscal') === 'v2') {
            $this->registerPrivateRobotoFonts($pdf);
            (new PrismaBrandedTfpdfInvoiceLayout())->render($pdf, $xpath, $html);
            $bytes = $pdf->Output('S');
            if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-')
                || preg_match('/%%EOF[ \t\r\n]*\z/', $bytes) !== 1) {
                throw SifException::conflict('Branded tFPDF engine did not produce a valid PDF');
            }
            return $bytes;
        }

        $rendered = false;

        $heading = $this->firstNodeText($xpath, '//h1');
        if ($heading !== '') {
            $pdf->SetFont('DejaVu', 'B', 17);
            $pdf->MultiCell(0, 7, $heading);
            $pdf->Ln(3);
            $rendered = true;
        }

        $meta = $this->firstNodeTextWithBreaks($xpath, "//*[contains(concat(' ', normalize-space(@class), ' '), ' meta ')]");
        if ($meta !== '') {
            $pdf->SetFont('DejaVu', '', 10);
            foreach (preg_split('/\R/u', $meta) ?: [] as $line) {
                $line = trim($line);
                if ($line === '') {
                    $pdf->Ln(2);
                    continue;
                }
                $pdf->MultiCell(0, 5.2, $line);
            }
            $pdf->Ln(2);
            $rendered = true;
        }

        $rows = $this->tableRows($xpath);
        if ($rows !== []) {
            $pdf->SetFont('DejaVu', 'B', 9.5);
            $pdf->Cell(0, 6, 'Detall de la factura', 0, 1);
            $pdf->SetDrawColor(215, 215, 215);

            foreach ($rows as $row) {
                $concept = $row[0] ?? '';
                $quantity = $row[1] ?? '';
                $unitPrice = $row[2] ?? '';
                $total = $row[3] ?? '';

                $pdf->SetFont('DejaVu', '', 9.5);
                if ($concept !== '') {
                    $pdf->MultiCell(0, 5, $concept);
                }

                $detail = trim(
                    'Quantitat: ' . $quantity
                    . '   ·   Preu unitari: ' . $unitPrice
                    . '   ·   Total: ' . $total
                );
                $pdf->SetFont('DejaVu', '', 8.5);
                $pdf->MultiCell(0, 4.5, $detail);
                $y = $pdf->GetY();
                $pdf->Line(14, $y + 1, 196, $y + 1);
                $pdf->Ln(3);
            }
            $rendered = true;
        }

        $totalText = $this->firstMatchingStrong($xpath, 'Total factura:');
        if ($totalText !== '') {
            $pdf->SetFont('DejaVu', 'B', 13);
            $pdf->Cell(0, 8, $totalText, 0, 1, 'R');
            $pdf->Ln(2);
            $rendered = true;
        }

        $qrDataUri = $this->firstImageDataUri($xpath);
        if ($qrDataUri !== '') {
            $this->renderQrBlock($pdf, $xpath, $html, $qrDataUri);
            $rendered = true;
        }

        if (!$rendered) {
            $body = $this->firstNodeTextWithBreaks($xpath, '//body');
            if ($body === '') {
                $body = trim(strip_tags($html));
            }
            if ($body === '') {
                throw SifException::validation('PDF HTML does not contain renderable content');
            }

            $pdf->SetFont('DejaVu', '', 10);
            $pdf->MultiCell(0, 5.2, $body);
        }

        $bytes = $pdf->Output('S');
        if (!is_string($bytes) || !str_starts_with($bytes, '%PDF-') || !str_contains($bytes, '%%EOF')) {
            throw SifException::conflict('Bundled tFPDF engine did not produce a valid PDF');
        }

        return $bytes;
    }

    /**
     * tFPDF Unicode AddFont() requires TrueType files, not WOFF/WOFF2 or CSS
     * @font-face. These are private deployment assets, never fetched from a
     * URL and never silently replaced with DejaVu in a PrisMa fiscal PDF.
     *
     * Expected PAY deployment:
     *   htdocs/private/assets/fonts/Roboto-Regular.ttf
     *   htdocs/private/assets/fonts/Roboto-Bold.ttf
     */
    public function assertFiscalRuntimeReady(): void
    {
        if (!class_exists(PrismaTfpdfCanvas::class) || !class_exists(PrismaBrandedTfpdfInvoiceLayout::class)) {
            throw SifException::unavailable('Branded PDF layout runtime is not deployed');
        }
        self::privateRobotoDirectory(dirname(__DIR__, 2));
        PrismaBrandedTfpdfInvoiceLayout::assertBrandLogoReady(dirname(__DIR__, 2));
    }

    private static function privateRobotoDirectory(string $applicationRoot): string
    {
        $private = $applicationRoot . '/private';
        $assets = $private . '/assets';
        $directory = $assets . '/fonts';
        if (!is_dir($private) || is_link($private)
            || !is_dir($assets) || is_link($assets)
            || !is_dir($directory) || is_link($directory)
            || realpath($directory) !== $directory) {
            throw SifException::unavailable('Private Roboto font directory is not ready');
        }
        foreach (['Roboto-Regular.ttf', 'Roboto-Bold.ttf'] as $font) {
            $file = $directory . '/' . $font;
            if (!is_file($file) || !is_readable($file) || is_link($file)
                || filesize($file) === false || filesize($file) > 4000000
                || filesize($file) < 10000
                || realpath($file) !== $file) {
                throw SifException::unavailable('Roboto Regular/Bold TTF not deployed for fiscal PDF');
            }
            $handle = @fopen($file, 'rb');
            if ($handle === false) {
                throw SifException::unavailable('Roboto TTF cannot be opened');
            }
            try {
                $signature = fread($handle, 4);
            } finally {
                fclose($handle);
            }
            if ($signature !== "\x00\x01\x00\x00" && $signature !== 'true') {
                // OpenType/CFF/WOFF2 cannot be parsed by bundled tFPDF.
                throw SifException::unavailable('Roboto TTF has an unsupported font format');
            }
        }
        // Bundled tFPDF checks _SYSTEM_TTFONTS before the normal unifont
        // directory. This is an absolute private directory, never webroot.
        $prefix = $directory . '/';
        if (defined('_SYSTEM_TTFONTS')) {
            if (constant('_SYSTEM_TTFONTS') !== $prefix) {
                throw SifException::conflict('Private font directory conflicts with PDF runtime');
            }
        }
        return $prefix;
    }

    private function registerPrivateRobotoFonts(\tFPDF $pdf): void
    {
        $prefix = self::privateRobotoDirectory(dirname(__DIR__, 2));
        if (!defined('_SYSTEM_TTFONTS')) {
            define('_SYSTEM_TTFONTS', $prefix);
        }
        $pdf->AddFont('Roboto', '', 'Roboto-Regular.ttf', true);
        $pdf->AddFont('Roboto', 'B', 'Roboto-Bold.ttf', true);
    }

    private function parseHtml(string $html): \DOMDocument
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $dom->loadHTML(
                '<?xml encoding="UTF-8">' . $html,
                LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($loaded !== true) {
            throw SifException::validation('PDF HTML could not be parsed');
        }

        return $dom;
    }

    private function firstNodeText(\DOMXPath $xpath, string $query): string
    {
        $nodes = $xpath->query($query);
        if (!$nodes instanceof \DOMNodeList || $nodes->length < 1) {
            return '';
        }

        return $this->cleanText((string) $nodes->item(0)?->textContent);
    }

    private function firstNodeTextWithBreaks(\DOMXPath $xpath, string $query): string
    {
        $nodes = $xpath->query($query);
        if (!$nodes instanceof \DOMNodeList || $nodes->length < 1) {
            return '';
        }

        $node = $nodes->item(0);
        if (!$node instanceof \DOMNode) {
            return '';
        }

        return $this->cleanMultilineText($this->nodeTextWithBreaks($node));
    }

    private function nodeTextWithBreaks(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            return $node->wholeText;
        }

        if ($node instanceof \DOMElement && strtolower($node->tagName) === 'br') {
            return "\n";
        }

        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= $this->nodeTextWithBreaks($child);
        }

        return $text;
    }

    /**
     * @return list<array{0:string,1:string,2:string,3:string}>
     */
    private function tableRows(\DOMXPath $xpath): array
    {
        $rows = [];
        $nodes = $xpath->query('//table//tbody/tr');
        if (!$nodes instanceof \DOMNodeList || $nodes->length === 0) {
            $nodes = $xpath->query('//table//tr[td]');
        }
        if (!$nodes instanceof \DOMNodeList) {
            return [];
        }

        foreach ($nodes as $rowNode) {
            if (!$rowNode instanceof \DOMElement) {
                continue;
            }

            $cells = [];
            foreach ($rowNode->childNodes as $cell) {
                if ($cell instanceof \DOMElement && strtolower($cell->tagName) === 'td') {
                    $cells[] = $this->cleanText((string) $cell->textContent);
                }
            }

            if ($cells === []) {
                continue;
            }

            $rows[] = [
                $cells[0] ?? '',
                $cells[1] ?? '',
                $cells[2] ?? '',
                $cells[3] ?? '',
            ];
        }

        return $rows;
    }

    private function firstMatchingStrong(\DOMXPath $xpath, string $needle): string
    {
        $nodes = $xpath->query('//strong');
        if (!$nodes instanceof \DOMNodeList) {
            return '';
        }

        foreach ($nodes as $node) {
            $text = $this->cleanText((string) $node->textContent);
            if ($text !== '' && str_contains($text, $needle)) {
                return $text;
            }
        }

        return '';
    }

    private function firstImageDataUri(\DOMXPath $xpath): string
    {
        $nodes = $xpath->query("//img[starts-with(@src, 'data:image/png;base64,')]");
        if (!$nodes instanceof \DOMNodeList || $nodes->length < 1) {
            return '';
        }

        $node = $nodes->item(0);
        return $node instanceof \DOMElement ? trim($node->getAttribute('src')) : '';
    }

    private function renderQrBlock(
        \tFPDF $pdf,
        \DOMXPath $xpath,
        string $html,
        string $dataUri
    ): void {
        $sizeMm = $this->qrSizeMm($html);

        if ($pdf->GetY() + $sizeMm + 22 > 282) {
            $pdf->AddPage();
        }

        $label = $this->firstNodeText(
            $xpath,
            "//*[contains(concat(' ', normalize-space(@class), ' '), ' qr-label ')]"
        );
        if ($label === '') {
            $label = 'QR tributario:';
        }

        $legend = $this->firstNodeText(
            $xpath,
            "//*[contains(concat(' ', normalize-space(@class), ' '), ' vf ')]"
        );
        if ($legend === '') {
            $legend = 'VERI*FACTU';
        }

        $comma = strpos($dataUri, ',');
        if ($comma === false) {
            throw SifException::validation('QR PNG data URI is malformed');
        }

        $png = base64_decode(substr($dataUri, $comma + 1), true);
        if (!is_string($png) || !str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
            throw SifException::validation('QR PNG data URI does not contain valid PNG bytes');
        }

        $temp = tempnam(sys_get_temp_dir(), 'sif-qr-pdf-');
        if ($temp === false) {
            throw new \RuntimeException('Could not allocate temporary QR file for PDF');
        }

        try {
            $written = file_put_contents($temp, $png, LOCK_EX);
            if ($written !== strlen($png)) {
                throw new \RuntimeException('Could not persist temporary QR PNG for PDF');
            }

            $pdf->SetFont('DejaVu', 'B', 10);
            $pdf->Cell(0, 6, $label, 0, 1);

            $x = 14.0;
            $y = $pdf->GetY() + 1.0;
            $pdf->Image($temp, $x, $y, $sizeMm, $sizeMm, 'PNG');
            $pdf->SetY($y + $sizeMm + 2.0);
            $pdf->SetFont('DejaVu', 'B', 11);
            $pdf->Cell(0, 6, $legend, 0, 1);
        } finally {
            @unlink($temp);
        }
    }

    private function qrSizeMm(string $html): float
    {
        $patterns = [
            '/\.qr\s+img\s*\{[^}]*width\s*:\s*([0-9]+(?:\.[0-9]+)?)mm/iu',
            '/\.qr\s*\{[^}]*width\s*:\s*([0-9]+(?:\.[0-9]+)?)mm/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $html, $matches) === 1) {
                $size = (float) $matches[1];
                if ($size < 30 || $size > 40) {
                    throw SifException::validation('VERI*FACTU QR size must be between 30 and 40 mm');
                }

                return $size;
            }
        }

        return 35.0;
    }

    private function cleanText(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/[\x{00A0}\s]+/u', ' ', $value);

        return is_string($value) ? trim($value) : '';
    }

    private function cleanMultilineText(string $value): string
    {
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = preg_split('/\R/u', $value) ?: [];
        $clean = [];

        foreach ($lines as $line) {
            $line = preg_replace('/[\x{00A0}\t ]+/u', ' ', $line);
            $line = is_string($line) ? trim($line) : '';
            $clean[] = $line;
        }

        return trim(implode("\n", $clean));
    }
}
