<?php

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\{
    AeatEnvironmentPolicy,
    AeatInvoiceRecordMapper,
    VerifactuQrUrlBuilder
};
use Prisma\Sif\Tests\Support\{Assert, Fixtures};

final class AeatCentralMappingTest
{
    public function testMapsExemptInvoiceFromImmutablePayloadWithoutChannelAeatFields(): void
    {
        $payload = Fixtures::invoicePayload();
        $mapper = new AeatInvoiceRecordMapper(
            'G17881988',
            'Associacio PrisMa',
            'SIF PrisMa',
            'PM',
            '1.0.0',
            'PRE-01',
            'E1'
        );

        $mapped = $mapper->map($payload);

        Assert::same('G17881988', $mapped['header']['ObligadoEmision']['NIF']);
        Assert::same('SIF PrisMa', $mapped['fields']['SistemaInformatico']['NombreSistemaInformatico']);
        Assert::same('PM', $mapped['fields']['SistemaInformatico']['IdSistemaInformatico']);
        Assert::same('E1', $mapped['fields']['Desglose']['DetalleDesglose'][0]['OperacionExenta']);
        Assert::same('120.00', $mapped['fields']['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto']);
        Assert::same(false, array_key_exists('aeat_fields', $payload));
    }

    public function testExemptionReasonIsNeverGuessedWhenNotConfigured(): void
    {
        $payload = Fixtures::invoicePayload();
        $mapper = new AeatInvoiceRecordMapper(
            'G17881988',
            'Associacio PrisMa',
            'SIF PrisMa',
            'PM',
            '1.0.0',
            'PRE-01'
        );

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $mapper->map($payload)
        );
    }

    public function testRectificationMapsOriginalInvoiceAndMethod(): void
    {
        $payload = Fixtures::invoicePayload([
            'series' => 'R',
            'type' => 'R1',
            'rectification' => [
                'mode' => 'SUBSTITUCIO',
                'invoices' => [[
                    'issuer_nif' => 'G17881988',
                    'number' => 'A2026/000001',
                    'issue_date' => '2026-10-01',
                ]],
                'base_rectified' => '120.00',
                'quota_rectified' => '0.00',
            ],
        ]);

        $mapper = new AeatInvoiceRecordMapper(
            'G17881988',
            'Associacio PrisMa',
            'SIF PrisMa',
            'PM',
            '1.0.0',
            'PRE-01',
            'E1'
        );
        $fields = $mapper->map($payload)['fields'];

        Assert::same('S', $fields['TipoRectificativa']);
        Assert::same(
            'A2026/000001',
            $fields['FacturasRectificadas']['IDFacturaRectificada'][0]['NumSerieFactura']
        );
        Assert::same('120.00', $fields['ImporteRectificacion']['BaseRectificada']);
    }

    public function testF2AndR5NeverEmitDestinatarios(): void
    {
        foreach ([
            ['series' => 'A', 'type' => 'F2'],
            ['series' => 'R', 'type' => 'R5', 'rectification' => [
                'mode' => 'DIFERENCIES',
                'invoices' => [[
                    'number' => 'A2026/000001',
                    'issue_date' => '2026-10-01',
                ]],
            ]],
        ] as $override) {
            $payload = Fixtures::invoicePayload($override);
            $mapper = new AeatInvoiceRecordMapper(
                'G17881988',
                'Associacio PrisMa',
                'SIF PrisMa',
                'PM',
                '1.0.0',
                'PRE-01',
                'E1'
            );
            $fields = $mapper->map($payload)['fields'];
            Assert::same(false, array_key_exists('Destinatarios', $fields));
        }
    }

    public function testRejectsExemptionIncompatibleWithCurrentIvaRegime(): void
    {
        $payload = Fixtures::invoicePayload([
            'totals' => ['exemption_reason' => 'E2'],
            'lines' => [[
                'exemption_reason' => 'E2',
            ]],
        ]);
        $mapper = new AeatInvoiceRecordMapper(
            'G17881988',
            'Associacio PrisMa',
            'SIF PrisMa',
            'PM',
            '1.0.0',
            'PRE-01'
        );

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $mapper->map($payload)
        );
    }

    public function testF3RemainsOutsidePrisMaScope(): void
    {
        $payload = Fixtures::invoicePayload(['type' => 'F3']);
        $mapper = new AeatInvoiceRecordMapper(
            'G17881988',
            'Associacio PrisMa',
            'SIF PrisMa',
            'PM',
            '1.0.0',
            'PRE-01',
            'E1'
        );

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $mapper->map($payload)
        );
    }

    public function testQrUrlUsesCorrectEnvironmentAndRfc3986Encoding(): void
    {
        $builder = new VerifactuQrUrlBuilder();

        Assert::same(
            'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
            . '?nif=G17881988&numserie=A2026%2F000001%26X&fecha=04-10-2026&importe=120.00',
            $builder->build(
                'preproduction',
                'G17881988',
                'A2026/000001&X',
                '2026-10-04',
                '120'
            )
        );

        Assert::same(
            'https://www2.agenciatributaria.gob.es/wlpl/TIKE-CONT/ValidarQR'
            . '?nif=G17881988&numserie=A2026%2F000001&fecha=04-10-2026&importe=120.00',
            $builder->build(
                'production',
                'G17881988',
                'A2026/000001',
                '04-10-2026',
                '120.00'
            )
        );
    }

    public function testProductionTransportNeedsProductionEndpointAndApprovedGate(): void
    {
        $policy = new AeatEnvironmentPolicy();

        Assert::same(
            true,
            $policy->endpointAllowed(
                'preproduction',
                AeatEnvironmentPolicy::TEST_ENDPOINTS[0],
                ''
            )
        );
        Assert::same(
            false,
            $policy->endpointAllowed(
                'preproduction',
                AeatEnvironmentPolicy::PRODUCTION_ENDPOINTS[0],
                'APPROVED'
            )
        );
        Assert::same(
            false,
            $policy->endpointAllowed(
                'production',
                AeatEnvironmentPolicy::PRODUCTION_ENDPOINTS[0],
                ''
            )
        );
        Assert::same(
            true,
            $policy->endpointAllowed(
                'production',
                AeatEnvironmentPolicy::PRODUCTION_ENDPOINTS[0],
                'APPROVED'
            )
        );
    }
}
