<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Service\AeatInvoiceRecordMapper;
use Prisma\Sif\Tests\Support\{Assert, Fixtures, TestDatabase};

final class AeatInvoiceRecordMapperTest
{
    public function testMapsPersistedExemptInvoiceAndIgnoresChannelAeatFields(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'AEAT-MAPPER-PERSISTED-1',
                'aeat_fields' => [
                    'DescripcionOperacion' => 'MUST NOT BE TRUSTED',
                ],
            ])
        );

        $mapper = new AeatInvoiceRecordMapper(
            'G17881988',
            'Associacio PrisMa',
            [
                'system_name' => 'SIF PrisMa',
                'system_id' => 'PM',
                'system_version' => '1.0.0',
                'installation_id' => 'PRE-01',
            ],
            'E1'
        );

        $mapped = $mapper->mapPersisted($db, $invoice['uuid_factura']);
        $fields = $mapped['fields'];

        Assert::same('G17881988', $fields['IDFactura']['IDEmisorFactura']);
        Assert::same($invoice['num_visible'], $fields['IDFactura']['NumSerieFactura']);
        Assert::same('F1', $fields['TipoFactura']);
        Assert::same('Curs individual', $fields['DescripcionOperacion']);
        Assert::same('E1', $fields['Desglose']['DetalleDesglose'][0]['OperacionExenta']);
        Assert::same('120.00', $fields['Desglose']['DetalleDesglose'][0]['BaseImponibleOimporteNoSujeto']);
        Assert::same('PM', $fields['SistemaInformatico']['IdSistemaInformatico']);
        Assert::same('S', $fields['SistemaInformatico']['TipoUsoPosibleSoloVerifactu']);
    }

    public function testRejectsExemptInvoiceWithoutFiscalExemptionPolicy(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'AEAT-MAPPER-EXEMPTION-REQUIRED',
            ])
        );

        $mapper = new AeatInvoiceRecordMapper(
            'G17881988',
            'Associacio PrisMa',
            [
                'system_name' => 'SIF PrisMa',
                'system_id' => 'PM',
                'system_version' => '1.0.0',
                'installation_id' => 'PRE-01',
            ]
        );

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $mapper->mapPersisted($db, $invoice['uuid_factura']),
            422
        );
    }

    public function testRejectsOneCharacterOrLowercaseSystemId(): void
    {
        foreach (['P', 'p1'] as $systemId) {
            Assert::throws(\RuntimeException::class, static function () use ($systemId): void {
                new AeatInvoiceRecordMapper(
                    'G17881988',
                    'Associacio PrisMa',
                    [
                        'system_name' => 'SIF PrisMa',
                        'system_id' => $systemId,
                        'system_version' => '1.0.0',
                        'installation_id' => 'PRE-01',
                    ],
                    'E1'
                );
            });
        }
    }
}
