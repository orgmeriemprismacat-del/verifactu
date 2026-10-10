<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Aeat\XmlCodec;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\ManualRectificationPayloadBuilder;
use Prisma\Sif\Tests\Support\Assert;

final class ManualRectificationPayloadBuilderTest
{
    public function testBuildsNormalizedRectificationSnapshotFromOriginalInvoice(): void
    {
        $payload = (new ManualRectificationPayloadBuilder())->forOriginalInvoice($this->invoice(), [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
            'concept' => 'Rectificacio parcial curs',
            'detail' => 'Retorn parcial per baixa',
            'created_by' => 'adam',
        ]);

        (new InvoicePayloadValidator())->validate($payload);

        Assert::same('R1', $payload['type']);
        Assert::same('-40.00', $payload['totals']['taxable_base']);
        Assert::same('E1', $payload['lines'][0]['exemption_reason']);
        Assert::same(0, $payload['relations'][0]['visible_alumne']);
        Assert::same('DEVOLUCIO_PARCIAL', $payload['rectification']['reason']);
        Assert::same('original-uuid', $payload['rectification']['original_invoice_uuid']);
        Assert::same('A2026/000001', $payload['rectification']['original_invoice_number']);
        Assert::same('DIFERENCIES', $payload['rectification']['mode']);
        Assert::same('A2026/000001', $payload['rectification']['invoices'][0]['number']);
        Assert::same('2026-10-01 10:00:00', $payload['rectification']['invoices'][0]['issue_date']);
        Assert::same(false, array_key_exists('aeat_fields', $payload));
        Assert::same(false, array_key_exists('aeat_header', $payload));
    }

    public function testUsesImmutableOriginalAeatOnlyAsNormalizedFiscalSource(): void
    {
        $payload = (new ManualRectificationPayloadBuilder())->forOriginalInvoice(
            $this->invoice(),
            [
                'amount' => '-40.00',
                'reason' => 'DEVOLUCIO_PARCIAL',
                'mode' => 'DIFERENCIES',
            ],
            $this->officialOriginal()
        );

        Assert::same(
            '89890001K',
            $payload['rectification']['invoices'][0]['issuer_nif']
        );
        Assert::same(
            'A2026/000001',
            $payload['rectification']['invoices'][0]['number']
        );
        Assert::same(
            '01-10-2026',
            $payload['rectification']['invoices'][0]['issue_date']
        );
        Assert::same('E1', $payload['lines'][0]['exemption_reason']);
        Assert::same('01', $payload['lines'][0]['tax_code']);
        Assert::same('01', $payload['lines'][0]['tax_regime_key']);
        Assert::same(false, array_key_exists('aeat_fields', $payload));
    }

    public function testBuildsNormalizedSubstitutionOriginalAmounts(): void
    {
        $payload = (new ManualRectificationPayloadBuilder())->forOriginalInvoice(
            $this->invoice(),
            [
                'amount' => '100.00',
                'reason' => 'ERROR_IMPORT',
                'mode' => 'SUBSTITUCIO',
            ],
            $this->officialOriginal()
        );

        Assert::same('SUBSTITUCIO', $payload['rectification']['mode']);
        Assert::same('120.00', $payload['rectification']['original_amounts']['taxable_base']);
        Assert::same('0.00', $payload['rectification']['original_amounts']['iva_import']);
    }

    public function testRejectsMultipleOriginalTaxDetailsWithoutNormalizedLines(): void
    {
        $original = $this->officialOriginal();
        $original['record']['Desglose']['DetalleDesglose'][] = [
            'Impuesto' => '01',
            'ClaveRegimen' => '01',
            'CalificacionOperacion' => 'S1',
            'TipoImpositivo' => '21.00',
            'BaseImponibleOimporteNoSujeto' => '10.00',
            'CuotaRepercutida' => '2.10',
        ];

        Assert::throws(SifException::class, function () use ($original): void {
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice(
                $this->invoice(),
                [
                    'amount' => '-40.00',
                    'reason' => 'ERROR_IMPORT',
                    'mode' => 'DIFERENCIES',
                ],
                $original
            );
        }, 422);
    }

