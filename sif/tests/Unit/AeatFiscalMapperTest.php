<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\AeatFiscalMapper;
use Prisma\Sif\Tests\Support\Assert;

final class AeatFiscalMapperTest
{
    public function testBuildsExemptBreakdownOnlyFromSealedSnapshot(): void
    {
        $mapper = new AeatFiscalMapper();
        $payload = $mapper->sealAndMap($this->payload());

        Assert::same('E1', $payload['aeat_fields']['Desglose']['DetalleDesglose'][0]['OperacionExenta']);
        Assert::same('100.00', $payload['aeat_fields']['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto']);
        Assert::same(
            hash(
                'sha256',
                json_encode(
                    array_diff_key($payload['fiscal_snapshot'], ['snapshot_hash' => true]),
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
                )
            ),
            $payload['fiscal_snapshot']['snapshot_hash']
        );
    }

    public function testAppliesAccreditedE1ToLegacyExemptLineWithoutReason(): void
    {
        $payload = $this->payload();
        unset($payload['lines'][0]['exemption_reason'], $payload['totals']['exemption_reason']);

        $mapped = (new AeatFiscalMapper())->sealAndMap($payload);

        Assert::same('E1', $mapped['fiscal_snapshot']['lines'][0]['exemption_reason']);
        Assert::same('E1', $mapped['fiscal_snapshot']['totals']['exemption_reason']);
        Assert::same('E1', $mapped['aeat_fields']['Desglose']['DetalleDesglose'][0]['OperacionExenta']);
    }

    public function testBuildsTaxableBreakdownAndChecksArithmetic(): void
    {
        $payload = $this->payload();
        $payload['totals'] = [
            'import_base' => '100.00',
            'discount' => '0.00',
            'taxable_base' => '100.00',
            'iva_regim' => 'GENERAL',
            'iva_pct' => '21.00',
            'iva_import' => '21.00',
            'total' => '121.00',
        ];
        $payload['lines'][0] = array_merge($payload['lines'][0], [
            'unit_price' => '100.00',
            'base' => '100.00',
            'taxable_base' => '100.00',
            'iva_regim' => 'GENERAL',
            'iva_pct' => '21.00',
            'iva_import' => '21.00',
            'total' => '121.00',
        ]);
        unset($payload['lines'][0]['exemption_reason']);

        $mapped = (new AeatFiscalMapper())->sealAndMap($payload);
        $detail = $mapped['aeat_fields']['Desglose']['DetalleDesglose'][0];

        Assert::same('S1', $detail['CalificacionOperacion']);
        Assert::same('21.00', $detail['TipoImpositivo']);
        Assert::same('21.00', $detail['CuotaRepercutida']);
    }

    public function testRectificationRequiresImmutableOriginalMetadata(): void
    {
        $payload = $this->payload();
        $payload['series'] = 'R';
        $payload['type'] = 'R1';

        Assert::throws(
            SifException::class,
            static fn () => (new AeatFiscalMapper())->sealAndMap($payload)
        );

        $payload['aeat_fields'] = [
            'TipoRectificativa' => 'I',
            'FacturasRectificadas' => [
                'IDFacturaRectificada' => [[
                    'IDEmisorFactura' => 'G00000001',
                    'NumSerieFactura' => 'A2026/000001',
                    'FechaExpedicionFactura' => '04-10-2026',
                ]],
            ],
        ];

        $mapped = (new AeatFiscalMapper())->sealAndMap($payload);
        Assert::same('I', $mapped['aeat_fields']['TipoRectificativa']);
        Assert::same(
            'A2026/000001',
            $mapped['aeat_fields']['FacturasRectificadas']['IDFacturaRectificada'][0]['NumSerieFactura']
        );
    }

    private function payload(): array
    {
        return [
            'idempotency_key' => 'TEST|AEAT|MAPPER|1',
            'series' => 'A',
            'type' => 'F1',
            'source_channel' => 'INTRANET',
            'billing' => ['name' => 'Client Test', 'nif' => '12345678Z'],
            'aeat_header' => [
                'ObligadoEmision' => [
                    'NombreRazon' => 'PrisMa Test',
                    'NIF' => 'G00000001',
                ],
            ],
            'totals' => [
                'import_base' => '100.00',
                'discount' => '0.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'exemption_reason' => 'E1',
                'total' => '100.00',
            ],
            'lines' => [[
                'concept' => 'Curs',
                'quantity' => '1.00',
                'unit_price' => '100.00',
                'base' => '100.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'exemption_reason' => 'E1',
                'total' => '100.00',
            ]],
        ];
    }
}
