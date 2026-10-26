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
            $dsOrder = '9500GRP' . ($index + 1);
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
        Assert::same(4, (int) $db->query("SELECT COUNT(*) FROM enrollment_fund_movement
            WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'")->fetchColumn());
        Assert::same(4, (int) $db->query('SELECT COUNT(*) FROM shared_receipt_fund_ownership')->fetchColumn());
        Assert::same(4, (int) $db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());
        // Ordered attribution exhausts enrollment 751 before funding 752.
        Assert::same([
            ['DS_ORDER' => '9500GRP1', 'ID_INSC' => 751, 'IMPORT' => '80.00'],
            ['DS_ORDER' => '9500GRP2', 'ID_INSC' => 751, 'IMPORT' => '40.00'],
            ['DS_ORDER' => '9500GRP2', 'ID_INSC' => 752, 'IMPORT' => '20.00'],
            ['DS_ORDER' => '9500GRP3', 'ID_INSC' => 752, 'IMPORT' => '60.00'],
        ], $db->query("SELECT p.DS_ORDER, f.ID_INSC_DESTI AS ID_INSC, f.IMPORT
            FROM enrollment_fund_movement f
            JOIN payment_transaction p ON p.UUID_PAYMENT = f.UUID_PAYMENT
            WHERE f.MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'
            ORDER BY p.DS_ORDER, f.ID_INSC_DESTI")->fetchAll(\PDO::FETCH_ASSOC));
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state')->fetchColumn());
    }

    public function testMixedThirtyPreviouslyIssuedPlusTwentyNewUsesOneCharge(): void
    {
        $db = TestDatabase::fresh();
        [$operation, $billing] = $this->stageGroup($db);
        $previous = $this->issueTestPreinvoice($db, $operation, $billing, '30.00');
        $this->signedReceipt($db, $operation, '9500MIX', '50.00', 0);
        $result = IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
            $operation, '9500MIX', $billing, $this->testVerifiedOwner()
        );
        Assert::same(true, $result['ok']);
        Assert::same(2, count($result['invoice_allocations']));
        $allocations = array_column($result['invoice_allocations'], 'amount', 'uuid_factura');
        Assert::same('30.00', $allocations[$previous]);
        Assert::same('20.00', $allocations[$result['new_invoice_uuid']]);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'"
        )->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM shared_receipt_fund_ownership')->fetchColumn());
        Assert::same('50.00', (string) $db->query(
            "SELECT SUM(IMPORT) FROM enrollment_fund_movement WHERE ID_INSC_DESTI = 751"
        )->fetchColumn());
        $replay = IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
            $operation, '9500MIX', $billing, $this->testVerifiedOwner()
        );
        Assert::same(true, $replay['idempotency_reused']);
        Assert::same($result['new_invoice_uuid'], $replay['new_invoice_uuid']);
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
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
        // because the invoiced enrollment belongs to the same locked family.
        (new \Prisma\Sif\Repository\InvoiceBeforePaymentCoverageRepository())->claim(
            $db,
            [
                ['source_type' => 'INSCRIPCIO', 'source_id' => 751],
            ],
            $previous,
            'TEST|GROUP|PREINVOICE|30'
        );
        $dsOrder = '9500WORKMIX';
        $confirmation = \Prisma\Sif\Service\GroupBillingConfirmationPolicy::normalize([
            'billing' => $billing,
            'payer' => ['source' => 'PAY_CHECKOUT_DECLARED',
                'name' => 'Pagador de prova', 'document' => '12345678Z'],
            'confirmed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'group_scope' => ['idpag' => 950, 'amount' => '50.00', 'inscription_ids' => [751, 752]],
        ], $snapshot, 950, '50.00');
        $snapshot['confirmed_billing'] = $confirmation['billing'];
        $snapshot['declared_payer'] = $confirmation['payer'];
        $snapshot['billing_confirmed_at'] = $confirmation['confirmed_at'];
        $snapshot['confirmed_group_scope'] = $confirmation['group_scope'];
        $this->signedReceipt($db, $operation, $dsOrder, '50.00', 0, $snapshot);
        $notifications = new RedsysNotificationRepository();
        $worker = new \Prisma\Sif\Service\RedsysGroupInvoiceService(
            $notifications,
            new \Prisma\Sif\Repository\LegacyGroupSnapshotRepository(),
            new LegacyGroupInvoicePayloadBuilder(),
            new \Prisma\Sif\Service\RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db),
            groupNotifications: new \Prisma\Sif\Service\GroupPaymentNotificationService(
                new \Prisma\Sif\Repository\NotificationOutboxRepository(new UuidGenerator())
            )
        );
        $oldEnv = getenv('SIF_ENV');
        $oldFlag = getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED');
        try {
            putenv('SIF_ENV=test');
            putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1');
            $first = $worker->issueFromIntentSnapshot($db, $dsOrder, $snapshot);
            Assert::same(true, $first['ok']);
            Assert::same(false, $first['idempotency_reused']);
            Assert::same(2, count($first['invoice_allocations']));
            $allocations = array_column($first['invoice_allocations'], 'amount', 'uuid_factura');
            Assert::same('30.00', $allocations[$previous]);
            Assert::same('20.00', $allocations[$first['new_invoice_uuid']]);
            Assert::same('GRUP', $first['shared_receipt_sync']['source_type']);
            $replay = $worker->issueFromIntentSnapshot($db, $dsOrder, $snapshot);
            Assert::same(true, $replay['idempotency_reused']);
            Assert::same($first['uuid_factura'], $replay['uuid_factura']);
            Assert::same($first['uuid_payment'], $replay['uuid_payment']);
            Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
            Assert::same(2, (int) $db->query(
                "SELECT COUNT(*) FROM enrollment_fund_movement WHERE MOVEMENT_TYPE = 'EXTERNAL_ALLOCATION'"
            )->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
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
                ->buildOrderedFromLockedCoverage($frozen['lines'], $amount, $frozen['recipient_key']);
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
        $dsOrder = '9500VERIFY';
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
            // The first 80.00 covers only enrollment 751 under ordered funding.
            foreach ([751] as $id) {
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
        $this->signedReceipt($db, $operation, '9500BAD', '80.00', 0);
        Assert::throws(SifException::class, static fn () =>
            IssueInvoiceTest::serviceFor($db)->settleSharedConfirmedReceipt(
                $operation, '9500BAD', $billing,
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
                'Codi_Postal' => '08004', 'Poblacio' => 'Barcelona', 'Provincia' => 'Barcelona',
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
        int $index,
        array $frozenSnapshot = []
    ): void {
        (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(), new UuidGenerator()
        ))->create($db, [
            'ds_order' => $dsOrder, 'idpag' => 950,
            'source_type' => 'GRUP',
            'source_id' => 'IDPAG:950|PAID_BEFORE:' . [0, 8000, 14000][$index],
            'expected_amount' => $amount,
            'currency' => 'EUR', 'terminal' => '1',
            'snapshot' => array_replace($frozenSnapshot, [
                'operation' => ['uuid' => $uuidOperation],
                'payment' => ['idpag' => 950, 'amount' => $amount],
            ]),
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
