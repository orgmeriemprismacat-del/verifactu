<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CrossChannelCoverageRepository;
use Prisma\Sif\Service\CrossChannelCoverageClassifier;
use Prisma\Sif\Service\InvoiceBeforePaymentPayloadBuilder;
use Prisma\Sif\Service\InvoiceBeforePaymentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class CrossChannelCoverageClassifierTest
{
    public function testClearWhenNoExistingFiscalCoverageExists(): void
    {
        $db = TestDatabase::fresh();
        $classifier = new CrossChannelCoverageClassifier(
            new CrossChannelCoverageRepository()
        );

        $result = $classifier->classify(
            $db,
            [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 11,
                'relation_type' => 'ORIGIN',
            ]],
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'
        );

        Assert::same('CLEAR', $result['status']);
        Assert::same(false, $result['blocking']);
        Assert::same([11], $result['inscription_ids']);
        Assert::same([], $result['existing']);
    }

    public function testBlocksForeignFiscalCoverageFromAnotherChannel(): void
    {
        $db = TestDatabase::fresh();

        $existing = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'REDSYS|CURS|IDPAG:777|ORDER:777777',
                'source_channel' => 'REDSYS',
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'relation_type' => 'ORIGIN',
                    'idpag' => 777,
                    'ds_order' => '777777',
                ]],
                'lines' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                ]],
            ])
        );

        $classifier = new CrossChannelCoverageClassifier(
            new CrossChannelCoverageRepository()
        );

        $result = $classifier->classify(
            $db,
            [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 11,
                'relation_type' => 'ORIGIN',
            ]],
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb'
        );

        Assert::same('NEEDS_REVIEW', $result['status']);
        Assert::same(true, $result['blocking']);
        Assert::same('EXISTING_CROSS_CHANNEL_FISCAL_COVERAGE', $result['reason_code']);
        Assert::same($existing['uuid_factura'], $result['existing'][0]['uuid_factura']);
        Assert::same('REDSYS', $result['existing'][0]['source_channel']);

        Assert::throws(
            SifException::class,
            function () use ($classifier, $db): void {
                $classifier->assertCompatibleOrReview(
                    $db,
                    [[
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 11,
                        'relation_type' => 'ORIGIN',
                    ]],
                    'INTRANET|FACTURA_ABANS_COBRAR|SEL:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb'
                );
            },
            409
        );
    }

    public function testIgnoresNonOriginInscriptionRelations(): void
    {
        $db = TestDatabase::fresh();

        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'INTRANET|AUXILIAR|PARTICIPANT:11',
                'source_channel' => 'INTRANET',
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'relation_type' => 'PARTICIPANT',
                ]],
                'lines' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                ]],
            ])
        );

        $classifier = new CrossChannelCoverageClassifier(
            new CrossChannelCoverageRepository()
        );

        $result = $classifier->classify(
            $db,
            [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 11,
                'relation_type' => 'ORIGIN',
            ]],
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:eeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee'
        );

        Assert::same('CLEAR', $result['status']);
        Assert::same(false, $result['blocking']);
        Assert::same([], $result['existing']);
    }

    public function testIgnoresRectificationRelationsAsNewInscriptionOrigin(): void
    {
        $db = TestDatabase::fresh();

        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'RECTIFICATIVA|TEST:11',
                'source_channel' => 'INTRANET',
                'series' => 'R',
                'type' => 'R1',
                'relations' => [[
                    'source_type' => 'RECTIFICATIVA',
                    'source_id' => 11,
                    'relation_type' => 'RECTIFIES',
                ]],
                'lines' => [[
                    'source_type' => 'RECTIFICATIVA',
                    'source_id' => 11,
                ]],
            ])
        );

        $classifier = new CrossChannelCoverageClassifier(
            new CrossChannelCoverageRepository()
        );

        $result = $classifier->classify(
            $db,
            [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 11,
                'relation_type' => 'ORIGIN',
            ]],
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:ffffffffffffffffffffffffffffffffffffffff'
        );

        Assert::same('CLEAR', $result['status']);
        Assert::same(false, $result['blocking']);
        Assert::same([], $result['existing']);
    }

    public function testBlocksHistoricalDirectOriginCoverageForManualReview(): void
    {
        $db = TestDatabase::fresh();

        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'MIGRACIO|HISTORICAL:11',
                'source_channel' => 'MIGRACIO',
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'relation_type' => 'ORIGIN',
                ]],
                'lines' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                ]],
            ])
        );

        $classifier = new CrossChannelCoverageClassifier(
            new CrossChannelCoverageRepository()
        );

        $result = $classifier->classify(
            $db,
            [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 11,
                'relation_type' => 'ORIGIN',
            ]],
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:9999999999999999999999999999999999999999'
        );

        Assert::same('NEEDS_REVIEW', $result['status']);
        Assert::same(true, $result['blocking']);
        Assert::same('MIGRACIO', $result['existing'][0]['source_channel']);
    }

    public function testAllowsOnlyExactExistingUc004OperationAsIdempotentReuse(): void
    {
        $db = TestDatabase::fresh();

        $key = 'INTRANET|FACTURA_ABANS_COBRAR|SEL:cccccccccccccccccccccccccccccccccccccccc';
        (new InvoiceBeforePaymentService(
            new InvoiceBeforePaymentPayloadBuilder(),
            IssueInvoiceTest::serviceFor($db)
        ))->issueBeforePayment(
            Fixtures::invoicePayload([
                'idempotency_key' => $key,
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'relation_type' => 'ORIGIN',
                ]],
                'lines' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                ]],
            ])
        );

        $classifier = new CrossChannelCoverageClassifier(
            new CrossChannelCoverageRepository()
        );

        $result = $classifier->assertCompatibleOrReview(
            $db,
            [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 11,
                'relation_type' => 'ORIGIN',
            ]],
            $key
        );

        Assert::same('SAME_OPERATION', $result['status']);
        Assert::same(false, $result['blocking']);
        Assert::same(true, $result['existing'][0]['before_payment']);
        Assert::same(true, $result['existing'][0]['uc004_claimed']);
        Assert::same('INTRANET', $result['existing'][0]['source_channel']);
    }

    public function testSameKeyOnNonUc004InvoiceStillBlocks(): void
    {
        $db = TestDatabase::fresh();

        $key = 'INTRANET|FACTURA_ABANS_COBRAR|SEL:dddddddddddddddddddddddddddddddddddddddd';
        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => $key,
                'source_channel' => 'INTRANET',
                'emesa_abans_cobrament' => 1,
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'relation_type' => 'ORIGIN',
                ]],
                'lines' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                ]],
            ])
        );

        $classifier = new CrossChannelCoverageClassifier(
            new CrossChannelCoverageRepository()
        );

        $result = $classifier->classify(
            $db,
            [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 11,
                'relation_type' => 'ORIGIN',
            ]],
            $key
        );

        Assert::same('NEEDS_REVIEW', $result['status']);
        Assert::same(true, $result['blocking']);
    }
}
