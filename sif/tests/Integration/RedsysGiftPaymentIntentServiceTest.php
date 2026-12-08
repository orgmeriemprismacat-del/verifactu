<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGiftSnapshotRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\GiftPurchaseCommercialStager;
use Prisma\Sif\Service\RedsysDsOrderGenerator;
use Prisma\Sif\Service\RedsysGiftPaymentIntentService;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysGiftPaymentIntentServiceTest
{
    public function testCreatesIntentFromAuthoritativeLegacyGift(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysGiftIntentLegacySpyPdo([$this->giftRow()]);

        $result = $this->service()->create($sifDb, $legacyDb, [
            'gift_id' => 77,
            'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
            'ds_order' => '770000000001',
            'created_by' => 'pay-prisma-cat',
        ]);

        Assert::same('770000000001', $result['ds_order']);
        Assert::same('120.00', $result['amount']);
        Assert::same(77, $result['gift_id']);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_operation']);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_operation_line']);
        Assert::same(1, (int) $sifDb->query(
            'SELECT COUNT(*) FROM commercial_operation'
        )->fetchColumn());
        Assert::same(1, (int) $sifDb->query(
            'SELECT COUNT(*) FROM commercial_operation_party'
        )->fetchColumn());
        Assert::same(1, (int) $sifDb->query(
            'SELECT COUNT(*) FROM commercial_operation_line'
        )->fetchColumn());

        $operation = $sifDb->query(
            'SELECT SOURCE_TYPE, SOURCE_ID, STATUS, UUID_INTENT, NET_AMOUNT
             FROM commercial_operation'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('REGAL', $operation['SOURCE_TYPE']);
        Assert::same('77', (string) $operation['SOURCE_ID']);
        Assert::same('INTENT_CREATED', $operation['STATUS']);
        Assert::same($result['uuid_intent'], $operation['UUID_INTENT']);
        Assert::same('120.00', (string) $operation['NET_AMOUNT']);

        $row = $sifDb->query(
            "SELECT SOURCE_TYPE, SOURCE_ID, EXPECTED_AMOUNT, IDPAG, SNAPSHOT_JSON
             FROM redsys_payment_intent WHERE DS_ORDER='770000000001'"
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('REGAL', $row['SOURCE_TYPE']);
        Assert::same('77', (string) $row['SOURCE_ID']);
        Assert::same('120.00', number_format((float) $row['EXPECTED_AMOUNT'], 2, '.', ''));
        Assert::same(null, $row['IDPAG']);

        $snapshot = json_decode((string) $row['SNAPSHOT_JSON'], true);
        Assert::same('REGAL-77', $snapshot['gift']['CODI']);
        Assert::same('120.00', $snapshot['gift']['IMPORT']);
        Assert::same(2, $snapshot['gift']['ESTIL']);
        Assert::same('Per molts anys!', $snapshot['gift']['DEDICATORIA']);
        Assert::same($result['uuid_operation'], $snapshot['operation']['uuid']);
        Assert::same($result['uuid_operation_line'], $snapshot['operation']['line_uuid']);
    }

    public function testReusesSinglePendingIntentForSameGift(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysGiftIntentLegacySpyPdo([
            $this->giftRow(),
            $this->giftRow(),
        ]);

        $first = $this->service()->create($sifDb, $legacyDb, [
            'gift_id' => 77,
            'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
            'ds_order' => '770000000011',
            'created_by' => 'pay-prisma-cat',
        ]);
        $second = $this->service()->create($sifDb, $legacyDb, [
            'gift_id' => 77,
            'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
            'created_by' => 'pay-prisma-cat',
        ]);

        Assert::same('770000000011', $first['ds_order']);
        Assert::same('770000000011', $second['ds_order']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(
            1,
            (int) $sifDb->query(
                "SELECT COUNT(*) FROM redsys_payment_intent
                 WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID='77'"
            )->fetchColumn()
        );
        Assert::same(1, (int) $sifDb->query(
            'SELECT COUNT(*) FROM commercial_operation'
        )->fetchColumn());
        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same($first['uuid_operation_line'], $second['uuid_operation_line']);
    }

    public function testPendingIntentWithoutCardFieldsKeepsOriginalFrozenSnapshot(): void
    {
        $sifDb = TestDatabase::fresh();
        $old = $this->giftRow();
        unset($old['ESTIL'], $old['DEDICATORIA']);
        $legacy = new RedsysGiftIntentLegacySpyPdo([$old, $this->giftRow()]);
        $first = $this->service()->create($sifDb, $legacy, [
            'gift_id' => 77, 'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(), 'ds_order' => '770000000019',
        ]);
        $second = $this->service()->create($sifDb, $legacy, [
            'gift_id' => 77, 'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
        ]);
        Assert::same($first['ds_order'], $second['ds_order']);
        Assert::same(true, $second['idempotency_reused']);
        $frozen = json_decode((string) $sifDb->query(
            "SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER='770000000019'"
        )->fetchColumn(), true);
        Assert::same(false, array_key_exists('ESTIL', $frozen['gift']));
        Assert::same(false, array_key_exists('DEDICATORIA', $frozen['gift']));
    }

    public function testPreCutoverPendingIntentRequiresReconciliationBeforeCommercialStaging(): void
    {
        $sifDb = TestDatabase::fresh();
        $gift = $this->giftRow();
        $snapshot = ['gift' => $gift];

        // Seed an existing historical row, not a new unconfirmed authorization.
        (new RedsysPaymentIntentRepository())->insert($sifDb, [
            'uuid_intent' => (new UuidGenerator())->generate(),
            'ds_order' => '770000000010',
            'idpag' => null,
            'source_type' => 'REGAL',
            'source_id' => '77',
            'expected_amount' => '120.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot_json' => json_encode($snapshot, JSON_THROW_ON_ERROR),
            'status' => 'PENDING',
            'created_by' => 'pre-cutover',
            'expires_at' => (new \DateTimeImmutable('+10 minutes'))->format('Y-m-d H:i:s'),
        ]);

        Assert::throws(SifException::class, function () use ($sifDb, $gift): void {
            $this->service()->create(
                $sifDb,
                new RedsysGiftIntentLegacySpyPdo([$gift]),
                [
                    'gift_id' => 77,
                    'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
                ]
            );
        }, 409);

        Assert::same(0, (int) $sifDb->query(
            'SELECT COUNT(*) FROM commercial_operation'
        )->fetchColumn());
        Assert::same(1, (int) $sifDb->query(
            'SELECT COUNT(*) FROM redsys_payment_intent'
        )->fetchColumn());
    }

    public function testRejectsNewIntentAfterValidatedPaymentForSameGift(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysGiftIntentLegacySpyPdo([
            $this->giftRow(),
            $this->giftRow(),
        ]);

        $this->service()->create($sifDb, $legacyDb, [
            'gift_id' => 77,
            'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
            'ds_order' => '770000000012',
        ]);

        (new \Prisma\Sif\Repository\RedsysNotificationRepository())->recordReceived(
            $sifDb,
            '770000000012',
            null,
            '120.00',
            '0000',
            true,
            ['source' => 'gift-intent-test'],
            'VALIDATED'
        );

        Assert::throws(SifException::class, function () use ($sifDb, $legacyDb): void {
            $this->service()->create($sifDb, $legacyDb, [
                'gift_id' => 77,
                'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
            ]);
        }, 409);

        Assert::same(
            1,
            (int) $sifDb->query(
                "SELECT COUNT(*) FROM redsys_payment_intent
                 WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID='77'"
            )->fetchColumn()
        );
    }

    public function testExpiredPendingIntentRequiresReconciliationInsteadOfNewOrder(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysGiftIntentLegacySpyPdo([
            $this->giftRow(),
            $this->giftRow(),
        ]);

        $this->service()->create($sifDb, $legacyDb, [
            'gift_id' => 77,
            'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
            'ds_order' => '770000000013',
            'expires_at' => (new \DateTimeImmutable('+10 minutes'))->format('Y-m-d H:i:s'),
        ]);

        $sifDb->exec(
            "UPDATE redsys_payment_intent
             SET EXPIRES_AT = '2000-01-01 00:00:00'
             WHERE DS_ORDER = '770000000013'"
        );

        $exception = Assert::throws(
            SifException::class,
            function () use ($sifDb, $legacyDb): void {
                $this->service()->create($sifDb, $legacyDb, [
                    'gift_id' => 77,
                    'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
                ]);
            },
            409
        );

        Assert::stringContainsString('requires reconciliation', $exception->getMessage());
        Assert::same(
            1,
            (int) $sifDb->query(
                "SELECT COUNT(*) FROM redsys_payment_intent
                 WHERE SOURCE_TYPE='REGAL' AND SOURCE_ID='77'"
            )->fetchColumn()
        );
    }

    public function testNewGiftIntentGetsBoundedExpiryByDefault(): void
    {
        $sifDb = TestDatabase::fresh();
        $before = new \DateTimeImmutable('now');

        $this->service()->create(
            $sifDb,
            new RedsysGiftIntentLegacySpyPdo([$this->giftRow()]),
            [
                'gift_id' => 77,
                'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
                'ds_order' => '770000000014',
            ]
        );

        $raw = (string) $sifDb->query(
            "SELECT EXPIRES_AT FROM redsys_payment_intent
             WHERE DS_ORDER='770000000014'"
        )->fetchColumn();
        $expiry = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw);

        Assert::same(true, $expiry instanceof \DateTimeImmutable);
        Assert::same(true, $expiry > $before);
        Assert::same(true, $expiry <= $before->modify('+31 minutes'));
    }

    public function testExplicitGiftIntentExpiryCannotExceedConfiguredTtl(): void
    {
        $sifDb = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->service()->create(
                $sifDb,
                new RedsysGiftIntentLegacySpyPdo([$this->giftRow()]),
                [
                    'gift_id' => 77,
                    'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
                    'ds_order' => '770000000016',
                    'expires_at' => (new \DateTimeImmutable('+1 day'))
                        ->format('Y-m-d H:i:s'),
                ]
            );
        }, 422);

        Assert::same(
            0,
            (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()
        );
        Assert::same(
            0,
            (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn()
        );
    }

    public function testExplicitGiftIntentExpiryWithinTtlIsStoredAndCanBeReused(): void
    {
        $sifDb = TestDatabase::fresh();
        $expiresAt = (new \DateTimeImmutable('+10 minutes'))->format('Y-m-d H:i:s');
        $legacy = new RedsysGiftIntentLegacySpyPdo([
            $this->giftRow(),
            $this->giftRow(),
        ]);

        $first = $this->service()->create($sifDb, $legacy, [
            'gift_id' => 77,
            'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
            'ds_order' => '770000000017',
            'expires_at' => $expiresAt,
        ]);
        $second = $this->service()->create($sifDb, $legacy, [
            'gift_id' => 77,
            'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
        ]);

        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same(
            $expiresAt,
            (string) $sifDb->query(
                "SELECT EXPIRES_AT FROM redsys_payment_intent
                 WHERE DS_ORDER='770000000017'"
            )->fetchColumn()
        );
    }

    public function testCutoverServiceRejectsMissingBillingConfirmationBeforeDbWork(): void
    {
        $old = getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED');
        putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=1');
        try {
            Assert::throws(SifException::class, function (): void {
                $this->service()->create(
                    new RedsysGiftIntentLegacySpyPdo([]),
                    new RedsysGiftIntentLegacySpyPdo([]),
                    ['gift_id' => 77, 'terminal' => '1']
                );
            }, 422);
        } finally {
            if ($old === false) {
                putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED');
            } else {
                putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=' . $old);
            }
        }
    }

    public function testCutoverOffAlsoRejectsMissingBillingConfirmationBeforeDbWork(): void
    {
        $old = getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED');
        putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=0');
        try {
            Assert::throws(SifException::class, fn() => $this->service()->create(
                new RedsysGiftIntentLegacySpyPdo([]),
                new RedsysGiftIntentLegacySpyPdo([]),
                ['gift_id' => 77, 'terminal' => '1']
            ), 422);
        } finally {
            putenv($old === false ? 'SIF_REDSYS_GIFT_CUTOVER_ENABLED' : 'SIF_REDSYS_GIFT_CUTOVER_ENABLED=' . $old);
        }
    }

    public function testRejectsAlreadyInvoicedGift(): void
    {
        $sifDb = TestDatabase::fresh();
        $row = $this->giftRow();
        $row['FACT_REL'] = 123;

        Assert::throws(SifException::class, function () use ($sifDb, $row): void {
            $this->service()->create(
                $sifDb,
                new RedsysGiftIntentLegacySpyPdo([$row]),
                [
                    'gift_id' => 77,
                    'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(),
                    'ds_order' => '770000000002',
                ]
            );
        }, 409);

        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testRejectsNonNumericLegacyInvoiceReference(): void
    {
        $sifDb = TestDatabase::fresh();
        foreach (['INVOICE-EXISTS', '-1', '0.00'] as $reference) {
            $row = $this->giftRow();
            $row['FACT_REL'] = $reference;
            Assert::throws(SifException::class, function () use ($sifDb, $row): void {
                $this->service()->create(
                    $sifDb,
                    new RedsysGiftIntentLegacySpyPdo([$row]),
                    ['gift_id' => 77, 'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation()]
                );
            }, 409);
            Assert::same(0, (int) $sifDb->query(
                'SELECT COUNT(*) FROM redsys_payment_intent'
            )->fetchColumn());
        }
    }

    public function testRejectsSubcentOrExponentGiftAmountsWithoutRounding(): void
    {
        foreach (['120.004', '120.000', '1e2', 120.004] as $invalid) {
            $row = $this->giftRow();
            $row['IMPORT'] = $invalid;
            Assert::throws(SifException::class, function () use ($row): void {
                (new LegacyGiftSnapshotRepository())->loadById(
                    new RedsysGiftIntentLegacySpyPdo([$row]), 77
                );
            }, 422);
            Assert::throws(SifException::class, function () use ($row): void {
                (new GiftPurchaseCommercialStager(new UuidGenerator()))->stage(
                    new RedsysGiftIntentLegacySpyPdo([]), $row, 'test'
                );
            }, 422);
        }
    }

    public function testRejectsInvalidTerminalAndOrder(): void
    {
        $sifDb = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->service()->create(
                $sifDb,
                new RedsysGiftIntentLegacySpyPdo([$this->giftRow()]),
                ['gift_id' => 77, 'terminal' => 'A', 'billing_confirmation' => $this->validFiscalConfirmation(), 'ds_order' => '770000000003']
            );
        }, 422);

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->service()->create(
                $sifDb,
                new RedsysGiftIntentLegacySpyPdo([$this->giftRow()]),
                ['gift_id' => 77, 'terminal' => '1', 'billing_confirmation' => $this->validFiscalConfirmation(), 'ds_order' => 'BAD-ORDER']
            );
        }, 422);
    }

    public function testGiftConfirmationFreezesRecipientAndDeclaredPayer(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysGiftIntentLegacySpyPdo([$this->giftRow(), $this->giftRow()]);
        $request = [
            'gift_id' => 77, 'terminal' => '1',
            'billing_confirmation' => $this->validFiscalConfirmation(),
        ];
        $first = $this->service()->create($sifDb, $legacyDb, $request);
        $second = $this->service()->create($sifDb, $legacyDb, $request);
        Assert::same($first['ds_order'], $second['ds_order']);
        Assert::same(true, $second['idempotency_reused']);

        $snapshot = json_decode((string) $sifDb->query(
            'SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE SOURCE_TYPE=\'REGAL\''
        )->fetchColumn(), true);
        Assert::same('Entitat Facturable', $snapshot['confirmed_billing']['name']);
        Assert::same('B12345678', $snapshot['confirmed_billing']['nif']);
        Assert::same('Persona Pagadora', $snapshot['declared_payer']['name']);
        Assert::same(77, $snapshot['confirmed_gift_scope']['gift_id']);

        $party = $sifDb->query('SELECT PARTY_KEY, NOM_RAO, NIF_CIF, SNAPSHOT_JSON
            FROM commercial_operation_party WHERE PARTY_ROLE=\'PAYER\' LIMIT 1')
            ->fetch(\PDO::FETCH_ASSOC);
        Assert::same(
            'legacy-nif-sha256:' . hash('sha256', '12345678Z'),
            $party['PARTY_KEY']
        );
        Assert::same('Persona Pagadora', $party['NOM_RAO']);
        Assert::same('12345678Z', $party['NIF_CIF']);
        Assert::same('pay_checkout_declared', json_decode($party['SNAPSHOT_JSON'], true)['source']);
    }

    public function testGiftConfirmationChangeOnPendingOrderRequiresReconciliation(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysGiftIntentLegacySpyPdo([$this->giftRow(), $this->giftRow()]);
        $request = [
            'gift_id' => 77, 'terminal' => '1',
            'billing_confirmation' => $this->validFiscalConfirmation(),
        ];
        $this->service()->create($sifDb, $legacyDb, $request);
        $request['billing_confirmation']['billing']['name'] = 'Altra Entitat';
        Assert::throws(SifException::class, function () use ($sifDb, $legacyDb, $request): void {
            $this->service()->create($sifDb, $legacyDb, $request);
        }, 409);
        Assert::same(1, (int) $sifDb->query(
            "SELECT COUNT(*) FROM redsys_payment_intent WHERE SOURCE_TYPE='REGAL'"
        )->fetchColumn());
    }

    public function testOversizedPayerFailsBeforeCreatingCommercialOperationOrOrder(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = new RedsysGiftIntentLegacySpyPdo([$this->giftRow()]);
        $confirmation = $this->validFiscalConfirmation();
        $confirmation['payer']['document'] = str_repeat('A', 30);
        Assert::throws(SifException::class, fn() => $this->service()->create($sifDb, $legacyDb, [
            'gift_id' => 77,
            'terminal' => '1',
            'billing_confirmation' => $confirmation,
        ]), 422);
        foreach (['commercial_operation', 'commercial_operation_party', 'commercial_operation_line', 'redsys_payment_intent'] as $table) {
            Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
        }
    }

    public function testLegacyBuyerSeparatorCollisionCannotReusePurchase(): void
    {
        $db = TestDatabase::fresh();
        $gift = $this->giftRow();
        $gift['NIFC'] = 'AB-123';
        $stager = new GiftPurchaseCommercialStager(new UuidGenerator());
        $db->beginTransaction();
        try {
            $stager->stage($db, $gift, 'historical-fixture');
            $changed = $gift;
            $changed['NIFC'] = 'AB123';
            Assert::throws(SifException::class, fn() => $stager->stage($db, $changed, 'historical-fixture'), 409);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());
            Assert::same('AB-123', $db->query("SELECT NIF_CIF FROM commercial_operation_party WHERE PARTY_ROLE='PAYER'")->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
        } finally {
            $db->rollBack();
        }
    }

    public function testGiftStagerRefusesSecondPayerOnSamePurchase(): void
    {
        $sifDb = TestDatabase::fresh();
        $stager = new GiftPurchaseCommercialStager(new UuidGenerator());
        $gift = $this->giftRow();
        $payer = [
            'source' => 'PAY_CHECKOUT_DECLARED',
            'name' => 'Persona Pagadora',
            'document' => '12345678Z',
        ];

        $sifDb->beginTransaction();
        try {
            $first = $stager->stage($sifDb, $gift, 'gift-test', $payer);
            $same = $stager->stage($sifDb, $gift, 'gift-test', $payer);
            Assert::same($first['uuid_operation'], $same['uuid_operation']);
            Assert::same($first['uuid_operation_line'], $same['uuid_operation_line']);

            $changed = $payer;
            $changed['name'] = 'Altra Persona';
            $changed['document'] = '99999999R';
            Assert::throws(SifException::class, static function () use (
                $stager, $sifDb, $gift, $changed
            ): void {
                $stager->stage($sifDb, $gift, 'gift-test', $changed);
            }, 409);

            Assert::same(1, (int) $sifDb->query(
                "SELECT COUNT(*) FROM commercial_operation_party WHERE PARTY_ROLE='PAYER'"
            )->fetchColumn());
            Assert::same(1, (int) $sifDb->query(
                'SELECT COUNT(*) FROM commercial_operation_line'
            )->fetchColumn());
        } finally {
            if ($sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
        }
    }

    public function testGiftStagerReplaysHistoricalBuyerKeyOnlyForSameFrozenDeclaredPayer(): void
    {
        $sifDb = TestDatabase::fresh();
        $stager = new GiftPurchaseCommercialStager(new UuidGenerator());
        $gift = $this->giftRow();
        $payer = [
            'source' => 'PAY_CHECKOUT_DECLARED',
            'name' => 'Persona Pagadora',
            'document' => '12345678Z',
        ];
        $sifDb->beginTransaction();
        try {
            $first = $stager->stage($sifDb, $gift, 'gift-test', $payer);
            // Reproduce the pre-fix persisted key and the corresponding line.
            // Synthetic test DB only; production never rewrites these fields.
            $oldKey = 'legacy-nif-sha256:' . hash('sha256', $gift['NIFC']);
            $sifDb->prepare("UPDATE commercial_operation_line SET PARTICIPANT_PARTY_KEY = ?
                WHERE UUID_OPERATION = ?")->execute([$oldKey, $first['uuid_operation']]);
            $sifDb->prepare("UPDATE commercial_operation_party SET PARTY_KEY = ?
                WHERE UUID_OPERATION = ? AND PARTY_ROLE = 'PAYER'")
                ->execute([$oldKey, $first['uuid_operation']]);
            $replay = $stager->stage($sifDb, $gift, 'gift-test', $payer);
            Assert::same($first['uuid_operation'], $replay['uuid_operation']);
            Assert::same($first['uuid_operation_line'], $replay['uuid_operation_line']);
            Assert::same($oldKey, $sifDb->query(
                "SELECT PARTY_KEY FROM commercial_operation_party WHERE PARTY_ROLE='PAYER'"
            )->fetchColumn());
            $different = $payer;
            $different['document'] = '99999999R';
            Assert::throws(SifException::class, static function () use (
                $stager, $sifDb, $gift, $different
            ): void {
                $stager->stage($sifDb, $gift, 'gift-test', $different);
            }, 409);
            Assert::same(1, (int) $sifDb->query(
                "SELECT COUNT(*) FROM commercial_operation_party WHERE PARTY_ROLE='PAYER'"
            )->fetchColumn());
            Assert::same(1, (int) $sifDb->query(
                'SELECT COUNT(*) FROM commercial_operation_line'
            )->fetchColumn());
        } finally {
            if ($sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
        }
    }

    public function testAuthenticatedCheckoutProvenanceIsFrozenOnPendingReplay(): void
    {
        $db = TestDatabase::fresh();
        $legacy = new RedsysGiftIntentLegacySpyPdo([$this->giftRow(), $this->giftRow()]);
        $input = ['gift_id' => 77, 'terminal' => '1', 'created_by' => 'pay-prisma-cat',
            'billing_confirmation' => $this->validFiscalConfirmation()];
        $firstContext = $this->authenticatedCheckout($db, $input);
        $first = $this->service()->create($db, $legacy, $input, $firstContext);
        $raw = (string) $db->query('SELECT SNAPSHOT_JSON FROM redsys_payment_intent')->fetchColumn();
        $snapshot = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        $evidence = $snapshot['fiscal_checkout_evidence'];
        Assert::same($firstContext['actor']['request_id'], $evidence['hmac_request_uuid']);
        Assert::same(hash('sha256', $firstContext['raw_body']), $evidence['body_sha256']);
        \Prisma\Sif\Service\GiftCheckoutFiscalEvidence::assertLinked($db, $snapshot, $evidence);
        $secondContext = $this->authenticatedCheckout($db, $input);
        Assert::notSame($firstContext['actor']['request_id'], $secondContext['actor']['request_id']);
        $second = $this->service()->create($db, $legacy, $input, $secondContext);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same($raw, (string) $db->query('SELECT SNAPSHOT_JSON FROM redsys_payment_intent')->fetchColumn());
        $changed = $snapshot;
        $changed['confirmed_billing']['email'] = 'other@example.test';
        Assert::throws(SifException::class, static fn() =>
            \Prisma\Sif\Service\GiftCheckoutFiscalEvidence::assertLinked($db, $changed, $evidence), 409);
        $wrong = $evidence;
        $wrong['hmac_request_uuid'] = (new UuidGenerator())->generate();
        Assert::throws(SifException::class, static fn() =>
            \Prisma\Sif\Service\GiftCheckoutFiscalEvidence::assertLinked($db, $snapshot, $wrong), 409);
    }

    public function testSignedReplayDoesNotBackfillHistoricalCheckoutProvenance(): void
    {
        $db = TestDatabase::fresh();
        $legacy = new RedsysGiftIntentLegacySpyPdo([$this->giftRow(), $this->giftRow()]);
        $input = ['gift_id' => 77, 'terminal' => '1', 'created_by' => 'pay-prisma-cat',
            'billing_confirmation' => $this->validFiscalConfirmation()];
        $first = $this->service()->create($db, $legacy, $input);
        $raw = (string) $db->query('SELECT SNAPSHOT_JSON FROM redsys_payment_intent')->fetchColumn();
        $second = $this->service()->create($db, $legacy, $input, $this->authenticatedCheckout($db, $input));
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same($raw, (string) $db->query('SELECT SNAPSHOT_JSON FROM redsys_payment_intent')->fetchColumn());
        Assert::same(false, array_key_exists('fiscal_checkout_evidence', json_decode($raw, true)));
    }

    public function testDeniedGiftCannotRetireWithoutJournalledPayCheckout(): void
    {
        $db = TestDatabase::fresh();
        $previous = getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED');
        $input = ['gift_id' => 77, 'terminal' => '1', 'created_by' => 'pay-prisma-cat',
            'billing_confirmation' => $this->validFiscalConfirmation()];
        try {
            // Create the synthetic original attempt without enabling retirement
            // on sif_test. The negative tests must fail before any mutation.
            putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=0');
            $first = $this->service()->create(
                $db, new RedsysGiftIntentLegacySpyPdo([$this->giftRow()]),
                $input, $this->authenticatedCheckout($db, $input)
            );
            (new \Prisma\Sif\Repository\RedsysNotificationRepository())->recordReceived(
                $db, $first['ds_order'], null, '120.00', '0101', true,
                ['source' => 'synthetic-denied-gift-auth-test'], 'ERROR'
            );
            $original = $db->query('SELECT SNAPSHOT_JSON FROM redsys_payment_intent')->fetchColumn();
            $competitor = TestDatabase::connect();
            Assert::notSame((string)$db->query('SELECT CONNECTION_ID()')->fetchColumn(),
                (string)$competitor->query('SELECT CONNECTION_ID()')->fetchColumn());
            putenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED=1');

            // Model a callback/worker already holding the previous bank order.
            // Checkout must fail before retirement, without waiting on the
            // order while it holds the source lock (inverse lock ordering).
            $orderLock = \Prisma\Sif\Service\RedsysOrderCriticalSection::acquire($competitor, $first['ds_order'], 0);
            try {
                $busy = Assert::throws(\RuntimeException::class, fn() => $this->service()->create(
                    $db, new RedsysGiftIntentLegacySpyPdo([$this->giftRow()]), $input
                ));
                Assert::stringContainsString('REDSYS_ORDER_LOCK_UNAVAILABLE', $busy->getMessage());
                Assert::same(false, $db->inTransaction());
                Assert::same(1, (int)$db->query('SELECT IS_FREE_LOCK(\'uc017_gift_intent_77\')')->fetchColumn());
                Assert::same(1, (int)$db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
                Assert::same(0, (int)$db->query('SELECT COUNT(*) FROM redsys_verified_intent_retirement')->fetchColumn());
                Assert::same($first['uuid_intent'], $db->query('SELECT UUID_INTENT FROM commercial_operation')->fetchColumn());
            } finally {
                \Prisma\Sif\Service\RedsysOrderCriticalSection::release($competitor, $orderLock);
            }

            // After contention clears, the original authentication guard
            // remains authoritative and neither attempt is replaced.
            $missing = Assert::throws(SifException::class, fn() => $this->service()->create(
                $db, new RedsysGiftIntentLegacySpyPdo([$this->giftRow()]), $input
            ), 403);
            Assert::stringContainsString('authenticated PAY checkout', $missing->getMessage());

            $unlinked = $this->authenticatedCheckout($db, $input);
            $unlinked['actor']['request_id'] = (new UuidGenerator())->generate();
            $invalid = Assert::throws(SifException::class, fn() => $this->service()->create(
                $db, new RedsysGiftIntentLegacySpyPdo([$this->giftRow()]), $input, $unlinked
            ), 409);
            Assert::stringContainsString('checkout journal identity mismatch', $invalid->getMessage());

            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
            Assert::same('PENDING', $db->query('SELECT STATUS FROM redsys_payment_intent')->fetchColumn());
            Assert::same($original, $db->query('SELECT SNAPSHOT_JSON FROM redsys_payment_intent')->fetchColumn());
            Assert::same($first['uuid_intent'], $db->query('SELECT UUID_INTENT FROM commercial_operation')->fetchColumn());
            Assert::same('INTENT_CREATED', $db->query('SELECT STATUS FROM commercial_operation')->fetchColumn());
            Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_verified_intent_retirement')->fetchColumn());
            Assert::same(false, $db->inTransaction());
        } finally {
            putenv($previous === false ? 'SIF_REDSYS_GIFT_CUTOVER_ENABLED' : 'SIF_REDSYS_GIFT_CUTOVER_ENABLED=' . $previous);
        }
    }

    private function authenticatedCheckout(\PDO $db, array $input): array
    {
        $path = getenv('SIF_INTERNAL_REDSYS_GIFT_INTENT_SIGNED_PATH') ?: '/api/redsys/gift-intent.php';
        $raw = json_encode($input, JSON_THROW_ON_ERROR);
        $id = (new UuidGenerator())->generate();
        $time = (string) time();
        $actor = 'pay-prisma-cat';
        $secret = 'synthetic-uc017-test-secret';
        $sig = hash_hmac('sha256', implode("\n", ['POST', $path, $time, $id, $actor, 'PAYMENT_CHANNEL', hash('sha256', $raw)]), $secret);
        $context = (new \Prisma\Sif\Service\InternalApiAuthenticator($db,
            new \Prisma\Sif\Repository\InternalApiRequestRepository(), 'test-key', $secret))->authenticate([
            'HTTP_X_SIF_KEY_ID' => 'test-key', 'HTTP_X_SIF_TIMESTAMP' => $time,
            'HTTP_X_SIF_REQUEST_ID' => $id, 'HTTP_X_SIF_ACTOR_ID' => $actor,
            'HTTP_X_SIF_ACTOR_ROLES' => 'PAYMENT_CHANNEL', 'HTTP_X_SIF_SIGNATURE' => $sig,
        ], $raw, 'POST', $path);
        return ['actor' => $context, 'path' => $path, 'raw_body' => $raw];
    }

    private function validFiscalConfirmation(): array
    {
        return [
            'billing' => [
                'name' => 'Entitat Facturable', 'nif' => 'B12345678',
                'address' => 'Carrer Fiscal 10', 'cp' => '17001',
                'city' => 'Girona', 'province' => 'Girona',
                'country' => 'ES', 'email' => 'factures@example.org',
            ],
            'payer' => [
                'name' => 'Persona Pagadora', 'document' => '12345678Z',
                'source' => 'PAY_CHECKOUT_DECLARED',
            ],
            'confirmed_at' => gmdate('Y-m-d\\TH:i:s\\Z'),
            'gift_scope' => [
                'gift_id' => 77, 'amount' => '120.00',
                'code_sha256' => hash('sha256', 'REGAL-77'),
            ],
        ];
    }

    private function service(): RedsysGiftPaymentIntentService
    {
        return new RedsysGiftPaymentIntentService(
            new LegacyGiftSnapshotRepository(),
            new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(),
                new UuidGenerator()
            ),
            new RedsysDsOrderGenerator()
        );
    }

    private function giftRow(): array
    {
        return [
            'ID' => 77,
            'NOM_CURS' => 'Comunicacio assertiva',
            'CCURS' => 'COM',
            'NOMC' => 'Compradora Regal',
            'NIFC' => '55555555R',
            'MAILC' => 'compradora@example.test',
            'ADRECAC' => 'Carrer Regal 5',
            'POBLEC' => 'Barcelona',
            'CPC' => '08005',
            'CODI' => 'REGAL-77',
            'IMPORT' => '120.00',
            'FACT_REL' => 0,
            'ORIGEN' => 'Compradora Regal',
            'DESTI' => 'Destinatari Regal',
            'OBSERVACIONS' => 'Dedicatoria',
            'ESTIL' => 2,
            'DEDICATORIA' => 'Per molts anys!',
        ];
    }
}

final class RedsysGiftIntentLegacySpyPdo extends \PDO
{
    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new RedsysGiftIntentLegacySpyStatement($this);
    }

    public function nextRow(): mixed
    {
        return array_shift($this->rows) ?: false;
    }
}

final class RedsysGiftIntentLegacySpyStatement extends \PDOStatement
{
    private mixed $row = false;

    public function __construct(private RedsysGiftIntentLegacySpyPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->row = $this->db->nextRow();
        return true;
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        $row = $this->row;
        $this->row = false;
        return $row;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $row = $this->fetch($mode);
        return $row === false ? [] : [$row];
    }

    public function errorCode(): ?string
    {
        return '00000';
    }
}
