<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Service\CourseEnrollmentFundAllocationService;
use Prisma\Sif\Service\EnrollmentFundTransferPayloadBuilder;
use Prisma\Sif\Service\EnrollmentFundTransferService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class EnrollmentFundTransferServiceTest
{
    public function testTransfersFundsBetweenEnrollmentsAndReusesWithNewCorrelation(): void
    {
        $db = TestDatabase::fresh();
        $this->seedExternalFunds($db, 410, '100.00', 1);
        $service = $this->service($db);

        $input = [
            'idempotency_key' => 'FUND|TRANSFER|UC006|A-B|60',
            'source_enrollment_id' => 410,
            'target_enrollment_id' => 420,
            'amount' => '60.00',
            'correlation_id' => 'TRANSFER-A',
        ];

        $first = $service->transfer($input);
        $input['correlation_id'] = 'TRANSFER-B';
        $second = $service->transfer($input);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_movement'], $second['uuid_movement']);
        Assert::same(410, $first['id_insc_origin']);
        Assert::same(420, $first['id_insc_destination']);
        Assert::same('60.00', $first['amount']);

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        Assert::same('40.00', $funds->availableAmountForInscription($db, 410));
        Assert::same('60.00', $funds->availableAmountForInscription($db, 420));
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'INTERNAL_TRANSFER'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM payment_transaction"
        )->fetchColumn());
        Assert::same(1, count($first['provenance']));
        Assert::same(
            'EXTERNAL_ALLOCATION',
            (string) $first['provenance'][0]['SOURCE_MOVEMENT_TYPE']
        );
        Assert::same('60.00', (string) $first['provenance'][0]['IMPORT']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*)
                 FROM enrollment_fund_movement_provenance
                 WHERE UUID_MOVEMENT = " . $db->quote(
                    (string) $first['uuid_movement']
                )
            )->fetchColumn()
        );
    }

    public function testSplitsTransferProvenanceAcrossMultipleSources(): void
    {
        $db = TestDatabase::fresh();
        $this->seedExternalFunds($db, 410, '60.00', 8);
        $this->seedExternalFunds($db, 410, '40.00', 9);

        $transfer = $this->service($db)->transfer([
            'idempotency_key' =>
                'FUND|TRANSFER|UC006|MULTI-SOURCE|80',
            'source_enrollment_id' => 410,
            'target_enrollment_id' => 420,
            'amount' => '80.00',
        ]);

        Assert::same(2, count($transfer['provenance']));
        Assert::same(
            '60.00',
            (string) $transfer['provenance'][0]['IMPORT']
        );
        Assert::same(
            '20.00',
            (string) $transfer['provenance'][1]['IMPORT']
        );
        Assert::same(
            'EXTERNAL_ALLOCATION',
            (string) $transfer['provenance'][0]['SOURCE_MOVEMENT_TYPE']
        );
        Assert::same(
            'EXTERNAL_ALLOCATION',
            (string) $transfer['provenance'][1]['SOURCE_MOVEMENT_TYPE']
        );

        $sum = $db->query(
            "SELECT SUM(IMPORT)
             FROM enrollment_fund_movement_provenance
             WHERE UUID_MOVEMENT = " . $db->quote(
                (string) $transfer['uuid_movement']
            )
        )->fetchColumn();
        Assert::same('80.00', number_format((float) $sum, 2, '.', ''));

        $funds = new EnrollmentFundMovementRepository(
            new UuidGenerator()
        );
        Assert::same(
            '20.00',
            $funds->availableAmountForInscription($db, 410)
        );
        Assert::same(
            '80.00',
            $funds->availableAmountForInscription($db, 420)
        );
    }

    public function testRejectsTransferAboveAvailableAmountWithoutPartialMovement(): void
    {
        $db = TestDatabase::fresh();
        $this->seedExternalFunds($db, 410, '100.00', 2);
        $service = $this->service($db);

        $service->transfer([
            'idempotency_key' => 'FUND|TRANSFER|UC006|A-B|80',
            'source_enrollment_id' => 410,
            'target_enrollment_id' => 420,
            'amount' => '80.00',
        ]);

        Assert::throws(SifException::class, static function () use ($service): void {
            $service->transfer([
                'idempotency_key' => 'FUND|TRANSFER|UC006|A-C|30',
                'source_enrollment_id' => 410,
                'target_enrollment_id' => 430,
                'amount' => '30.00',
            ]);
        }, 409);

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        Assert::same('20.00', $funds->availableAmountForInscription($db, 410));
        Assert::same('80.00', $funds->availableAmountForInscription($db, 420));
        Assert::same('0.00', $funds->availableAmountForInscription($db, 430));
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'INTERNAL_TRANSFER'"
        )->fetchColumn());
    }

    public function testRejectsSameTransferKeyWithDifferentEconomicPayload(): void
    {
        $db = TestDatabase::fresh();
        $this->seedExternalFunds($db, 410, '100.00', 3);
        $service = $this->service($db);

        $service->transfer([
            'idempotency_key' => 'FUND|TRANSFER|UC006|CONFLICT',
            'source_enrollment_id' => 410,
            'target_enrollment_id' => 420,
            'amount' => '40.00',
        ]);

        Assert::throws(SifException::class, static function () use ($service): void {
            $service->transfer([
                'idempotency_key' => 'FUND|TRANSFER|UC006|CONFLICT',
                'source_enrollment_id' => 410,
                'target_enrollment_id' => 420,
                'amount' => '50.00',
            ]);
        }, 409);

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        Assert::same('60.00', $funds->availableAmountForInscription($db, 410));
        Assert::same('40.00', $funds->availableAmountForInscription($db, 420));
    }

    public function testSupportsChainedTransferWithoutCreatingNewCashMovement(): void
    {
        $db = TestDatabase::fresh();
        $this->seedExternalFunds($db, 410, '100.00', 4);
        $service = $this->service($db);

        $service->transfer([
            'idempotency_key' => 'FUND|TRANSFER|UC006|A-B|80|CHAIN',
            'source_enrollment_id' => 410,
            'target_enrollment_id' => 420,
            'amount' => '80.00',
        ]);
        $service->transfer([
            'idempotency_key' => 'FUND|TRANSFER|UC006|B-C|30|CHAIN',
            'source_enrollment_id' => 420,
            'target_enrollment_id' => 430,
            'amount' => '30.00',
        ]);

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        Assert::same('20.00', $funds->availableAmountForInscription($db, 410));
        Assert::same('50.00', $funds->availableAmountForInscription($db, 420));
        Assert::same('30.00', $funds->availableAmountForInscription($db, 430));
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'INTERNAL_TRANSFER'"
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM payment_transaction
             WHERE TIPUS_MOVIMENT = 'CHARGE'"
        )->fetchColumn());

        $transfers = $db->query(
            "SELECT UUID_MOVEMENT, ID_INSC_ORIGEN, ID_INSC_DESTI
             FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'INTERNAL_TRANSFER'
             ORDER BY ID"
        )->fetchAll(\PDO::FETCH_ASSOC);
        $aToB = (string) $transfers[0]['UUID_MOVEMENT'];
        $bToC = (string) $transfers[1]['UUID_MOVEMENT'];

        $sourceOfSecond = $db->query(
            "SELECT UUID_SOURCE_MOVEMENT, IMPORT
             FROM enrollment_fund_movement_provenance
             WHERE UUID_MOVEMENT = " . $db->quote($bToC) . "
             ORDER BY ORDRE"
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same($aToB, (string) $sourceOfSecond['UUID_SOURCE_MOVEMENT']);
        Assert::same('30.00', (string) $sourceOfSecond['IMPORT']);

        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*)
                 FROM enrollment_fund_movement_provenance p2
                 JOIN enrollment_fund_movement_provenance p1
                   ON p1.UUID_MOVEMENT = p2.UUID_SOURCE_MOVEMENT
                 JOIN enrollment_fund_movement root
                   ON root.UUID_MOVEMENT = p1.UUID_SOURCE_MOVEMENT
                 WHERE p2.UUID_MOVEMENT = " . $db->quote($bToC) . "
                   AND root.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
                   AND root.UUID_PAYMENT IS NOT NULL"
            )->fetchColumn()
        );
    }

    public function testReversesInternalTransferIdempotentlyWhenDestinationStillHasFunds(): void
    {
        $db = TestDatabase::fresh();
        $this->seedExternalFunds($db, 410, '100.00', 5);
        $service = $this->service($db);

        $transfer = $service->transfer([
            'idempotency_key' => 'FUND|TRANSFER|UC006|REVERSAL|A-B|60',
            'source_enrollment_id' => 410,
            'target_enrollment_id' => 420,
            'amount' => '60.00',
        ]);

        $reverse = [
            'movement_uuid' => $transfer['uuid_movement'],
            'correlation_id' => 'REVERSAL-A',
        ];
        $first = $service->reverseTransfer($reverse);
        $reverse['correlation_id'] = 'REVERSAL-B';
        $second = $service->reverseTransfer($reverse);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_movement'], $second['uuid_movement']);
        Assert::same($transfer['uuid_movement'], $first['reverses_uuid_movement']);

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        Assert::same('100.00', $funds->availableAmountForInscription($db, 410));
        Assert::same('0.00', $funds->availableAmountForInscription($db, 420));
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'REVERSAL'"
        )->fetchColumn());
    }

    public function testRejectsTransferReversalAfterDestinationSpentPartOfFunds(): void
    {
        $db = TestDatabase::fresh();
        $this->seedExternalFunds($db, 410, '100.00', 6);
        $service = $this->service($db);

        $transfer = $service->transfer([
            'idempotency_key' => 'FUND|TRANSFER|UC006|REVERSAL|SPENT|A-B',
            'source_enrollment_id' => 410,
            'target_enrollment_id' => 420,
            'amount' => '60.00',
        ]);
        $service->transfer([
            'idempotency_key' => 'FUND|TRANSFER|UC006|REVERSAL|SPENT|B-C',
            'source_enrollment_id' => 420,
            'target_enrollment_id' => 430,
            'amount' => '30.00',
        ]);

        Assert::throws(SifException::class, static function () use ($service, $transfer): void {
            $service->reverseTransfer([
                'movement_uuid' => $transfer['uuid_movement'],
            ]);
        }, 409);

        $funds = new EnrollmentFundMovementRepository(new UuidGenerator());
        Assert::same('40.00', $funds->availableAmountForInscription($db, 410));
        Assert::same('30.00', $funds->availableAmountForInscription($db, 420));
        Assert::same('30.00', $funds->availableAmountForInscription($db, 430));
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'REVERSAL'"
        )->fetchColumn());
    }

    public function testRejectsReversalWhenOriginalTransferWasConsumedEvenIfDestinationWasReplenished(): void
    {
        $db = TestDatabase::fresh();
        $this->seedExternalFunds($db, 410, '100.00', 10);
        $service = $this->service($db);

        $aToB = $service->transfer([
            'idempotency_key' =>
                'FUND|TRANSFER|UC006|PROVENANCE-REV|A-B',
            'source_enrollment_id' => 410,
            'target_enrollment_id' => 420,
            'amount' => '60.00',
        ]);

        $this->seedExternalFunds($db, 420, '100.00', 11);

        $service->transfer([
            'idempotency_key' =>
                'FUND|TRANSFER|UC006|PROVENANCE-REV|B-C',
            'source_enrollment_id' => 420,
            'target_enrollment_id' => 430,
            'amount' => '30.00',
        ]);

        $funds = new EnrollmentFundMovementRepository(
            new UuidGenerator()
        );
        Assert::same(
            '130.00',
            $funds->availableAmountForInscription($db, 420)
        );

        Assert::throws(
            SifException::class,
            static function () use ($service, $aToB): void {
                $service->reverseTransfer([
                    'movement_uuid' => $aToB['uuid_movement'],
                ]);
            },
            409
        );

        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM enrollment_fund_movement
                 WHERE MOVEMENT_TYPE = 'REVERSAL'"
            )->fetchColumn()
        );
        Assert::same(
            '130.00',
            $funds->availableAmountForInscription($db, 420)
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*)
                 FROM enrollment_fund_movement_provenance
                 WHERE UUID_SOURCE_MOVEMENT = " . $db->quote(
                    (string) $aToB['uuid_movement']
                )
            )->fetchColumn()
        );
    }

    public function testRejectsReversingExternalAllocationWithTransferService(): void
    {
        $db = TestDatabase::fresh();
        $this->seedExternalFunds($db, 410, '100.00', 7);
        $service = $this->service($db);

        $externalUuid = (string) $db->query(
            "SELECT UUID_MOVEMENT
             FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
             LIMIT 1"
        )->fetchColumn();

        Assert::throws(SifException::class, static function () use ($service, $externalUuid): void {
            $service->reverseTransfer([
                'movement_uuid' => $externalUuid,
            ]);
        }, 409);

        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement
             WHERE MOVEMENT_TYPE = 'REVERSAL'"
        )->fetchColumn());
    }

    public function testNonReturnExitConsumesExactSourceProvenance(): void
    {
        $db = TestDatabase::fresh();
        $this->seedExternalFunds($db, 410, '100.00', 12);

        $funds = new EnrollmentFundMovementRepository(
            new UuidGenerator()
        );

        $db->beginTransaction();
        try {
            $exit = $funds->insertOrReuseNonReturnExit(
                $db,
                [
                    'idempotency_key' =>
                        'FUND|NON_RETURN|UC006|410|35',
                    'order' => 1,
                    'id_insc_origin' => 410,
                    'amount' => '35.00',
                    'currency' => 'EUR',
                    'correlation_id' =>
                        'UC006|NON_RETURN|410|35',
                    'notes' =>
                        'No retorn justificat per prova de proveniencia',
                ]
            );
            $db->commit();
        } catch (\Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        }

        Assert::same('35.00', $exit['amount']);
        Assert::same(1, count($exit['provenance']));
        Assert::same(
            'EXTERNAL_ALLOCATION',
            (string) $exit['provenance'][0]['SOURCE_MOVEMENT_TYPE']
        );
        Assert::same(
            '35.00',
            (string) $exit['provenance'][0]['IMPORT']
        );
        Assert::same(
            '65.00',
            $funds->availableAmountForInscription($db, 410)
        );
    }

    public function testRejectsTransferToSameEnrollment(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);

        Assert::throws(SifException::class, static function () use ($service): void {
            $service->transfer([
                'idempotency_key' => 'FUND|TRANSFER|UC006|SAME',
                'source_enrollment_id' => 410,
                'target_enrollment_id' => 410,
                'amount' => '10.00',
            ]);
        }, 422);
    }

    private function service(\PDO $db): EnrollmentFundTransferService
    {
        return new EnrollmentFundTransferService(
            new TransactionRunner($db),
            new EnrollmentFundMovementRepository(new UuidGenerator()),
            new EnrollmentFundTransferPayloadBuilder()
        );
    }

    private function seedExternalFunds(
        \PDO $db,
        int $idInsc,
        string $amount,
        int $ordinal
    ): void {
        $order = 'UC006-TRANSFER-' . str_pad((string) $ordinal, 4, '0', STR_PAD_LEFT);
        $idpag = 9000 + $ordinal;

        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'UC006|TRANSFER|INVOICE|' . $ordinal,
            'totals' => [
                'import_base' => $amount,
                'discount' => '0.00',
                'taxable_base' => $amount,
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => $amount,
            ],
            'lines' => [[
                'concept' => 'Curs origen UC-006',
                'detail' => 'Fons per traspassar',
                'quantity' => '1.00',
                'unit_price' => $amount,
                'base' => $amount,
                'import_base' => $amount,
                'discount_amount' => '0.00',
                'taxable_base' => $amount,
                'iva_regim' => 'EXEMPT',
                'iva_pct' => '0.00',
                'iva_import' => '0.00',
                'total' => $amount,
                'source_type' => 'INSCRIPCIO',
                'source_id' => $idInsc,
            ]],
            'relations' => [[
                'source_type' => 'INSCRIPCIO',
                'source_id' => $idInsc,
                'factura_relacionada' => 9800 + $ordinal,
                'idpag' => $idpag,
                'ds_order' => $order,
                'visible_alumne' => 1,
            ]],
            'payment' => [
                'idempotency_key' => 'PAYMENT|UC006|TRANSFER|' . $ordinal,
                'movement_type' => 'CHARGE',
                'method' => 'REDSYS',
                'source_channel' => 'REDSYS',
                'amount' => $amount,
                'movement_date' => '2026-10-04 03:00:00',
                'ds_order' => $order,
                'idpag' => $idpag,
            ],
        ]);

        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice($payload);

        (new CourseEnrollmentFundAllocationService(
            new EnrollmentFundMovementRepository(new UuidGenerator())
        ))->allocate(
            $db,
            $order,
            [
                'inscription' => [
                    'ID' => $idInsc,
                    'A_PAGAR' => $amount,
                ],
                'payment' => [
                    'amount' => $amount,
                ],
            ],
            [
                'uuid_factura' => $invoice['uuid_factura'],
                'uuid_payment' => $invoice['uuid_payment'],
            ]
        );
    }
}
