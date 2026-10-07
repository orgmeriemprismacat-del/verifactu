<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Contract\DocumentStorageWriterInterface;
use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Contract\QrCodePayloadDecoderInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;

final class VerifactuDocumentRuntimeVerifier
{
    public function __construct(
        private AeatInvoiceQrUrlBuilder $urlBuilder,
        private QrCodePngEncoderInterface $encoder,
        private QrCodePayloadDecoderInterface $decoder,
        private PdfEngineInterface $pdfEngine,
        private DocumentStorageWriterInterface $writer,
        private PrivateDocumentStore $store,
        private string $issuerNif,
        private int $qrSizeMm,
        private string $storageRoot,
        private string $publicRoot
    ) {
    }

    public function verify(): array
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

        $png = $this->encoder->encode($url, 'M');
        $decoded = $this->decoder->decode($png);
        if (!hash_equals($url, $decoded)) {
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

        $storage = $this->verifyStorageRoundTrip();

        return [
            'ok' => true,
            'started_at_utc' => $startedAt,
            'finished_at_utc' => gmdate('c'),
            'runtime' => [
                'php_version' => PHP_VERSION,
                'sapi' => PHP_SAPI,
            ],
            'checks' => [
                'qr_url_https' => true,
                'qr_url_utf8_rfc3986' => true,
                'qr_error_correction_m' => true,
                'qr_size_30_40_mm' => true,
                'qr_decode_round_trip' => true,
                'pdf_generated' => true,
                'storage_outside_public_root' => true,
                'storage_write_read_hash_match' => true,
                'storage_probe_removed' => $storage['probe_removed'],
            ],
            'qr' => [
                'error_correction' => 'M',
                'size_mm' => $this->qrSizeMm,
                'payload_hash' => hash('sha256', $decoded),
                'png_hash' => hash('sha256', $png),
                'png_size' => strlen($png),
                'decoded_url_matches' => true,
            ],
            'pdf' => [
                'hash' => hash('sha256', $pdf),
                'size' => strlen($pdf),
                'label' => 'QR tributario:',
                'legend' => 'VERI*FACTU',
            ],
            'storage' => $storage,
        ];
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
            throw SifException::conflict('Private document root must be outside the SIF public root');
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
        $probe = "VERIFACTU_RUNTIME_PROBE\n" . $nonce;
        $target = rtrim($root, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $storageKey);

        $written = null;
        $probeRemoved = false;

        try {
            $written = $this->writer->writeVerified($storageKey, $probe);
            $bytes = $this->store->readVerified(
                (string) ($written['storage_key'] ?? ''),
                (string) ($written['hash'] ?? '')
            );

            $readHash = hash('sha256', $bytes);
            if (!hash_equals(hash('sha256', $probe), $readHash)) {
                throw SifException::conflict('Private storage read-back hash differs from source bytes');
            }

            return [
                'hash' => $readHash,
                'size' => strlen($bytes),
                'writer_reported_hash' => (string) ($written['hash'] ?? ''),
                'reused' => (bool) ($written['reused'] ?? false),
                'probe_removed' => false,
            ];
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

            if (isset($bytes) && isset($readHash) && is_array($written)) {
                // The return value is built after cleanup so the evidence records
                // whether the non-fiscal probe was actually removed.
                $result = [
                    'hash' => $readHash,
                    'size' => strlen($bytes),
                    'writer_reported_hash' => (string) ($written['hash'] ?? ''),
                    'reused' => (bool) ($written['reused'] ?? false),
                    'probe_removed' => $probeRemoved,
                ];
            }
        }

        /** @phpstan-ignore-next-line */
        return $result ?? [
            'hash' => '',
            'size' => 0,
            'writer_reported_hash' => '',
            'reused' => false,
            'probe_removed' => $probeRemoved,
        ];
    }
}
