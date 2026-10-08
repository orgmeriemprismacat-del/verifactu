<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\GroupPricingSnapshotRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\LegacySyncRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\GroupEnrollmentFundAllocationService;
use Prisma\Sif\Service\LegacyGroupInvoicePayloadBuilder;
use Prisma\Sif\Service\LegacySyncService;
use Prisma\Sif\Service\RedsysCallbackDispatcher;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysGroupInvoiceService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysLegacySyncingProcessor;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysGroupWorkerEndToEndTest
{
    public function testGroupWorkerReplayKeepsInvoicePaymentFundsAndLegacySyncIdempotent(): void
    {
        $db = TestDatabase::fresh();
        $dsOrder = 'ORDERGROUPWORKER1';
        $snapshot = $this->snapshot();

        $intent = (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        ))->create($db, [
            'ds_order' => $dsOrder,
            'idpag' => 950,
            'source_type' => 'GRUP',
            'source_id' => '950',
            'expected_amount' => '200.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => $snapshot,
        ]);

        $notifications = new RedsysNotificationRepository();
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
        Assert::same(2, $first['fund_allocations']['count']);
        Assert::same('200.00', $first['fund_allocations']['amount']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura_linia')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM group_pricing_snapshot')->fetchColumn());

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
        Assert::same($first['uuid_factura'], $second['uuid_factura']);
        Assert::same($first['uuid_payment'], $second['uuid_payment']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM enrollment_fund_movement')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM group_pricing_snapshot')->fetchColumn());
        Assert::same(8, count($legacyDb->preparedSql));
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
            IssueInvoiceTest::serviceFor($db),
            new GroupEnrollmentFundAllocationService(
                new EnrollmentFundMovementRepository(new UuidGenerator())
            ),
            new GroupPricingSnapshotRepository()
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
                'CORREU' => 'responsable@example.test',
                'ADRECA' => 'Carrer Grup 4',
                'Codi_Postal' => '08001',
                'Poblacio' => 'Barcelona',
            ],
            'pricing' => $this->pricing(),
            'payment' => [
                'idpag' => 950,
                'amount' => '200.00',
            ],
            'items' => [
                [
                    'inscription' => $this->inscription(751, 'Anna', '100.00'),
                    'course' => ['NOM_CURS' => 'Comunicacio assertiva', 'ID_PREU' => 33],
                ],
                [
                    'inscription' => $this->inscription(752, 'Biel', '100.00'),
                    'course' => ['NOM_CURS' => 'Comunicacio assertiva', 'ID_PREU' => 33],
                ],
            ],
        ];
    }

    private function pricing(): array
    {
        $pricing = [
            'source' => 'descomptes_grup',
            'id_preu' => 33,
            'participant_count' => 2,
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

        return $pricing;
    }

    private function inscription(int $id, string $name, string $amount): array
    {
        return [
            'ID' => $id,
            'IDPAG' => 950,
            'ANY' => 2026,
            'MES' => '10',
            'CURS' => 'ABC',
            'TIPUS_INSC' => 'G',
            'NOM' => $name,
            'COGNOMS' => 'Participant',
            'DNI' => $id === 751 ? '11111111H' : '22222222J',
            'CORREU' => strtolower($name) . '@example.test',
            'A_PAGAR' => $amount,
            'IMPORT_BASE' => '120.00',
            'DESC_IMPORT' => number_format(120 - (float) $amount, 2, '.', ''),
            'TOTAL' => $amount,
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
