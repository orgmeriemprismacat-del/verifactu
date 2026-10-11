<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Tests\Support\Assert;

/**
 * Official numerical examples; validates the central AEAT mapper only.
 * It does NOT validate the UC-005 business payload or the legal R3 conditions.
 */
final class AeatRectificationExamplesTest
{
    public function testAeatExamplesDistinguishFinalAmountsFromDeltas(): void
    {
        $cases = [
            // description, type, mode, base, VAT, expected total, original base, original VAT
            ['REDUCCIO-S', 'R1', 'SUBSTITUCIO', '800.00', '168.00', '968.00', '1000.00', '210.00'],
            ['REDUCCIO-I', 'R1', 'DIFERENCIES', '-200.00', '-42.00', '-242.00', '1000.00', '210.00'],
            ['AUGMENT-S', 'R1', 'SUBSTITUCIO', '1200.00', '252.00', '1452.00', '1000.00', '210.00'],
            ['AUGMENT-I', 'R1', 'DIFERENCIES', '200.00', '42.00', '242.00', '1000.00', '210.00'],
            // Illustrative R3 amount format; credit uncollectibility must be approved separately.
            ['INC0BRABLE-S', 'R3', 'SUBSTITUCIO', '1000.00', '0.00', '1000.00', '1000.00', '210.00'],
            ['INC0BRABLE-I', 'R3', 'DIFERENCIES', '0.00', '-210.00', '-210.00', '1000.00', '210.00'],
            ['RECTIFICAR-R-S', 'R4', 'SUBSTITUCIO', '-800.00', '-168.00', '-968.00', '-1000.00', '-210.00'],
            ['RECTIFICAR-R-I', 'R4', 'DIFERENCIES', '200.00', '42.00', '242.00', '-1000.00', '-210.00'],
            ['RECTIFICAR-R-MENYS-S', 'R4', 'SUBSTITUCIO', '-1200.00', '-252.00', '-1452.00', '-1000.00', '-210.00'],
            ['RECTIFICAR-R-MENYS-I', 'R4', 'DIFERENCIES', '-200.00', '-42.00', '-242.00', '-1000.00', '-210.00'],
            ['RECTIFICAR-R-SIGNE-S', 'R4', 'SUBSTITUCIO', '500.00', '105.00', '605.00', '-1000.00', '-210.00'],
            ['RECTIFICAR-R-SIGNE-I', 'R4', 'DIFERENCIES', '1500.00', '315.00', '1815.00', '-1000.00', '-210.00'],
        ];

        foreach ($cases as [$label, $type, $mode, $base, $vat, $total, $sourceBase, $sourceVat]) {
            $invoice = $this->invoice($label, $type, $mode, $base, $vat, $total, $sourceBase, $sourceVat);
            $fields = (new FiscalMapper())->map($invoice)['aeat_fields'];
            $detail = $fields['Desglose']['DetalleDesglose'][0];

            Assert::same($type, $fields['TipoFactura']);
            Assert::same($mode === 'SUBSTITUCIO' ? 'S' : 'I', $fields['TipoRectificativa']);
            Assert::same($base, $detail['BaseImponibleOimporteNoSujeto']);
            Assert::same($vat, $detail['CuotaRepercutida']);
            Assert::same($total, $fields['ImporteTotal']);
            Assert::same($vat, $fields['CuotaTotal']);
            Assert::same('01-05-2024', $fields['FechaOperacion']);
            Assert::same('07-05-2024', $fields['FacturasRectificadas']['IDFacturaRectificada'][0]['FechaExpedicionFactura']);

            if ($mode === 'SUBSTITUCIO') {
                Assert::same($sourceBase, $fields['ImporteRectificacion']['BaseRectificada']);
                Assert::same($sourceVat, $fields['ImporteRectificacion']['CuotaRectificada']);
            } else {
                Assert::same(false, array_key_exists('ImporteRectificacion', $fields));
            }
        }
    }

    private function invoice(
        string $label,
        string $type,
        string $mode,
        string $base,
        string $vat,
        string $total,
        string $sourceBase,
        string $sourceVat
    ): array {
        return [
            'version' => 1,
            'invoice' => [
                'number' => 'R2026/999991',
                'type' => $type,
                'issued_at' => '2026-10-10T18:00:00+02:00',
                'operation_date' => '2024-05-01',
                'description' => $label,
                'billing' => ['name' => 'CLIENT PROVA', 'nif' => '12345678Z'],
                'totals' => [
                    'import_base' => $base,
                    'taxable_base' => $base,
                    'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00',
                    'iva_import' => $vat,
                    'total' => $total,
                ],
                'lines' => [[
                    'concept' => $label,
                    'base' => $base,
                    'taxable_base' => $base,
                    'iva_regim' => 'GENERAL',
                    'iva_pct' => '21.00',
                    'iva_import' => $vat,
                    'tax_qualification' => 'S1',
                    'total' => $total,
                ]],
                'rectification' => [
                    'mode' => $mode,
                    'invoices' => [[
                        'number' => 'A2024/000001',
                        'issue_date' => '2024-05-07',
                    ]],
                    'original_amounts' => [
                        'taxable_base' => $sourceBase,
                        'iva_import' => $sourceVat,
                    ],
                ],
            ],
            'issuer' => ['name' => 'ASSOCIACIO PROVA', 'nif' => 'G12345678'],
            'system' => [
                'producer_name' => 'ASSOCIACIO PROVA',
                'producer_nif' => 'G12345678',
                'name' => 'SIF PROVES',
                'id' => 'PM',
                'version' => 'test',
                'installation_id' => 'UNIT-TEST',
            ],
        ];
    }
}
