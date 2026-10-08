<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;
use Prisma\Sif\Service\RedsysDsOrderGenerator;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysCoursePaymentIntentServiceTest
{
    public function testCreatesIntentFromAuthoritativePendingBalance(): void
    {
        $sifDb = TestDatabase::fresh();
        $legacyDb = $this->legacyDb(false);
        $service = $this->service();

        $result = $service->create($sifDb, $legacyDb, [
            'idpag' => 700,
            'requested_amount' => '100.00',
            'terminal' => '1',
            'ds_order' => '700000000001',
        ]);

        Assert::same('700000000001', $result['ds_order']);
        Assert::same('100.00', $result['amount']);
        Assert::same('100.00', $result['pending_before']);
        Assert::same(710, $result['source_id']);

        $row = $sifDb->query("SELECT EXPECTED_AMOUNT, SOURCE_TYPE, SOURCE_ID, SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER='700000000001'")
            ->fetch(\PDO::FETCH_ASSOC);
        Assert::same('100.00', number_format((float) $row['EXPECTED_AMOUNT'], 2, '.', ''));
        Assert::same('CURS', $row['SOURCE_TYPE']);
        Assert::same('710', (string) $row['SOURCE_ID']);

        $snapshot = json_decode((string) $row['SNAPSHOT_JSON'], true);
        Assert::same('100.00', $snapshot['payment']['amount']);
        Assert::same('20.00', $snapshot['payment']['paid_before']);
        Assert::same('120.00', $snapshot['payment']['contract_total']);
    }

    public function testNormalCourseStagesCommercialOperationLineAndParticipantBeforeIntent(): void
    {
        $sifDb = TestDatabase::fresh();

        $result = $this->service()->create($sifDb, $this->legacyDb(false), [
            'idpag' => 700,
            'requested_amount' => '100.00',
            'terminal' => '1',
            'ds_order' => '700000000011',
            'created_by' => 'pay-prisma-cat',
        ]);

        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_operation']);
        Assert::matchesRegularExpression('/^[0-9a-f-]{36}$/', $result['uuid_operation_line']);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());

        $operation = $sifDb->query('SELECT * FROM commercial_operation')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('COURSE_PAYMENT', $operation['OPERATION_TYPE']);
        Assert::same('CURS_PAYMENT', $operation['SOURCE_TYPE']);
        Assert::same('ID_INSC:710|IDPAG:700|PAID_BEFORE:2000', $operation['SOURCE_ID']);
        Assert::same('100.00', (string) $operation['NET_AMOUNT']);
        Assert::same('INTENT_CREATED', $operation['STATUS']);
        Assert::same($result['uuid_intent'], $operation['UUID_INTENT']);

        $intent = $sifDb->query(
            "SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER='700000000011'"
        )->fetchColumn();
        $snapshot = json_decode((string) $intent, true, 512, JSON_THROW_ON_ERROR);
        Assert::same($result['uuid_operation'], $snapshot['operation']['uuid']);
        Assert::same($result['uuid_operation_line'], $snapshot['operation']['line_uuid']);
    }

    public function testNormalCourseRetryWithoutOrderReusesSamePaymentEventAndIntent(): void
    {
        $sifDb = TestDatabase::fresh();
        $service = $this->service();

        $first = $service->create($sifDb, $this->legacyDb(false), [
            'idpag' => 700,
            'requested_amount' => '100.00',
            'terminal' => '1',
        ]);
        $second = $service->create($sifDb, $this->legacyDb(false), [
            'idpag' => 700,
            'requested_amount' => '100.00',
            'terminal' => '1',
        ]);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same($first['ds_order'], $second['ds_order']);
        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same($first['uuid_operation_line'], $second['uuid_operation_line']);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testFractionalCourseUsesPendingStateAsCommercialEventIdentity(): void
    {
        $sifDb = TestDatabase::fresh();
        $service = $this->service();

        $first = $service->create($sifDb, $this->legacyDb(true), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000012',
        ]);

        Assert::same('50.00', $first['amount']);
        Assert::same(
            'ID_INSC:710|IDPAG:700|PAID_BEFORE:2000',
            (string) $sifDb->query('SELECT SOURCE_ID FROM commercial_operation')->fetchColumn()
        );

        Assert::throws(SifException::class, function () use ($sifDb, $service): void {
            $service->create($sifDb, $this->legacyDb(true), [
                'idpag' => 700,
                'requested_amount' => '40.00',
                'terminal' => '1',
                'ds_order' => '700000000013',
            ]);
        }, 409);

        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testCourseRetryRejectsNonPendingIntentEvenWithoutCallback(): void
    {
        $sifDb = TestDatabase::fresh();
        $service = $this->service();

        $first = $service->create($sifDb, $this->legacyDb(true), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000025',
        ]);

        $sifDb->prepare(
            'UPDATE redsys_payment_intent SET STATUS = ? WHERE UUID_INTENT = ?'
        )->execute(['FAILED', $first['uuid_intent']]);

        // A terminal status must prevent reuse even before any local Redsys
        // callback has been recorded; otherwise the checkout might revive it.
        Assert::throws(SifException::class, function () use ($sifDb, $service): void {
            $service->create($sifDb, $this->legacyDb(true), [
                'idpag' => 700,
                'requested_amount' => '50.00',
                'terminal' => '1',
            ]);
        }, 409);

        Assert::same(
            1,
            (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn()
        );
        Assert::same(
            1,
            (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn()
        );
    }

    public function testCourseRetryAfterCallbackFailsClosedUntilLegacyStateAdvances(): void
    {
        $sifDb = TestDatabase::fresh();
        $service = $this->service();

        $first = $service->create($sifDb, $this->legacyDb(true), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000014',
        ]);

        (new RedsysNotificationRepository())->recordReceived(
            $sifDb,
            $first['ds_order'],
            700,
            '50.00',
            '0000',
            true,
            ['source' => 'course-retry-test'],
            'VALIDATED'
        );

        Assert::throws(SifException::class, function () use ($sifDb, $service): void {
            $service->create($sifDb, $this->legacyDb(true), [
                'idpag' => 700,
                'requested_amount' => '50.00',
                'terminal' => '1',
            ]);
        }, 409);

        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testReconciledFractionCreatesNewCommercialPaymentEvent(): void
    {
        $sifDb = TestDatabase::fresh();
        $service = $this->service();

        $first = $service->create($sifDb, $this->legacyDb(true, '120.00', '20.00'), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000015',
        ]);
        $second = $service->create($sifDb, $this->legacyDb(true, '120.00', '70.00'), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000016',
        ]);

        Assert::notSame($first['uuid_operation'], $second['uuid_operation']);
        Assert::notSame($first['uuid_intent'], $second['uuid_intent']);
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(2, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());

        $sources = $sifDb->query(
            'SELECT SOURCE_ID FROM commercial_operation ORDER BY SOURCE_ID'
        )->fetchAll(\PDO::FETCH_COLUMN);
        Assert::same([
            'ID_INSC:710|IDPAG:700|PAID_BEFORE:2000',
            'ID_INSC:710|IDPAG:700|PAID_BEFORE:7000',
        ], $sources);
    }

    public function testRejectsPartialAmountWhenEnrollmentIsNotFractional(): void
    {
        $sifDb = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->service()->create($sifDb, $this->legacyDb(false), [
                'idpag' => 700,
                'requested_amount' => '50.00',
                'terminal' => '1',
                'ds_order' => '700000000002',
            ]);
        }, 409);

        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testAllowsPartialAmountWhenEnrollmentIsFractional(): void
    {
        $sifDb = TestDatabase::fresh();

        $result = $this->service()->create($sifDb, $this->legacyDb(true), [
            'idpag' => 700,
            'requested_amount' => '50.00',
            'terminal' => '1',
            'ds_order' => '700000000003',
        ]);

        Assert::same('50.00', $result['amount']);
        Assert::same(1, (int) $sifDb->query('SELECT COUNT(*) FROM redsys_payment_intent')->fetchColumn());
    }

    public function testUsesExactCentsForDecimalPendingBalance(): void
    {
        $sifDb = TestDatabase::fresh();

        $result = $this->service()->create($sifDb, $this->legacyDb(true, '0.30', '0.10'), [
            'idpag' => 700,
            'requested_amount' => '0.20',
            'terminal' => '1',
            'ds_order' => '700000000005',
        ]);

        Assert::same('0.20', $result['amount']);
        Assert::same('0.20', $result['pending_before']);

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->service()->create($sifDb, $this->legacyDb(true, '0.30', '0.10'), [
                'idpag' => 700,
                'requested_amount' => '0.21',
                'terminal' => '1',
                'ds_order' => '700000000006',
            ]);
        }, 422);
    }

    public function testRejectsMissingOrInvalidTerminal(): void
    {
        $sifDb = TestDatabase::fresh();

        foreach ([null, '', '1234', 'A'] as $terminal) {
            Assert::throws(SifException::class, function () use ($sifDb, $terminal): void {
                $input = [
                    'idpag' => 700,
                    'requested_amount' => '100.00',
                    'ds_order' => '700000000099',
                ];
                if ($terminal !== null) {
                    $input['terminal'] = $terminal;
                }
                $this->service()->create($sifDb, $this->legacyDb(false), $input);
            }, 422);
        }
    }

    public function testRejectsCourseOrderThatDoesNotMatchRedsysContract(): void
    {
        $sifDb = TestDatabase::fresh();

        foreach (['ABC000000001', '7000000000001', '12-INVALID'] as $invalidOrder) {
            Assert::throws(SifException::class, function () use ($sifDb, $invalidOrder): void {
                $this->service()->create($sifDb, $this->legacyDb(false), [
                    'idpag' => 700,
                    'requested_amount' => '100.00',
                    'terminal' => '1',
                    'ds_order' => $invalidOrder,
                ]);
            }, 422);
        }

        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(0, (int) $sifDb->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
    }

    public function testRejectsAmountAboveAuthoritativePendingBalance(): void
    {
        $sifDb = TestDatabase::fresh();

        Assert::throws(SifException::class, function () use ($sifDb): void {
            $this->service()->create($sifDb, $this->legacyDb(true), [
                'idpag' => 700,
                'requested_amount' => '100.01',
                'terminal' => '1',
                'ds_order' => '700000000004',
            ]);
        }, 422);
    }

    private function service(): RedsysCoursePaymentIntentService
    {
        return new RedsysCoursePaymentIntentService(
            new LegacyCourseSnapshotRepository(),
            new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(),
                new UuidGenerator()
            ),
            new RedsysDsOrderGenerator()
        );
    }

    private function legacyDb(
        bool $fractional,
        string $contractTotal = '120.00',
        string $alreadyPaid = '20.00'
    ): RedsysCourseIntentLegacySpyPdo {
        return new RedsysCourseIntentLegacySpyPdo([
            [
                'ID' => 710,
                'ANY' => 2026,
                'MES' => '10',
                'CURS' => 'ABC',
                'NOM' => 'Persona',
                'COGNOMS' => 'Prova',
                'DNI' => '00000000T',
                'CORREU' => 'prova@example.invalid',
                'ADRECA' => 'Carrer prova',
                'Codi_Postal' => '17000',
                'Poblacio' => 'Girona',
                'FACTURA_RELACIONADA' => null,
                'A_PAGAR' => $contractTotal,
                'INSC CURS' => '0',
                'PAGAMENT' => $alreadyPaid,
                'FRACCIONAT' => $fractional ? 1 : 0,
                'FRACCIO' => '',
            ],
            [
                'NOM_CURS' => 'Curs de prova',
                'DATAI' => '2026-10-01',
                'DATAF' => '2026-10-31',
                'HORES' => 30,
            ],
        ]);
    }
}

final class RedsysCourseIntentLegacySpyPdo extends \PDO
{
    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new RedsysCourseIntentLegacySpyStatement($this);
    }

    public function nextRow(): mixed
    {
        return array_shift($this->rows) ?: false;
    }
}

final class RedsysCourseIntentLegacySpyStatement extends \PDOStatement
{
    public function __construct(private RedsysCourseIntentLegacySpyPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->db->nextRow();
    }
}
