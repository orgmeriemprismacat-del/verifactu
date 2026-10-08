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

    public function testUsocEntityRelationIsAuxiliaryButStudentOriginBlocksUc004(): void
    {
        $db = TestDatabase::fresh();

        $student = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'REDSYS|USOC_ALUMNE|IDPAG:501|ORDER:USOC501',
                'source_channel' => 'REDSYS',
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

        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'INTRANET|USOC_ENTITAT|ID_INSC:11|FACT_ALUMNE:' . $student['uuid_factura'],
                'source_channel' => 'INTRANET',
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'relation_type' => 'USOC_ENTITY',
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
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:1212121212121212121212121212121212121212'
        );

        Assert::same('NEEDS_REVIEW', $result['status']);
        Assert::same(true, $result['blocking']);
        Assert::same(1, count($result['existing']));
        Assert::same($student['uuid_factura'], $result['existing'][0]['uuid_factura']);
        Assert::same('REDSYS', $result['existing'][0]['source_channel']);
    }

    public function testGroupParticipantOriginBlocksUc004ForThatParticipant(): void
    {
        $db = TestDatabase::fresh();

        $group = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'REDSYS|GRUP|IDPAG:940|ORDER:GROUP940',
                'source_channel' => 'REDSYS',
                'relations' => [
                    [
                        'source_type' => 'GRUP',
                        'source_id' => 940,
                        'relation_type' => 'ORIGIN',
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 11,
                        'relation_type' => 'ORIGIN',
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 12,
                        'relation_type' => 'ORIGIN',
                    ],
                ],
                'lines' => [
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 11,
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 12,
                    ],
                ],
            ])
        );

        $classifier = new CrossChannelCoverageClassifier(
            new CrossChannelCoverageRepository()
        );

        $result = $classifier->classify(
            $db,
            [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 12,
                'relation_type' => 'ORIGIN',
            ]],
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:3434343434343434343434343434343434343434'
        );

        Assert::same('NEEDS_REVIEW', $result['status']);
        Assert::same(true, $result['blocking']);
        Assert::same($group['uuid_factura'], $result['existing'][0]['uuid_factura']);
        Assert::same(12, $result['existing'][0]['source_id']);
    }

    public function testPackComponentOriginBlocksUc004ForThatComponent(): void
    {
        $db = TestDatabase::fresh();

        $pack = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'REDSYS|PACK|IDPAG:900|ORDER:PACK900',
                'source_channel' => 'REDSYS',
                'relations' => [
                    [
                        'source_type' => 'PACK',
                        'source_id' => 44,
                        'relation_type' => 'ORIGIN',
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 11,
                        'relation_type' => 'ORIGIN',
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 12,
                        'relation_type' => 'ORIGIN',
                    ],
                ],
                'lines' => [
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 11,
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 12,
                    ],
                ],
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
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:5656565656565656565656565656565656565656'
        );

        Assert::same('NEEDS_REVIEW', $result['status']);
        Assert::same(true, $result['blocking']);
        Assert::same($pack['uuid_factura'], $result['existing'][0]['uuid_factura']);
        Assert::same(11, $result['existing'][0]['source_id']);
    }

    public function testRectifiedOriginStillRequiresReviewForNewUc004(): void
    {
        $db = TestDatabase::fresh();

        $original = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'REDSYS|CURS|IDPAG:600|ORDER:RECTIFIED600',
                'source_channel' => 'REDSYS',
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

        $db->prepare(
            "UPDATE factura SET ESTAT_FACTURA = 'RECTIFIED' WHERE UUID_FACTURA = ?"
        )->execute([$original['uuid_factura']]);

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
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:7878787878787878787878787878787878787878'
        );

        Assert::same('NEEDS_REVIEW', $result['status']);
        Assert::same(true, $result['blocking']);
        Assert::same('RECTIFIED', $result['existing'][0]['invoice_status']);
        Assert::same($original['uuid_factura'], $result['existing'][0]['uuid_factura']);
    }

    public function testBlocksUsocStudentInvoiceBecauseItOwnsInscriptionOrigin(): void
    {
        $db = TestDatabase::fresh();

        $existing = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'REDSYS|USOC_ALUMNE|IDPAG:901|ORDER:901001',
                'source_channel' => 'REDSYS',
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'relation_type' => 'ORIGIN',
                    'idpag' => 901,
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
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:abababababababababababababababababababab'
        );

        Assert::same('NEEDS_REVIEW', $result['status']);
        Assert::same(true, $result['blocking']);
        Assert::same($existing['uuid_factura'], $result['existing'][0]['uuid_factura']);
    }

    public function testIgnoresUsocEntitySupplementBecauseItIsNotOrigin(): void
    {
        $db = TestDatabase::fresh();

        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'INTRANET|USOC_ENTITAT|ID_INSC:11|FACT_ALUMNE:abc',
                'source_channel' => 'INTRANET',
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'relation_type' => 'USOC_ENTITY',
                    'idpag' => 901,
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
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:cdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcdcd'
        );

        Assert::same('CLEAR', $result['status']);
        Assert::same(false, $result['blocking']);
    }

    public function testBlocksGroupInvoiceForEachParticipantOrigin(): void
    {
        $db = TestDatabase::fresh();

        $existing = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'REDSYS|GRUP|IDPAG:777|ORDER:777001',
                'source_channel' => 'REDSYS',
                'relations' => [
                    [
                        'source_type' => 'GRUP',
                        'source_id' => 777,
                        'relation_type' => 'ORIGIN',
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 11,
                        'relation_type' => 'ORIGIN',
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 12,
                        'relation_type' => 'ORIGIN',
                    ],
                ],
                'lines' => [
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 11,
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 12,
                    ],
                ],
            ])
        );

        $classifier = new CrossChannelCoverageClassifier(
            new CrossChannelCoverageRepository()
        );

        $result = $classifier->classify(
            $db,
            [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => 12,
                'relation_type' => 'ORIGIN',
            ]],
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:efefefefefefefefefefefefefefefefefefefef'
        );

        Assert::same('NEEDS_REVIEW', $result['status']);
        Assert::same(true, $result['blocking']);
        Assert::same($existing['uuid_factura'], $result['existing'][0]['uuid_factura']);
    }

    public function testBlocksUc004WhenFractionalCourseInvoicesAlreadyCoverOrigin(): void
    {
        $db = TestDatabase::fresh();

        foreach ([
            ['REDSYS|CURS|IDPAG:400|ORDER:FRACTION-A', '40.00'],
            ['REDSYS|CURS|IDPAG:400|ORDER:FRACTION-B', '80.00'],
        ] as [$key, $total]) {
            IssueInvoiceTest::serviceFor($db)->issueInvoice(
                Fixtures::invoicePayload([
                    'idempotency_key' => $key,
                    'source_channel' => 'REDSYS',
                    'totals' => [
                        'import_base' => $total,
                        'discount' => '0.00',
                        'taxable_base' => $total,
                        'iva_regim' => 'EXEMPT',
                        'iva_pct' => '0.00',
                        'iva_import' => '0.00',
                        'total' => $total,
                    ],
                    'relations' => [[
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 11,
                        'relation_type' => 'ORIGIN',
                    ]],
                    'lines' => [[
                        'concept' => 'Fraccio curs',
                        'quantity' => '1.00',
                        'unit_price' => $total,
                        'base' => $total,
                        'import_base' => $total,
                        'discount_amount' => '0.00',
                        'taxable_base' => $total,
                        'iva_regim' => 'EXEMPT',
                        'exemption_reason' => 'E1',
                        'iva_pct' => '0.00',
                        'iva_import' => '0.00',
                        'total' => $total,
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 11,
                    ]],
                ])
            );
        }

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
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:1212121212121212121212121212121212121212'
        );

        Assert::same('NEEDS_REVIEW', $result['status']);
        Assert::same(true, $result['blocking']);
        Assert::same(2, count($result['existing']));
        Assert::same('120.00', $result['existing_total']);
        Assert::same(['40.00', '80.00'], array_column($result['existing'], 'total'));
    }

    public function testIgnoresUsocEntityRelationBecauseStudentOriginOwnsCoverage(): void
    {
        $db = TestDatabase::fresh();

        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'INTRANET|USOC_ENTITAT|ID_INSC:11|CASE:test',
                'source_channel' => 'INTRANET',
                'relations' => [[
                    'source_type' => 'INSCRIPCIO',
                    'source_id' => 11,
                    'relation_type' => 'USOC_ENTITY',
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
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa11'
        );

        Assert::same('CLEAR', $result['status']);
        Assert::same(false, $result['blocking']);
    }

    public function testBlocksGroupParticipantOriginCoverage(): void
    {
        $db = TestDatabase::fresh();

        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'REDSYS|GRUP|IDPAG:888|ORDER:888888',
                'source_channel' => 'REDSYS',
                'relations' => [
                    [
                        'source_type' => 'GRUP',
                        'source_id' => 888,
                        'relation_type' => 'ORIGIN',
                    ],
                    [
                        'source_type' => 'INSCRIPCIO',
                        'source_id' => 11,
                        'relation_type' => 'ORIGIN',
                    ],
                ],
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
            'INTRANET|FACTURA_ABANS_COBRAR|SEL:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb11'
        );

        Assert::same('NEEDS_REVIEW', $result['status']);
        Assert::same(true, $result['blocking']);
        Assert::same('REDSYS', $result['existing'][0]['source_channel']);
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
        Assert::same((string) $result['existing'][0]['total'], $result['existing_total']);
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
