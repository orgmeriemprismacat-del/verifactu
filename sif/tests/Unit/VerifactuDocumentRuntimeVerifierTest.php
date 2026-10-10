<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Contract\QrCodePayloadDecoderInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\PrivateDocumentStore;
use Prisma\Sif\Service\PrivateDocumentWriter;
use Prisma\Sif\Service\VerifactuDocumentRuntimeVerifier;
use Prisma\Sif\Tests\Support\Assert;

final class VerifactuDocumentRuntimeVerifierTest
{
    public function testVerifiesQrPdfAndPrivateStorageRoundTrip(): void
    {
        $base = sys_get_temp_dir() . '/sif-runtime-' . bin2hex(random_bytes(6));
        $storage = $base . '/private-documents';
        $public = $base . '/public';
        mkdir($storage, 0700, true);
        mkdir($public, 0700, true);

        try {
            $encoder = new class implements QrCodePngEncoderInterface {
                public function encode(string $payload, string $errorCorrection = 'M'): string
                {
                    if ($errorCorrection !== 'M') {
                        throw new \RuntimeException('Unexpected correction level');
                    }

                    return "\x89PNG\r\n\x1a\n" . $payload;
                }
            };

            $decoder = new class implements QrCodePayloadDecoderInterface {
                public function decode(string $pngBytes): string
                {
                    return substr($pngBytes, 8);
                }
            };

            $pdf = new class implements PdfEngineInterface {
                public function renderHtml(string $html): string
                {
                    if (
                        !str_contains($html, 'QR tributario:')
                        || !str_contains($html, 'VERI*FACTU')
                        || !str_contains($html, 'width:35mm;height:35mm')
                    ) {
                        throw new \RuntimeException('PDF contract missing from HTML');
                    }

                    return "%PDF-1.7\nsynthetic";
                }
            };

            $verifier = new VerifactuDocumentRuntimeVerifier(
                new AeatInvoiceQrUrlBuilder('https://example.test/ValidarQR', '0.5.0'),
                $encoder,
                $decoder,
                $pdf,
                new PrivateDocumentWriter($storage),
                new PrivateDocumentStore($storage),
                'G00000000',
                35,
                $storage,
                $public
            );

            $result = $verifier->verify();

            Assert::same(true, $result['ok']);
            Assert::same(true, $result['checks']['qr_url_utf8_rfc3986']);
            Assert::same(true, $result['checks']['qr_decode_round_trip']);
            Assert::same(true, $result['checks']['storage_write_read_hash_match']);
            Assert::same(true, $result['storage']['probe_removed']);
            Assert::same('M', $result['qr']['error_correction']);
            Assert::same(35, $result['qr']['size_mm']);
        } finally {
            @rmdir($storage . '/runtime-checks');
            @rmdir($storage);
            @rmdir($public);
            @rmdir($base);
        }
    }

    public function testRejectsDocumentStorageInsidePublicRoot(): void
    {
        $base = sys_get_temp_dir() . '/sif-runtime-public-' . bin2hex(random_bytes(6));
        $public = $base . '/public';
        $storage = $public . '/documents';
        mkdir($storage, 0700, true);

        try {
            $encoder = new class implements QrCodePngEncoderInterface {
                public function encode(string $payload, string $errorCorrection = 'M'): string
                {
                    return "\x89PNG\r\n\x1a\n" . $payload;
                }
            };

            $decoder = new class implements QrCodePayloadDecoderInterface {
                public function decode(string $pngBytes): string
                {
                    return substr($pngBytes, 8);
                }
            };

            $pdf = new class implements PdfEngineInterface {
                public function renderHtml(string $html): string
                {
                    return "%PDF-1.7\nsynthetic";
                }
            };

            $verifier = new VerifactuDocumentRuntimeVerifier(
                new AeatInvoiceQrUrlBuilder('https://example.test/ValidarQR', '0.5.0'),
                $encoder,
                $decoder,
                $pdf,
                new PrivateDocumentWriter($storage),
                new PrivateDocumentStore($storage),
                'G00000000',
                35,
                $storage,
                $public
            );

            Assert::throws(SifException::class, function () use ($verifier): void {
                $verifier->verify();
            }, 409);
        } finally {
            @rmdir($storage);
            @rmdir($public);
            @rmdir($base);
        }
    }

    public function testAllowsBrowserDecodeFallbackWhenServerDecoderIsUnavailable(): void
    {
        $base = sys_get_temp_dir() . '/sif-runtime-browser-' . bin2hex(random_bytes(6));
        $storage = $base . '/private-documents';
        $public = $base . '/public';
        mkdir($storage, 0700, true);
        mkdir($public, 0700, true);

        try {
            $encoder = new class implements QrCodePngEncoderInterface {
                public function encode(string $payload, string $errorCorrection = 'M'): string
                {
                    return "\x89PNG\r\n\x1a\n" . $payload;
                }
            };

            $pdf = new class implements PdfEngineInterface {
                public function renderHtml(string $html): string
                {
                    return "%PDF-1.7\nsynthetic";
                }
            };

            $verifier = new VerifactuDocumentRuntimeVerifier(
                new AeatInvoiceQrUrlBuilder('https://example.test/ValidarQR', '0.5.0'),
                $encoder,
                null,
                $pdf,
                new PrivateDocumentWriter($storage),
                new PrivateDocumentStore($storage),
                'G00000000',
                35,
                $storage,
                $public
            );

            $result = $verifier->verify(true);

            Assert::same(true, $result['ok']);
            Assert::same(null, $result['checks']['qr_decode_round_trip']);
            Assert::same(false, $result['runtime']['server_qr_decoder_available']);
            Assert::same(true, isset($result['_browser']['qr_png_base64']));
            Assert::same(
                $result['qr']['payload_hash'],
                $result['_browser']['expected_payload_hash']
            );
        } finally {
            @rmdir($storage . '/runtime-checks');
            @rmdir($storage);
            @rmdir($public);
            @rmdir($base);
        }
    }

}
