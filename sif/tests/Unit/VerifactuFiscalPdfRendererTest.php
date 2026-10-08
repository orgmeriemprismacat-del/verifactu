<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;
use Prisma\Sif\Tests\Support\Assert;

final class VerifactuFiscalPdfRendererTest
{
    public function testRendersMandatoryFiscalContentQrAndExemptionFromImmutablePayload(): void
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

        $renderer = $this->renderer($pdf, $qr);

        $result = $renderer->render([
            'invoice' => [
                'num_visible' => 'A-2026-0001',
                'issued_at' => '2026-10-04 18:00:00',
                'type' => 'F1',
            ],
            'payload' => [
                'billing' => [
                    'name' => 'Client À',
                    'nif' => '12345678Z',
                    'address' => 'Carrer Client 2',
                    'cp' => '08002',
                    'city' => 'Barcelona',
                    'province' => 'Barcelona',
                    'country' => 'ES',
                ],
                'totals' => [
                    'import_base' => '120.00',
                    'discount' => '0.00',
                    'taxable_base' => '120.00',
                    'iva_regim' => 'EXEMPT',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'exemption_reason' => 'E1',
                    'total' => '120.00',
                ],
                'lines' => [[
                    'concept' => 'Curs',
                    'quantity' => '1.00',
                    'unit_price' => '120.00',
                    'discount_amount' => '0.00',
                    'base' => '120.00',
                    'taxable_base' => '120.00',
                    'iva_regim' => 'EXEMPT',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'exemption_reason' => 'E1',
                    'total' => '120.00',
                ]],
                'fiscal_snapshot' => [
                    'invoice' => [
                        'operation_date' => '2026-10-05',
                    ],
                    'issuer' => [
                        'name' => 'Associacio PrisMa',
                        'nif' => 'G00000000',
                        'address' => 'Carrer Emissor 1',
                        'postal_code' => '08001',
                        'city' => 'Barcelona',
                        'province' => 'Barcelona',
                        'country' => 'ES',
                    ],
                ],
            ],
        ], ['DOCUMENT_TYPE' => 'PDF']);

        Assert::same('pdf', $result['extension']);
        Assert::same('M', $qr->level);
        Assert::stringContainsString('numserie=A-2026-0001', $qr->payload);
        Assert::stringContainsString('QR tributario:', $pdf->html);
        Assert::stringContainsString('VERI*FACTU', $pdf->html);
        Assert::stringContainsString('width:35mm;height:35mm', $pdf->html);
        Assert::stringContainsString('padding:2mm', $pdf->html);
        Assert::same(
            true,
            strpos($pdf->html, 'QR tributario:') < strpos($pdf->html, '<h1>Factura ')
        );
        Assert::stringContainsString('charset="UTF-8"', $pdf->html);
        Assert::stringContainsString('Carrer Emissor 1', $pdf->html);
        Assert::stringContainsString('Carrer Client 2', $pdf->html);
        Assert::stringContainsString('Data de l\'operació: 2026-10-05', $pdf->html);
        Assert::stringContainsString('Base imposable', $pdf->html);
        Assert::stringContainsString('Quota IVA', $pdf->html);
        Assert::stringContainsString('Operació exempta d\'IVA', $pdf->html);
        Assert::stringContainsString('Article 20 de la Llei 37/1992 de l\'IVA (E1)', $pdf->html);
    }

    public function testRejectsRecipientWithoutCompleteFiscalDomicile(): void
    {
        $pdf = new class implements PdfEngineInterface {
            public function renderHtml(string $html): string
            {
                return '%PDF-1.4 synthetic';
            }
        };
        $qr = new class implements QrCodePngEncoderInterface {
            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };

        $renderer = $this->renderer($pdf, $qr);

        Assert::throws(SifException::class, function () use ($renderer): void {
            $renderer->render([
                'invoice' => [
                    'num_visible' => 'A-2026-0002',
                    'issued_at' => '2026-10-04 18:00:00',
                    'type' => 'F1',
                ],
                'payload' => [
                    'billing' => [
                        'name' => 'Client sense domicili',
                        'nif' => '12345678Z',
                    ],
                    'totals' => ['total' => '120.00'],
                    'lines' => [[
                        'concept' => 'Curs',
                        'quantity' => '1.00',
                        'unit_price' => '120.00',
                        'total' => '120.00',
                    ]],
                ],
            ], ['DOCUMENT_TYPE' => 'PDF']);
        }, 422);
    }

    public function testRejectsRendererWithoutIssuerFiscalDomicile(): void
    {
        $pdf = new class implements PdfEngineInterface {
            public function renderHtml(string $html): string
            {
                return '%PDF-1.4 synthetic';
            }
        };
        $qr = new class implements QrCodePngEncoderInterface {
            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };

        Assert::throws(\RuntimeException::class, static function () use ($pdf, $qr): void {
            new VerifactuFiscalPdfRenderer(
                $pdf,
                $qr,
                new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),
                'G00000000',
                'Associacio PrisMa',
                35,
                []
            );
        });
    }

    private function renderer(
        PdfEngineInterface $pdf,
        QrCodePngEncoderInterface $qr
    ): VerifactuFiscalPdfRenderer {
        return new VerifactuFiscalPdfRenderer(
            $pdf,
            $qr,
            new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),
            'G00000000',
            'Associacio PrisMa',
            35,
            [
                'address' => 'Carrer Emissor 1',
                'postal_code' => '08001',
                'city' => 'Barcelona',
                'province' => 'Barcelona',
                'country' => 'ES',
            ]
        );
    }
}
