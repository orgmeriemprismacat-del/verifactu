<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Service\IncidentLifecycleService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class IncidentReadProjectionTest
{
    public function testReadOnlyAndManagerCannotSeeInternalIdempotencyFields(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $manager = ['actor_id' => 'uc008-manager', 'roles' => ['SIF_ADMIN'], 'request_id' => 'uc008-projection'];
        $readOnly = ['actor_id' => 'uc008-auditor', 'roles' => ['AUDITOR_FISCAL']];

        $created = $service->open($manager, [
            'type' => 'READ_PROJECTION',
            'message' => 'Read projection hides technical keys',
            'reason_code' => 'PROJECTION',
            'idempotency_key' => 'TEST|UC008|READ|PROJECTION',
        ]);
        $id = (int) $created['incident_id'];

        foreach ([$manager, $readOnly] as $reader) {
            $view = $service->view($reader, $id);
            Assert::same(true, $view['ok']);
            Assert::same($id, (int) $view['incident']['ID']);
            Assert::same(1, count($view['actions']));
            $this->assertNoIncidentKeys($view['incident']);
            $this->assertNoActionKeys($view['actions'][0]);

            $list = $service->list($reader);
            Assert::same(true, $list['ok']);
            Assert::same(1, $list['count']);
            $this->assertNoIncidentKeys($list['incidents'][0]);
        }

        // Persistence remains intact: idempotency keys and hashes are needed
        // for duplicate request validation, and must never be rewritten.
        $dbIncident = $db->query(
            'SELECT IDEMPOTENCY_KEY, IDEMPOTENCY_PAYLOAD_HASH
             FROM errors_verifactu WHERE ID = ' . $id
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('TEST|UC008|READ|PROJECTION', $dbIncident['IDEMPOTENCY_KEY']);
        Assert::matchesRegularExpression('/^[a-f0-9]{64}$/D', $dbIncident['IDEMPOTENCY_PAYLOAD_HASH']);

        $dbAction = $db->query(
            'SELECT IDEMPOTENCY_KEY, PAYLOAD_HASH
             FROM sif_incident_action WHERE INCIDENT_ID = ' . $id
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::matchesRegularExpression('/^[a-f0-9]{64}$/D', $dbAction['PAYLOAD_HASH']);
        Assert::same(true, (string) $dbAction['IDEMPOTENCY_KEY'] !== '');
    }

    public function testFilteredListHidesIdempotencyAndKeepsOperationalColumns(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $manager = ['actor_id' => 'uc008-manager', 'roles' => ['SIF_ADMIN'], 'request_id' => 'uc008-projection'];

        $one = $service->open($manager, [
            'type' => 'READ_FILTER',
            'message' => 'Filter projection 1',
            'severity' => 'HIGH',
            'reason_code' => 'PROJECTION',
            'idempotency_key' => 'TEST|UC008|READ|FILTER|A',
        ]);
        $service->open($manager, [
            'type' => 'OTHER_FILTER',
            'message' => 'Filter projection 2',
            'reason_code' => 'PROJECTION',
            'idempotency_key' => 'TEST|UC008|READ|FILTER|B',
        ]);

        $response = $service->list($manager, ['type' => 'READ_FILTER']);
        Assert::same(1, $response['count']);
        Assert::same((int) $one['incident_id'], (int) $response['incidents'][0]['ID']);
        Assert::same('HIGH', $response['incidents'][0]['SEVERITY']);
        $this->assertNoIncidentKeys($response['incidents'][0]);
    }

    private function assertNoIncidentKeys(array $row): void
    {
        foreach (['IDEMPOTENCY_KEY', 'IDEMPOTENCY_PAYLOAD_HASH'] as $field) {
            Assert::same(false, array_key_exists($field, $row));
        }
    }

    private function assertNoActionKeys(array $row): void
    {
        foreach (['IDEMPOTENCY_KEY', 'PAYLOAD_HASH'] as $field) {
            Assert::same(false, array_key_exists($field, $row));
        }
    }

    private function service(\PDO $db): IncidentLifecycleService
    {
        return new IncidentLifecycleService(
            $db,
            new TransactionRunner($db),
            new IncidentRepository(),
            new IncidentActionRepository(),
            ['AUDITOR_FISCAL'],
            ['SIF_ADMIN']
        );
    }
}
