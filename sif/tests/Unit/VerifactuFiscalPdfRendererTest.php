<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;
use Prisma\Sif\Tests\Support\Assert;

final class VerifactuFiscalPdfRendererTest
{
    public function testRendersMandatoryQrLegendAndExact35MmQrFromImmutablePayload(): void
    {
        $pdf = new class implements PdfEngineInterface {
            public string $html = '';
            public function renderHtml(string $html): string
            {
                $this->html = $html;
                return '%PDF-1.4 synthetic';
            }
        };
        $qr = new class implements QrCodePngEncoderInterface {
            public string $payload = '';
            public string $level = '';
            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                $this->payload = $payload;
                $this->level = $errorCorrection;
                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };

        $renderer = new VerifactuFiscalPdfRenderer(
            $pdf,
            $qr,
            new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),
            'G00000000',
            'Associacio PrisMa',
            35
        );

        $result = $renderer->render([
            'invoice' => [
                'num_visible' => 'A-2026-0001',
                'issued_at' => '2026-10-04 18:00:00',
            ],
            'payload' => [
                'billing' => ['name' => 'Client À', 'nif' => '12345678Z'],
                'totals' => ['total' => '120.00'],
                'lines' => [[
                    'concept' => 'Curs',
                    'quantity' => '1.00',
                    'unit_price' => '120.00',
                    'total' => '120.00',
                ]],
            ],
        ], ['DOCUMENT_TYPE' => 'PDF']);

        Assert::same('pdf', $result['extension']);
        Assert::same('M', $qr->level);
        Assert::stringContainsString('numserie=A-2026-0001', $qr->payload);
        Assert::stringContainsString('QR tributario:', $pdf->html);
        Assert::stringContainsString('VERI*FACTU', $pdf->html);
        Assert::stringContainsString('width:35mm;height:35mm', $pdf->html);
        Assert::stringContainsString('charset="UTF-8"', $pdf->html);
    }
}
