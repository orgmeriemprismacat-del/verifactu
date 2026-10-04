<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Aeat\{RecordFactory, XmlCodec};
use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Exception\SifException;

/**
 * Production fiscal renderer with no network dependency.
 *
 * QR encoding/decoding is delegated to the audited OS tools qrencode + zbarimg.
 * PDF bytes are generated locally and draw the same verified QR matrix as vector
 * rectangles, so the invoice never depends on an external QR service.
 */
final class NativeFiscalDocumentRenderer implements FiscalDocumentRendererInterface
{
    public function __construct(
        private AeatInvoiceQrUrlBuilder $qrUrl,
        private string $issuerNif,
        private string $issuerName,
        private string $qrencodeBinary = 'qrencode',
        private string $zbarimgBinary = 'zbarimg',
        private float $qrSizeMm = 36.0,
        private float $qrQuietZoneMm = 6.0
    ) {
        $this->issuerNif = strtoupper(trim($this->issuerNif));
        $this->issuerName = trim($this->issuerName);
        $this->qrencodeBinary = trim($this->qrencodeBinary);
        $this->zbarimgBinary = trim($this->zbarimgBinary);

        if ($this->issuerNif === '' || $this->issuerName === '') {
            throw new \RuntimeException('Fiscal document renderer issuer is not configured');
        }
        if ($this->qrSizeMm < 30.0 || $this->qrSizeMm > 40.0) {
            throw new \InvalidArgumentException('VERI*FACTU QR size must be between 30 and 40 mm');
        }
        if ($this->qrQuietZoneMm < 2.0) {
            throw new \InvalidArgumentException(
                'VERI*FACTU QR quiet zone must be at least 2 mm'
            );
        }
    }

    /**
     * Fail before claiming document jobs when the native QR toolchain is not
     * capable of generating and decoding exactly the AEAT URL we supplied.
     */
    public function assertRuntimeReady(): void
    {
        $probe = $this->qrUrl->build(
            '89890001K',
            'SIF-RUNTIME-PROBE',
            '2024-01-01',
            '1.23'
        );

        $matrix = $this->qrMatrix($probe['url']);
        $png = $this->png($this->withQuietZone($matrix), 4);
        $this->assertDecodesTo($png, $probe['url']);
    }

    public function render(array $snapshot, array $job): array
    {
        $type = strtoupper(trim((string) ($job['DOCUMENT_TYPE'] ?? '')));
        $payload = $snapshot['payload'] ?? null;
        $invoice = $snapshot['invoice'] ?? null;
        if (!is_array($payload) || !is_array($invoice)) {
            throw SifException::conflict('Fiscal renderer requires an immutable invoice snapshot');
        }

        $aeat = $payload['aeat'] ?? null;
        if (!is_array($aeat)) {
            throw SifException::conflict(
                'Fiscal PDF/QR/XML cannot be generated before the official AEAT snapshot exists'
            );
        }

        if ($type === 'XML') {
            return [
                'contents' => (new XmlCodec())->request($aeat),
                'extension' => 'xml',
            ];
        }

        $identity = (new RecordFactory())->identity($aeat);
        $qr = $this->qrUrl->build(
            $identity['IDEmisorFactura'],
            $identity['NumSerieFactura'],
            $identity['FechaExpedicionFactura'],
            (string) ($payload['totals']['total'] ?? '')
        );

        $matrix = $this->qrMatrix($qr['url']);
        $png = $this->png($this->withQuietZone($matrix), 8);
        $this->assertDecodesTo($png, $qr['url']);

        if ($type === 'QR') {
            return ['contents' => $png, 'extension' => 'png'];
        }

        if ($type !== 'PDF') {
            throw SifException::validation('Unsupported fiscal document type');
        }

        return [
            'contents' => $this->pdf($snapshot, $qr, $matrix),
            'extension' => 'pdf',
        ];
    }

