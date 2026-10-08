<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\GroupInvoiceCommercialStager;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysDsOrderGenerator;
use Prisma\Sif\Service\RedsysGroupInvoiceService;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysGroupPaymentIntentServiceTest
{
    public function testRetrySameGroupPaymentStateReusesCanonicalIntent(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb('0.00', '0.00', 2);
        $service = $this->intentService();

        $first = $service->create($db, $legacy, [
            'idpag' => 950,
            'requested_amount' => '80.00',
            'terminal' => '1',
            'created_by' => 'group-checkout-test',
        ]);
        $second = $service->create($db, $legacy, [
            'idpag' => 950,
            'requested_amount' => '80.00',
            'terminal' => '1',
            'created_by' => 'group-checkout-test',
        ]);

        Assert::same(false, $first['idempotency_reused']);
        Assert::same(true, $second['idempotency_reused']);
        Assert::same($first['uuid_intent'], $second['uuid_intent']);
        Assert::same($first['ds_order'], $second['ds_order']);
        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same('200.00', $first['total_amount']);
        Assert::same('0.00', $first['paid_before']);
        Assert::same('200.00', $first['pending_before']);
        Assert::same('Responsable Grup', $first['billing']['name']);
        Assert::same('44444444G', $first['billing']['nif']);
        Assert::same('resp@example.test', $first['billing']['email']);

        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM commercial_operation'
        )->fetchColumn());
        Assert::same(3, (int) $db->query(
            'SELECT COUNT(*) FROM commercial_operation_party'
        )->fetchColumn());
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM commercial_operation_line'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM redsys_payment_intent'
        )->fetchColumn());

        $intent = $db->query(
            'SELECT SOURCE_TYPE, SOURCE_ID, SNAPSHOT_JSON
             FROM redsys_payment_intent'
        )->fetch(PDO::FETCH_ASSOC);
        Assert::same('GRUP', $intent['SOURCE_TYPE']);
        Assert::same('IDPAG:950|PAID_BEFORE:0', $intent['SOURCE_ID']);

        $snapshot = json_decode(
            (string) $intent['SNAPSHOT_JSON'],
            true,
            512,
            JSON_THROW_ON_ERROR
        );
        Assert::same($first['uuid_operation'], $snapshot['operation']['uuid']);
        Assert::same('80.00', $snapshot['payment']['amount']);
        Assert::same('0.00', $snapshot['payment']['paid_before']);
        Assert::same(true, trim((string) $snapshot['items'][0]['operation_line_uuid']) !== '');
        Assert::same(true, trim((string) $snapshot['items'][1]['operation_line_uuid']) !== '');
    }

    public function testDifferentAmountCannotReuseSamePendingGroupState(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb('0.00', '0.00', 2);
        $service = $this->intentService();

        $service->create($db, $legacy, [
            'idpag' => 950,
            'requested_amount' => '80.00',
            'terminal' => '1',
        ]);

        Assert::throws(SifException::class, function () use ($db, $legacy, $service): void {
            $service->create($db, $legacy, [
                'idpag' => 950,
                'requested_amount' => '90.00',
                'terminal' => '1',
            ]);
        }, 409);

        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM redsys_payment_intent'
        )->fetchColumn());
    }

    public function testValidatedCallbackBlocksRetryUntilLegacyPaidStateAdvances(): void
    {
        $db = TestDatabase::fresh();
        $legacy = $this->legacyDb('0.00', '0.00', 2);
        $service = $this->intentService();

        $first = $service->create($db, $legacy, [
            'idpag' => 950,
            'requested_amount' => '80.00',
            'terminal' => '1',
        ]);

        (new RedsysNotificationRepository())->recordReceived(
            $db,
            $first['ds_order'],
            950,
            '80.00',
            '0000',
            true,
            ['source' => 'group-intent-test'],
            'VALIDATED'
        );

        Assert::throws(SifException::class, function () use ($db, $legacy, $service): void {
            $service->create($db, $legacy, [
                'idpag' => 950,
                'requested_amount' => '80.00',
                'terminal' => '1',
            ]);
        }, 409);
    }

    public function testLegacyPaymentsBeforeFirstSifInvoiceRequireReconciliation(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->intentService();

        Assert::throws(SifException::class, function () use ($db, $service): void {
            $service->create(
                $db,
                $this->legacyDb('40.00', '0.00', 1),
                [
                    'idpag' => 950,
                    'requested_amount' => '40.00',
                    'terminal' => '1',
                ]
            );
        }, 409);

        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM commercial_operation'
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM redsys_payment_intent'
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            'SELECT COUNT(*) FROM factura'
        )->fetchColumn());
    }

    public function testPartialThenFinalPaymentUsesOneInvoiceAndTwoPayments(): void
    {
        $db = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();
        $intentService = $this->intentService();

        $first = $intentService->create(
            $db,
            $this->legacyDb('0.00', '0.00', 1),
            [
                'idpag' => 950,
                'requested_amount' => '80.00',
                'terminal' => '1',
            ]
        );
        $notifications->recordReceived(
            $db,
            $first['ds_order'],
            950,
            '80.00',
            '0000',
            true,
            ['source' => 'group-partial-test'],
            'VALIDATED'
        );
        $firstSnapshot = $this->storedSnapshot($db, $first['ds_order']);
        $handler = $this->invoiceHandler($notifications, $db);
        $firstResult = $handler->issueFromIntentSnapshot(
            $db,
            $first['ds_order'],
            $firstSnapshot
        );

        Assert::same('PARTIAL', $firstResult['status']['payment']);
        Assert::same('80.00', $firstResult['legacy_sync']['paid_total']);
        Assert::same('GROUP_PAYMENT', $firstResult['legacy_sync']['mode']);

        $second = $intentService->create(
            $db,
            $this->legacyDb('80.00', '0.00', 1),
            [
                'idpag' => 950,
                'requested_amount' => '120.00',
                'terminal' => '1',
            ]
        );
        Assert::notSame($first['uuid_intent'], $second['uuid_intent']);
        Assert::notSame($first['ds_order'], $second['ds_order']);
        Assert::same($first['uuid_operation'], $second['uuid_operation']);
        Assert::same('80.00', $second['paid_before']);
        Assert::same('120.00', $second['pending_before']);

        $notifications->recordReceived(
            $db,
            $second['ds_order'],
            950,
            '120.00',
            '0000',
            true,
            ['source' => 'group-final-test'],
            'VALIDATED'
        );
        $secondSnapshot = $this->storedSnapshot($db, $second['ds_order']);
        $secondResult = $handler->issueFromIntentSnapshot(
            $db,
            $second['ds_order'],
            $secondSnapshot
        );

        Assert::same($firstResult['uuid_factura'], $secondResult['uuid_factura']);
        Assert::same('PAID', $secondResult['status']['payment']);
        Assert::same('200.00', $secondResult['legacy_sync']['paid_total']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query(
            'SELECT COUNT(*) FROM payment_transaction'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM factura_registres'
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            'SELECT COUNT(*) FROM fiscal_queue'
        )->fetchColumn());
        Assert::same(
            1,
            (int) $db->query(
                'SELECT LAST_NUM FROM fiscal_sequence
                 WHERE TIPUS_SERIE = "A" AND ANY_FACT = 2026'
            )->fetchColumn()
        );
    }

    private function intentService(): RedsysGroupPaymentIntentService
    {
        $generic = new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        );

        return new RedsysGroupPaymentIntentService(
            new LegacyGroupSnapshotRepository(),
            new LegacyGroupInvoicePayloadBuilder(),
            new GroupInvoiceCommercialStager(new UuidGenerator()),
            $generic,
            new RedsysDsOrderGenerator()
        );
    }

    private function invoiceHandler(
        RedsysNotificationRepository $notifications,
        PDO $db
    ): RedsysGroupInvoiceService {
        return new RedsysGroupInvoiceService(
            $notifications,
            new LegacyGroupSnapshotRepository(),
            new LegacyGroupInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db)
        );
    }

    private function storedSnapshot(PDO $db, string $dsOrder): array
    {
        $stmt = $db->prepare(
            'SELECT SNAPSHOT_JSON FROM redsys_payment_intent WHERE DS_ORDER = ?'
        );
        $stmt->execute([$dsOrder]);

        return json_decode(
            (string) $stmt->fetchColumn(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    private function legacyDb(
        string $paidFirst,
        string $paidSecond,
        int $copies
    ): GroupIntentLegacyPdo {
        $rows = [];
        for ($copy = 0; $copy < $copies; $copy++) {
            $rows[] = [
                $this->inscription(751, 'Anna', '11111111A', '120.00', $paidFirst),
                $this->inscription(752, 'Biel', '22222222B', '80.00', $paidSecond),
            ];
            $rows[] = [
                'NOM' => 'Responsable',
                'COGNOMS' => 'Grup',
                'DNI' => '44444444G',
                'CORREU' => 'resp@example.test',
                'ADRECA' => 'Carrer Grup 4',
                'Codi_Postal' => '08004',
                'Poblacio' => 'Barcelona',
            ];
            $rows[] = [
                'NOM_CURS' => 'Comunicacio assertiva',
                'DATAI' => '2026-06-10',
                'DATAF' => '2026-06-20',
                'HORES' => '12',
            ];
            $rows[] = [
                'NOM_CURS' => 'Comunicacio assertiva',
                'DATAI' => '2026-06-10',
                'DATAF' => '2026-06-20',
                'HORES' => '12',
            ];
        }

        return new GroupIntentLegacyPdo($rows);
    }

    private function inscription(
        int $id,
        string $name,
        string $dni,
        string $amount,
        string $paid
    ): array {
        return [
            'ID' => $id,
            'IDPAG' => 950,
            'ANY' => 2026,
            'MES' => '06',
            'CURS' => 'COM',
            'Grup' => 'A',
            'TIPUS_INSC' => 'G',
            'NOM' => $name,
            'COGNOMS' => 'Participant',
            'DNI' => $dni,
            'CORREU' => strtolower($name) . '@example.test',
            'FACTURA_RELACIONADA' => null,
            'A_PAGAR' => $amount,
            'INSC CURS' => '1',
            'PAGAMENT' => $paid,
            'FRACCIO' => 1,
            'FRACCIONAT' => 1,
            'pag_observacions' => '',
        ];
    }
}

final class GroupIntentLegacyPdo extends PDO
{
    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new GroupIntentLegacyStatement($this);
    }

    public function nextRow(): mixed
    {
        if ($this->rows === []) {
            return false;
        }

        return array_shift($this->rows);
    }
}

final class GroupIntentLegacyStatement extends PDOStatement
{
    private mixed $row = null;

    public function __construct(private GroupIntentLegacyPdo $db)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->row = $this->db->nextRow();

        return true;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        if (is_array($this->row) && $this->isList($this->row)) {
            return array_shift($this->row) ?: false;
        }

        $row = $this->row;
        $this->row = false;

        return $row;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if (is_array($this->row) && $this->isList($this->row)) {
            return $this->row;
        }

        return is_array($this->row) ? [$this->row] : [];
    }

    private function isList(array $value): bool
    {
        $expected = 0;
        foreach (array_keys($value) as $key) {
            if ($key !== $expected) {
                return false;
            }
            $expected++;
        }

        return true;
    }
}
