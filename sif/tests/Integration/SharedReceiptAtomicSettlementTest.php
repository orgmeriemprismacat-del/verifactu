<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\GroupInvoiceCommercialStager;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * Uses ONLY sif_test* with migrations. Synthetic provider owner evidence is
 * injected explicitly; it is not inferred from the GROUP fiscal recipient.
 */
final class SharedReceiptAtomicSettlementTest
{
    public function testThreeFractionsHaveThreeF1AndOneChargeEachWithoutDuplicates(): void
    {
        $db = TestDatabase::fresh();
        [$operation, $billing] = $this->stageGroup($db);
        $owner = $this->testVerifiedOwner();
        $issued = [];
        foreach ([80, 60, 60] as $index => $amount) {
            $dsOrder = 'TESTGROUP' . ($index + 1) . '950';
            $this->signedReceipt($db, $operation, $dsOrder, $amount . '.00', $index);
            $result = IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
                $operation, $dsOrder, $billing, $owner
            );
            Assert::same(false, $result['idempotency_reused']);
            Assert::same(true, $result['ok']);
            Assert::matchesRegularExpression('/^[a-f0-9-]{36}$/', $result['new_invoice_uuid']);
            Assert::same(1, count($result['invoice_allocations']));
            $replayed = IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
                $operation, $dsOrder, $billing, $owner
            );
            Assert::same(true, $replayed['idempotency_reused']);
            Assert::same($result['uuid_payment'], $replayed['uuid_payment']);
            Assert::same($result['new_invoice_uuid'], $replayed['new_invoice_uuid']);
            $issued[] = $result['new_invoice_uuid'];
        }
        Assert::same(3, count(array_unique($issued)));
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(6, (int) $db->query("SELECT COUNT(*) FROM enrollment_fund_movement
            WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'")->fetchColumn());
        Assert::same(6, (int) $db->query('SELECT COUNT(*) FROM shared_receipt_fund_ownership')->fetchColumn());
        Assert::same(6, (int) $db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state')->fetchColumn());
    }

    public function testMixedThirtyPreviouslyIssuedPlusTwentyNewUsesOneCharge(): void
    {
        $db = TestDatabase::fresh();
        [$operation, $billing] = $this->stageGroup($db);
        $previous = $this->issueTestPreinvoice($db, $operation, $billing, '30.00');
        $this->signedReceipt($db, $operation, 'TESTGROUPMIX950', '50.00', 0);
        $result = IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
            $operation, 'TESTGROUPMIX950', $billing, $this->testVerifiedOwner()
        );
        Assert::same(true, $result['ok']);
        Assert::same(2, count($result['invoice_allocations']));
        Assert::same($previous, $result['invoice_allocations'][0]['uuid_factura']);
        Assert::same('30.00', $result['invoice_allocations'][0]['amount']);
        Assert::same('20.00', $result['invoice_allocations'][1]['amount']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(4, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'"
        )->fetchColumn());
        Assert::same(4, (int) $db->query('SELECT COUNT(*) FROM shared_receipt_fund_ownership')->fetchColumn());
        $replay = IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
            $operation, 'TESTGROUPMIX950', $billing, $this->testVerifiedOwner()
        );
        Assert::same(true, $replay['idempotency_reused']);
        Assert::same($result['new_invoice_uuid'], $replay['new_invoice_uuid']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testMixedFiftyIssuedTwentyPaidThenFiftyReceiptAllocatesThirtyPlusTwenty(): void
    {
        $db = TestDatabase::fresh();
        [$operation, $billing] = $this->stageGroup($db);
        $previous = $this->issueTestPreinvoice($db, $operation, $billing, '50.00');

        // Exact accepted mixed case: an F1 of 50 EUR already has 20 EUR
        // collected. A new 50 EUR receipt must allocate only the remaining
        // 30 EUR to that immutable F1 and create 20 EUR of new fiscal coverage.
        RegisterPaymentTest::paymentServiceFor($db)->registerPayment([
            'idempotency_key' => 'REDSYS|GROUP|PREVIOUS-20',
            'movement_type' => 'CHARGE',
            'method' => 'REDSYS',
            'source_channel' => 'REDSYS',
            'amount' => '20.00',
            'movement_date' => '2026-10-08 10:00:00',
            'provider_ref' => 'PREVIOUS20',
            'ds_order' => 'PREVIOUS20',
            'idpag' => 950,
            'allocations' => [[
                'uuid_factura' => $previous,
                'amount' => '20.00',
                'allocation_type' => 'INVOICE_PAYMENT',
            ]],
        ]);

        $this->signedReceipt($db, $operation, 'TESTGROUPMIX5020950', '50.00', 0);
        $result = IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
            $operation, 'TESTGROUPMIX5020950', $billing, $this->testVerifiedOwner()
        );

        Assert::same(true, $result['ok']);
        Assert::same(false, $result['idempotency_reused']);
        Assert::same(2, count($result['invoice_allocations']));
        Assert::same($previous, $result['invoice_allocations'][0]['uuid_factura']);
        Assert::same('30.00', $result['invoice_allocations'][0]['amount']);
        Assert::same('20.00', $result['invoice_allocations'][1]['amount']);
        Assert::notSame($previous, $result['new_invoice_uuid']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());

        $replay = IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
            $operation, 'TESTGROUPMIX5020950', $billing, $this->testVerifiedOwner()
        );
        Assert::same(true, $replay['idempotency_reused']);
        Assert::same($result['uuid_payment'], $replay['uuid_payment']);
        Assert::same($result['new_invoice_uuid'], $replay['new_invoice_uuid']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
    }

    /**
     * The real GRUP invoice handler must use the atomic connector for a
     * receipt covering an unpaid preinvoice and a new fiscal remainder.
     */
    public function testSharedGroupInvoiceWorkerRoutesMixedReceiptAndReplay(): void
    {
        $db = TestDatabase::fresh();
        [$operation, $billing, $snapshot] = $this->stageGroup($db);
        $previous = $this->issueTestPreinvoice($db, $operation, $billing, '30.00');
        // An existing before-payment coverage claim used to trigger the
        // legacy full-invoice-only gate. The new path can reuse it ONLY
        // because both enrollment lines belong to the same locked family.
        (new \Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository())->claim(
            $db,
            [
                ['source_type' => 'INSCRIPCIO', 'source_id' => 751],
                ['source_type' => 'INSCRIPCIO', 'source_id' => 752],
            ],
            $previous,
            'TEST|GROUP|PREINVOICE|30'
        );
        $dsOrder = 'TESTGROUPWORKERMIX950';
        $this->signedReceipt($db, $operation, $dsOrder, '50.00', 0);
        $notifications = new RedsysNotificationRepository();
        $worker = new \Prisma\Sif\Service\RedsysGroupInvoiceService(
            $notifications,
            new \Prisma\Sif\Repository\LegacyGroupSnapshotRepository(),
            new LegacyGroupInvoicePayloadBuilder(),
            new \Prisma\Sif\Service\RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db)
        );
        $oldEnv = getenv('SIF_ENV');
        $oldFlag = getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED');
        try {
            putenv('SIF_ENV=test');
            putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1');
            foreach ([751, 752] as $id) {
                $db->prepare(
                    'INSERT INTO shared_receipt_verified_owner (
                        DS_ORDER, UUID_OPERATION, IDPAG, ID_INSC,
                        PAYER_TYPE, PAYER_REF, OWNER_TYPE, OWNER_REF,
                        OWNERSHIP_BASIS, EVIDENCE_SOURCE, EVIDENCE_REF,
                        VERIFIED_BY, VERIFIED_AT
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(6))'
                )->execute([
                    $dsOrder, $operation, 950, $id,
                    'PERSON', 'provider:test:950',
                    'PERSON', 'provider:test:950', 'DIRECT',
                    'PROVIDER_VERIFIED', 'synthetic:' . $dsOrder,
                    'authenticated-test-provider',
                ]);
            }
            $first = $worker->issueFromIntentSnapshot($db, $dsOrder, $snapshot);
            Assert::same(true, $first['ok']);
            Assert::same(false, $first['idempotency_reused']);
            Assert::same(2, count($first['invoice_allocations']));
            Assert::same($previous, $first['invoice_allocations'][0]['uuid_factura']);
            Assert::same('30.00', $first['invoice_allocations'][0]['amount']);
            Assert::same('20.00', $first['invoice_allocations'][1]['amount']);
            Assert::same('GRUP', $first['shared_receipt_sync']['source_type']);
            $replay = $worker->issueFromIntentSnapshot($db, $dsOrder, $snapshot);
            Assert::same(true, $replay['idempotency_reused']);
            Assert::same($first['uuid_factura'], $replay['uuid_factura']);
            Assert::same($first['uuid_payment'], $replay['uuid_payment']);
            Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
            Assert::same(4, (int) $db->query(
                "SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'"
            )->fetchColumn());
        } finally {
            $oldEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $oldEnv);
            $oldFlag === false ? putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED')
                : putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=' . $oldFlag);
        }
    }

    /**
     * A test-only legitimate preissued 30 EUR F1 commercial coverage.
     * No payment is written here: the following signed 50 EUR receipt must
     * collect its 30 EUR balance and create only a 20 EUR new invoice.
     */
    private function issueTestPreinvoice(
        \PDO $db,
        string $uuidOperation,
        array $billing,
        string $amount
    ): string {
        $db->beginTransaction();
        try {
            $frozen = (new \Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository())
                ->lockForNewInvoice($db, $uuidOperation, 950);
            $built = (new \Prisma\Sif\Service\SharedInstallmentFiscalLineBuilder())
                ->buildFromLockedCoverage($frozen['lines'], $amount, $frozen['recipient_key']);
            $year = (new \Prisma\Sif\Service\FiscalYearResolver())->resolveNewInvoiceYear(null);
            $payload = (new \Prisma\Sif\Service\InvoicePayloadValidator())->validate([
                'idempotency_key' => 'TEST|GROUP|PREINVOICE|30',
                'series' => 'A', 'year' => $year,
                'type' => 'F1', 'source_type' => 'GRUP', 'source_channel' => 'REDSYS',
                'created_by' => 'test-group-preinvoice',
                'billing' => $billing, 'totals' => $built['totals'],
                'lines' => $built['lines'],
                'shared_net_line_links' => $built['shared_net_line_links'],
                'uuid_operation' => $uuidOperation,
                'relations' => [
                    ['source_type'=>'GRUP','source_id'=>950,'idpag'=>950,'visible_alumne'=>0],
                    ['source_type'=>'INSCRIPCIO','source_id'=>751,'idpag'=>950,'visible_alumne'=>0],
                    ['source_type'=>'INSCRIPCIO','source_id'=>752,'idpag'=>950,'visible_alumne'=>0],
                ],
            ]);
            $invoices = new \Prisma\Sif\Repository\InvoiceRepository(
                new UuidGenerator(), new \Prisma\Sif\Domain\HashCalculator()
            );
            $sequence = (new \Prisma\Sif\Repository\FiscalSequenceRepository())
                ->next($db, 'A', $year);
            $created = $invoices->createInvoiceGraph(
                $db, $payload, $sequence, $invoices->lockChainState($db), true
            );
            (new \Prisma\Sif\Repository\CommercialOperationRepository())
                ->linkOrVerifyFiscalInvoice($db, $uuidOperation, $created['uuid_factura']);
            $db->commit();
            return $created['uuid_factura'];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    public function testOptInWorkerNeedsVerifiedOwnerRecordsAndReturnsRetryableSifResult(): void
    {
        $db = TestDatabase::fresh();
        [$operation, $billing] = $this->stageGroup($db);
        $dsOrder = 'TESTGROUPVERIFIED950';
        $this->signedReceipt($db, $operation, $dsOrder, '80.00', 0);

        $previousEnv = getenv('SIF_ENV');
        $previousFlag = getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED');
        try {
            putenv('SIF_ENV=test');
            putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1');
            $bridge = new \Prisma\Sif\Service\SharedReceiptWorkerBridge();
            Assert::throws(SifException::class, fn () => $bridge->settle(
                $db, IssueInvoiceTest::serviceFor($db), $operation, $dsOrder, $billing
            ), 409);
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            foreach ([751, 752] as $id) {
                $db->prepare(
                    'INSERT INTO shared_receipt_verified_owner (
                        DS_ORDER, UUID_OPERATION, IDPAG, ID_INSC, PAYER_TYPE,
                        PAYER_REF, OWNER_TYPE, OWNER_REF, OWNERSHIP_BASIS,
                        EVIDENCE_SOURCE, EVIDENCE_REF, VERIFIED_BY, VERIFIED_AT
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(6))'
                )->execute([
                    $dsOrder, $operation, 950, $id, 'PERSON', 'provider:test:950',
                    'PERSON', 'provider:test:950', 'DIRECT',
                    'PROVIDER_VERIFIED', 'test-attestation:' . $dsOrder,
                    'authenticated-test-provider',
                ]);
            }
            $first = $bridge->settle(
                $db, IssueInvoiceTest::serviceFor($db), $operation, $dsOrder, $billing
            );
            Assert::same(true, $first['ok']);
            Assert::same($dsOrder, $first['shared_receipt_sync']['ds_order']);
            Assert::same('GRUP', $first['shared_receipt_sync']['source_type']);
            Assert::matchesRegularExpression('/^[a-f0-9-]{36}$/', $first['uuid_factura']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            $replay = $bridge->settle(
                $db, IssueInvoiceTest::serviceFor($db), $operation, $dsOrder, $billing
            );
            Assert::same(true, $replay['idempotency_reused']);
            Assert::same($first['uuid_payment'], $replay['uuid_payment']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        } finally {
            if ($previousEnv === false) {
                putenv('SIF_ENV');
            } else {
                putenv('SIF_ENV=' . $previousEnv);
            }
            if ($previousFlag === false) {
                putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED');
            } else {
                putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=' . $previousFlag);
            }
        }
    }

    public function testLegacyProjectionFailureAfterCommitReplaysSameChargeAndInvoice(): void
    {
        $db = TestDatabase::fresh();
        [$operation, $billing] = $this->stageGroup($db);
        $dsOrder = 'TESTGROUPLEGACYRETRY950';
        $this->signedReceipt($db, $operation, $dsOrder, '80.00', 0);
        foreach ([751, 752] as $id) {
            $db->prepare(
                'INSERT INTO shared_receipt_verified_owner (
                    DS_ORDER, UUID_OPERATION, IDPAG, ID_INSC, PAYER_TYPE,
                    PAYER_REF, OWNER_TYPE, OWNER_REF, OWNERSHIP_BASIS,
                    EVIDENCE_SOURCE, EVIDENCE_REF, VERIFIED_BY, VERIFIED_AT
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(6))'
            )->execute([
                $dsOrder, $operation, 950, $id,
                'PERSON', 'provider:test:950', 'PERSON', 'provider:test:950',
                'DIRECT', 'PROVIDER_VERIFIED', 'synthetic:' . $dsOrder,
                'authenticated-test-provider',
            ]);
        }

        $oldEnv = getenv('SIF_ENV');
        $oldFlag = getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED');
        try {
            putenv('SIF_ENV=test');
            putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1');
            $bridge = new \Prisma\Sif\Service\SharedReceiptWorkerBridge();
            $first = $bridge->settle(
                $db, IssueInvoiceTest::serviceFor($db), $operation, $dsOrder, $billing
            );
            Assert::same(true, $first['ok']);
            Assert::same(false, $first['idempotency_reused']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());

            $legacy = new SharedProjectionLegacyPdo([
                751 => ['ID' => 751, 'IDPAG' => 950, 'TIPUS_INSC' => 'G',
                    'A_PAGAR' => '120.00', 'PAGAMENT' => '0.00', 'INSC CURS' => 'M'],
                752 => ['ID' => 752, 'IDPAG' => 950, 'TIPUS_INSC' => 'G',
                    'A_PAGAR' => '80.00', 'PAGAMENT' => '0.00', 'INSC CURS' => 'M'],
            ], true);
            $projection = new \Prisma\Sif\Service\SharedReceiptLegacyProjectionService();
            Assert::throws(\RuntimeException::class, fn () =>
                $projection->sync($db, $legacy, $first['shared_receipt_sync'])
            );
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());

            $replay = $bridge->settle(
                $db, IssueInvoiceTest::serviceFor($db), $operation, $dsOrder, $billing
            );
            Assert::same(true, $replay['idempotency_reused']);
            Assert::same($first['uuid_payment'], $replay['uuid_payment']);
            Assert::same($first['uuid_factura'], $replay['uuid_factura']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());

            $legacy->failUpdates = false;
            $synced = $projection->sync($db, $legacy, $replay['shared_receipt_sync']);
            Assert::same(true, $synced['ok']);
            Assert::same(2, $synced['inscription_count']);
            Assert::same('80.00', $legacy->rows[751]['PAGAMENT']);
            Assert::same('0.00', $legacy->rows[752]['PAGAMENT']);
        } finally {
            $oldEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $oldEnv);
            $oldFlag === false ? putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED')
                : putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=' . $oldFlag);
        }
    }

    public function testLegacySyncingProcessorRetriesProjectionWithoutSecondChargeOrInvoice(): void
    {
        $db = TestDatabase::fresh();
        [$operation, $billing] = $this->stageGroup($db);
        $dsOrder = 'TESTGROUPPROCESSRETRY950';
        $this->signedReceipt($db, $operation, $dsOrder, '80.00', 0);
        foreach ([751, 752] as $id) {
            $db->prepare(
                'INSERT INTO shared_receipt_verified_owner (
                    DS_ORDER, UUID_OPERATION, IDPAG, ID_INSC, PAYER_TYPE,
                    PAYER_REF, OWNER_TYPE, OWNER_REF, OWNERSHIP_BASIS,
                    EVIDENCE_SOURCE, EVIDENCE_REF, VERIFIED_BY, VERIFIED_AT
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(6))'
            )->execute([
                $dsOrder, $operation, 950, $id,
                'PERSON', 'provider:test:950', 'PERSON', 'provider:test:950',
                'DIRECT', 'PROVIDER_VERIFIED', 'synthetic:' . $dsOrder,
                'authenticated-test-provider',
            ]);
        }

        $legacy = new SharedProjectionLegacyPdo([
            751 => ['ID' => 751, 'IDPAG' => 950, 'TIPUS_INSC' => 'G',
                'A_PAGAR' => '120.00', 'PAGAMENT' => '0.00', 'INSC CURS' => 'M'],
            752 => ['ID' => 752, 'IDPAG' => 950, 'TIPUS_INSC' => 'G',
                'A_PAGAR' => '80.00', 'PAGAMENT' => '0.00', 'INSC CURS' => 'M'],
        ], true);

        $inner = new class($operation, $dsOrder, $billing) implements \Prisma\Sif\Service\RedsysJobProcessor {
            public function __construct(
                private string $operation,
                private string $order,
                private array $billing
            ) {}
            public function process(\PDO $sifDb, array $job): array
            {
                return (new \Prisma\Sif\Service\SharedReceiptWorkerBridge())->settle(
                    $sifDb,
                    IssueInvoiceTest::serviceFor($sifDb),
                    $this->operation,
                    $this->order,
                    $this->billing
                );
            }
        };
        $processor = new \Prisma\Sif\Service\RedsysLegacySyncingProcessor(
            $inner,
            $legacy,
            new \Prisma\Sif\Service\LegacySyncService(
                new \Prisma\Sif\Repository\LegacySyncRepository()
            )
        );
        $job = ['SOURCE_TYPE' => 'GRUP', 'DS_ORDER' => $dsOrder];

        $oldEnv = getenv('SIF_ENV');
        $oldFlag = getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED');
        try {
            putenv('SIF_ENV=test');
            putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1');
            Assert::throws(\RuntimeException::class, fn () => $processor->process($db, $job));
            $firstPayment = (string) $db->query(
                'SELECT UUID_PAYMENT FROM payment_transaction WHERE DS_ORDER = "' . $dsOrder . '"'
            )->fetchColumn();
            $firstInvoice = (string) $db->query(
                'SELECT UUID_FACTURA FROM factura ORDER BY ID LIMIT 1'
            )->fetchColumn();
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());

            $legacy->failUpdates = false;
            $retry = $processor->process($db, $job);
            Assert::same(true, $retry['ok']);
            Assert::same(true, $retry['idempotency_reused']);
            Assert::same($firstPayment, $retry['uuid_payment']);
            Assert::same($firstInvoice, $retry['uuid_factura']);
            Assert::same(true, $retry['legacy_sync_executed']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same('80.00', $legacy->rows[751]['PAGAMENT']);
            Assert::same('0.00', $legacy->rows[752]['PAGAMENT']);
        } finally {
            $oldEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $oldEnv);
            $oldFlag === false ? putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED')
                : putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=' . $oldFlag);
        }
    }

    public function testSharedRuntimeRemainsOffInQualifiedEnvironments(): void
    {
        $env = getenv('SIF_ENV');
        $flag = getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED');
        try {
            putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1');
            putenv('SIF_ENV=production');
            Assert::same(false, (new \Prisma\Sif\Service\SharedReceiptRuntimePolicy())->enabled());
            putenv('SIF_ENV=preproduction');
            Assert::same(false, (new \Prisma\Sif\Service\SharedReceiptRuntimePolicy())->enabled());
            putenv('SIF_ENV=test');
            Assert::same(true, (new \Prisma\Sif\Service\SharedReceiptRuntimePolicy())->enabled());
        } finally {
            $env === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $env);
            $flag === false ? putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED')
                : putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=' . $flag);
        }
    }

    public function testUnverifiedOwnershipRollsBackInvoiceNumberPaymentAndFunds(): void
    {
        $db = TestDatabase::fresh();
        [$operation, $billing] = $this->stageGroup($db);
        $this->signedReceipt($db, $operation, 'TESTGROUPBAD950', '80.00', 0);
        Assert::throws(SifException::class, static fn () =>
            IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
                $operation, 'TESTGROUPBAD950', $billing,
                static fn (): array => []
            ), 409
        );
        foreach (['factura', 'factura_registres', 'payment_transaction',
                  'payment_allocation', 'enrollment_fund_movement',
                  'operation_line_invoice_link', 'fiscal_queue'] as $table) {
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
        }
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM fiscal_sequence WHERE TIPUS_SERIE = 'A'"
        )->fetchColumn());
    }

    private function stageGroup(\PDO $db): array
    {
        $snapshot = [
            'payment' => ['idpag' => 950],
            'responsible' => [
                'NOM' => 'Responsable', 'COGNOMS' => 'Grup',
                'DNI' => '44444444G', 'CORREU' => 'resp@example.test',
                'ADRECA' => 'Carrer Grup 4',
                'Codi_Postal' => '08004', 'Poblacio' => 'Barcelona',
            ],
            'items' => [],
        ];
        foreach ([751 => 'Anna', 752 => 'Biel'] as $id => $name) {
            $snapshot['items'][] = [
                'inscription' => [
                    'ID' => $id, 'IDPAG' => 950, 'ANY' => 2026, 'MES' => '06',
                    'CURS' => 'COM', 'Grup' => 'A', 'TIPUS_INSC' => 'G',
                    'NOM' => $name, 'COGNOMS' => 'Participant',
                    'DNI' => $id === 751 ? '11111111A' : '22222222B',
                    'CORREU' => strtolower($name) . '@example.test',
                    'A_PAGAR' => $id === 751 ? '120.00' : '80.00',
                    'TOTAL' => $id === 751 ? '120.00' : '80.00',
                    'PAGAMENT' => '0.00',
                ],
                'course' => ['NOM_CURS' => 'Comunicacio assertiva'],
            ];
        }
        $base = (new LegacyGroupInvoicePayloadBuilder())->build($snapshot);
        $db->beginTransaction();
        try {
            $staged = (new GroupInvoiceCommercialStager(new UuidGenerator()))
                ->stageAndEnrich($db, $snapshot, $base, 950);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return [(string) $staged['uuid_operation'], $base['billing'], $snapshot];
    }

    private function signedReceipt(
        \PDO $db,
        string $uuidOperation,
        string $dsOrder,
        string $amount,
        int $index
    ): void {
        (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(), new UuidGenerator()
        ))->create($db, [
            'ds_order' => $dsOrder, 'idpag' => 950,
            'source_type' => 'GRUP',
            'source_id' => 'IDPAG:950|PAID_BEFORE:' . [0, 8000, 14000][$index],
            'expected_amount' => $amount,
            'currency' => 'EUR', 'terminal' => '1',
            'snapshot' => [
                'operation' => ['uuid' => $uuidOperation],
                'payment' => ['idpag' => 950, 'amount' => $amount],
            ],
        ]);
        (new RedsysNotificationRepository())->recordReceived(
            $db, $dsOrder, 950, $amount, '0000', true,
            ['source' => 'test-signed-receipt'], 'VALIDATED'
        );
    }

    private function testVerifiedOwner(): callable
    {
        // Unit-test-only authenticated origin: production MUST resolve payer
        // and ownership evidence from its separate approved source.
        return static fn (\PDO $db, array $route, array $coverage): array => [
            'payer' => ['type' => 'PERSON', 'ref' => 'verified:test:950'],
            'owners' => [
                751 => ['type' => 'PERSON', 'ref' => 'verified:test:950',
                    'ownership_basis' => 'DIRECT', 'evidence_ref' => null],
                752 => ['type' => 'PERSON', 'ref' => 'verified:test:950',
                    'ownership_basis' => 'DIRECT', 'evidence_ref' => null],
            ],
        ];
    }
}

