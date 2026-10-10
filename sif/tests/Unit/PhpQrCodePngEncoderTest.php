<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Service\PhpQrCodePngEncoder;
use Prisma\Sif\Service\QrCodePngEncoderFactory;
use Prisma\Sif\Tests\Support\Assert;

final class PhpQrCodePngEncoderTest
{
    public function testGeneratesDeterministicPngWithErrorCorrectionMWithoutCliBinary(): void
    {
        $library = dirname(__DIR__, 2) . '/vendor/phpqrcode/phpqrcode.php';
        $encoder = new PhpQrCodePngEncoder($library);

        $payload = 'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
            . '?nif=G00000000&numserie=TEST-UTF8-%C3%80-001&fecha=10-10-2026&importe=120.00';

        $first = $encoder->encode($payload, 'M');
        $second = $encoder->encode($payload, 'M');

        Assert::same("\x89PNG\r\n\x1a\n", substr($first, 0, 8));
        Assert::same(hash('sha256', $first), hash('sha256', $second));

        $size = unpack('Nwidth/Nheight', substr($first, 16, 8));
        Assert::same($size['width'], $size['height']);
        Assert::same(true, $size['width'] >= 21);
        Assert::same(true, strlen($first) > 100);
    }

    public function testFactoryDefaultsToBundledPurePhpEncoder(): void
    {
        $encoder = QrCodePngEncoderFactory::fromConfig([]);

        Assert::same(PhpQrCodePngEncoder::class, get_class($encoder));
    }
}