    public function testRejectsNativeAeatBreakdownInput(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice(
                $this->invoice(),
                [
                    'amount' => '-40.00',
                    'reason' => 'ERROR_IMPORT',
                    'mode' => 'DIFERENCIES',
                    'aeat_desglose' => ['DetalleDesglose' => []],
                ]
            );
        }, 422);
    }

    public function testRejectsZeroRectificationAmount(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($this->invoice(), [
                'amount' => '0',
                'reason' => 'ERROR_DADES',
                'mode' => 'DIFERENCIES',
            ]);
        }, 422);
    }

    public function testPreservesOriginalExemptionReasonForAmountOnlyRectification(): void
    {
        $payload = (new ManualRectificationPayloadBuilder())->forOriginalInvoice($this->invoice([
            'IVA_REGIM' => 'EXEMPT',
            'IVA_PCT' => '0.00',
            'IVA_IMPORT' => '0.00',
            'CAUSA_EXEMPCIO_NO_SUBJECTA' => 'E1',
        ]), [
            'amount' => '-40.00',
            'reason' => 'DEVOLUCIO_PARCIAL',
            'mode' => 'DIFERENCIES',
        ]);

        Assert::same('EXEMPT', $payload['totals']['iva_regim']);
        Assert::same('0.00', $payload['totals']['iva_pct']);
        Assert::same('0.00', $payload['totals']['iva_import']);
        Assert::same('E1', $payload['totals']['exemption_reason']);
        Assert::same('E1', $payload['lines'][0]['exemption_reason']);
    }

    public function testRejectsTaxedOriginalWhenOnlyAmbiguousAmountIsProvided(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($this->invoice([
                'IVA_REGIM' => 'GENERAL',
                'IVA_PCT' => '21.00',
                'IVA_IMPORT' => '21.00',
            ]), [
                'amount' => '-121.00',
                'reason' => 'AJUST_IMPORT',
                'mode' => 'DIFERENCIES',
            ]);
        }, 422);
    }

    public function testAcceptsExplicitFiscalBlockForTaxedRectification(): void
    {
        $payload = (new ManualRectificationPayloadBuilder())->forOriginalInvoice($this->invoice([
            'IVA_REGIM' => 'GENERAL',
            'IVA_PCT' => '21.00',
            'IVA_IMPORT' => '21.00',
        ]), [
            'amount' => '-121.00',
            'reason' => 'AJUST_IMPORT',
            'mode' => 'DIFERENCIES',
            'fiscal' => [
                'import_base' => '-100.00',
                'taxable_base' => '-100.00',
                'iva_regim' => 'GENERAL',
                'iva_pct' => '21.00',
                'iva_import' => '-21.00',
                'total' => '-121.00',
            ],
        ]);

        (new InvoicePayloadValidator())->validate($payload);

        Assert::same('-100.00', $payload['totals']['import_base']);
        Assert::same('-100.00', $payload['totals']['taxable_base']);
        Assert::same('GENERAL', $payload['totals']['iva_regim']);
        Assert::same('21.00', $payload['totals']['iva_pct']);
        Assert::same('-21.00', $payload['totals']['iva_import']);
        Assert::same('-121.00', $payload['totals']['total']);
        Assert::same('-21.00', $payload['lines'][0]['iva_import']);
    }

    public function testRejectsInconsistentExplicitFiscalBlock(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($this->invoice(), [
                'amount' => '-120.00',
                'reason' => 'AJUST_IMPORT',
                'mode' => 'DIFERENCIES',
                'fiscal' => [
                    'import_base' => '-100.00',
                    'taxable_base' => '-100.00',
                    'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00',
                    'iva_import' => '-21.00',
                    'total' => '-120.00',
                ],
            ]);
        }, 422);
    }

    public function testSubstitutionCanCarryCorrectedBillingSnapshot(): void
    {
        $payload = (new ManualRectificationPayloadBuilder())->forOriginalInvoice($this->invoice(), [
            'amount' => '-120.00',
            'reason' => 'CANVI_RECEPTOR',
            'mode' => 'SUBSTITUCIO',
            'billing' => [
                'nom_rao' => 'Empresa Correcta SL',
                'nif_cif' => 'B12345678',
                'adreca' => 'Carrer Fiscal 2',
                'poblacio' => 'Girona',
            ],
        ]);

        Assert::same('Empresa Correcta SL', $payload['billing']['name']);
        Assert::same('B12345678', $payload['billing']['nif']);
        Assert::same('Carrer Fiscal 2', $payload['billing']['address']);
        Assert::same('Girona', $payload['billing']['city']);
        Assert::same('08001', $payload['billing']['cp']);
    }

    public function testDifferencesModeRejectsBillingMutation(): void
    {
        Assert::throws(SifException::class, function (): void {
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($this->invoice(), [
                'amount' => '-40.00',
                'reason' => 'AJUST_IMPORT',
                'mode' => 'DIFERENCIES',
                'billing' => [
                    'name' => 'Un altre receptor',
                ],
            ]);
        }, 422);
    }


    public function testRejectsForeignImmutableOriginalAeatIdentity(): void
    {
        $original = $this->officialOriginal();
        $original['record']['IDFactura']['NumSerieFactura'] = 'A2026/999999';

        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice(
                $this->invoice(),
                ['amount' => '100.00', 'reason' => 'ERROR_IMPORT', 'mode' => 'SUBSTITUCIO'],
                $original
            ), 422);

        $original = $this->officialOriginal();
        $original['record']['IDFactura']['FechaExpedicionFactura'] = '02-10-2026';

        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice(
                $this->invoice(),
                ['amount' => '100.00', 'reason' => 'ERROR_IMPORT', 'mode' => 'SUBSTITUCIO'],
                $original
            ), 422);
    }

    public function testRejectsSubstitutionWhenStoredAmountsDisagreeWithImmutableAeatAlta(): void
    {
        $invoice = $this->invoice(['BASE_IMPOSABLE' => '100.00']);
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice(
                $invoice,
                ['amount' => '110.00', 'reason' => 'ERROR_IMPORT', 'mode' => 'SUBSTITUCIO'],
                $this->officialOriginal()
            ), 422);

        $original = $this->officialOriginal();
        $original['record']['Desglose']['DetalleDesglose'] = [];
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice(
                $this->invoice(),
                ['amount' => '110.00', 'reason' => 'ERROR_IMPORT', 'mode' => 'SUBSTITUCIO'],
                $original
            ), 422);
    }

    public function testManualRectificationFlowsThroughOfficialAeatMapperAndXmlForIAndS(): void
    {
        foreach ([
            ['DIFERENCIES', '-40.00', 'I'],
            ['SUBSTITUCIO', '100.00', 'S'],
        ] as [$mode, $amount, $officialMode]) {
            $payload = (new ManualRectificationPayloadBuilder())->forOriginalInvoice(
                $this->invoice(),
                ['amount' => $amount, 'reason' => 'ERROR_IMPORT', 'mode' => $mode, 'type' => 'R4'],
                $this->officialOriginal()
            );
            (new InvoicePayloadValidator())->validate($payload);

            $mapped = (new FiscalMapper())->map([
                'version' => 1,
                'invoice' => [
                    'number' => 'R2026/000099',
                    'type' => $payload['type'],
                    'issued_at' => '2026-10-10T18:00:00+02:00',
                    'operation_date' => '2026-10-01',
                    'description' => $payload['operation_description'],
                    'billing' => $payload['billing'],
                    'totals' => $payload['totals'],
                    'lines' => $payload['lines'],
                    'rectification' => $payload['rectification'],
                    'source_channel' => 'INTRANET',
                    'source_type' => 'RECTIFICATIVA',
                ],
                'issuer' => ['name' => 'Associacio PrisMa', 'nif' => '89890001K'],
                'system' => [
                    'producer_name' => 'Associacio PrisMa',
                    'producer_nif' => '89890001K',
                    'name' => 'SIF PrisMa TEST',
                    'id' => 'PM',
                    'version' => 'test',
                    'installation_id' => 'LOCAL-TEST',
                ],
            ]);

            $fields = $mapped['aeat_fields'];
            Assert::same('R4', $fields['TipoFactura']);
            Assert::same($officialMode, $fields['TipoRectificativa']);
            Assert::same(
                'A2026/000001',
                $fields['FacturasRectificadas']['IDFacturaRectificada'][0]['NumSerieFactura']
            );
            Assert::same($amount, $fields['ImporteTotal']);
            Assert::same($amount, $fields['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto']);
            Assert::same('E1', $fields['Desglose']['DetalleDesglose'][0]['OperacionExenta']);

            if ($officialMode === 'S') {
                Assert::same('120.00', $fields['ImporteRectificacion']['BaseRectificada']);
                Assert::same('0.00', $fields['ImporteRectificacion']['CuotaRectificada']);
            } else {
                Assert::same(false, array_key_exists('ImporteRectificacion', $fields));
            }

            $record = (new RecordFactory())->freeze(
                'RegistroAlta',
                $mapped['aeat_header'],
                $fields,
                null,
                new \DateTimeImmutable('2026-10-10T18:00:00+02:00')
            );
            $xml = (new XmlCodec())->request($record);
            Assert::stringContainsString(
                '<sf:TipoRectificativa>' . $officialMode . '</sf:TipoRectificativa>',
                $xml
            );
        }
    }

    public function testExplicitMixedFiscalLinesMapToTwoAeatDesgloses(): void
    {
        $original = $this->officialOriginal();
        $original['record']['Desglose']['DetalleDesglose'][] = [
            'Impuesto' => '01',
            'ClaveRegimen' => '01',
            'CalificacionOperacion' => 'S1',
            'TipoImpositivo' => '21.00',
            'BaseImponibleOimporteNoSujeto' => '20.00',
            'CuotaRepercutida' => '4.20',
        ];
        $input = $this->mixedInput();
        $invoice = $this->invoice(['BASE_IMPOSABLE' => '140.00', 'IVA_IMPORT' => '4.20']);
        $payload = (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $input, $original);
        (new InvoicePayloadValidator())->validate($payload);

        Assert::same(2, count($payload['lines']));
        Assert::same('-50.00', $payload['lines'][0]['taxable_base']);
        Assert::same('E1', $payload['lines'][0]['exemption_reason']);
        Assert::same('-2.10', $payload['lines'][1]['iva_import']);
        Assert::same('S1', $payload['lines'][1]['tax_qualification']);
        Assert::same('MIXED', $payload['totals']['iva_regim']);

        $mapped = (new FiscalMapper())->map([
            'version' => 1,
            'invoice' => [
                'number' => 'R2026/000101',
                'type' => $payload['type'],
                'issued_at' => '2026-10-10T18:00:00+02:00',
                'description' => $payload['operation_description'],
                'billing' => $payload['billing'],
                'totals' => $payload['totals'],
                'lines' => $payload['lines'],
                'rectification' => $payload['rectification'],
            ],
            'issuer' => ['name' => 'Associacio PrisMa', 'nif' => '89890001K'],
            'system' => [
                'producer_name' => 'Associacio PrisMa',
                'producer_nif' => '89890001K',
                'name' => 'SIF PrisMa TEST',
                'id' => 'PM',
                'version' => 'test',
                'installation_id' => 'LOCAL-TEST',
            ],
        ]);
        $details = $mapped['aeat_fields']['Desglose']['DetalleDesglose'];
        Assert::same(2, count($details));
        Assert::same('-50.00', $details[0]['BaseImponibleOimporteNoSujeto']);
        Assert::same('E1', $details[0]['OperacionExenta']);
        Assert::same('-10.00', $details[1]['BaseImponibleOimporteNoSujeto']);
        Assert::same('-2.10', $details[1]['CuotaRepercutida']);
        Assert::same('-62.10', $mapped['aeat_fields']['ImporteTotal']);
    }

    public function testExplicitFiscalLinesRejectMissingEvidenceAndInconsistentTaxes(): void
    {
        $original = $this->officialOriginal();
        $invoice = $this->invoice();
        $input = $this->mixedInput();

        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $input, null), 422);

        $bad = $input;
        unset($bad['reference']);
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $bad, $original), 422);

        $bad = $input;
        unset($bad['type']);
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $bad, $original), 422);

        $foreignType = $original;
        $foreignType['record']['TipoFactura'] = 'R1';
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $input, $foreignType), 422);

        $bad = $input;
        $bad['fiscal_lines'][1]['total'] = '-12.11';
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $bad, $original), 422);

        $bad = $input;
        $bad['fiscal_lines'][0]['tax_code'] = null;
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $bad, $original), 422);

        $bad = $input;
        $bad['fiscal_lines'][1]['iva_pct'] = '-21.00';
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $bad, $original), 422);

        $bad = $input;
        $bad['fiscal_lines'][0]['aeat_fields'] = ['TipoFactura' => 'R5'];
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $bad, $original), 422);

        $bad = $input;
        $bad['fiscal_lines'][0]['taxable_base'] = '-50.001';
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $bad, $original), 422);

        $bad = $input;
        $bad['fiscal']['taxable_base'] = '-60.001';
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $bad, $original), 422);

        $bad = $input;
        $bad['fiscal']['iva_regim'] = 'EXEMPT';
        Assert::throws(SifException::class, fn () =>
            (new ManualRectificationPayloadBuilder())->forOriginalInvoice($invoice, $bad, $original), 422);
    }

    private function mixedInput(): array
    {
        return [
            'reference' => 'MIXED|UC005|TEST-01',
            'amount' => '-62.10',
            'reason' => 'AJUST_IMPORT',
            'mode' => 'DIFERENCIES',
            'type' => 'R4',
            'fiscal' => [
                'import_base' => '-60.00',
                'taxable_base' => '-60.00',
                'iva_regim' => 'MIXED',
                'iva_pct' => '0.00',
                'iva_import' => '-2.10',
                'total' => '-62.10',
            ],
            'fiscal_lines' => [
                [
                    'concept' => 'Ajust curs exempt',
                    'taxable_base' => '-50.00',
                    'iva_regim' => 'EXEMPT',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '-50.00',
                    'exemption_reason' => 'E1',
                    'tax_code' => '01',
                    'tax_regime_key' => '01',
                ],
                [
                    'concept' => 'Ajust servei subjecte',
                    'taxable_base' => '-10.00',
                    'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00',
                    'iva_import' => '-2.10',
                    'total' => '-12.10',
                    'tax_qualification' => 'S1',
                    'tax_code' => '01',
                    'tax_regime_key' => '01',
                ],
            ],
        ];
    }

    private function invoice(array $overrides = []): array
    {
        return array_replace([
            'ID' => 100,
            'UUID_FACTURA' => 'original-uuid',
            'NUM_VISIBLE' => 'A2026/000001',
            'ANY_FACT' => 2026,
            'DATA_EMISSIO' => '2026-10-01 10:00:00',
            'BILLING_NOM_RAO' => 'Client Exemple',
            'BILLING_NIF_CIF' => '12345678Z',
            'BILLING_ADRECA' => 'Carrer Exemple 1',
            'BILLING_CP' => '08001',
            'BILLING_POBLACIO' => 'Barcelona',
            'BILLING_PROVINCIA' => 'Barcelona',
            'BILLING_PAIS' => 'ES',
            'BILLING_EMAIL' => 'client@example.test',
            'BASE_IMPOSABLE' => '120.00',
            'IVA_REGIM' => 'EXEMPT',
            'IVA_PCT' => '0.00',
            'IVA_IMPORT' => '0.00',
            'CAUSA_EXEMPCIO_NO_SUBJECTA' => 'E1',
        ], $overrides);
    }

    private function officialOriginal(): array
    {
        return [
            'type' => 'RegistroAlta',
            'header' => [
                'ObligadoEmision' => [
                    'NombreRazon' => 'PRISMA FORMACIO',
                    'NIF' => '89890001K',
                ],
            ],
            'record' => [
                'IDFactura' => [
                    'IDEmisorFactura' => '89890001K',
                    'NumSerieFactura' => 'A2026/000001',
                    'FechaExpedicionFactura' => '01-10-2026',
                ],
                'TipoFactura' => 'F1',
                'DescripcionOperacion' => 'Curs original',
                'Desglose' => [
                    'DetalleDesglose' => [[
                        'Impuesto' => '01',
                        'ClaveRegimen' => '01',
                        'OperacionExenta' => 'E1',
                        'BaseImponibleOimporteNoSujeto' => '120.00',
                    ]],
                ],
                'CuotaTotal' => '0.00',
                'ImporteTotal' => '120.00',
            ],
        ];
    }
}