final class SharedProjectionLegacyPdo extends \PDO
{
    public bool $inTransactionFlag = false;
    public function __construct(public array $rows, public bool $failUpdates = false) {}
    public function beginTransaction(): bool { $this->inTransactionFlag = true; return true; }
    public function commit(): bool { $this->inTransactionFlag = false; return true; }
    public function rollBack(): bool { $this->inTransactionFlag = false; return true; }
    public function inTransaction(): bool { return $this->inTransactionFlag; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new SharedProjectionLegacyStatement($this, $query);
    }
}

final class SharedProjectionLegacyStatement extends \PDOStatement
{
    private mixed $result = false;
    public function __construct(private SharedProjectionLegacyPdo $db, private string $query) {}
    public function execute(?array $params = null): bool
    {
        $params ??= [];
        if (str_starts_with(ltrim($this->query), 'SELECT ID, IDPAG')) {
            $this->result = $this->db->rows[(int) ($params[0] ?? 0)] ?? false;
            return true;
        }
        if (str_starts_with(ltrim($this->query), 'UPDATE inscripcions SET PAGAMENT')) {
            if ($this->db->failUpdates) {
                throw new \RuntimeException('synthetic legacy projection failure');
            }
            $id = (int) ($params[4] ?? 0);
            if (!isset($this->db->rows[$id])) return true;
            $this->db->rows[$id]['PAGAMENT'] = (string) ($params[0] ?? '0.00');
            return true;
        }
        throw new \RuntimeException('Unexpected legacy projection SQL in test fixture');
    }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        $row = $this->result;
        $this->result = false;
        return $row;
    }
}
