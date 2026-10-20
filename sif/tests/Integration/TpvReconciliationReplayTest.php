<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\TpvReconciliationRepository;
use Prisma\Sif\Service\TpvReconciliationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class TpvReconciliationReplayTest
{
    public function testSameClaimedFileHashCannotReuseDifferentRows(): void
    {
        $db = TestDatabase::fresh();
        $service = new TpvReconciliationService(
            new TransactionRunner($db),
            new TpvReconciliationRepository(new UuidGenerator())
        );
        $fileHash = hash('sha256', 'synthetic-tpv-file-uc025');
        $key = 'uc025-immutable-rows-fixture';
        $rows = [[
            'ds_order' => '1234TPV025A',
            'movement_type' => 'CHARGE',
            'amount' => '19.90',
            'source_line' => 1,
            'movement_date' => '2026-10-16',
        ]];

        $first = $service->reconcile($fileHash, $key, 'operator', 'uc025-corr', $rows);
        Assert::same(true, $first['ok']);
        Assert::same(false, $first['idempotency_reused']);
        Assert::same('MISSING_SOURCE', $first['items'][0]['RESULT']);
        $repeated = $service->reconcile($fileHash, $key, 'operator', 'uc025-corr', $rows);
        Assert::same(true, $repeated['idempotency_reused']);
        Assert::same($first['uuid_run'], $repeated['uuid_run']);

        $equivalent = $rows;
        $equivalent[0]['amount'] = '19.9';
        Assert::same(true, $service->reconcile(
            $fileHash, $key, 'operator', 'uc025-corr', $equivalent
        )['idempotency_reused']);

        $changed = $rows;
        $changed[0]['amount'] = '19.91';
        Assert::throws(SifException::class, fn () => $service->reconcile(
            $fileHash, $key, 'operator', 'uc025-corr', $changed
        ), 409);
        $changed = $rows;
        $changed[0]['movement_date'] = '2026-10-17';
        Assert::throws(SifException::class, fn () => $service->reconcile(
            $fileHash, $key, 'operator', 'uc025-corr', $changed
        ), 409);
        Assert::throws(SifException::class, fn () => $service->reconcile(
            hash('sha256', 'different-file'), $key, 'operator', 'uc025-corr', $rows
        ), 409);

        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM reconciliation_run"
        )->fetchColumn());
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM reconciliation_item"
        )->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM payment_transaction"
        )->fetchColumn());
    }

    public function testReusedReviewIsScopedToOriginalActor(): void
    {
        $db = TestDatabase::fresh();
        $service = new TpvReconciliationService(
            new TransactionRunner($db),
            new TpvReconciliationRepository(new UuidGenerator())
        );
        $hash = hash('sha256', 'synthetic-tpv-actor-boundary');
        $key = 'uc025-review-actor-boundary';
        $rows = [[
            'ds_order' => '00025ACTOR',
            'movement_type' => 'CHARGE',
            'amount' => '12.34',
            'source_line' => 2,
            'movement_date' => '2026-10-18',
        ]];

        $created = $service->reconcile($hash, $key, 'operator-A', 'corr-A', $rows);
        Assert::same(false, $created['idempotency_reused']);
        Assert::throws(SifException::class, fn () => $service->reconcile(
            $hash, $key, 'operator-B', 'corr-B', $rows
        ), 409);
        $recovered = $service->reconcile($hash, $key, 'operator-A', 'corr-A', $rows);
        Assert::same(true, $recovered['idempotency_reused']);
        Assert::same($created['uuid_run'], $recovered['uuid_run']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM reconciliation_run')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM reconciliation_item')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testIncompleteRunIsNotReturnedAsSuccessful(): void
    {
        $db = TestDatabase::fresh();
        $service = new TpvReconciliationService(
            new TransactionRunner($db),
            new TpvReconciliationRepository(new UuidGenerator())
        );
        $fileHash = hash('sha256', 'synthetic-tpv-incomplete');
        $rows = [[
            'ds_order' => '1234TPV025B',
            'movement_type' => 'CHARGE',
            'amount' => '25.00',
            'movement_date' => '2026-10-16',
        ]];
        $result = $service->reconcile(
            $fileHash, 'uc025-incomplete-fixture', 'operator', 'uc025-corr-2', $rows
        );
        $db->prepare(
            "UPDATE reconciliation_run SET STATUS='RUNNING' WHERE UUID_RUN=?"
        )->execute([$result['uuid_run']]);

        Assert::throws(SifException::class, fn () => $service->reconcile(
            $fileHash, 'uc025-incomplete-fixture', 'operator', 'uc025-corr-2', $rows
        ), 409);
    }
}
