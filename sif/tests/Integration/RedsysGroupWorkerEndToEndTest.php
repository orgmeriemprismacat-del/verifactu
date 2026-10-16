<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\GroupInvoiceCommercialStager;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Service\RedsysCallbackDispatcher;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysDsOrderGenerator;
use Prisma\Sif\Service\RedsysGroupInvoiceService;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysLegacySyncingProcessor;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysGroupWorkerEndToEndTest
{
    public function testFullyCoveredGroupWorkerReplayDoesNotDuplicateFiscalOrEconomicEffects(): void
    {
        $db = TestDatabase::fresh();
        $notifications = new RedsysNotificationRepository();

        $intentService = new RedsysGroupPaymentIntentService(
            new LegacyGroupSnapshotRepository(),
            new LegacyGroupInvoicePayloadBuilder(),
            new GroupInvoiceCommercialStager(new UuidGenerator()),
            new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(),
                new UuidGenerator()
            ),
            new RedsysDsOrderGenerator()
        );

        $intent = $intentService->create(
            $db,
            $this->intentLegacyDb(),
            [
                'idpag' => 950,
                'requested_amount' => '200.00',
                'terminal' => '1',
                'created_by' => 'group-worker-e2e',
            ]
        );
        $dsOrder = (string) $intent['ds_order'];

        $notification = $notifications->recordReceived(
            $db,
            $dsOrder,
            950,
            '200.00',
            '0000',
            true,
            [
                'source' => 'group-worker-e2e',
                'currency_code' => '978',
                'terminal' => '1',
                'signature_version' => 'HMAC_SHA256_V1',
                'payload_hash' => str_repeat('e', 64),
            ],
            'VALIDATED'
        );

        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $job = $queue->enqueue(
            $db,
            (int) $notification['notification_id'],
            (string) $intent['uuid_intent']
        );

        $legacyProjection = new RedsysGroupWorkerProjectionPdo([
            751 => $this->projectionRow(751, '120.00', 'M'),
            752 => $this->projectionRow(752, '80.00', '1'),
        ]);
        $worker = $this->worker(
            $db,
            $notifications,
            $queue,
            $legacyProjection
        );

        $first = $worker->runOne(
            $db,
            'group-worker-a',
            new \DateTimeImmutable('2030-10-08 10:00:00')
        );

        Assert::same(true, $first['ok']);
        Assert::same(true, $first['legacy_sync_executed']);
        Assert::same('PROCESSED', $first['status']);
        Assert::same('PAID', $first['fiscal_status']['payment']);
        Assert::same('200.00', $first['legacy_sync']['paid_total']);
        Assert::same('120.00', $legacyProjection->rows[751]['PAGAMENT']);
        Assert::same('80.00', $legacyProjection->rows[752]['PAGAMENT']);
        Assert::same('1', $legacyProjection->rows[751]['INSC CURS']);

        $this->assertSingleFullGraph($db, (string) $first['uuid_factura']);

        $afterFirst = $db->query(
            'SELECT STATUS, ATTEMPTS, UUID_FACTURA, UUID_PAYMENT
             FROM redsys_callback_queue'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PROCESSED', $afterFirst['STATUS']);
        Assert::same(1, (int) $afterFirst['ATTEMPTS']);

        $writesAfterFirst = $legacyProjection->paymentWrites;
        $db->prepare(
            "UPDATE redsys_callback_queue
             SET STATUS = 'RETRY', AVAILABLE_AT = ?, PROCESSED_AT = NULL,
                 LOCKED_AT = NULL, LOCKED_BY = NULL
             WHERE ID = ?"
        )->execute([
            '2030-10-08 10:01:00',
            (int) $job['ID'],
        ]);

        $second = $worker->runOne(
            $db,
            'group-worker-b',
            new \DateTimeImmutable('2030-10-08 10:01:00')
        );

        Assert::same(true, $second['ok']);
        Assert::same(true, $second['legacy_sync_executed']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same($writesAfterFirst, $legacyProjection->paymentWrites);
        Assert::same('120.00', $legacyProjection->rows[751]['PAGAMENT']);
        Assert::same('80.00', $legacyProjection->rows[752]['PAGAMENT']);

        $this->assertSingleFullGraph($db, (string) $first['uuid_factura']);

        $afterSecond = $db->query(
            'SELECT STATUS, ATTEMPTS, UUID_FACTURA, UUID_PAYMENT
             FROM redsys_callback_queue'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PROCESSED', $afterSecond['STATUS']);
        Assert::same(2, (int) $afterSecond['ATTEMPTS']);
        Assert::same($afterFirst['UUID_FACTURA'], $afterSecond['UUID_FACTURA']);
        Assert::same($afterFirst['UUID_PAYMENT'], $afterSecond['UUID_PAYMENT']);
    }

    private function assertSingleFullGraph(\PDO $db, string $uuidFactura): void
    {
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM fiscal_queue')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());
        Assert::same(
            $uuidFactura,
            (string) $db->query(
                'SELECT UUID_FACTURA FROM commercial_operation LIMIT 1'
            )->fetchColumn()
        );
        Assert::same(
            'PARTIAL',
            (string) $db->query(
                'SELECT ESTAT_COBRAMENT FROM factura LIMIT 1'
            )->fetchColumn()
        );
        Assert::same(
            '200.00',
            number_format(
                (float) $db->query(
                    'SELECT COALESCE(SUM(IMPORT_ASSIGNAT), 0)
                     FROM payment_allocation'
                )->fetchColumn(),
                2,
                '.',
                ''
            )
        );
        Assert::same(
            1,
            (int) $db->query(
                'SELECT LAST_NUM
                 FROM fiscal_sequence
                 WHERE TIPUS_SERIE = "A" AND ANY_FACT = 2026'
            )->fetchColumn()
        );
    }

    private function worker(
        \PDO $db,
        RedsysNotificationRepository $notifications,
        RedsysCallbackQueueRepository $queue,
        \PDO $legacyDb
    ): RedsysCallbackWorker {
        $handler = new RedsysGroupInvoiceService(
            $notifications,
            new LegacyGroupSnapshotRepository(),
            new LegacyGroupInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db)
        );

        return new RedsysCallbackWorker(
            $queue,
            new RedsysLegacySyncingProcessor(
                new RedsysCallbackDispatcher([$handler]),
                $legacyDb,
                new LegacySyncService(new LegacySyncRepository())
            ),
            new IncidentRepository(),
            5
        );
    }

    private function intentLegacyDb(): RedsysGroupWorkerIntentPdo
    {
        return new RedsysGroupWorkerIntentPdo([
            [
                $this->inscription(751, 'Anna', '11111111A', '120.00'),
                $this->inscription(752, 'Biel', '22222222B', '80.00'),
            ],
            [
                'NOM' => 'Responsable',
                'COGNOMS' => 'Grup',
                'DNI' => '44444444G',
                'CORREU' => 'resp@example.test',
                'ADRECA' => 'Carrer Grup 4',
                'Codi_Postal' => '08004',
                'Poblacio' => 'Barcelona',
            ],
            [
                'NOM_CURS' => 'Comunicacio assertiva',
                'DATAI' => '2026-06-10',
                'DATAF' => '2026-06-20',
                'HORES' => '12',
            ],
            [
                'NOM_CURS' => 'Comunicacio assertiva',
                'DATAI' => '2026-06-10',
                'DATAF' => '2026-06-20',
                'HORES' => '12',
            ],
        ]);
    }

    private function inscription(
        int $id,
        string $name,
        string $dni,
        string $amount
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
            'PAGAMENT' => '0.00',
            'FRACCIO' => 1,
            'FRACCIONAT' => 1,
            'pag_observacions' => '',
        ];
    }

    private function projectionRow(
        int $id,
        string $amount,
        string $state
    ): array {
        return [
            'ID' => $id,
            'IDPAG' => 950,
            'A_PAGAR' => $amount,
            'PAGAMENT' => '0.00',
            'INSC CURS' => $state,
            'DATA PAG' => null,
            'FACTURA_RELACIONADA' => null,
            'OBSERVACIONS' => '',
        ];
    }
}

