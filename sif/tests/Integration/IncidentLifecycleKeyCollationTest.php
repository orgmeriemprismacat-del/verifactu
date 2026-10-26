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

final class IncidentLifecycleKeyCollationTest
{
    public function testOpenRejectsCaseFoldedKeyWithoutCreatingAnotherIncident(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $payload = ['type' => 'KEY_REVIEW', 'message' => 'Synthetic key collision',
            'idempotency_key' => 'TEST|UC008|OPEN|ExactCase'];
        $created = $service->open($this->actor(), $payload);
        Assert::same(true, $service->open($this->actor(), $payload)['reused']);
        $payload['idempotency_key'] = strtolower($payload['idempotency_key']);
        Assert::throws(SifException::class, fn () => $service->open($this->actor(), $payload), 409);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(1, count($service->view($this->actor(), $created['incident_id'])['actions']));
    }

    public function testActionRejectsCaseFoldedKeyWithoutChangingAssignmentOrJournal(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->service($db);
        $created = $service->open($this->actor(), ['type' => 'KEY_REVIEW',
            'message' => 'Synthetic assignment', 'idempotency_key' => 'TEST|UC008|ACTION|OPEN']);
        $id = $created['incident_id'];
        $payload = ['assignee_id' => 'synthetic-manager', 'reason_code' => 'TRIAGE',
            'idempotency_key' => 'TEST|UC008|ASSIGN|ExactCase'];
        $service->assign($this->actor(), $id, $payload);
        Assert::same(true, $service->assign($this->actor(), $id, $payload)['reused']);
        $payload['idempotency_key'] = strtolower($payload['idempotency_key']);
        Assert::throws(SifException::class, fn () => $service->assign($this->actor(), $id, $payload), 409);
        $view = $service->view($this->actor(), $id);
        Assert::same('IN_PROGRESS', $view['incident']['ESTAT']);
        Assert::same('synthetic-manager', $view['incident']['ASSIGNED_TO']);
        Assert::same(2, count($view['actions']));
    }

    private function service(\PDO $db): IncidentLifecycleService
    {
        return new IncidentLifecycleService($db, new TransactionRunner($db),
            new IncidentRepository(), new IncidentActionRepository(), ['AUDITOR_FISCAL'], ['SIF_ADMIN']);
    }

    private function actor(): array
    {
        return ['actor_id' => 'synthetic-manager', 'roles' => ['SIF_ADMIN'], 'request_id' => 'uc008-key-collation'];
    }
}
