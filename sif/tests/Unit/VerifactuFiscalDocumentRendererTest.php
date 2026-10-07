<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Contract\FiscalDocumentRendererInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\VerifactuFiscalDocumentRenderer;
use Prisma\Sif\Service\VerifactuFiscalQrRenderer;
use Prisma\Sif\Service\VerifactuFiscalXmlRenderer;
use Prisma\Sif\Tests\Support\AeatFixtures;
use Prisma\Sif\Tests\Support\Assert;

final class VerifactuFiscalDocumentRendererTest
{
    public function testDispatchesPdfXmlAndQrFromSameImmutableSnapshot(): void
    {
        $pdf = new class implements FiscalDocumentRendererInterface {
            public function render(array $snapshot, array $job): array
            {
                return ['contents' => '%PDF-1.4 synthetic', 'extension' => 'pdf'];
            }
        };

        $qrEncoder = new class implements QrCodePngEncoderInterface {
            public string $payload = '';
            public string $level = '';

            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                $this->payload = $payload;
                $this->level = $errorCorrection;

                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };

        $renderer = new VerifactuFiscalDocumentRenderer(
            $pdf,
            new VerifactuFiscalXmlRenderer(),
            new VerifactuFiscalQrRenderer(
                $qrEncoder,
                new AeatInvoiceQrUrlBuilder(
                    'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
                ),
                '89890001K'
            )
        );

        $snapshot = [
            'invoice' => [
                'num_visible' => '12345678/G33',
                'issued_at' => '2024-01-01 19:20:30',
            ],
            'payload' => [
                'totals' => ['total' => '121.00'],
                'aeat' => AeatFixtures::snapshot(),
            ],
        ];

        Assert::same('pdf', $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF'])['extension']);

        $xml = $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'XML']);
        Assert::same('xml', $xml['extension']);
        Assert::stringContainsString('<soap:Envelope', $xml['contents']);
        Assert::stringContainsString('<sf:NumSerieFactura>12345678/G33</sf:NumSerieFactura>', $xml['contents']);

        $qr = $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'QR']);
        Assert::same('png', $qr['extension']);
        Assert::same('M', $qrEncoder->level);
        Assert::stringContainsString('numserie=12345678%2FG33', $qrEncoder->payload);
        Assert::same(true, str_starts_with($qr['contents'], "\x89PNG\r\n\x1a\n"));
    }

    public function testRejectsUnknownDocumentType(): void
    {
        $delegate = new class implements FiscalDocumentRendererInterface {
            public function render(array $snapshot, array $job): array
            {
                return ['contents' => 'never', 'extension' => 'bin'];
            }
        };

        $renderer = new VerifactuFiscalDocumentRenderer($delegate, $delegate, $delegate);

        Assert::throws(
            SifException::class,
            static fn () => $renderer->render([], ['DOCUMENT_TYPE' => 'CSV']),
            422
        );
    }
}
