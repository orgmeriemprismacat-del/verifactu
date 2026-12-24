<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Contract\PdfEngineInterface;
use Prisma\Sif\Contract\QrCodePngEncoderInterface;
use Prisma\Sif\Service\AeatInvoiceQrUrlBuilder;
use Prisma\Sif\Service\VerifactuFiscalPdfRenderer;
use Prisma\Sif\Exception\SifException;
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
                return "%PDF-1.4 synthetic\n%%EOF\n";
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

        $invoiceSnapshot = [
            'invoice' => [
                'type' => 'F1',
                'num_visible' => 'A-2026-0001',
                'issued_at' => '2026-10-04 18:00:00',
            ],
            'payload' => [
                'type' => 'F1',
                'billing' => ['name' => 'Client À', 'nif' => '12345678Z'],
                'totals' => [
                    'total' => '120.00',
                    'taxable_base' => '120.00',
                    'iva_import' => '0.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                ],
                'lines' => [[
                    'concept' => 'Curs',
                    'quantity' => '1.00',
                    'unit_price' => '120.00',
                    'taxable_base' => '120.00',
                    'iva_import' => '0.00',
                    'iva_regim' => 'EXEMPT',
                    'iva_pct' => '0.00',
                    'exemption_reason' => 'E1',
                    'total' => '120.00',
                ]],
            ],
        ];
        $result = $renderer->render($this->withFrozenAeat($invoiceSnapshot), ['DOCUMENT_TYPE' => 'PDF']);

        // Immutable totals are decimal strings. A numeric PHP float or int
        // must not be silently converted into a valid-looking QR value.
        foreach ([120.0, 120] as $nonStringTotal) {
            $invalidTotal = $this->withFrozenAeat($invoiceSnapshot);
            $invalidTotal['payload']['totals']['total'] = $nonStringTotal;
            Assert::throws(SifException::class, static function () use ($renderer, $invalidTotal): void {
                $renderer->render($invalidTotal, ['DOCUMENT_TYPE' => 'PDF']);
            }, 422);
        }

        Assert::same('pdf', $result['extension']);
        Assert::same('M', $qr->level);
        Assert::stringContainsString('numserie=A-2026-0001', $qr->payload);
        Assert::stringContainsString('QR tributario:', $pdf->html);
        // AEAT: exactly one fiscal QR, as the first invoice element,
        // above the heading on page one (never in a repeating footer).
        Assert::same(1, substr_count($pdf->html, 'alt="QR tributario VERI*FACTU"'));
        Assert::same(true, strpos($pdf->html, '<div class="qr">') < strpos($pdf->html, '<h1>'));
        Assert::same(true, strpos($pdf->html, 'VERI*FACTU</div>') < strpos($pdf->html, '<h1>'));
        Assert::stringContainsString('page-break-inside:avoid', $pdf->html);
        Assert::stringContainsString('VERI*FACTU', $pdf->html);
        Assert::stringContainsString('width:35mm;height:35mm', $pdf->html);
        Assert::stringContainsString('charset="UTF-8"', $pdf->html);
        Assert::stringContainsString('Base imposable:', $pdf->html);
        Assert::stringContainsString('Quota IVA:', $pdf->html);
        Assert::stringContainsString('Exempció:', $pdf->html);
        Assert::stringContainsString('invoice-exemption-law', $pdf->html);
        Assert::stringContainsString("article 20.1.9 de la Llei 37/1992", $pdf->html);
        Assert::stringContainsString('Desglossament fiscal per règim i tipus:', $pdf->html);
        Assert::stringContainsString('Carrer de Prova 12<br>', $pdf->html);
        Assert::stringContainsString('<strong>Associacio PrisMa</strong><br>NIF:', $pdf->html);
        Assert::stringContainsString('Carrer de Prova 12', $pdf->html);

        // Frozen opt-out does not call the QR encoder and is stable on retry.
        $withoutQr = $this->withFrozenAeat($invoiceSnapshot);
        $withoutQr['payload']['fiscal_qr_enabled'] = false;
        $qr->payload = '';
        $renderer->render($withoutQr, ['DOCUMENT_TYPE' => 'PDF']);
        Assert::same('', $qr->payload);
        Assert::same(false, str_contains($pdf->html, 'QR tributario:'));
        Assert::same(false, str_contains($pdf->html, 'VERI*FACTU'));
        Assert::stringContainsString('data-fiscal-qr="0"', $pdf->html);
        Assert::stringContainsString('Total factura:', $pdf->html);

        // The recipient retains one bold name line, one street line and
        // one CP + locality (province) line. The frozen AEAT recipient and
        // billing snapshot must continue to match exactly.
        $recipientWithProvince = $invoiceSnapshot;
        $recipientWithProvince['payload']['billing'] = [
            'name' => 'Client À',
            'nif' => '12345678Z',
            'address' => 'Pont, 29',
            'cp' => '17486',
            'city' => "Castelló d'Empúries",
            'province' => 'Girona',
            'country' => 'ES',
        ];
        $renderer->render($this->withFrozenAeat($recipientWithProvince), ['DOCUMENT_TYPE' => 'PDF']);
        Assert::stringContainsString(
            'Pont, 29<br>17486 Castelló d&#039;Empúries (Girona)',
            $pdf->html
        );
        Assert::same(false, str_contains($pdf->html, '<br>Girona</div>'));

        $recipientSameCityAndProvince = $recipientWithProvince;
        $recipientSameCityAndProvince['payload']['billing']['cp'] = '17003';
        $recipientSameCityAndProvince['payload']['billing']['city'] = 'Girona';
        $renderer->render($this->withFrozenAeat($recipientSameCityAndProvince),
            ['DOCUMENT_TYPE' => 'PDF']);
        Assert::stringContainsString('17003 Girona</div>', $pdf->html);
        Assert::same(false, str_contains($pdf->html, 'Girona (Girona)'));

        // Changing the currently configured emitter must not rewrite the
        // identity or tax QR of an already issued frozen invoice.
        $newRuntimeIssuer = new VerifactuFiscalPdfRenderer(
            $pdf,
            $qr,
            new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),
            'B99999999',
            'Nou Emissor Actual',
            35
        );
        $newRuntimeIssuer->render($this->withFrozenAeat($invoiceSnapshot), ['DOCUMENT_TYPE' => 'PDF']);
        Assert::stringContainsString('Associacio PrisMa', $pdf->html);
        Assert::same(false, str_contains($pdf->html, 'Nou Emissor Actual'));
        Assert::stringContainsString('G00000000', $qr->payload);

        // Do not lose school-requested intentional line breaks when issuing
        // future manual invoices from an immutable, verified snapshot.
        $schoolInvoice = $invoiceSnapshot;
        $schoolInvoice['payload']['lines'][0]['concept'] =
            "IMPARTICIÓ ACCIÓ FORMATIVA\nTutoria Eficaç: Tècniques i Recursos Pràctics\nNúm. acció formativa: 029";
        $renderer->render($this->withFrozenAeat($schoolInvoice), ['DOCUMENT_TYPE' => 'PDF']);
        Assert::stringContainsString(
            'IMPARTICIÓ ACCIÓ FORMATIVA<br>Tutoria Eficaç: Tècniques i Recursos Pràctics<br>Núm. acció formativa: 029',
            $pdf->html
        );

        $missingRecipientAddress = $this->withFrozenAeat($invoiceSnapshot);
        unset($missingRecipientAddress['payload']['billing']['address']);
        Assert::throws(SifException::class, function () use ($renderer, $missingRecipientAddress): void {
            $renderer->render($missingRecipientAddress, ['DOCUMENT_TYPE' => 'PDF']);
        }, 409);

        $differentOperationDay = $this->withFrozenAeat($invoiceSnapshot);
        $differentOperationDay['payload']['fiscal_snapshot']['invoice']['operation_date'] = '2026-10-02';
        $differentOperationDay['payload']['lines'][0]['discount_amount'] = '10.00';
        $differentOperationDay['payload']['lines'][0]['unit_price'] = '130.00';
        $renderer->render($differentOperationDay, ['DOCUMENT_TYPE' => 'PDF']);
        Assert::stringContainsString('Data d’operació:', $pdf->html);
        Assert::stringContainsString('02/10/2026', $pdf->html);
        Assert::stringContainsString('Descompte no inclòs al preu unitari: 10.00 EUR', $pdf->html);

        $simplified = $this->withFrozenAeat($invoiceSnapshot);
        $simplified['invoice']['type'] = 'F2';
        $simplified['payload']['type'] = 'F2';
        $simplified['payload']['aeat']['record']['TipoFactura'] = 'F2';
        unset($simplified['payload']['billing']['name']);
        unset($simplified['payload']['billing']['address']);
        unset($simplified['payload']['billing']['city']);
        $renderer->render($simplified, ['DOCUMENT_TYPE' => 'PDF']);
        Assert::stringContainsString('Factura simplificada A-2026-0001', $pdf->html);

        $missingIssuerAddress = $this->withFrozenAeat($invoiceSnapshot);
        unset($missingIssuerAddress['payload']['fiscal_snapshot']['issuer']['address']);
        Assert::throws(SifException::class, function () use ($renderer, $missingIssuerAddress): void {
            $renderer->render($missingIssuerAddress, ['DOCUMENT_TYPE' => 'PDF']);
        }, 409);

        $missingHeaderReason = $this->withFrozenAeat($invoiceSnapshot);
        unset($missingHeaderReason['payload']['totals']['exemption_reason']);
        $renderer->render($missingHeaderReason, ['DOCUMENT_TYPE' => 'PDF']);
        Assert::stringContainsString('Exempció: E1', $pdf->html);

        $inconsistentHeaderReason = $this->withFrozenAeat($invoiceSnapshot);
        $inconsistentHeaderReason['payload']['totals']['exemption_reason'] = 'E7';
        Assert::throws(SifException::class, function () use ($renderer, $inconsistentHeaderReason): void {
            $renderer->render($inconsistentHeaderReason, ['DOCUMENT_TYPE' => 'PDF']);
        }, 409);
    }
    public function testRectificativaRequiresImmutableReferencesAndRendersBothFiscalModes(): void
    {
        $pdf = new class implements PdfEngineInterface {
            public string $html = '';
            public function renderHtml(string $html): string
            {
                $this->html = $html;
                return "%PDF-1.4 synthetic\n%%EOF\n";
            }
        };
        $qr = new class implements QrCodePngEncoderInterface {
            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };
        $renderer = new VerifactuFiscalPdfRenderer(
            $pdf,
            $qr,
            new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),
            'G00000000',
            'Associacio PrisMa'
        );

        $snapshot = [
            'invoice' => [
                'type' => 'R1',
                'num_visible' => 'R-2026-0001',
                'issued_at' => '2026-10-10 12:00:00',
            ],
            'payload' => [
                'type' => 'R1',
                'billing' => ['name' => 'Empresa Exemple', 'nif' => 'B12345678'],
                'totals' => [
                    'total' => '60.50',
                    'taxable_base' => '50.00',
                    'iva_import' => '10.50',
                    'iva_pct' => '21.00',
                    'iva_regim' => 'GENERAL',
                ],
                'lines' => [[
                    'concept' => 'Rectificació de matrícula',
                    'quantity' => '1',
                    'unit_price' => '50.00',
                    'taxable_base' => '50.00',
                    'iva_import' => '10.50',
                    'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00',
                    'total' => '60.50',
                ]],
                'rectification' => [
                    'mode' => 'SUBSTITUCIO',
                    'reason' => 'AJUST_FISCAL',
                    'original_invoice_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                    'original_invoice_number' => 'A-2026-0001',
                    'invoices' => [[
                        'number' => 'A-2026-0001',
                        'issue_date' => '2026-10-01 12:00:00',
                    ]],
                    'original_amounts' => [
                        'taxable_base' => '100.00',
                        'iva_import' => '21.00',
                    ],
                ],
                'aeat' => ['record' => [
                    'TipoFactura' => 'R1',
                    'TipoRectificativa' => 'S',
                    'FacturasRectificadas' => [
                        'IDFacturaRectificada' => [
                            ['NumSerieFactura' => 'A-2026-0001'],
                        ],
                    ],
                    'ImporteRectificacion' => [
                        'BaseRectificada' => '100.00',
                        'CuotaRectificada' => '21.00',
                    ],
                ]],
            ],
        ];

        $snapshot = $this->withFrozenAeat($snapshot);
        $result = $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
        Assert::same('pdf', $result['extension']);
        Assert::stringContainsString('Factura rectificativa R-2026-0001', $pdf->html);
        Assert::same(false, str_contains($pdf->html, 'invoice-exemption-law'));
        Assert::same(1, substr_count($pdf->html, 'alt="QR tributario VERI*FACTU"'));
        Assert::same(true, strpos($pdf->html, '<div class="qr">') < strpos($pdf->html, '<h1>'));
        Assert::stringContainsString('Per substitució (S)', $pdf->html);
        Assert::stringContainsString('A-2026-0001', $pdf->html);
        Assert::stringContainsString('Base rectificada:', $pdf->html);
        Assert::stringContainsString('100.00', $pdf->html);
        Assert::stringContainsString('Variació de base:</strong> -50.00', $pdf->html);
        Assert::stringContainsString('Variació de quota IVA:</strong> -10.50', $pdf->html);
        Assert::stringContainsString('Quota IVA:', $pdf->html);
        Assert::stringContainsString('Base/Import: 50.00', $pdf->html);

        $snapshot['payload']['rectification']['mode'] = 'DIFERENCIES';
        unset($snapshot['payload']['rectification']['original_amounts']);
        $snapshot['payload']['aeat']['record']['TipoRectificativa'] = 'I';
        unset($snapshot['payload']['aeat']['record']['ImporteRectificacion']);
        $snapshot['payload']['totals']['total'] = '-60.50';
        $snapshot['payload']['totals']['taxable_base'] = '-50.00';
        $snapshot['payload']['totals']['iva_import'] = '-10.50';
        $snapshot['payload']['lines'][0]['taxable_base'] = '-50.00';
        $snapshot['payload']['lines'][0]['iva_import'] = '-10.50';
        $snapshot['payload']['lines'][0]['total'] = '-60.50';
        $snapshot['payload']['lines'][0]['unit_price'] = '-50.00';
        $snapshot['payload']['aeat']['record']['ImporteTotal'] = '-60.50';
        $snapshot['payload']['aeat']['record']['CuotaTotal'] = '-10.50';
        $snapshot['payload']['aeat']['record']['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto'] = '-50.00';
        $snapshot['payload']['aeat']['record']['Desglose']['DetalleDesglose'][0]['CuotaRepercutida'] = '-10.50';
        $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
        Assert::stringContainsString('Per diferències (I)', $pdf->html);
        Assert::stringContainsString('-50.00', $pdf->html);
        Assert::same(false, str_contains($pdf->html, 'Base rectificada:'));

        $snapshot['payload']['aeat']['record']['TipoRectificativa'] = 'S';
        Assert::throws(SifException::class, function () use ($renderer, $snapshot): void {
            $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
        }, 409);

        unset($snapshot['payload']['rectification']);
        Assert::throws(SifException::class, function () use ($renderer, $snapshot): void {
            $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
        }, 409);

        $snapshot['invoice']['type'] = 'F1';
        Assert::throws(SifException::class, function () use ($renderer, $snapshot): void {
            $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
        }, 409);
    }


    public function testRejectsMismatchBetweenFrozenLineTaxesAndInvoiceHeader(): void
    {
        $pdf = new class implements PdfEngineInterface {
            public function renderHtml(string $html): string
            {
                return "%PDF-1.4 synthetic\n%%EOF\n";
            }
        };
        $qr = new class implements QrCodePngEncoderInterface {
            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };
        $renderer = new VerifactuFiscalPdfRenderer(
            $pdf,
            $qr,
            new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),
            'G00000000',
            'Associacio PrisMa'
        );
        $snapshot = [
            'invoice' => [
                'type' => 'F1',
                'num_visible' => 'A-2026-0123',
                'issued_at' => '2026-10-10 12:00:00',
            ],
            'payload' => [
                'type' => 'F1',
                'billing' => ['name' => 'Client', 'nif' => '12345678Z'],
                'totals' => [
                    'total' => '121.00',
                    'taxable_base' => '100.00',
                    'iva_import' => '21.00',
                    'iva_pct' => '21.00',
                    'iva_regim' => 'GENERAL',
                ],
                'lines' => [[
                    'concept' => 'Servei de prova',
                    'quantity' => '1',
                    'unit_price' => '100.00',
                    'total' => '121.00',
                    'taxable_base' => '100.00',
                    'iva_import' => '20.00',
                    'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00',
                ]],
            ],
        ];

        $snapshot = $this->withFrozenAeat($snapshot);
        Assert::throws(SifException::class, function () use ($renderer, $snapshot): void {
            $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
        }, 409);
    }


    public function testShowsSeparate21And10PercentTaxGroups(): void
    {
        $pdf = new class implements PdfEngineInterface {
            public string $html = '';
            public function renderHtml(string $html): string
            {
                $this->html = $html;
                return "%PDF-1.4 synthetic\n%%EOF\n";
            }
        };
        $qr = new class implements QrCodePngEncoderInterface {
            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };
        $renderer = new VerifactuFiscalPdfRenderer(
            $pdf,
            $qr,
            new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),
            'G00000000',
            'Associacio PrisMa'
        );

        $snapshot = [
            'invoice' => [
                'type' => 'F1',
                'num_visible' => 'A-2026-0021',
                'issued_at' => '2026-10-10 11:00:00',
            ],
            'payload' => [
                'type' => 'F1',
                'billing' => ['name' => 'Client', 'nif' => '12345678Z'],
                'totals' => [
                    'total' => '231.00',
                    'taxable_base' => '200.00',
                    'iva_import' => '31.00',
                    'iva_pct' => '0.00',
                    'iva_regim' => 'GENERAL',
                ],
                'lines' => [
                    [
                        'concept' => 'Servei A',
                        'quantity' => '1',
                        'unit_price' => '100.00',
                        'total' => '121.00',
                        'taxable_base' => '100.00',
                        'iva_import' => '21.00',
                        'iva_regim' => 'GENERAL',
                        'iva_pct' => '21.00',
                    ],
                    [
                        'concept' => 'Servei B',
                        'quantity' => '1',
                        'unit_price' => '100.00',
                        'total' => '110.00',
                        'taxable_base' => '100.00',
                        'iva_import' => '10.00',
                        'iva_regim' => 'GENERAL',
                        'iva_pct' => '10.00',
                    ],
                ],
            ],
        ];

        $snapshot = $this->withFrozenAeat($snapshot);
        $result = $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
        Assert::same('pdf', $result['extension']);
        Assert::stringContainsString('Base/Import: 100.00', $pdf->html);
        Assert::stringContainsString('Quota IVA: 21.00', $pdf->html);
        Assert::stringContainsString('Tipus IVA: 21.00 %', $pdf->html);
        Assert::stringContainsString('Quota IVA: 10.00', $pdf->html);
        Assert::stringContainsString('Tipus IVA: 10.00 %', $pdf->html);

        // Amount of each printed row must reconcile with immutable header.
        $wrongLine = $snapshot;
        $wrongLine['payload']['lines'][0]['total'] = '120.00';
        Assert::throws(SifException::class, function () use ($renderer, $wrongLine): void {
            $renderer->render($wrongLine, ['DOCUMENT_TYPE' => 'PDF']);
        }, 409);

        // The PDF and the QR must never claim a different fiscal amount or issuer.
        $wrongAeat = $snapshot;
        $wrongAeat['payload']['aeat']['record']['ImporteTotal'] = '232.00';
        Assert::throws(SifException::class, function () use ($renderer, $wrongAeat): void {
            $renderer->render($wrongAeat, ['DOCUMENT_TYPE' => 'PDF']);
        }, 409);

        $wrongIssuer = $snapshot;
        $wrongIssuer['payload']['fiscal_snapshot']['issuer']['nif'] = 'B99999999';
        $wrongIssuerName = $snapshot;
        $wrongIssuerName['payload']['aeat']['record']['NombreRazonEmisor'] = 'Nom fiscal incorrecte';
        Assert::throws(SifException::class, function () use ($renderer, $wrongIssuerName): void {
            $renderer->render($wrongIssuerName, ['DOCUMENT_TYPE' => 'PDF']);
        }, 409);

        Assert::throws(SifException::class, function () use ($renderer, $wrongIssuer): void {
            $renderer->render($wrongIssuer, ['DOCUMENT_TYPE' => 'PDF']);
        }, 409);
    }



    public function testNonSubjectInvoicePrintsAeatN1WithoutFakeVatRate(): void
    {
        $pdf = new class implements PdfEngineInterface {
            public string $html = '';
            public function renderHtml(string $html): string
            {
                $this->html = $html;
                return "%PDF-1.4 synthetic\n%%EOF\n";
            }
        };
        $qr = new class implements QrCodePngEncoderInterface {
            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };
        $renderer = new VerifactuFiscalPdfRenderer(
            $pdf,
            $qr,
            new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),
            'G00000000',
            'Associacio PrisMa'
        );

        $snapshot = $this->withFrozenAeat([
            'invoice' => [
                'type' => 'F1',
                'num_visible' => 'A-2026-0033',
                'issued_at' => '2026-10-10 11:00:00',
            ],
            'payload' => [
                'type' => 'F1',
                'billing' => ['name' => 'Client', 'nif' => '12345678Z'],
                'totals' => [
                    'total' => '120.00',
                    'taxable_base' => '120.00',
                    'iva_import' => '0.00',
                    'iva_regim' => 'NOT_SUBJECT',
                ],
                'lines' => [[
                    'concept' => 'Operació no subjecta de prova',
                    'quantity' => '1',
                    'unit_price' => '120.00',
                    'total' => '120.00',
                    'taxable_base' => '120.00',
                    'iva_import' => '0.00',
                    'iva_regim' => 'NOT_SUBJECT',
                    'non_subject_reason' => 'N1',
                    'tax_regime_key' => '01',
                ]],
            ],
        ]);
        $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
        Assert::stringContainsString('Qualificació: N1', $pdf->html);
        Assert::stringContainsString('Base/Import: 120.00', $pdf->html);
        Assert::same(false, str_contains($pdf->html, 'Tipus IVA:'));
    }


    public function testSubstitutionCanRectifyEarlierNegativeRectification(): void
    {
        // AEAT example: a previous R4 of -1,000/-210 was wrong; correct
        // replacement values are -800/-168 (delta +200/+42).
        $pdf = new class implements PdfEngineInterface {
            public string $html = '';
            public function renderHtml(string $html): string
            {
                $this->html = $html;
                return "%PDF-1.4 synthetic\n%%EOF\n";
            }
        };
        $qr = new class implements QrCodePngEncoderInterface {
            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };
        $renderer = new VerifactuFiscalPdfRenderer(
            $pdf,
            $qr,
            new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),
            'G00000000',
            'Associacio PrisMa'
        );

        $snapshot = $this->withFrozenAeat([
            'invoice' => [
                'type' => 'R4',
                'num_visible' => 'R2026/000033',
                'issued_at' => '2026-10-10 11:00:00',
            ],
            'payload' => [
                'type' => 'R4',
                'billing' => ['name' => 'Client', 'nif' => '12345678Z'],
                'totals' => [
                    'total' => '-968.00',
                    'taxable_base' => '-800.00',
                    'iva_import' => '-168.00',
                    'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00',
                ],
                'lines' => [[
                    'concept' => 'Rectificació de rectificativa',
                    'quantity' => '1',
                    'unit_price' => '-800.00',
                    'total' => '-968.00',
                    'taxable_base' => '-800.00',
                    'iva_import' => '-168.00',
                    'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00',
                ]],
                'rectification' => [
                    'mode' => 'SUBSTITUCIO',
                    'reason' => 'ERROR_IMPORT',
                    'original_invoice_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
                    'original_invoice_number' => 'R2026/000001',
                    'invoices' => [[
                        'number' => 'R2026/000001',
                        'issue_date' => '01-10-2026',
                    ]],
                    'original_amounts' => [
                        'taxable_base' => '-1000.00',
                        'iva_import' => '-210.00',
                    ],
                ],
                'aeat' => ['record' => [
                    'TipoFactura' => 'R4',
                    'TipoRectificativa' => 'S',
                    'FacturasRectificadas' => [
                        'IDFacturaRectificada' => [
                            ['NumSerieFactura' => 'R2026/000001'],
                        ],
                    ],
                    'ImporteRectificacion' => [
                        'BaseRectificada' => '-1000.00',
                        'CuotaRectificada' => '-210.00',
                    ],
                ]],
            ],
        ]);

        $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
        Assert::stringContainsString('Per substitució (S)', $pdf->html);
        Assert::stringContainsString('Base rectificada:</strong> -1000.00', $pdf->html);
        Assert::stringContainsString('Variació de base:</strong> 200.00', $pdf->html);
        Assert::stringContainsString('Variació de quota IVA:</strong> 42.00', $pdf->html);
    }

    public function testRejectsTruncatedEngineOutputBeforeCustody(): void
    {
        $pdf = new class implements PdfEngineInterface {
            public string $bytes = '';
            public function renderHtml(string $html): string
            {
                return $this->bytes;
            }
        };
        $qr = new class implements QrCodePngEncoderInterface {
            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };
        $renderer = new VerifactuFiscalPdfRenderer(
            $pdf, $qr,
            new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),
            'G00000000', 'Associacio PrisMa'
        );
        $snapshot = $this->withFrozenAeat([
            'invoice' => ['type' => 'F1', 'num_visible' => 'A-2026-EOF', 'issued_at' => '2026-10-16'],
            'payload' => [
                'type' => 'F1', 'billing' => ['name' => 'Client Sintètic', 'nif' => '12345678Z'],
                'totals' => ['total' => '120.00', 'taxable_base' => '120.00', 'iva_import' => '0.00',
                    'iva_regim' => 'EXEMPT', 'exemption_reason' => 'E1'],
                'lines' => [['concept' => 'Curs sintètic', 'quantity' => '1.00', 'unit_price' => '120.00',
                    'taxable_base' => '120.00', 'iva_import' => '0.00', 'iva_regim' => 'EXEMPT',
                    'iva_pct' => '0.00', 'exemption_reason' => 'E1', 'total' => '120.00']],
            ],
        ]);
        foreach (['', '<html>engine error</html>', '%PDF-1.4', "%PDF-1.7\ntruncated object", '%%EOF'] as $invalid) {
            $pdf->bytes = $invalid;
            Assert::throws(SifException::class, static function () use ($renderer, $snapshot): void {
                $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);
        }
        // Minimal recognizability contract, not a PDF parser or optical check.
        $pdf->bytes = "%PDF-1.4\nsynthetic complete output\n%%EOF\n";
        $result = $renderer->render($snapshot, ['DOCUMENT_TYPE' => 'PDF']);
        Assert::same($pdf->bytes, $result['contents']);
        Assert::same('pdf', $result['extension']);
    }

    public function testUc087PdfUsesOnlyImmutableAeatNifOrIdOtro(): void
    {
        $pdf = new class implements PdfEngineInterface {
            public string $html = '';
            public function renderHtml(string $html): string
            {
                $this->html = $html;
                return "%PDF-1.4 synthetic\n%%EOF\n";
            }
        };
        $qr = new class implements QrCodePngEncoderInterface {
            public function encode(string $payload, string $errorCorrection = 'M'): string
            {
                return "\x89PNG\r\n\x1a\nsynthetic";
            }
        };
        $renderer = new VerifactuFiscalPdfRenderer(
            $pdf,
            $qr,
            new AeatInvoiceQrUrlBuilder('https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'),
            'G00000000',
            'Associacio PrisMa'
        );
        $synthetic = [
            'invoice' => [
                'type' => 'F1',
                'num_visible' => 'A-2026-0887',
                'issued_at' => '2026-10-16 12:00:00',
            ],
            'payload' => [
                'type' => 'F1',
                'billing' => [
                    'name' => 'Société Côte',
                    'nif' => '12345678Z',
                    'id_type' => 'NIF',
                    'country' => 'FR',
                    'address' => 'Rue Synthétique 1',
                    'cp' => '75001',
                    'city' => 'Paris',
                    'province' => '',
                ],
                'totals' => [
                    'total' => '100.00',
                    'taxable_base' => '100.00',
                    'iva_import' => '0.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                ],
                'lines' => [[
                    'concept' => 'Formació sintètica',
                    'quantity' => '1',
                    'unit_price' => '100.00',
                    'taxable_base' => '100.00',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                    'total' => '100.00',
                ]],
            ],
        ];
        $nif = $this->withFrozenAeat($synthetic);
        $nif['payload']['fiscal_snapshot']['invoice']['billing'] = $nif['payload']['billing'];
        $previousGate = getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
        putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
        try {
            $renderer->render($nif, ['DOCUMENT_TYPE' => 'PDF']);
            Assert::stringContainsString('NIF: 12345678Z', $pdf->html);
            Assert::stringContainsString('Société Côte', $pdf->html);

            $other = $nif;
            $other['payload']['billing']['nif'] = 'pA-1234/7';
            $other['payload']['billing']['id_type'] = '03';
            $other['payload']['billing']['id_country'] = 'DE';
            $other['payload']['fiscal_snapshot']['invoice']['billing'] = $other['payload']['billing'];
            $other['payload']['aeat']['record']['Destinatarios']['IDDestinatario'] = [[
                'NombreRazon' => 'Société Côte',
                'IDOtro' => ['CodigoPais' => 'DE', 'IDType' => '03', 'ID' => 'pA-1234/7'],
            ]];
            // A PDF of an ALREADY issued immutable document must not require
            // today's gate to be ON. The identifier choice comes from AEAT.
            $renderer->render($other, ['DOCUMENT_TYPE' => 'PDF']);
            Assert::stringContainsString('IDOtro (03, DE): pA-1234/7', $pdf->html);
            Assert::same(false, str_contains($pdf->html, 'NIF: pA-1234/7'));

            $wrongNumber = $other;
            $wrongNumber['payload']['billing']['nif'] = 'pA-OTHER';
            $wrongNumber['payload']['fiscal_snapshot']['invoice']['billing'] =
                $wrongNumber['payload']['billing'];
            Assert::throws(SifException::class, static function () use ($renderer, $wrongNumber): void {
                $renderer->render($wrongNumber, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);

            $wrongCountry = $other;
            $wrongCountry['payload']['billing']['id_country'] = 'FR';
            $wrongCountry['payload']['fiscal_snapshot']['invoice']['billing'] =
                $wrongCountry['payload']['billing'];
            Assert::throws(SifException::class, static function () use ($renderer, $wrongCountry): void {
                $renderer->render($wrongCountry, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);

            $wrongName = $other;
            $wrongName['payload']['aeat']['record']['Destinatarios']['IDDestinatario'][0]['NombreRazon'] =
                'Other fiscal recipient';
            Assert::throws(SifException::class, static function () use ($renderer, $wrongName): void {
                $renderer->render($wrongName, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);

            $wrongFrozen = $other;
            $wrongFrozen['payload']['fiscal_snapshot']['invoice']['billing']['nif'] = 'SPOOF';
            Assert::throws(SifException::class, static function () use ($renderer, $wrongFrozen): void {
                $renderer->render($wrongFrozen, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);

            $missingFrozen = $other;
            unset($missingFrozen['payload']['fiscal_snapshot']['invoice']['billing']);
            Assert::throws(SifException::class, static function () use ($renderer, $missingFrozen): void {
                $renderer->render($missingFrozen, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);
            $invalidFrozen = $other;
            $invalidFrozen['payload']['fiscal_snapshot']['invoice']['billing'] = 'untrusted';
            Assert::throws(SifException::class, static function () use ($renderer, $invalidFrozen): void {
                $renderer->render($invalidFrozen, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);

            $ambiguous = $other;
            $ambiguous['payload']['aeat']['record']['Destinatarios']['IDDestinatario'][0]['NIF'] =
                '12345678Z';
            Assert::throws(SifException::class, static function () use ($renderer, $ambiguous): void {
                $renderer->render($ambiguous, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);

            $multirecipient = $other;
            $multirecipient['payload']['aeat']['record']['Destinatarios']['IDDestinatario'][] =
                $multirecipient['payload']['aeat']['record']['Destinatarios']['IDDestinatario'][0];
            Assert::throws(SifException::class, static function () use ($renderer, $multirecipient): void {
                $renderer->render($multirecipient, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);

            $missing = $other;
            unset($missing['payload']['aeat']['record']['Destinatarios']);
            Assert::throws(SifException::class, static function () use ($renderer, $missing): void {
                $renderer->render($missing, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);

            // The PDF itself remains fail-closed for malformed historical
            // postal data, even if a caller bypasses the SIF issuance guard.
            foreach (['name', 'address', 'cp', 'city'] as $field) {
                foreach (["\u{200B}", "\u{FEFF}", "\u{00A0}", "\xFF",
                    "A\u{FFFE}B", "A\u{FFFF}B"] as $blank) {
                    $invisible = $nif;
                    $invisible['payload']['billing'][$field] = $blank;
                    $invisible['payload']['fiscal_snapshot']['invoice']['billing'] =
                        $invisible['payload']['billing'];
                    Assert::throws(SifException::class, static function () use ($renderer, $invisible): void {
                        $renderer->render($invisible, ['DOCUMENT_TYPE' => 'PDF']);
                    }, 409);
                }
            }
            $missingProvince = $nif;
            $missingProvince['payload']['billing']['country'] = 'ES';
            $missingProvince['payload']['billing']['province'] = "\u{200B}";
            $missingProvince['payload']['fiscal_snapshot']['invoice']['billing'] =
                $missingProvince['payload']['billing'];
            Assert::throws(SifException::class, static function () use ($renderer, $missingProvince): void {
                $renderer->render($missingProvince, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);

            // ES province is required. Non-ES province is optional, but
            // present invalid Unicode must not turn into replacement glyphs.
            $badEsProvince = $nif;
            $badEsProvince['payload']['billing']['country'] = 'ES';
            $badEsProvince['payload']['billing']['province'] = "Bar\u{FFFE}celona";
            $badEsProvince['payload']['fiscal_snapshot']['invoice']['billing'] =
                $badEsProvince['payload']['billing'];
            Assert::throws(SifException::class, static function () use ($renderer, $badEsProvince): void {
                $renderer->render($badEsProvince, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);
            $badForeignProvince = $nif;
            $badForeignProvince['payload']['billing']['province'] = "Par\u{FFFF}is";
            $badForeignProvince['payload']['fiscal_snapshot']['invoice']['billing'] =
                $badForeignProvince['payload']['billing'];
            Assert::throws(SifException::class, static function () use ($renderer, $badForeignProvince): void {
                $renderer->render($badForeignProvince, ['DOCUMENT_TYPE' => 'PDF']);
            }, 409);
            // F2 contains no Destinatarios; retaining that exemption matters.
            $simplified = $nif;
            $simplified['invoice']['type'] = 'F2';
            $simplified['payload']['type'] = 'F2';
            $simplified['payload']['aeat']['record']['TipoFactura'] = 'F2';
            unset($simplified['payload']['aeat']['record']['Destinatarios']);
            $renderer->render($simplified, ['DOCUMENT_TYPE' => 'PDF']);
            Assert::stringContainsString('Factura simplificada', $pdf->html);
        } finally {
            putenv($previousGate === false
                ? 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED'
                : 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED=' . $previousGate);
        }
    }

    private function withFrozenAeat(array $snapshot): array
    {
        $invoice = $snapshot['invoice'];
        $payload = $snapshot['payload'];
        // Synthetic complete-invoice recipient fields; real data must arrive
        // frozen from the commercial issuance command, never invented by the PDF.
        $payload['billing'] = array_merge([
            'address' => 'Carrer Sintètic 1',
            'cp' => '08001',
            'city' => 'Barcelona',
            'province' => 'Barcelona',
            'country' => 'ES',
        ], (array) ($payload['billing'] ?? []));
        $snapshot['payload']['billing'] = $payload['billing'];
        // The test fixture mirrors immutable issuance data. An intentionally
        // divergent snapshot must be constructed in the individual test.
        $snapshot['payload']['fiscal_snapshot']['invoice']['billing'] = $payload['billing'];
        $fiscalDay = substr((string) $invoice['issued_at'], 0, 10);
        $parts = explode('-', $fiscalDay);
        $details = [];
        foreach ($payload['lines'] as $line) {
            $detail = [
                'Impuesto' => (string) ($line['tax_code'] ?? '01'),
                'ClaveRegimen' => (string) ($line['tax_regime_key'] ?? '01'),
                'BaseImponibleOimporteNoSujeto' => (string) $line['taxable_base'],
            ];
            if (strtoupper((string) ($line['iva_regim'] ?? '')) === 'EXEMPT') {
                $detail['OperacionExenta'] = (string) $line['exemption_reason'];
            } elseif (in_array(strtoupper((string) ($line['iva_regim'] ?? '')), ['NOT_SUBJECT', 'NON_SUBJECT'], true)) {
                $detail['CalificacionOperacion'] = (string) ($line['non_subject_reason'] ?? 'N1');
            } else {
                $detail['CalificacionOperacion'] = (string) ($line['tax_qualification'] ?? 'S1');
                $detail['TipoImpositivo'] = (string) $line['iva_pct'];
                $detail['CuotaRepercutida'] = (string) $line['iva_import'];
            }
            $details[] = $detail;
        }
        $record = [
            'IDFactura' => [
                'IDEmisorFactura' => 'G00000000',
                'NumSerieFactura' => (string) $invoice['num_visible'],
                'FechaExpedicionFactura' => "{$parts[2]}-{$parts[1]}-{$parts[0]}",
            ],
            'TipoFactura' => (string) $invoice['type'],
            'NombreRazonEmisor' => 'Associacio PrisMa',
            'ImporteTotal' => (string) $payload['totals']['total'],
            'CuotaTotal' => (string) $payload['totals']['iva_import'],
            'Desglose' => ['DetalleDesglose' => $details],
        ];

        // Synthetic official AEAT recipient mirrors the invoice selected at
        // issuance; a full PDF must never silently reinterpret its NIF/IDOtro.
        if (!in_array((string) $invoice['type'], ['F2', 'R5'], true)) {
            $record['Destinatarios'] = ['IDDestinatario' => [[
                'NombreRazon' => (string) ($payload['billing']['name'] ?? ''),
                'NIF' => strtoupper((string) ($payload['billing']['nif'] ?? '')),
            ]]];
        }

        $snapshot['payload']['fiscal_snapshot']['issuer']['nif'] = 'G00000000';
        $snapshot['payload']['fiscal_snapshot']['issuer']['name'] = 'Associacio PrisMa';
        $snapshot['payload']['fiscal_snapshot']['issuer']['address'] = 'Carrer de Prova 12';
        $snapshot['payload']['fiscal_snapshot']['issuer']['postal_code'] = '08001';
        $snapshot['payload']['fiscal_snapshot']['issuer']['city'] = 'Barcelona';
        $snapshot['payload']['fiscal_snapshot']['issuer']['province'] = 'Barcelona';
        $snapshot['payload']['fiscal_snapshot']['issuer']['country'] = 'ES';
        $snapshot['payload']['aeat']['record'] = array_replace_recursive(
            $record,
            $snapshot['payload']['aeat']['record'] ?? []
        );

        return $snapshot;
    }


}
