<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysPackPaymentIntentServiceTest
{
    public function testStagesPackOperationPartyAndLinesBeforeIntent(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();

        $result = $service->create($db, $this->input('910000000001'));

        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_operation']);
        Assert::same(2, count($result['operation_line_uuids']));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());

        $operation = $db->query('SELECT * FROM commercial_operation')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PACK_PAYMENT', $operation['OPERATION_TYPE']);
        Assert::same('PACK_PAYMENT', $operation['SOURCE_TYPE']);
        Assert::same('IDPAG:910|PACK:77', $operation['SOURCE_ID']);
        Assert::same('240.00', (string) $operation['GROSS_AMOUNT']);
        Assert::same('30.00', (string) $operation['DISCOUNT_AMOUNT']);
        Assert::same('210.00', (string) $operation['NET_AMOUNT']);
        Assert::same('INTENT_CREATED', $operation['STATUS']);
        Assert::same($result['uuid_intent'], $operation['UUID_INTENT']);

        $intentSnapshot = json_decode(
            (string) $db->query(
                "SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER='910000000001'"
            )->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        Assert::same($result['uuid_operation'], $intentSnapshot['operation']['uuid']);
        Assert::same(
            $result['operation_line_uuids'][0],
            $intentSnapshot['items'][0]['operation_line_uuid']
        );
        Assert::same(
            $result['operation_line_uuids'][1],
            $intentSnapshot['items'][1]['operation_line_uuid']
        );
    }

    public function testMalformedPackIntentEnvelopeCannotAllocateFiscalState(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();
        $base = $this->input('910000000099');
        foreach ([
            ['idpag' => 910.0],
            ['expected_amount' => 210.0],
            ['source_id' => 77.0],
            ['source_type' => ['PACK']],
            ['currency' => true],
            ['terminal' => 1.0],
            ['created_by' => ['forged']],
        ] as $invalid) {
            Assert::throws(SifException::class, fn () =>
                $service->create($db, array_replace($base, $invalid)), 422);
        }
        $badPack = $base;
        $badPack['snapshot']['pack']['ID_PACK'] = 77.0;
        Assert::throws(SifException::class, fn () =>
            $service->create($db, $badPack), 422);

        // Every malformed envelope must stop before staging or intent creation.
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testNoUntrustedMultiRecipientMapReachesFiscalIntent(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();
        $base = $this->input('910000000090');
        $cases = [
            ['snapshot' => ['confirmed_pack_recipients' => ['idpag' => 910]]],
            ['snapshot' => ['recipients' => [
                ['id_insc' => 501, 'recipient_key' => 'NIF:12345678Z'],
            ]]],
            ['item' => ['billing_recipient' => [
                'name' => 'Other', 'nif' => 'B12345678',
            ]]],
            ['item' => ['inscription' => [
                'recipient_key' => 'NIF:B12345678',
            ]]],
            ['item' => ['inscription' => [
                'fiscal_recipient' => ['name' => 'Other', 'nif' => 'B12345678'],
            ]]],
            ['snapshot' => ['recipient_partitions' => null]],
            ['snapshot' => ['recipient_map' => ['701' => 'NIF:B12345678']]],
        ];
        foreach ($cases as $case) {
            $input = $base;
            if (isset($case['item'])) {
                // Array union (+) silently discards nested 'inscription'
                // keys already present in the base item; merge these test
                // mutations recursively so the forged recipient is real.
                $input['snapshot']['items'][0] = array_replace_recursive(
                    $input['snapshot']['items'][0], $case['item']
                );
            } else {
                $input['snapshot'] += $case['snapshot'];
            }
            Assert::throws(SifException::class, fn () =>
                $service->create($db, $input), 409);
        }
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testRetryReusesCanonicalPackIntentEvenWhenCheckoutGeneratedAnotherOrder(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();

        $first = $service->create($db, $this->input('910000000011'));
        $second = $service->create($db, $this->input('910000000012'));

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same('910000000011', $second['ds_order']);
        foreach ([
            'idpag' => 910,
            'source_type' => 'PACK',
            'source_id' => '77',
            'expected_amount' => '210.00',
            'currency' => 'EUR',
            'terminal' => '1',
        ] as $field => $expected) {
            Assert::same($expected, $first[$field]);
            Assert::same($expected, $second[$field]);
        }
        Assert::same('PENDING', $second['status']);
        Assert::same(false, array_key_exists('billing', $second));
        Assert::same(false, array_key_exists('snapshot', $second));
        Assert::same($first['operation_line_uuids'], $second['operation_line_uuids']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testRetryAfterPackCallbackFailsClosedUntilReconciliation(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();
        $first = $service->create($db, $this->input('910000000021'));

        (new RedsysNotificationRepository())->recordReceived(
            $db,
            $first['ds_order'],
            910,
            '210.00',
            '0000',
            true,
            ['source' => 'pack-staging-test'],
            'VALIDATED'
        );

        Assert::throws(SifException::class, function () use ($db, $service): void {
            $service->create($db, $this->input('910000000022'));
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testConflictingPackAmountCannotReuseSameCommercialPurchase(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service();
        $service->create($db, $this->input('910000000031'));

        $conflict = $this->input('910000000032');
        $conflict['expected_amount'] = '200.00';
        $conflict['snapshot']['payment']['amount'] = '200.00';

        Assert::throws(SifException::class, function () use ($db, $service, $conflict): void {
            $service->create($db, $conflict);
        }, 409);

        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testOptInFractionalPackReusesPendingOrderThenAdvancesAfterSifCharge(): void
    {
        $db = TestDatabase::fresh();
        $previousEnv = getenv('SIF_ENV');
        $previousFlag = getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED');
        try {
            putenv('SIF_ENV=test');
            putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1');
            $service = $this->service();
            $input = $this->input('910000000080');
            $input['expected_amount'] = '80.00';
            $input['snapshot']['payment']['amount'] = '80.00';
            $first = $service->create($db, $input);
            Assert::same('80.00', $first['expected_amount']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
            $repeat = $input;
            $repeat['ds_order'] = '910000000081';
            $pending = $service->create($db, $repeat);
            Assert::same(true, $pending['idempotency_reused']);
            Assert::same($first['ds_order'], $pending['ds_order']);

            (new RedsysNotificationRepository())->recordReceived(
                $db, $first['ds_order'], 910, '80.00', '0000', true,
                ['source'=>'synthetic-pack-owner-test'], 'VALIDATED'
            );
            foreach ([501, 502] as $id) {
                $db->prepare(
                    'INSERT INTO shared_receipt_verified_owner (
                        DS_ORDER, UUID_OPERATION, IDPAG, ID_INSC,
                        PAYER_TYPE, PAYER_REF, OWNER_TYPE, OWNER_REF,
                        OWNERSHIP_BASIS, EVIDENCE_SOURCE, EVIDENCE_REF,
                        VERIFIED_BY, VERIFIED_AT
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(6))'
                )->execute([
                    $first['ds_order'], $first['uuid_operation'], 910, $id,
                    'PERSON', 'provider:test:910',
                    'PERSON', 'provider:test:910', 'DIRECT',
                    'PROVIDER_VERIFIED', 'test-evidence:' . $first['ds_order'],
                    'authenticated-test-provider',
                ]);
            }
            $receipt = (new \Prisma\Sif\Service\SharedReceiptWorkerBridge())->settle(
                $db, IssueInvoiceTest::serviceFor($db),
                $first['uuid_operation'], $first['ds_order'], $input['snapshot']['billing']
            );
            Assert::same(true, $receipt['ok']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            $second = $this->input('910000000130');
            $second['expected_amount'] = '130.00';
            $second['snapshot']['payment']['amount'] = '130.00';
            $next = $service->create($db, $second);
            Assert::same(false, $next['idempotency_reused']);
            Assert::notSame($first['ds_order'], $next['ds_order']);
            Assert::same($first['uuid_operation'], $next['uuid_operation']);
            Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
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

    /**
     * Exercise the PACK invoice worker boundary itself, rather than calling
     * SharedReceiptWorkerBridge directly as the intent test above does.
     * Each signed receipt must yield one F1 and one CHARGE, and retries must
     * leave all immutable fiscal/economic ledgers unchanged.
     */
    public function testSharedPackInvoiceWorkerSettlesTwoFractionsAndReplays(): void
    {
        $db = TestDatabase::fresh();
        $oldEnv = getenv('SIF_ENV');
        $oldFlag = getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED');
        try {
            putenv('SIF_ENV=test');
            putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1');
            $intents = $this->service();
            $notifications = new RedsysNotificationRepository();
            $worker = new \Prisma\Sif\Service\RedsysPackInvoiceService(
                $notifications,
                new \Prisma\Sif\Repository\LegacyPackSnapshotRepository(),
                new \Prisma\Sif\Service\LegacyPackInvoicePayloadBuilder(),
                new \Prisma\Sif\Service\RedsysInvoicePayloadBuilder($notifications),
                IssueInvoiceTest::serviceFor($db),
                new \Prisma\Sif\Service\PackPaymentNotificationService(
                    new \Prisma\Sif\Repository\NotificationOutboxRepository(new UuidGenerator())
                )
            );
            $operation = null;
            $uuids = [];
            foreach (['80.00', '130.00'] as $index => $amount) {
                $input = $this->input('9100000001' . str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT));
                $input['expected_amount'] = $amount;
                $input['snapshot']['payment']['amount'] = $amount;
                $intent = $intents->create($db, $input);
                $operation ??= $intent['uuid_operation'];
                Assert::same($operation, $intent['uuid_operation']);
                $dsOrder = (string) $intent['ds_order'];
                $notifications->recordReceived(
                    $db, $dsOrder, 910, $amount, '0000', true,
                    ['source' => 'synthetic-pack-worker-fraction'], 'VALIDATED'
                );
                foreach ([501, 502] as $id) {
                    $db->prepare(
                        'INSERT INTO shared_receipt_verified_owner (
                             DS_ORDER, UUID_OPERATION, IDPAG, ID_INSC,
                             PAYER_TYPE, PAYER_REF, OWNER_TYPE, OWNER_REF,
                             OWNERSHIP_BASIS, EVIDENCE_SOURCE, EVIDENCE_REF,
                             VERIFIED_BY, VERIFIED_AT
                         ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(6))'
                    )->execute([
                        $dsOrder, $operation, 910, $id,
                        'PERSON', 'provider:test:910',
                        'PERSON', 'provider:test:910', 'DIRECT',
                        'PROVIDER_VERIFIED', 'synthetic:' . $dsOrder,
                        'authenticated-test-provider',
                    ]);
                }
                $stmt = $db->prepare(
                    'SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER = ?'
                );
                $stmt->execute([$dsOrder]);
                $frozen = json_decode(
                    (string) $stmt->fetchColumn(), true, 512, JSON_THROW_ON_ERROR
                );
                $first = $worker->issueFromIntentSnapshot($db, $dsOrder, $frozen);
                Assert::same(true, $first['ok']);
                Assert::same(false, $first['idempotency_reused']);
                Assert::same($dsOrder, $first['shared_receipt_sync']['ds_order']);
                Assert::same(1, count($first['invoice_allocations']));
                Assert::same($amount, $first['invoice_allocations'][0]['amount']);
                Assert::same(false, $first['notification_outbox']['idempotency_reused']);
                $replay = $worker->issueFromIntentSnapshot($db, $dsOrder, $frozen);
                Assert::same(true, $replay['idempotency_reused']);
                Assert::same($first['uuid_factura'], $replay['uuid_factura']);
                Assert::same($first['uuid_payment'], $replay['uuid_payment']);
                Assert::same(true, $replay['notification_outbox']['idempotency_reused']);
                $uuids[] = $first['uuid_factura'];
            }
            Assert::same(2, count(array_unique($uuids)));
            foreach ([
                'factura' => 2,
                'factura_registres' => 2,
                'fiscal_queue' => 2,
                'payment_transaction' => 2,
                'payment_allocation' => 2,
                'enrollment_fund_movement' => 4,
                'shared_receipt_fund_ownership' => 4,
                'notification_outbox' => 2,
            ] as $table => $count) {
                Assert::same(
                    $count,
                    (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn()
                );
            }
            $rows = $db->query(
                "SELECT UUID_PAYMENT, TEMPLATE_CODE, PAYLOAD_JSON
                 FROM notification_outbox ORDER BY IDEMPOTENCY_KEY"
            )->fetchAll(\PDO::FETCH_ASSOC);
            $amounts = [];
            foreach ($rows as $row) {
                Assert::same('PACK_RECEIPT_CONFIRMED', $row['TEMPLATE_CODE']);
                $payload = json_decode((string) $row['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
                Assert::same('RECEIPT_ONLY', $payload['confirmation_scope']);
                Assert::same(1, count($payload['invoice_allocations']));
                Assert::same((string) $row['UUID_PAYMENT'], $payload['uuid_payment']);
                $amounts[] = $payload['receipt_amount'];
            }
            sort($amounts);
            Assert::same(['130.00', '80.00'], $amounts);
        } finally {
            $oldEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $oldEnv);
            $oldFlag === false ? putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED')
                : putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=' . $oldFlag);
        }
    }

    public function testAtomicPackOutboxIdempotencyConflictRollsBackFiscalAndEconomicWrites(): void
    {
        $db = TestDatabase::fresh();
        $oldEnv = getenv('SIF_ENV');
        $oldFlag = getenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED');
        try {
            putenv('SIF_ENV=test');
            putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=1');
            $dsOrder = '910000000090';
            $input = $this->input($dsOrder);
            $input['expected_amount'] = '80.00';
            $input['snapshot']['payment']['amount'] = '80.00';
            $intent = $this->service()->create($db, $input);
            $operation = (string) $intent['uuid_operation'];
            $notifications = new RedsysNotificationRepository();
            $notifications->recordReceived(
                $db, $dsOrder, 910, '80.00', '0000', true,
                ['source' => 'synthetic-pack-atomic-rollback'], 'VALIDATED'
            );
            foreach ([501, 502] as $id) {
                $db->prepare(
                    'INSERT INTO shared_receipt_verified_owner (
                        DS_ORDER, UUID_OPERATION, IDPAG, ID_INSC, PAYER_TYPE,
                        PAYER_REF, OWNER_TYPE, OWNER_REF, OWNERSHIP_BASIS,
                        EVIDENCE_SOURCE, EVIDENCE_REF, VERIFIED_BY, VERIFIED_AT
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(6))'
                )->execute([
                    $dsOrder, $operation, 910, $id,
                    'PERSON', 'provider:test:910', 'PERSON', 'provider:test:910',
                    'DIRECT', 'PROVIDER_VERIFIED', 'synthetic:' . $dsOrder,
                    'authenticated-test-provider',
                ]);
            }
            $stmt = $db->prepare('SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER = ?');
            $stmt->execute([$dsOrder]);
            $frozen = json_decode((string) $stmt->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
            // A conflicting pre-existing idempotency key forces failure
            // precisely when the outbox is enqueued, after the SIF receipt
            // has been prepared in the same transaction.
            (new \Prisma\Sif\Repository\NotificationOutboxRepository(
                new UuidGenerator()
            ))->enqueue($db, [
                'idempotency_key' => 'NOTIFY|PACK_RECEIPT_CONFIRMED|ORDER:' . $dsOrder,
                'template_code' => 'CONFLICTING_TEST_MESSAGE',
                'template_version' => 'v1',
                'recipient_type' => 'ALUMNE',
                'recipient_hash' => hash('sha256', 'other@example.test'),
                'correlation_id' => 'REDSYS|' . $dsOrder,
                'payload' => ['test_conflict' => true],
            ]);
            $worker = new \Prisma\Sif\Service\RedsysPackInvoiceService(
                $notifications,
                new \Prisma\Sif\Repository\LegacyPackSnapshotRepository(),
                new \Prisma\Sif\Service\LegacyPackInvoicePayloadBuilder(),
                new \Prisma\Sif\Service\RedsysInvoicePayloadBuilder($notifications),
                IssueInvoiceTest::serviceFor($db),
                new \Prisma\Sif\Service\PackPaymentNotificationService(
                    new \Prisma\Sif\Repository\NotificationOutboxRepository(new UuidGenerator())
                )
            );
            Assert::throws(\Prisma\Sif\Exception\SifException::class,
                fn () => $worker->issueFromIntentSnapshot($db, $dsOrder, $frozen)
            );
            foreach (['factura', 'factura_registres', 'payment_transaction',
                'payment_allocation', 'enrollment_fund_movement',
                'fiscal_queue'] as $table) {
                Assert::same(0, (int) $db->query(
                    'SELECT COUNT(*) FROM ' . $table
                )->fetchColumn());
            }
            Assert::same(1, (int) $db->query(
                'SELECT COUNT(*) FROM notification_outbox'
            )->fetchColumn());
            Assert::same(
                'CONFLICTING_TEST_MESSAGE',
                (string) $db->query('SELECT TEMPLATE_CODE FROM notification_outbox')
                    ->fetchColumn()
            );
        } finally {
            $oldEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $oldEnv);
            $oldFlag === false ? putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED')
                : putenv('SIF_SHARED_RECEIPT_ATOMIC_ENABLED=' . $oldFlag);
        }
    }

    private function service(): RedsysPackPaymentIntentService
    {
        $generic = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );

        return new RedsysPackPaymentIntentService($generic);
    }

    private function input(string $dsOrder): array
    {
        return [
            'ds_order' => $dsOrder,
            'idpag' => 910,
            'source_type' => 'PACK',
            'source_id' => '77',
            'expected_amount' => '210.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'created_by' => 'pack-checkout-test',
            'snapshot' => $this->snapshot(),
        ];
    }

    private function snapshot(): array
    {
        return [
            'pack' => [
                'ID_PACK' => 77,
                'TITOL' => 'Benestar docent',
                'CODI' => 'BDOC',
            ],
            'billing' => [
                'name' => 'Maria Exemple',
                'nif' => '12345678Z',
                'email' => 'maria@example.test',
                'address' => 'Carrer Exemple 1',
                'cp' => '08001',
                'city' => 'Barcelona',
                'country' => 'ES',
            ],
            'payment' => [
                'idpag' => 910,
                'amount' => '210.00',
            ],
            'items' => [
                [
                    'ordinal' => 1,
                    'inscription' => $this->inscription(
                        501,
                        '06',
                        'ABC',
                        '120.00',
                        '0.00'
                    ),
                    'course' => ['NOM_CURS' => 'Gestio emocional'],
                ],
                [
                    'ordinal' => 2,
                    'inscription' => $this->inscription(
                        502,
                        '07',
                        'DEF',
                        '120.00',
                        '30.00'
                    ),
                    'course' => ['NOM_CURS' => 'Tutoria efectiva'],
                ],
            ],
        ];
    }

    private function inscription(
        int $id,
        string $month,
        string $course,
        string $base,
        string $discount
    ): array {
        $total = number_format((float) $base - (float) $discount, 2, '.', '');

        return [
            'ID' => $id,
            'IDPAG' => 910,
            'ANY' => 2026,
            'MES' => $month,
            'CURS' => $course,
            'TIPUS_INSC' => 'P',
            'NOM' => 'Maria',
            'COGNOMS' => 'Exemple',
            'DNI' => '12345678Z',
            'CORREU' => 'maria@example.test',
            'ADRECA' => 'Carrer Exemple 1',
            'Codi_Postal' => '08001',
            'Poblacio' => 'Barcelona',
            'A_PAGAR' => $total,
            'IMPORT_BASE' => $base,
            'DESC_IMPORT' => $discount,
            'DESC_PCT' => $discount === '0.00' ? '0.00' : '25.00',
            'TOTAL' => $total,
            'FRACCIONAT' => 0,
        ];
    }
}
