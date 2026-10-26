<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Service\IncidentLifecycleService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class IncidentNotificationSyncPageTest
{
    public function testKeysetPagesAreExhaustiveAndContainOnlyAdministrativeFields(): void
    {
        $db = TestDatabase::fresh();
        $service = new IncidentLifecycleService(
            $db, new TransactionRunner($db),
            new IncidentRepository(), new IncidentActionRepository(),
            ['AUDITOR_FISCAL'], ['SIF_ADMIN']
        );
        $manager = ['actor_id' => 'notification-test', 'roles' => ['SIF_ADMIN'],
            'request_id' => 'notification-sync-page-test'];
        $reader = ['actor_id' => 'notification-reader', 'roles' => ['AUDITOR_FISCAL']];

        $ids = [];
        for ($i = 1; $i <= 3; $i++) {
            $opened = $service->open($manager, [
                'type' => 'NOTIFICATION_SYNC_TEST',
                'message' => 'PRIVATE FISCAL DETAIL: SHOULD NOT LEAK',
                'reason_code' => 'TEST_SYNC',
                'idempotency_key' => 'INTEGRATION|SYNC|NOTIF|' . $i,
                'severity' => $i === 1 ? 'HIGH' : 'MEDIUM',
            ]);
            $ids[] = (int) $opened['incident_id'];
        }
        $first = $service->syncPage($reader, 0, 2);
        Assert::same(true, $first['ok']);
        Assert::same(2, $first['count']);
        Assert::same(true, $first['has_more']);
        Assert::same($ids[1], $first['next_after_id']);
        Assert::same($ids[0], (int) $first['incidents'][0]['ID']);
        foreach ($first['incidents'] as $row) {
            foreach (['UUID_INCIDENT','TIPUS_INCIDENCIA','ESTAT','SEVERITY','CREATED_AT','UPDATED_AT'] as $key) {
                Assert::same(true, array_key_exists($key, $row));
            }
            foreach (['DETAILS','UUID_FACTURA','IDEMPOTENCY_KEY','ASSIGNED_TO','EVIDENCE_JSON','UUID_PAYMENT'] as $key) {
                Assert::same(false, array_key_exists($key, $row));
            }
        }

        $second = $service->syncPage($reader, $first['next_after_id'], 2);
        Assert::same(1, $second['count']);
        Assert::same(false, $second['has_more']);
        Assert::same($ids[2], $second['next_after_id']);
        $empty = $service->syncPage($reader, $second['next_after_id'], 2);
        Assert::same(0, $empty['count']);
        Assert::same(false, $empty['has_more']);

        Assert::throws(SifException::class, fn () => $service->syncPage(
            ['actor_id' => 'no-role', 'roles' => ['STUDENT']], 0, 1
        ), 403);
        Assert::throws(SifException::class, fn () => $service->syncPage($reader, -1, 2), 422);
        Assert::throws(SifException::class, fn () => $service->syncPage($reader, 0, 101), 422);
    }
}
