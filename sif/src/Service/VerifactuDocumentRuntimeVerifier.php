<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\DocumentStorageWriterInterface;
use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Contract\PdfQrReadbackVerifierInterface;
use Prisma\Sif\Contract\QrCodePayloadDecoderInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;

final class VerifactuDocumentRuntimeVerifier
{
    public function __construct(
        private AeatInvoiceQrUrlBuilder $urlBuilder,
        private QrCodePngEncoderInterface $encoder,
        private ?QrCodePayloadDecoderInterface $decoder,
        private PdfEngineInterface $pdfEngine,
        private DocumentStorageWriterInterface $writer,
        private PrivateDocumentStore $store,
        private string $issuerNif,
        private int $qrSizeMm,
        private string $storageRoot,
        private string $publicRoot,
        private ?PdfQrReadbackVerifierInterface $pdfReadback = null
    ) {
    }

    public function verify(bool $includeBrowserArtifact = false): array
    {
        $startedAt = gmdate('c');
        $this->assertStorageIsPrivate();

        if ($this->qrSizeMm < 30 || $this->qrSizeMm > 40) {
            throw SifException::validation('VERI*FACTU QR size must be between 30 and 40 mm');
        }

        $qr = $this->urlBuilder->build(
            trim($this->issuerNif),
            'TEST-UTF8-À-001',
            gmdate('Y-m-d'),
            '120.00'
        );

        $url = (string) ($qr['url'] ?? '');
        if (
            $url === ''
            || !str_starts_with($url, 'https://')
            || !str_contains($url, 'numserie=TEST-UTF8-%C3%80-001')
        ) {
            throw SifException::conflict('VERI*FACTU QR URL is not HTTPS UTF-8/RFC3986 encoded');
        }

        if (strtoupper((string) ($qr['error_correction'] ?? '')) !== 'M') {
            throw SifException::conflict('VERI*FACTU QR error-correction level is not M');
        }

        if ($this->decoder === null) {
            throw SifException::conflict('Independent QR decoder unavailable: verification cannot PASS');
        }
        $png = $this->encoder->encode($url, 'M');
        $decoded = $this->decoder->decode($png);
        $decodedUrlMatches = $decoded !== '' && hash_equals($url, $decoded);
        if (!$decodedUrlMatches) {
            throw SifException::conflict('QR round-trip decoded payload differs from source URL');
        }

        $html = '<!doctype html><html><head><meta charset="UTF-8"><style>'
            . '.qr{width:' . $this->qrSizeMm . 'mm;height:' . $this->qrSizeMm . 'mm}'
            . '</style></head><body>'
            . '<strong>QR tributario:</strong><br>'
            . '<img class="qr" src="data:image/png;base64,' . base64_encode($png) . '"><br>'
            . '<strong>VERI*FACTU</strong></body></html>';

        $pdf = $this->pdfEngine->renderHtml($html);
        if (!str_starts_with($pdf, '%PDF-')) {
            throw SifException::conflict('Document runtime did not produce a PDF');
        }

        if ($this->pdfReadback === null) {
            throw SifException::conflict('Final PDF QR optical reader unavailable: verification cannot PASS');
        }
        $readback = $this->pdfReadback->verify($pdf, $url, $this->qrSizeMm);
        if (($readback['ok'] ?? null) !== true
            || ($readback['decoded_url_matches'] ?? null) !== true
            || ($readback['payload_hash'] ?? null) !== hash('sha256', $url)
            || ($readback['pdf_hash'] ?? null) !== hash('sha256', $pdf)) {
            throw SifException::conflict('Final PDF QR independent readback evidence is incomplete');
        }

        $storage = $this->verifyStorageRoundTrip();
        if (($storage['probe_removed'] ?? false) !== true) {
            throw SifException::conflict('Runtime storage probe could not be removed');
        }

        $result = [
            'ok' => true,
            'started_at_utc' => $startedAt,
            'finished_at_utc' => gmdate('c'),
            'runtime' => [
                'php_version' => PHP_VERSION,
                'sapi' => PHP_SAPI,
                'pdf_engine' => get_class($this->pdfEngine),
                'server_qr_decoder_available' => $this->decoder !== null,
            ],
            'checks' => [
                'qr_url_https' => true,
                'qr_url_utf8_rfc3986' => true,
                'qr_error_correction_m' => true,
                'qr_size_30_40_mm' => true,
                'qr_decode_round_trip' => true,
                'qr_pdf_final_readback' => true,
                'pdf_generated' => true,
                'storage_outside_public_root' => true,
                'storage_write_read_hash_match' => true,
                'storage_probe_removed' => $storage['probe_removed'],
            ],
            'qr' => [
                'error_correction' => 'M',
                'size_mm' => $this->qrSizeMm,
                'payload_hash' => hash('sha256', $url),
                'png_hash' => hash('sha256', $png),
                'png_size' => strlen($png),
                'decoded_url_matches' => $decodedUrlMatches,
            ],
            'pdf' => [
                'hash' => hash('sha256', $pdf),
                'size' => strlen($pdf),
                'readback' => $readback,
                'label' => 'QR tributario:',
                'legend' => 'VERI*FACTU',
            ],
            'storage' => $storage,
        ];

        return $result;
    }

