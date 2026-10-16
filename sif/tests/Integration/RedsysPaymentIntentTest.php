<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysPaymentIntentTest
{
    public function testCreatesAndReloadsIntentByDsOrder(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );

        $created = $service->create($db, [
            'ds_order' => '063000000001',
            'idpag' => 700,
            'source_type' => 'CURS',
            'source_id' => '700',
            'expected_amount' => '120.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => $this->courseSnapshot(700, 700, '120.00'),
            'created_by' => 'test',
        ]);

        $loaded = (new RedsysPaymentIntentRepository())->findByDsOrder($db, '063000000001');

        Assert::same($created['uuid_intent'], $loaded['UUID_INTENT']);
        Assert::same('120.00', number_format((float) $loaded['EXPECTED_AMOUNT'], 2, '.', ''));
    }

    public function testCreatesPackIntentWithFrozenCommercialSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );

        $created = $service->create($db, [
            'ds_order' => '063000000041',
            'idpag' => 915,
            'source_type' => 'PACK',
            'source_id' => '77',
            'expected_amount' => '210.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => [
                'pack' => ['ID_PACK' => 77, 'TITOL' => 'Benestar docent'],
                'billing' => ['name' => 'Maria Exemple', 'nif' => '12345678Z'],
                'items' => [
                    [
                        'ordinal' => 1,
                        'inscription' => [
                            'ID' => 501, 'IDPAG' => 915, 'ANY' => 2026, 'MES' => '06',
                            'NOM' => 'Maria', 'DNI' => '12345678Z', 'A_PAGAR' => '120.00',
                        ],
                        'course' => ['NOM_CURS' => 'Gestio emocional'],
                    ],
                    [
                        'ordinal' => 2,
                        'inscription' => [
                            'ID' => 502, 'IDPAG' => 915, 'ANY' => 2026, 'MES' => '07',
                            'NOM' => 'Maria', 'DNI' => '12345678Z', 'A_PAGAR' => '90.00',
                        ],
                        'course' => ['NOM_CURS' => 'Mindfulness a l aula'],
                    ],
                ],
            ],
            'created_by' => 'web-checkout',
        ]);

        $loaded = (new RedsysPaymentIntentRepository())->findByDsOrder($db, '063000000041');
        $snapshot = json_decode((string) $loaded['SNAPSHOT_JSON'], true);

        Assert::same(false, $created['idempotency_reused']);
        Assert::same(915, $created['idpag']);
        Assert::same('PACK', $created['source_type']);
        Assert::same('77', $created['source_id']);
        Assert::same('210.00', $created['expected_amount']);
        Assert::same('EUR', $created['currency']);
        Assert::same('1', $created['terminal']);
        Assert::same('PENDING', $created['status']);
        Assert::same(true, trim((string) $created['uuid_intent']) !== '');
        Assert::same(false, array_key_exists('snapshot', $created));
        Assert::same(false, array_key_exists('billing', $created));
        Assert::same('PACK', $loaded['SOURCE_TYPE']);
        Assert::same('77', (string) $loaded['SOURCE_ID']);
        Assert::same('210.00', number_format((float) $loaded['EXPECTED_AMOUNT'], 2, '.', ''));
        Assert::same(1, (int) $snapshot['items'][0]['ordinal']);
        Assert::same(2, (int) $snapshot['items'][1]['ordinal']);
        Assert::same('12345678Z', $snapshot['billing']['nif']);
    }

    public function testRejectsPackIntentWhenSnapshotTotalDiffersFromExpectedAmount(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );

        $input = [
            'ds_order' => '063000000042',
            'idpag' => 916,
            'source_type' => 'PACK',
            'source_id' => '77',
            'expected_amount' => '200.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => [
                'pack' => ['ID_PACK' => 77, 'TITOL' => 'Benestar docent'],
                'items' => [
                    [
                        'ordinal' => 1,
                        'inscription' => [
                            'ID' => 511, 'IDPAG' => 916, 'ANY' => 2026, 'MES' => '06',
                            'NOM' => 'Maria', 'DNI' => '12345678Z', 'A_PAGAR' => '120.00',
                        ],
                        'course' => ['NOM_CURS' => 'Gestio emocional'],
                    ],
                    [
                        'ordinal' => 2,
                        'inscription' => [
                            'ID' => 512, 'IDPAG' => 916, 'ANY' => 2026, 'MES' => '07',
                            'NOM' => 'Maria', 'DNI' => '12345678Z', 'A_PAGAR' => '90.00',
                        ],
                        'course' => ['NOM_CURS' => 'Mindfulness a l aula'],
                    ],
                ],
            ],
            'created_by' => 'web-checkout',
        ];

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 409);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testRejectsPackIntentWithoutCommercialOrdinal(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );

        $input = [
            'ds_order' => '063000000043',
            'idpag' => 917,
            'source_type' => 'PACK',
            'source_id' => '77',
            'expected_amount' => '210.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => [
                'pack' => ['ID_PACK' => 77, 'TITOL' => 'Benestar docent'],
                'items' => [
                    [
                        'inscription' => [
                            'ID' => 521, 'IDPAG' => 917, 'ANY' => 2026, 'MES' => '06',
                            'NOM' => 'Maria', 'DNI' => '12345678Z', 'A_PAGAR' => '120.00',
                        ],
                        'course' => ['NOM_CURS' => 'Gestio emocional'],
                    ],
                    [
                        'ordinal' => 2,
                        'inscription' => [
                            'ID' => 522, 'IDPAG' => 917, 'ANY' => 2026, 'MES' => '07',
                            'NOM' => 'Maria', 'DNI' => '12345678Z', 'A_PAGAR' => '90.00',
                        ],
                        'course' => ['NOM_CURS' => 'Mindfulness a l aula'],
                    ],
                ],
            ],
            'created_by' => 'web-checkout',
        ];

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testEquivalentIntentReusesExistingDsOrder(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000002');

        $first = $service->create($db, $input);
        $second = $service->create($db, $input);

        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same(true, $second['idempotency_reused']);
        foreach (['idpag', 'source_type', 'source_id', 'expected_amount', 'currency', 'terminal'] as $field) {
            Assert::same($first[$field], $second[$field]);
        }
        Assert::same(false, array_key_exists('snapshot', $second));
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testDifferentIntentForSameDsOrderConflicts(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000003');
        $service->create($db, $input);

        $changed = $input;
        $changed['expected_amount'] = '121.00';
        // Keep the snapshot consistent with the new amount. Otherwise the
        // course snapshot validator returns 409 before sameIntent runs and
        // this test would give a false positive on DS_ORDER idempotency.
        $changed['snapshot'] = $this->courseSnapshot(700, 700, '121.00');

        $conflict = Assert::throws(SifException::class, static function () use ($db, $service, $changed): void {
            $service->create($db, $changed);
        }, 409);
        Assert::stringContainsString('DS_ORDER already exists with different data', $conflict->getMessage());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }


    public function testCaseInsensitiveDsOrderIndexMustNotReuseDifferentCase(): void
    {
        $db = TestDatabase::fresh();
        $this->assertRealDsOrderSchema($db);
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );

        $first = $this->intentInput('0630Case0001');
        $created = $service->create($db, $first);
        $second = $this->intentInput('0630case0001');

        $conflict = Assert::throws(SifException::class, static function () use ($service, $db, $second): void {
            $service->create($db, $second);
        }, 409);
        Assert::stringContainsString('DS_ORDER already exists with different data', $conflict->getMessage());
        $rows = $db->query('SELECT DS_ORDER FROM redsys_payment_intent')->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same(['0630Case0001'], $rows);
        Assert::same(false, $created['idempotency_reused']);
    }

    public function testConcurrentCaseInsensitiveDsOrderCollisionIsConflict(): void
    {
        $dbA = TestDatabase::fresh();
        $this->assertRealDsOrderSchema($dbA);
        $dbB = TestDatabase::connect();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );

        $dbA->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $dbA->beginTransaction();
        try {
            $inputA = $this->intentInput('0630case0002');
            $stmt = $dbA->prepare('SELECT UUID_INTENT FROM redsys_payment_intent WHERE DS_ORDER = ?');
            $stmt->execute([$inputA['ds_order']]);
            Assert::same(false, $stmt->fetchColumn());

            $inputB = $this->intentInput('0630Case0002');
            $service->create($dbB, $inputB); // committed after A's read-view

            $conflict = Assert::throws(SifException::class, static function () use ($dbA, $service, $inputA): void {
                $service->create($dbA, $inputA);
            }, 409);
            Assert::stringContainsString('DS_ORDER already exists with different data', $conflict->getMessage());
            $dbA->commit();

            $stmt = $dbB->prepare('SELECT COUNT(*) FROM redsys_payment_intent WHERE DS_ORDER = ?');
            $stmt->execute([$inputB['ds_order']]);
            Assert::same(1, (int) $stmt->fetchColumn());
        } catch (\Throwable $error) {
            if ($dbA->inTransaction()) {
                $dbA->rollBack();
            }
            throw $error;
        }
    }

    public function testConcurrentEquivalentDsOrderRecoversFromStaleRepeatableRead(): void
    {
        $this->assertStaleSnapshotConcurrentInsert(false);
    }

    public function testConcurrentDivergentDsOrderReturnsTypedConflict(): void
    {
        $this->assertStaleSnapshotConcurrentInsert(true);
    }

    /**
     * Deterministic MySQL race: connection A holds a REPEATABLE READ snapshot
     * that predates B's committed intent. A's ordinary SELECT still sees no
     * row, its INSERT hits UNIQUE(DS_ORDER), and the service must use a
     * current/locking read to recover the winner (or reject a changed payload).
     * Both connections are guarded by TestDatabase against production DSNs.
     */
    /**
     * These tests are about MySQL's real comparison rules, not merely a
     * duplicate-key or application-level validation response. Assert that the
     * migrated schema is the InnoDB/collation combination being exercised.
     */
    private function assertRealDsOrderSchema(\PDO $db): void
    {
        $column = $db->query(
            "SELECT COLLATION_NAME
             FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'redsys_payment_intent'
               AND COLUMN_NAME = 'DS_ORDER'"
        )->fetchColumn();
        Assert::same('utf8mb4_unicode_ci', $column);

        $engine = $db->query(
            "SELECT ENGINE
             FROM INFORMATION_SCHEMA.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'redsys_payment_intent'"
        )->fetchColumn();
        Assert::same('InnoDB', $engine);
    }

    private function assertStaleSnapshotConcurrentInsert(bool $different): void
    {
        $dbA = TestDatabase::fresh();
        $dbB = TestDatabase::connect();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput($different ? '0630Race0002' : '0630Race0001');

        $dbA->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $dbA->beginTransaction();
        try {
            $probe = $dbA->prepare(
                'SELECT UUID_INTENT FROM redsys_payment_intent WHERE DS_ORDER = ?'
            );
            $probe->execute([$input['ds_order']]);
            Assert::same(false, $probe->fetchColumn());

            // The other connection commits after A established its snapshot.
            $winner = $service->create($dbB, $input);
            if ($different) {
                $changed = $input;
                $changed['terminal'] = '2';
                $conflict = Assert::throws(SifException::class, static function () use ($dbA, $service, $changed): void {
                    $service->create($dbA, $changed);
                }, 409);
                Assert::stringContainsString('DS_ORDER already exists with different data', $conflict->getMessage());
            } else {
                $reused = $service->create($dbA, $input);
                Assert::same($winner['uuid_intent'], $reused['uuid_intent']);
                Assert::same(true, $reused['idempotency_reused']);
            }

            $dbA->commit();
            $count = $dbB->prepare('SELECT COUNT(*) FROM redsys_payment_intent WHERE DS_ORDER = ?');
            $count->execute([$input['ds_order']]);
            Assert::same(1, (int) $count->fetchColumn());
        } catch (\Throwable $error) {
            if ($dbA->inTransaction()) {
                $dbA->rollBack();
            }
            throw $error;
        }
    }

    public function testRejectsUnsupportedSourceType(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000004');
        $input['source_type'] = 'ALTRE';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsEmptySnapshot(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000005');
        $input['snapshot'] = [];

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsScalarSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000016');
        $input['snapshot'] = 'text';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsNonSerializableSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $snapshot = [];
        $snapshot['self'] = &$snapshot;
        $input = $this->intentInput('063000000017');
        $input['snapshot'] = $snapshot;

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsInvalidAmount(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000006');
        $input['expected_amount'] = '0.00';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsPartiallyNumericAmount(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000014');
        $input['expected_amount'] = '12oops';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsMissingDsOrder(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('   ');

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsDsOrderLongerThanBankLimit(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('1234567890123'); // 13 digits; bank maximum is 12.

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsInvalidIdpag(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000007');
        $input['idpag'] = 0;

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsPartiallyNumericIdpag(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000015');
        $input['idpag'] = '7oops';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsUnsupportedCurrencyEvenWhenThreeLetters(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000008');
        $input['currency'] = 'USD'; // valid ISO length but unsupported by signed EUR-only callback

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsMissingSourceId(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000009');
        $input['source_id'] = '   ';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsSourceIdLongerThanColumn(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000010');
        $input['source_id'] = str_repeat('1', 65);

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsNonNumericGiftSourceId(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000011');
        $input['idpag'] = null;
        $input['source_type'] = 'REGAL';
        $input['source_id'] = 'CODI-X';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsMissingTerminal(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000012');
        $input['terminal'] = '   ';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsTerminalLongerThanBankLimit(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('063000000013');
        $input['terminal'] = '1234'; // four digits; Redsys terminal length is 1-3

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testCreatesCourseIntentWithPrismaStudentDiscountSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );

        $created = $service->create($db, [
            'ds_order' => '063000000051',
            'idpag' => 930,
            'source_type' => 'CURS',
            'source_id' => '830',
            'expected_amount' => '90.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => $this->courseSnapshot(830, 930, '90.00', [
                'origin' => 'ALUMNE_PRISMA',
                'mode' => 'FIXED_PRICE',
                'base' => '120.00',
                'amount' => '30.00',
                'rule_version' => 'ALUMNE_PRISMA_LEGACY_V1',
            ]),
            'created_by' => 'web-checkout',
        ]);

        $loaded = (new RedsysPaymentIntentRepository())->findByDsOrder($db, '063000000051');
        $snapshot = json_decode((string) $loaded['SNAPSHOT_JSON'], true);

        Assert::same(false, $created['idempotency_reused']);
        Assert::same('ALUMNE_PRISMA', $snapshot['discount']['origin']);
        Assert::same('90.00', number_format((float) $loaded['EXPECTED_AMOUNT'], 2, '.', ''));
    }

    public function testRejectsCourseIntentWhenSourceDoesNotMatchInscription(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
        $input = $this->intentInput('063000000052');
        $input['source_id'] = '701';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 409);
    }

    public function testRejectsCourseIntentWhenIdpagDoesNotMatchSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
        $input = $this->intentInput('063000000053');
        $input['idpag'] = 701;

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 409);
    }

    public function testRejectsCourseIntentWhenExpectedAmountDoesNotMatchSnapshotPayment(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
        $input = $this->intentInput('063000000054');
        $input['expected_amount'] = '119.00';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 409);
    }

    public function testRejectsCourseDiscountSnapshotWithoutOrigin(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
        $input = $this->intentInput('063000000055');
        $input['expected_amount'] = '90.00';
        $input['snapshot'] = $this->courseSnapshot(700, 700, '90.00', [
            'mode' => 'FIXED_PRICE',
            'base' => '120.00',
            'amount' => '30.00',
        ]);

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    private function intentInput(string $dsOrder): array
    {
        return [
            'ds_order' => $dsOrder,
            'idpag' => 700,
            'source_type' => 'CURS',
            'source_id' => '700',
            'expected_amount' => '120.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => $this->courseSnapshot(700, 700, '120.00'),
            'created_by' => 'test',
        ];
    }

    private function courseSnapshot(int $inscriptionId, int $idpag, string $amount, ?array $discount = null): array
    {
        $snapshot = [
            'inscription' => [
                'ID' => $inscriptionId,
                'IDPAG' => $idpag,
                'ANY' => 2026,
                'MES' => '10',
                'CURS' => 'ABC',
                'NOM' => 'Maria',
                'COGNOMS' => 'Exemple',
                'DNI' => '12345678Z',
                'A_PAGAR' => $amount,
            ],
            'course' => [
                'NOM_CURS' => 'Curs de prova',
            ],
            'payment' => [
                'amount' => $amount,
            ],
        ];

        if ($discount !== null) {
            $snapshot['discount'] = $discount;
        }

        return $snapshot;
    }
}
