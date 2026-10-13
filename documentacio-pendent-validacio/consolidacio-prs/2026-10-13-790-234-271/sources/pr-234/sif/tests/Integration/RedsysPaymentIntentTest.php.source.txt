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
            'ds_order' => 'ORDERINTENT1',
            'idpag' => 700,
            'source_type' => 'CURS',
            'source_id' => '700',
            'expected_amount' => '120.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => $this->courseSnapshot(700, 700, '120.00'),
            'created_by' => 'test',
        ]);

        $loaded = (new RedsysPaymentIntentRepository())->findByDsOrder($db, 'ORDERINTENT1');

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
            'ds_order' => 'ORDERPACKINTENT1',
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

        $loaded = (new RedsysPaymentIntentRepository())->findByDsOrder($db, 'ORDERPACKINTENT1');
        $snapshot = json_decode((string) $loaded['SNAPSHOT_JSON'], true);

        Assert::same(false, $created['idempotency_reused']);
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
            'ds_order' => 'ORDERPACKINTENT2',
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
            'ds_order' => 'ORDERPACKINTENT3',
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
        $input = $this->intentInput('ORDERINTENT2');

        $first = $service->create($db, $input);
        $second = $service->create($db, $input);

        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testDifferentIntentForSameDsOrderConflicts(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('ORDERINTENT3');
        $service->create($db, $input);

        $changed = $input;
        $changed['expected_amount'] = '121.00';

        Assert::throws(SifException::class, static function () use ($db, $service, $changed): void {
            $service->create($db, $changed);
        }, 409);
    }

    public function testRejectsUnsupportedSourceType(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('ORDERINTENT4');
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
        $input = $this->intentInput('ORDERINTENT5');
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
        $input = $this->intentInput('ORDERINTENT16');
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
        $input = $this->intentInput('ORDERINTENT17');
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
        $input = $this->intentInput('ORDERINTENT6');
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
        $input = $this->intentInput('ORDERINTENT14');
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

    public function testRejectsDsOrderLongerThanColumn(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput(str_repeat('A', 41));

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
        $input = $this->intentInput('ORDERINTENT7');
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
        $input = $this->intentInput('ORDERINTENT15');
        $input['idpag'] = '7oops';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsInvalidCurrency(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('ORDERINTENT8');
        $input['currency'] = 'EURO';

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
        $input = $this->intentInput('ORDERINTENT9');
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
        $input = $this->intentInput('ORDERINTENT10');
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
        $input = $this->intentInput('ORDERINTENT11');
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
        $input = $this->intentInput('ORDERINTENT12');
        $input['terminal'] = '   ';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 422);
    }

    public function testRejectsTerminalLongerThanColumn(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );
        $input = $this->intentInput('ORDERINTENT13');
        $input['terminal'] = str_repeat('1', 21);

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
            'ds_order' => 'ORDERCOURSEAP1',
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

        $loaded = (new RedsysPaymentIntentRepository())->findByDsOrder($db, 'ORDERCOURSEAP1');
        $snapshot = json_decode((string) $loaded['SNAPSHOT_JSON'], true);

        Assert::same(false, $created['idempotency_reused']);
        Assert::same('ALUMNE_PRISMA', $snapshot['discount']['origin']);
        Assert::same('90.00', number_format((float) $loaded['EXPECTED_AMOUNT'], 2, '.', ''));
    }

    public function testRejectsCourseIntentWhenSourceDoesNotMatchInscription(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
        $input = $this->intentInput('ORDERCOURSEAP2');
        $input['source_id'] = '701';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 409);
    }

    public function testRejectsCourseIntentWhenIdpagDoesNotMatchSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
        $input = $this->intentInput('ORDERCOURSEAP3');
        $input['idpag'] = 701;

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 409);
    }

    public function testRejectsCourseIntentWhenExpectedAmountDoesNotMatchSnapshotPayment(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
        $input = $this->intentInput('ORDERCOURSEAP4');
        $input['expected_amount'] = '119.00';

        Assert::throws(SifException::class, static function () use ($db, $service, $input): void {
            $service->create($db, $input);
        }, 409);
    }

    public function testRejectsCourseDiscountSnapshotWithoutOrigin(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
        $input = $this->intentInput('ORDERCOURSEAP5');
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

    public function testCreatesGroupIntentWithFrozenCommercialSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());

        $created = $service->create($db, [
            'ds_order' => 'ORDERGROUPINT700',
            'idpag' => 700,
            'source_type' => 'GRUP',
            'source_id' => '700',
            'expected_amount' => '200.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => $this->groupSnapshot(700, ['100.00', '100.00']),
            'created_by' => 'test-group',
        ]);

        $loaded = (new RedsysPaymentIntentRepository())->findByDsOrder($db, 'ORDERGROUPINT700');

        Assert::same(false, $created['idempotency_reused']);
        Assert::same('GRUP', $loaded['SOURCE_TYPE']);
        Assert::same('700', (string) $loaded['SOURCE_ID']);
        Assert::same('200.00', number_format((float) $loaded['EXPECTED_AMOUNT'], 2, '.', ''));
    }

    public function testRejectsGroupIntentWhenSnapshotTotalDiffersFromExpectedAmount(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());

        Assert::throws(SifException::class, function () use ($db, $service): void {
            $service->create($db, [
                'ds_order' => 'ORDERGROUPINT701',
                'idpag' => 701,
                'source_type' => 'GRUP',
                'source_id' => '701',
                'expected_amount' => '199.99',
                'currency' => 'EUR',
                'terminal' => '1',
                'snapshot' => $this->groupSnapshot(701, ['100.00', '100.00']),
            ]);
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testRejectsGroupIntentWhenSnapshotPaymentAmountDiffersFromExpectedAmount(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
        $snapshot = $this->groupSnapshot(702, ['100.00', '100.00']);
        $snapshot['payment']['amount'] = '199.99';

        Assert::throws(SifException::class, function () use ($db, $service, $snapshot): void {
            $service->create($db, [
                'ds_order' => 'ORDERGROUPINT702',
                'idpag' => 702,
                'source_type' => 'GRUP',
                'source_id' => '702',
                'expected_amount' => '200.00',
                'currency' => 'EUR',
                'terminal' => '1',
                'snapshot' => $snapshot,
            ]);
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testRejectsGroupIntentWhenFrozenPricingHashIsModified(): void
    {
        $db = TestDatabase::fresh();
        $service = new RedsysPaymentIntentService(new RedsysPaymentIntentRepository(), new UuidGenerator());
        $snapshot = $this->groupSnapshot(703, ['100.00', '100.00']);
        $snapshot['pricing']['unit_group_amount'] = '99.00';

        Assert::throws(SifException::class, function () use ($db, $service, $snapshot): void {
            $service->create($db, [
                'ds_order' => 'ORDERGROUPINT703',
                'idpag' => 703,
                'source_type' => 'GRUP',
                'source_id' => '703',
                'expected_amount' => '200.00',
                'currency' => 'EUR',
                'terminal' => '1',
                'snapshot' => $snapshot,
            ]);
        }, 409);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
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

    private function groupSnapshot(int $idpag, array $amounts): array
    {
        $items = [];
        foreach ($amounts as $index => $amount) {
            $items[] = [
                'inscription' => [
                    'ID' => 800 + $index,
                    'IDPAG' => $idpag,
                    'ANY' => 2026,
                    'MES' => '10',
                    'CURS' => 'GRP',
                    'NOM' => 'Participant' . ($index + 1),
                    'COGNOMS' => 'Prova',
                    'DNI' => '0000000' . ($index + 1) . 'T',
                    'A_PAGAR' => $amount,
                    'IMPORT_BASE' => '120.00',
                    'DESC_IMPORT' => number_format(120 - (float) $amount, 2, '.', ''),
                    'TOTAL' => $amount,
                ],
                'course' => [
                    'NOM_CURS' => 'Curs de grup',
                    'ID_PREU' => 33,
                ],
            ];
        }

        $pricing = [
            'source' => 'descomptes_grup',
            'id_preu' => 33,
            'participant_count' => count($items),
            'tier_min' => 2,
            'tier_max' => 5,
            'unit_base_amount' => '120.00',
            'unit_group_amount' => '100.00',
            'group_created_from' => '2026-10-01 10:00:00',
            'group_created_to' => '2026-10-01 10:00:02',
            'base_valid_from' => '2026-09-01 00:00:00',
            'base_valid_to' => null,
            'tier_valid_from' => '2026-09-01 00:00:00',
            'tier_valid_to' => null,
        ];
        $hashPayload = $pricing;
        ksort($hashPayload, SORT_STRING);
        $pricing['rule_hash'] = hash(
            'sha256',
            json_encode(
                $hashPayload,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            )
        );

        return [
            'responsible' => [
                'NOM' => 'Responsable',
                'COGNOMS' => 'Grup',
                'DNI' => '44444444G',
                'CORREU' => 'responsable@example.test',
            ],
            'pricing' => $pricing,
            'items' => $items,
            'payment' => [
                'idpag' => $idpag,
                'amount' => number_format(array_sum(array_map('floatval', $amounts)), 2, '.', ''),
            ],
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