    private function assertStorageIsPrivate(): void
    {
        $storage = realpath(trim($this->storageRoot));
        $public = realpath(trim($this->publicRoot));

        if ($storage === false || !is_dir($storage) || !is_writable($storage)) {
            throw new \RuntimeException('Private document root is not configured or writable');
        }

        if ($public === false || !is_dir($public)) {
            throw new \RuntimeException('SIF public root could not be resolved');
        }

        $storage = rtrim($storage, DIRECTORY_SEPARATOR);
        $public = rtrim($public, DIRECTORY_SEPARATOR);
        $publicPrefix = $public . DIRECTORY_SEPARATOR;

        if ($storage === $public || str_starts_with($storage, $publicPrefix)) {
            throw SifException::conflict('Private document root must be outside the HTTP document root. For flat PAY FTP deployments, create private/documents next to public/ and set SIF_DOCUMENT_ROOT="private/documents".');
        }
    }

    private function verifyStorageRoundTrip(): array
    {
        $root = realpath(trim($this->storageRoot));
        if ($root === false) {
            throw new \RuntimeException('Private document root could not be resolved');
        }

        $nonce = bin2hex(random_bytes(12));
        $storageKey = 'runtime-checks/probe-' . $nonce . '.txt';
        $probe = "VERIFACTU_RUNTIME_PROBE\\n" . $nonce;
        $target = rtrim($root, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $storageKey);

        $written = null;
        $bytes = null;
        $readHash = null;
        $probeRemoved = false;

        try {
            $written = $this->writer->writeVerified($storageKey, $probe);
            $bytes = $this->store->readVerified(
                (string) ($written['storage_key'] ?? ''),
                (string) ($written['hash'] ?? '')
            );

            $readHash = hash('sha256', $bytes);
            $writerHash = (string) ($written['hash'] ?? '');
            if (
                !hash_equals(hash('sha256', $probe), $readHash)
                || $writerHash === ''
                || !hash_equals($writerHash, $readHash)
            ) {
                throw SifException::conflict('Private storage read-back hash differs from source bytes');
            }
        } finally {
            if (is_file($target)) {
                $probeRemoved = @unlink($target);
            } else {
                $probeRemoved = true;
            }

            $directory = dirname($target);
            if (is_dir($directory)) {
                @rmdir($directory);
            }
        }

        return [
            'hash' => (string) $readHash,
            'size' => strlen((string) $bytes),
            'writer_reported_hash' => (string) ($written['hash'] ?? ''),
            'reused' => (bool) ($written['reused'] ?? false),
            'probe_removed' => $probeRemoved,
        ];
    }
}
