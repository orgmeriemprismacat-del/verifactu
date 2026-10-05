<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class AeatCentralFiscalMapperFlowTest
{
    public function testAllEmissionFlowsPersistCentralImmutableFiscalSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $service = IssueInvoiceTest::serviceFor($db);

        $flows = [
            ['CURS', 'WEB'],
            ['PACK', 'WEB'],
            ['REGAL', 'WEB'],
            ['GRUP', 'WEB'],
            ['USOC_ALUMNE', 'INTRANET'],
            ['REDSYS', 'REDSYS'],
            ['MANUAL', 'INTRANET'],
            ['FACTURA_ABANS_COBRAR', 'INTRANET'],
        ];

        foreach ($flows as $index => [$sourceType, $channel]) {
            $sourceId = 1000 + $index;
            $overrides = [
                'idempotency_key' => 'CENTRAL-AEAT|' . $sourceType . '|' . $sourceId,
                'source_type' => $sourceType,
                'source_channel' => $channel,
                'lines' => [[
                    'source_type' => $sourceType === 'FACTURA_ABANS_COBRAR'
                        ? 'INSCRIPCIO'
                        : $sourceType,
                    'source_id' => $sourceId,
                ]],
                'relations' => [[
                    'source_type' => $sourceType === 'FACTURA_ABANS_COBRAR'
                        ? 'INSCRIPCIO'
                        : $sourceType,
                    'source_id' => $sourceId,
                    'factura_relacionada' => 5000 + $index,
                    'idpag' => 9000 + $index,
                    'ds_order' => 'CENTRAL' . str_pad((string) $index, 6, '0', STR_PAD_LEFT),
                    'visible_alumne' => 1,
                ]],
            ];

            if ($sourceType === 'FACTURA_ABANS_COBRAR') {
                $overrides['emesa_abans_cobrament'] = 1;
                $overrides['uc004_invoice_before_payment'] = 1;
            }

            $result = $service->issueInvoice(Fixtures::invoicePayload($overrides));
            Assert::same(true, $result['ok']);
        }

        $rows = $db->query(
            'SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER'
        )->fetchAll(\PDO::FETCH_COLUMN);

        Assert::same(count($flows), count($rows));

        foreach ($rows as $index => $json) {
            $payload = json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR);
            $snapshot = $payload['fiscal_snapshot'] ?? null;
            $aeat = $payload['aeat'] ?? null;

            Assert::same(true, is_array($snapshot));
            Assert::same($flows[$index][0], $snapshot['invoice']['source_type']);
            Assert::matchesRegularExpression(
                '/^[a-f0-9]{64}$/',
                (string) ($payload['fiscal_snapshot_sha256'] ?? '')
            );
            Assert::same(
                'E1',
                $aeat['record']['Desglose']['DetalleDesglose'][0]['OperacionExenta']
            );
            Assert::same(
                'S',
                $aeat['record']['SistemaInformatico']['TipoUsoPosibleSoloVerifactu']
            );
            Assert::same(false, array_key_exists('aeat_fields', $payload));
            Assert::same(false, array_key_exists('aeat_header', $payload));
        }
    }

    public function testCallerCannotInjectNativeAeatFields(): void
    {
        $db = TestDatabase::fresh();
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'CENTRAL-AEAT|INJECTION-BLOCKED',
            'aeat_fields' => ['ImporteTotal' => '0.01'],
        ]);

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => IssueInvoiceTest::serviceFor($db)->issueInvoice($payload),
            422
        );
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }
}