final class RedsysGroupWorkerIntentPdo extends \PDO
{
    public function __construct(private array $rows)
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new RedsysGroupWorkerIntentStatement($this);
    }

    public function nextRow(): mixed
    {
        return $this->rows === [] ? false : array_shift($this->rows);
    }
}

final class RedsysGroupWorkerIntentStatement extends \PDOStatement
{
    private mixed $row = null;

    public function __construct(private RedsysGroupWorkerIntentPdo $db)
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
        if (is_array($this->row) && $this->isList($this->row)) {
            return array_shift($this->row) ?: false;
        }

        $row = $this->row;
        $this->row = false;

        return $row;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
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

final class RedsysGroupWorkerProjectionPdo extends \PDO
{
    public array $rows;
    public int $paymentWrites = 0;
    private bool $transaction = false;
    private array $backup = [];

    public function __construct(array $rows)
    {
        $this->rows = $rows;
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        return new RedsysGroupWorkerProjectionStatement($this, $query);
    }

    public function beginTransaction(): bool
    {
        $this->transaction = true;
        $this->backup = $this->rows;

        return true;
    }

    public function inTransaction(): bool
    {
        return $this->transaction;
    }

    public function commit(): bool
    {
        $this->transaction = false;
        $this->backup = [];

        return true;
    }

