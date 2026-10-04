<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Contract\QrCodePayloadDecoderInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\QrRoundTripVerifier;
use Prisma\Sif\Tests\Support\Assert;

final class QrRoundTripVerifierTest
{
    public function testAcceptsExactDecodedUrl(): void
    {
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

        $url = 'https://example.test/?n%C3%BAmero=%C3%A0';
        $result = (new QrRoundTripVerifier($encoder, $decoder))->verify($url);

        Assert::same(true, $result['ok']);
        Assert::same('M', $result['error_correction']);
        Assert::same(hash('sha256', $url), $result['payload_hash']);
    }

    public function testRejectsDecodedUrlMismatch(): void
    {
        $encoder = new class implements QrCodePngEncoderInterface {
            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };
        $decoder = new class implements QrCodePayloadDecoderInterface {
            public function decode(string $pngBytes): string
            {
                return 'https://wrong.example/';
            }
        };

        Assert::throws(SifException::class, function () use ($encoder, $decoder): void {
            (new QrRoundTripVerifier($encoder, $decoder))->verify('https://expected.example/');
        }, 409);
    }
}
