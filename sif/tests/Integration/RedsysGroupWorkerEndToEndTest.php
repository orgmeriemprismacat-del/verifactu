<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Service\RedsysCallbackDispatcher;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysGroupInvoiceService;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysLegacySyncingProcessor;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysGroupWorkerEndToEndTest
{
    public function testGroupWorkerReplayKeepsCommercialFiscalAndPaymentEffectsIdempotent(): void
    {
        $db = TestDatabase::fresh();
        $dsOrder = '9500GRPW001';
        $notifications = new RedsysNotificationRepository();

        $intent = (new RedsysGroupPaymentIntentService(
            new RedsysPaymentIntentService(
                new RedsysPaymentIntentRepository(),
                new UuidGenerator()
            )
        ))->create($db, [
            'ds_order' => $dsOrder,
            'idpag' => 950,
            'source_type' => 'GRUP',
            'source_id' => '950',
            'expected_amount' => '200.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'created_by' => 'group-worker-e2e',
            'snapshot' => $this->snapshot(),
        ]);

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
                'payload_hash' => str_repeat('c', 64),
            ],
            'VALIDATED'
        );

        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $job = $queue->enqueue(
            $db,
            (int) $notification['notification_id'],
            (string) $intent['uuid_intent']
        );

        $legacyDb = new RedsysGroupWorkerLegacyPdo();
        $worker = $this->worker($db, $notifications, $queue, $legacyDb);

        $first = $worker->runOne(
            $db,
            'group-worker-a',
            new \DateTimeImmutable('2030-10-01 10:00:00')
        );

        Assert::same(true, $first['ok']);
        Assert::same(true, $first['legacy_sync_executed']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_party')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM commercial_operation_line')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());
        Assert::same(
            $first['uuid_factura'],
            (string) $db->query(
                'SELECT UUID_FACTURA FROM commercial_operation LIMIT 1'
            )->fetchColumn()
        );

        $afterFirst = $db->query(
            'SELECT STATUS, ATTEMPTS, UUID_FACTURA, UUID_PAYMENT
             FROM redsys_callback_queue'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PROCESSED', $afterFirst['STATUS']);
        Assert::same(1, (int) $afterFirst['ATTEMPTS']);

        $db->prepare(
            "UPDATE redsys_callback_queue
             SET STATUS = 'RETRY', AVAILABLE_AT = ?, PROCESSED_AT = NULL,
                 LOCKED_AT = NULL, LOCKED_BY = NULL
             WHERE ID = ?"
        )->execute(['2030-10-01 10:01:00', (int) $job['ID']]);

        $second = $worker->runOne(
            $db,
            'group-worker-b',
            new \DateTimeImmutable('2030-10-01 10:01:00')
        );

        Assert::same(true, $second['ok']);
        Assert::same(true, $second['legacy_sync_executed']);
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM commercial_operation')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM operation_line_invoice_link')->fetchColumn());

        $afterSecond = $db->query(
            'SELECT STATUS, ATTEMPTS, UUID_FACTURA, UUID_PAYMENT
             FROM redsys_callback_queue'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('PROCESSED', $afterSecond['STATUS']);
        Assert::same(2, (int) $afterSecond['ATTEMPTS']);
        Assert::same($afterFirst['UUID_FACTURA'], $afterSecond['UUID_FACTURA']);
        Assert::same($afterFirst['UUID_PAYMENT'], $afterSecond['UUID_PAYMENT']);
        Assert::same(true, count($legacyDb->preparedSql) >= 4);
        Assert::same(
            true,
            count(array_filter(
                $legacyDb->preparedSql,
                static fn (string $sql): bool =>
                    str_contains($sql, 'PAGAMENT = A_PAGAR')
                    && str_contains($sql, "TIPUS_INSC = 'G'")
            )) >= 2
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

    private function snapshot(): array
    {
        return [
            'responsible' => [
                'NOM' => 'Responsable',
                'COGNOMS' => 'Grup',
                'DNI' => '44444444G',
                'CORREU' => 'resp@example.test',
                'ADRECA' => 'Carrer Grup 4',
                'Codi_Postal' => '08004',
                'Poblacio' => 'Barcelona',
            ],
            'billing' => [
                'name' => 'Responsable Grup',
                'nif' => '44444444G',
                'email' => 'resp@example.test',
                'address' => 'Carrer Grup 4',
                'cp' => '08004',
                'city' => 'Barcelona',
                'country' => 'ES',
            ],
            'payment' => [
                'idpag' => 950,
                'amount' => '200.00',
                'paid_before' => '0.00',
            ],
            'items' => [
                $this->item(1, 751, 'Anna', '11111111A', '120.00'),
                $this->item(2, 752, 'Biel', '22222222B', '80.00'),
            ],
        ];
    }

    private function item(
        int $ordinal,
        int $id,
        string $name,
        string $dni,
        string $amount
    ): array {
        return [
            'ordinal' => $ordinal,
            'inscription' => [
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
                'TOTAL' => $amount,
                'IMPORT_BASE' => $amount,
                'DESC_IMPORT' => '0.00',
                'PAGAMENT' => '0.00',
            ],
            'course' => [
                'NOM_CURS' => 'Comunicacio assertiva',
            ],
        ];
    }
}

final class RedsysGroupWorkerLegacyPdo extends \PDO
{
    public array $preparedSql = [];

    public function __construct()
    {
    }

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->preparedSql[] = $query;

        return new RedsysGroupWorkerLegacyStatement();
    }
}

final class RedsysGroupWorkerLegacyStatement extends \PDOStatement
{
    public function execute(?array $params = null): bool
    {
        return true;
    }
}