    public function rollBack(): bool
    {
        $this->rows = $this->backup;
        $this->transaction = false;
        $this->backup = [];

        return true;
    }

    public function executeSql(string $sql, array $params): mixed
    {
        if (str_contains($sql, 'SET FACTURA_RELACIONADA = COALESCE')) {
            [$facturaRelacionada, $uuidFactura, $marker, $id] = $params;
            $id = (int) $id;
            if (!isset($this->rows[$id])) {
                return false;
            }
            if ($this->rows[$id]['FACTURA_RELACIONADA'] === null) {
                $this->rows[$id]['FACTURA_RELACIONADA'] = $facturaRelacionada;
            }
            if (!str_contains($this->rows[$id]['OBSERVACIONS'], (string) $uuidFactura)) {
                $this->rows[$id]['OBSERVACIONS'] .= (string) $marker;
            }

            return true;
        }

        if (str_contains($sql, 'SELECT ID, IDPAG, A_PAGAR, PAGAMENT')) {
            $id = (int) ($params[0] ?? 0);

            return $this->rows[$id] ?? false;
        }

        if (str_contains($sql, 'SET PAGAMENT = ?')) {
            [$targetPaid, , $movementDate, $id] = $params;
            $id = (int) $id;
            if (!isset($this->rows[$id])) {
                return false;
            }
            $this->rows[$id]['PAGAMENT'] = (string) $targetPaid;
            if ((float) $targetPaid >= (float) $this->rows[$id]['A_PAGAR']
                && ($this->rows[$id]['DATA PAG'] === null
                    || $this->rows[$id]['DATA PAG'] === '')
            ) {
                $this->rows[$id]['DATA PAG'] = (string) $movementDate;
            }
            $this->paymentWrites++;

            return true;
        }

        if (str_contains($sql, "SET `INSC CURS` = '1'")) {
            $idpag = (int) ($params[0] ?? 0);
            foreach ($this->rows as $id => $row) {
                if ((int) $row['IDPAG'] === $idpag && $row['INSC CURS'] === 'M') {
                    $this->rows[$id]['INSC CURS'] = '1';
                }
            }

            return true;
        }

        throw new \RuntimeException('Unexpected group worker legacy SQL: ' . $sql);
    }
}

final class RedsysGroupWorkerProjectionStatement extends \PDOStatement
{
    private mixed $result = false;

    public function __construct(
        private RedsysGroupWorkerProjectionPdo $db,
        private string $sql
    ) {
    }

    public function execute(?array $params = null): bool
    {
        $this->result = $this->db->executeSql($this->sql, $params ?? []);

        return true;
    }

    public function fetch(
        int $mode = \PDO::FETCH_DEFAULT,
        int $cursorOrientation = \PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        $result = $this->result;
        $this->result = false;

        return $result;
    }
}
