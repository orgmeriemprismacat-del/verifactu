<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Aeat\FiscalMapper;
use Prisma\Sif\Aeat\RecordFactory;
use Prisma\Sif\Aeat\XmlCodec;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;

final class AeatCentralFiscalMapperTest
{
    public function testMapsExemptSnapshotAndProducesXsdValidRecord(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['invoice']['lines'][] = array_replace(
            $snapshot['invoice']['lines'][0],
            [
                'concept' => 'Segona línia formativa',
                'taxable_base' => '30.00',
                'base' => '30.00',
                'total' => '30.00',
            ]
        );
        $snapshot['invoice']['lines'][0]['taxable_base'] = '90.00';
        $snapshot['invoice']['lines'][0]['base'] = '90.00';
        $snapshot['invoice']['lines'][0]['total'] = '90.00';

        $mapped = (new FiscalMapper())->map($snapshot);
        $details = $mapped['aeat_fields']['Desglose']['DetalleDesglose'];

        Assert::same(1, count($details));
        Assert::same('E1', $details[0]['OperacionExenta']);
        Assert::same('120.00', $details[0]['BaseImponibleOimporteNoSujeto']);
        Assert::same('0.00', $mapped['aeat_fields']['CuotaTotal']);
        Assert::same('120.00', $mapped['aeat_fields']['ImporteTotal']);

        $record = (new RecordFactory())->freeze(
            'RegistroAlta',
            $mapped['aeat_header'],
            $mapped['aeat_fields'],
            null,
            new \DateTimeImmutable('2026-10-04T18:00:00+02:00')
        );

        Assert::stringContainsString(
            '<sf:OperacionExenta>E1</sf:OperacionExenta>',
            (new XmlCodec())->request($record)
        );
    }

    public function testMapsTaxableAndNonSubjectDetails(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['invoice']['totals']['taxable_base'] = '150.00';
        $snapshot['invoice']['totals']['iva_import'] = '21.00';
        $snapshot['invoice']['totals']['total'] = '171.00';
        $snapshot['invoice']['lines'] = [
            [
                'concept' => 'Servei subjecte',
                'base' => '100.00',
                'taxable_base' => '100.00',
                'iva_regim' => 'TAXABLE',
                'iva_pct' => '21.00',
                'iva_import' => '21.00',
                'total' => '121.00',
                'tax_qualification' => 'S1',
            ],
            [
                'concept' => 'Operació no subjecta',
                'base' => '50.00',
                'taxable_base' => '50.00',
                'iva_regim' => 'NOT_SUBJECT',
                'non_subject_reason' => 'N1',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => '50.00',
            ],
        ];

        $mapped = (new FiscalMapper())->map($snapshot);
        $details = $mapped['aeat_fields']['Desglose']['DetalleDesglose'];

        Assert::same(2, count($details));
        Assert::same('S1', $details[0]['CalificacionOperacion']);
        Assert::same('21.00', $details[0]['TipoImpositivo']);
        Assert::same('21.00', $details[0]['CuotaRepercutida']);
        Assert::same('N1', $details[1]['CalificacionOperacion']);
        Assert::same('50.00', $details[1]['BaseImponibleOimporteNoSujeto']);
    }

    public function testRejectsExemptLineWithoutExplicitAeatReason(): void
    {
        $snapshot = $this->snapshot();
        unset($snapshot['invoice']['lines'][0]['exemption_reason']);

        Assert::throws(
            SifException::class,
            fn () => (new FiscalMapper())->map($snapshot),
            422
        );
    }

    public function testRejectsOperationDateAfterIssueDate(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['invoice']['operation_date'] = '2026-10-05';

        Assert::throws(
            SifException::class,
            fn () => (new FiscalMapper())->map($snapshot),
            422
        );
    }

    public function testRejectsInvalidSystemIdentifierAtMappingBoundary(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['system']['id'] = 'p1';

        Assert::throws(
            SifException::class,
            fn () => (new FiscalMapper())->map($snapshot),
            422
        );

        $snapshot['system']['id'] = 'ABC';
        Assert::throws(
            SifException::class,
            fn () => (new FiscalMapper())->map($snapshot),
            422
        );
    }

