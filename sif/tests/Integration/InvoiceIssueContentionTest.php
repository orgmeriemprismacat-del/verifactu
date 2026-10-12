<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/** Real overlapping transactions on two isolated local MySQL connections. */
final class InvoiceIssueContentionTest
{
    public function testContendedEquivalentCommandReusesOneInvoiceAfterCommit(): void
    {
        $this->assertContendedRetry(false);
    }

    public function testContendedChangedCommandIsRejectedAfterCommit(): void
    {
        $this->assertContendedRetry(true);
    }

    private function assertContendedRetry(bool $changed): void
    {
        $firstDb = TestDatabase::fresh();
        $secondDb = TestDatabase::connect();
        $secondDb->exec('SET SESSION innodb_lock_wait_timeout = 1');
        $payload = Fixtures::invoicePayload([
            'idempotency_key' => 'UC001|CONTENDED|ISSUE',
            'source_channel' => 'INTRANET',
        ]);
        $contender = $payload;
        if ($changed) {
            $contender['billing']['name'] = 'Different synthetic recipient';
        }
        $secondIssuer = IssueInvoiceTest::serviceFor($secondDb);
        $blocked = false;
        $first = IssueInvoiceTest::serviceFor($firstDb)->issueInvoice(
            $payload,
            static function () use ($secondIssuer, $contender, &$blocked): void {
                // The graph, sequence, queue and PDF job are still uncommitted.
                try {
                    $secondIssuer->issueInvoice($contender);
                } catch (\PDOException $exception) {
                    if (!in_array((int) ($exception->errorInfo[1] ?? 0), [1205, 1213], true)) {
                        throw $exception;
                    }
                    $blocked = true;
                }
                Assert::same(true, $blocked);
            }
        );
        Assert::same(false, $secondDb->inTransaction());
        if ($changed) {
            Assert::throws(SifException::class,
                static fn () => $secondIssuer->issueInvoice($contender), 409);
        } else {
            $retry = $secondIssuer->issueInvoice($contender);
            Assert::same(true, $retry['idempotency_reused']);
            Assert::same($first['uuid_factura'], $retry['uuid_factura']);
            Assert::same($first['num_visible'], $retry['num_visible']);
        }
        foreach (['factura', 'factura_registres', 'fiscal_queue', 'document_job'] as $table) {
            Assert::same(1, (int) $secondDb->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn());
        }
        Assert::same(1, (int) $secondDb->query('SELECT LAST_NUM FROM fiscal_sequence LIMIT 1')->fetchColumn());
        Assert::same(1, (int) $secondDb->query('SELECT LAST_FISCAL_ORDER FROM fiscal_chain_state WHERE ID = 1')->fetchColumn());
    }
}
