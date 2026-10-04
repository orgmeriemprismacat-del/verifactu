<?php

namespace Prisma\Sif\Tests\Unit;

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

    private function invoice(): array
    {
        return [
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
        ];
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