    /** @return list<list<bool>> */
    private function qrMatrix(string $url): array
    {
        $result = $this->run([
            $this->qrencodeBinary,
            '-t', 'XPM',
            '-l', 'M',
            '-m', '0',
            '-o', '-',
            $url,
        ]);

        if ($result['exit'] !== 0 || trim($result['stdout']) === '') {
            throw new \RuntimeException('qrencode failed to generate the VERI*FACTU QR');
        }

        preg_match_all('/"([^"]*)"/', $result['stdout'], $matches);
        $entries = $matches[1] ?? [];
        if (count($entries) < 4 || preg_match('/^(\d+)\s+(\d+)\s+(\d+)\s+(\d+)$/', $entries[0], $dim) !== 1) {
            throw new \RuntimeException('qrencode returned an invalid XPM matrix');
        }

        $width = (int) $dim[1];
        $height = (int) $dim[2];
        $colors = (int) $dim[3];
        $charsPerPixel = (int) $dim[4];
        if ($width < 21 || $width !== $height || $charsPerPixel !== 1 || $colors < 2) {
            throw new \RuntimeException('qrencode returned an unsupported XPM matrix');
        }

        $black = null;
        for ($i = 0; $i < $colors; $i++) {
            $definition = $entries[1 + $i] ?? '';
            if (preg_match('/^(.).*c\s+#?000000$/i', $definition, $m) === 1) {
                $black = $m[1];
                break;
            }
        }
        if ($black === null) {
            throw new \RuntimeException('qrencode XPM has no black color definition');
        }

        $rows = array_slice($entries, 1 + $colors, $height);
        if (count($rows) !== $height) {
            throw new \RuntimeException('qrencode XPM row count mismatch');
        }

        $matrix = [];
        foreach ($rows as $row) {
            if (strlen($row) !== $width) {
                throw new \RuntimeException('qrencode XPM row width mismatch');
            }
            $matrix[] = array_map(
                static fn (string $pixel): bool => $pixel === $black,
                str_split($row)
            );
        }

        return $matrix;
    }

    /**
     * Add a standards-safe white border to the raster asset.
     *
     * qrencode is asked for the raw symbol (margin 0) so the configured
     * 30-40 mm physical size refers to the QR itself.  The surrounding
     * white area is then calculated independently, enforcing both the
     * four-module QR quiet zone and the AEAT physical minimum.
     *
     * @return list<list<bool>>
     */
    private function withQuietZone(array $matrix): array
    {
        $modules = count($matrix);
        if ($modules < 21) {
            throw new \RuntimeException('Invalid VERI*FACTU QR matrix size');
        }

        $quietModules = max(
            4,
            (int) ceil(($this->qrQuietZoneMm / $this->qrSizeMm) * $modules)
        );
        $width = $modules + (2 * $quietModules);
        $white = array_fill(0, $width, false);
        $result = [];

        for ($i = 0; $i < $quietModules; $i++) {
            $result[] = $white;
        }

        foreach ($matrix as $row) {
            if (count($row) !== $modules) {
                throw new \RuntimeException('Invalid VERI*FACTU QR matrix geometry');
            }

            $result[] = array_merge(
                array_fill(0, $quietModules, false),
                $row,
                array_fill(0, $quietModules, false)
            );
        }

        for ($i = 0; $i < $quietModules; $i++) {
            $result[] = $white;
        }

        return $result;
    }

    private function png(array $matrix, int $scale): string
    {
        $modules = count($matrix);
        if ($modules < 1 || $scale < 1) {
            throw new \InvalidArgumentException('Invalid QR raster geometry');
        }
        $width = $modules * $scale;
        $raw = '';

        foreach ($matrix as $row) {
            for ($sy = 0; $sy < $scale; $sy++) {
                $raw .= "\x00";
                foreach ($row as $black) {
                    $raw .= str_repeat($black ? "\x00" : "\xFF", $scale);
                }
            }
        }

        $signature = "\x89PNG\r\n\x1a\n";
        $ihdr = pack('NNCCCCC', $width, $width, 8, 0, 0, 0, 0);

        return $signature
            . $this->pngChunk('IHDR', $ihdr)
            . $this->pngChunk('IDAT', gzcompress($raw, 9))
            . $this->pngChunk('IEND', '');
    }

    private function pngChunk(string $type, string $data): string
    {
        $crc = crc32($type . $data);
        if ($crc < 0) {
            $crc += 4294967296;
        }

        return pack('N', strlen($data))
            . $type
            . $data
            . pack('N', $crc);
    }

    private function assertDecodesTo(string $png, string $expected): void
    {
        $file = tempnam(sys_get_temp_dir(), 'sif-qr-');
        if ($file === false) {
            throw new \RuntimeException('Could not create temporary QR verification file');
        }

        try {
            if (file_put_contents($file, $png, LOCK_EX) !== strlen($png)) {
                throw new \RuntimeException('Could not persist temporary QR verification bytes');
            }

            $result = $this->run([$this->zbarimgBinary, '--quiet', '--raw', $file]);
            $decoded = rtrim($result['stdout'], "\r\n");
            if ($result['exit'] !== 0 || !hash_equals($expected, $decoded)) {
                throw new \RuntimeException('Generated VERI*FACTU QR failed decode verification');
            }
        } finally {
            @unlink($file);
        }
    }