    public function testMapsIncrementalRectificationIdentity(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['invoice']['type'] = 'R1';
        $snapshot['invoice']['number'] = 'R2026/000001';
        $snapshot['invoice']['totals']['import_base'] = '-40.00';
        $snapshot['invoice']['totals']['taxable_base'] = '-40.00';
        $snapshot['invoice']['totals']['total'] = '-40.00';
        $snapshot['invoice']['lines'][0]['base'] = '-40.00';
        $snapshot['invoice']['lines'][0]['taxable_base'] = '-40.00';
        $snapshot['invoice']['lines'][0]['total'] = '-40.00';
        $snapshot['invoice']['rectification'] = [
            'mode' => 'DIFERENCIES',
            'invoices' => [[
                'number' => 'A2026/000001',
                'issue_date' => '2026-09-30',
            ]],
        ];

        $mapped = (new FiscalMapper())->map($snapshot);

        Assert::same('I', $mapped['aeat_fields']['TipoRectificativa']);
        Assert::same(
            'A2026/000001',
            $mapped['aeat_fields']['FacturasRectificadas']['IDFacturaRectificada'][0]['NumSerieFactura']
        );
        Assert::same(
            '30-09-2026',
            $mapped['aeat_fields']['FacturasRectificadas']['IDFacturaRectificada'][0]['FechaExpedicionFactura']
        );

        $record = (new RecordFactory())->freeze(
            'RegistroAlta',
            $mapped['aeat_header'],
            $mapped['aeat_fields'],
            null,
            new \DateTimeImmutable('2026-10-04T18:00:00+02:00')
        );
        Assert::stringContainsString(
            '<sf:TipoRectificativa>I</sf:TipoRectificativa>',
            (new XmlCodec())->request($record)
        );
    }

    public function testSubstitutiveRectificationRequiresAndMapsOriginalAmounts(): void
    {
        $snapshot = $this->snapshot();
        $snapshot['invoice']['type'] = 'R1';
        $snapshot['invoice']['number'] = 'R2026/000002';
        $snapshot['invoice']['rectification'] = [
            'mode' => 'SUBSTITUCIO',
            'invoices' => [[
                'number' => 'A2026/000002',
                'issue_date' => '2026-09-29',
            ]],
        ];

        Assert::throws(
            SifException::class,
            fn () => (new FiscalMapper())->map($snapshot),
            422
        );

        $snapshot['invoice']['rectification']['original_amounts'] = [
            'taxable_base' => '120.00',
            'iva_import' => '0.00',
        ];
        $mapped = (new FiscalMapper())->map($snapshot);

        Assert::same('S', $mapped['aeat_fields']['TipoRectificativa']);
        Assert::same(
            '120.00',
            $mapped['aeat_fields']['ImporteRectificacion']['BaseRectificada']
        );
        Assert::same(
            '0.00',
            $mapped['aeat_fields']['ImporteRectificacion']['CuotaRectificada']
        );
    }

    private function snapshot(): array
    {
        return [
            'version' => 1,
            'invoice' => [
                'number' => 'A2026/000001',
                'type' => 'F1',
                'issued_at' => '2026-10-04T18:00:00+02:00',
                'operation_date' => '2026-10-04',
                'description' => 'Formació PrisMa',
                'billing' => [
                    'name' => 'Client Exemple',
                    'nif' => '12345678Z',
                ],
                'totals' => [
                    'import_base' => '120.00',
                    'taxable_base' => '120.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '120.00',
                ],
                'lines' => [[
                    'concept' => 'Curs individual',
                    'base' => '120.00',
                    'taxable_base' => '120.00',
                    'iva_regim' => 'EXEMPT',
                    'exemption_reason' => 'E1',
                    'iva_pct' => '0.00',
                    'iva_import' => '0.00',
                    'total' => '120.00',
                ]],
                'rectification' => null,
                'source_channel' => 'INTRANET',
                'source_type' => 'CURS',
            ],
            'issuer' => [
                'name' => 'Associacio PrisMa',
                'nif' => 'G00000000',
            ],
            'system' => [
                'producer_name' => 'Associacio PrisMa',
                'producer_nif' => 'G00000000',
                'name' => 'SIF PrisMa TEST',
                'id' => 'PM',
                'version' => 'test',
                'installation_id' => 'LOCAL-TEST',
            ],
        ];
    }
}
