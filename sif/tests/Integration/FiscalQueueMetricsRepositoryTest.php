<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Repository\FiscalQueueMetricsRepository;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class FiscalQueueMetricsRepositoryTest
{
    public function testReportsStatusesDueEntriesAndStaleLocks(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'METRICS|PENDING',
        ]));
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'METRICS|STALE',
        ]));
        $ids = $db->query('SELECT ID FROM fiscal_queue ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN);
        $db->prepare(
            "UPDATE fiscal_queue SET STATUS = 'PROCESSING', LOCKED_AT = '2000-01-01 00:00:00' WHERE ID = ?"
        )->execute([$ids[1]]);

        $metrics = (new FiscalQueueMetricsRepository())->snapshot($db, 900);

        Assert::same(1, $metrics['counts']['PENDING']);
        Assert::same(1, $metrics['counts']['PROCESSING']);
        Assert::same(1, $metrics['due']);
        Assert::same(1, $metrics['stale_locks']);
        Assert::notSame(null, $metrics['oldest_actionable_at']);
        // Fresh test state has no durable crash HOLD to block AEAT dispatch.
        Assert::same(false, $metrics['flow_control_hold']);
        Assert::same((int) $ids[0], $metrics['head']['queue_id']);
        Assert::same('PENDING', $metrics['head']['status']);
        Assert::same(0, $metrics['head']['attempts']);
        Assert::same(null, $metrics['head']['locked_at']);
        Assert::same(null, $metrics['head']['next_retry_at']);
    }
    /**
     * LOCKED_AT is persisted using MySQL NOW(), so its staleness must not
     * depend on the timezone of the PHP worker host.
     */
    public function testStaleLocksUseDatabaseClockAcrossPhpTimezone(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'METRICS|MYSQL-CLOCK-STALE',
        ]));
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'METRICS|MYSQL-CLOCK-FRESH',
        ]));
        $ids = $db->query('SELECT ID FROM fiscal_queue ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN);
        $db->prepare(
            "UPDATE fiscal_queue SET STATUS = 'PROCESSING', ATTEMPTS = 1,
                 LOCKED_AT = DATE_SUB(NOW(), INTERVAL ? SECOND) WHERE ID = ?"
        )->execute([3600, $ids[0]]);
        $db->prepare(
            "UPDATE fiscal_queue SET STATUS = 'PROCESSING', ATTEMPTS = 1,
                 LOCKED_AT = DATE_SUB(NOW(), INTERVAL ? SECOND) WHERE ID = ?"
        )->execute([60, $ids[1]]);

        // Keep ample distance from the 900-second boundary to avoid CI clock
        // jitter; this regression targets PHP-versus-MySQL timezone drift.
        $previousTimezone = date_default_timezone_get();
        try {
            date_default_timezone_set('Pacific/Honolulu');
            $metrics = (new FiscalQueueMetricsRepository())->snapshot($db, 900);
            Assert::same(1, $metrics['stale_locks']);
        } finally {
            date_default_timezone_set($previousTimezone);
        }
    }

}