    private function pdf(array $snapshot, array $qr, array $matrix): string
    {
        $payload = $snapshot['payload'];
        $invoice = $snapshot['invoice'];
        $billing = $payload['billing'] ?? [];
        $totals = $payload['totals'] ?? [];
        $lines = $payload['lines'] ?? [];

        $pageWidth = 595.28;
        $pageHeight = 841.89;
        $qrPoints = $this->qrSizeMm * 72.0 / 25.4;
        $quietPoints = $this->qrQuietZoneMm * 72.0 / 25.4;
        $qrX = 42.0;
        $qrY = 676.0;
        $qrTop = $qrY + $qrPoints;
        $labelY = $qrTop + $quietPoints + 8.0;
        $legendY = $qrY - $quietPoints - 12.0;
        $module = $qrPoints / count($matrix);

        $commands = [];
        $commands[] = '0 g';
        $commands[] = 'BT /F1 10 Tf 42 ' . $this->number($labelY)
            . ' Td (' . $this->pdfText((string) $qr['label']) . ') Tj ET';

        foreach ($matrix as $rowIndex => $row) {
            foreach ($row as $colIndex => $black) {
                if (!$black) {
                    continue;
                }
                $x = $qrX + ($colIndex * $module);
                $y = $qrY + ((count($matrix) - 1 - $rowIndex) * $module);
                $commands[] = $this->number($x) . ' ' . $this->number($y) . ' '
                    . $this->number($module + 0.02) . ' ' . $this->number($module + 0.02) . ' re f';
            }
        }

        $commands[] = 'BT /F1 10 Tf 42 ' . $this->number($legendY)
            . ' Td (' . $this->pdfText((string) $qr['verifactu_legend']) . ') Tj ET';

        $x = 210.0;
        $y = 785.0;
        $text = [
            $this->issuerName . ' · ' . $this->issuerNif,
            'Factura ' . (string) $invoice['num_visible'],
            'Data: ' . substr((string) $invoice['issued_at'], 0, 10),
            'Destinatari: ' . (string) ($billing['name'] ?? ''),
            'NIF/CIF: ' . (string) ($billing['nif'] ?? ''),
        ];
        foreach ($text as $line) {
            $commands[] = 'BT /F1 10 Tf ' . $this->number($x) . ' ' . $this->number($y)
                . ' Td (' . $this->pdfText($line) . ') Tj ET';
            $y -= 16;
        }

        $y = 625.0;
        $commands[] = 'BT /F1 9 Tf 42 ' . $this->number($y) . ' Td (Concepte) Tj ET';
        $commands[] = 'BT /F1 9 Tf 430 ' . $this->number($y) . ' Td (Total) Tj ET';
        $y -= 18;

        foreach ($lines as $line) {
            if ($y < 90) {
                throw SifException::validation(
                    'Invoice requires a multi-page PDF renderer before it can be published'
                );
            }
            $concept = mb_substr(trim((string) ($line['concept'] ?? '')), 0, 70, 'UTF-8');
            $amount = (string) ($line['total'] ?? '');
            $commands[] = 'BT /F1 9 Tf 42 ' . $this->number($y)
                . ' Td (' . $this->pdfText($concept) . ') Tj ET';
            $commands[] = 'BT /F1 9 Tf 430 ' . $this->number($y)
                . ' Td (' . $this->pdfText($amount . ' EUR') . ') Tj ET';
            $y -= 15;
        }

        $y -= 10;
        $commands[] = 'BT /F1 11 Tf 360 ' . $this->number($y)
            . ' Td (TOTAL: ' . $this->pdfText((string) ($totals['total'] ?? '') . ' EUR') . ') Tj ET';

        $stream = implode("\n", $commands) . "\n";

        return $this->assemblePdf($pageWidth, $pageHeight, $stream);
    }

    private function assemblePdf(float $width, float $height, string $stream): string
    {
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
        $objects[3] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '
            . $this->number($width) . ' ' . $this->number($height)
            . '] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[5] = '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "endstream";

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($objects as $id => $_) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$id]) . "\n";
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n" . $xref . "\n%%EOF\n";

        return $pdf;
    }

    private function pdfText(string $value): string
    {
        $encoded = function_exists('iconv')
            ? @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value)
            : $value;
        if (!is_string($encoded)) {
            $encoded = $value;
        }

        return str_replace(
            ['\\', '(', ')', "\r", "\n"],
            ['\\\\', '\\(', '\\)', ' ', ' '],
            $encoded
        );
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    /** @return array{exit:int,stdout:string,stderr:string} */
    private function run(array $command): array
    {
        if (!function_exists('proc_open')) {
            throw new \RuntimeException('Fiscal document rendering requires proc_open');
        }

        $pipes = [];
        $process = proc_open(
            $command,
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            null,
            null,
            ['bypass_shell' => true]
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('Could not start fiscal document tool');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        return [
            'exit' => (int) $exit,
            'stdout' => is_string($stdout) ? $stdout : '',
            'stderr' => is_string($stderr) ? $stderr : '',
        ];
    }
}
