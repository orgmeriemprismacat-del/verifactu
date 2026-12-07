<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\AeatDeliveryUncertainException;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentActionRepository;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Service\FiscalQueueProcessor;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

/**
 * UC-008 regression on the AEAT worker incident journal.
 * Only run through the suite on an isolated, explicitly named sif_test* MySQL DB.
 */
final class FiscalQueueIncidentJournalTest
{
    public function testStaleRecoveryWritesOneOpenWithWorkerActor(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC008|AEAT|STALE|OPEN',
        ]));

        $db->exec(
            "UPDATE fiscal_queue
             SET STATUS = 'PROCESSING', LOCKED_AT = '2026-01-01 00:00:00'"
        );

        $recovered = $this->processor($db, false)->recoverStaleLocks(
            60,
            new \DateTimeImmutable('2026-01-02 00:00:00')
        );

        Assert::same(1, $recovered);
        Assert::same('REVIEW', (string) $db->query(
            'SELECT STATUS FROM fiscal_queue LIMIT 1'
        )->fetchColumn());
        $this->assertSingleOpen($db, 'AEAT_STALE_PROCESSING');
    }

    public function testRepeatedDeadLetterKeepsSingleOpenAndSameIncident(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC008|AEAT|DEAD|OPEN',
        ]));
        $worker = $this->processor($db, true);

        $first = $worker->processNext();
        Assert::same('DEAD_LETTER', $first['queue_status']);
        $this->assertSingleOpen($db, 'AEAT_DEAD_LETTER');

        $db->exec(
            "UPDATE fiscal_queue
             SET STATUS = 'RETRY', ATTEMPTS = 0,
                 NEXT_RETRY_AT = '2000-01-01 00:00:00',
                 LOCKED_AT = NULL, CLAIM_TOKEN = NULL"
        );

        $second = $worker->processNext();
        Assert::same('DEAD_LETTER', $second['queue_status']);
        Assert::same($first['incident_id'], $second['incident_id']);
        $this->assertSingleOpen($db, 'AEAT_DEAD_LETTER');
    }

    public function testInvalidPayloadWritesCriticalOpenWithAuditActor(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC008|AEAT|INTEGRITY|OPEN',
        ]));
        // Keep a valid JSON value for MySQL JSON NOT NULL, while making the
        // payload semantically invalid (missing fiscal_order).
        // Corruption is deliberately restricted to an isolated test DB.
        $db->exec("UPDATE fiscal_queue SET PAYLOAD_JSON = '{}'");

        $result = $this->processor($db, false)->processNext();
        Assert::same('DEAD_LETTER', $result['queue_status']);
        $this->assertSingleOpen($db, 'FISCAL_PAYLOAD_CONFLICT');
    }

    public function testUncertainAeatDeliveryWritesReviewOpenWithAuditActor(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC008|AEAT|UNCERTAIN|OPEN',
        ]));

        $result = $this->processor($db, false, true)->processNext();
        Assert::same('REVIEW', $result['queue_status']);
        Assert::same(true, $result['requires_review']);
        $this->assertSingleOpen($db, 'AEAT_DELIVERY_UNCERTAIN');
    }

    public function testJournalConflictRollsBackStaleQueueReviewAndIncident(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC008|AEAT|ROLLBACK|JOURNAL',
        ]));
        $queueId = (int) $db->query('SELECT ID FROM fiscal_queue LIMIT 1')->fetchColumn();

        // A deliberate idempotency-key conflict only within sif_test*:
        // appending OPEN must fail after incident INSERT; the worker must
        // rollback BOTH the newly inserted incident and REVIEW transition.
        $sentinel = (new IncidentRepository())->openDetailedWithJournal($db, [
            'type' => 'TEST_JOURNAL_SENTINEL',
            'message' => 'Test-only seed to reject a later journal insert',
            'idempotency_key' => 'UC008|AEAT|ROLLBACK|SENTINEL',
        ]);
        (new IncidentActionRepository())->append($db, [
            'incident_id' => $sentinel['incident_id'],
            'action_type' => 'TEST_CONFLICT',
            'new_status' => 'OPEN',
            'severity' => 'MEDIUM',
            'actor_id' => 'test-journal-guard',
            'actor_role' => 'SYSTEM',
            'reason_code' => 'TEST_JOURNAL_CONFLICT',
            'correlation_id' => 'UC008-ROLLBACK-JOURNAL',
            'idempotency_key' => 'INCIDENT|OPEN|' . hash(
                'sha256', 'AEAT_STALE_PROCESSING|QUEUE:' . $queueId
            ),
        ]);

        $db->exec(
            "UPDATE fiscal_queue
             SET STATUS = 'PROCESSING', LOCKED_AT = '2026-01-01 00:00:00'"
        );

        Assert::throws(
            SifException::class,
            fn () => $this->processor($db, false)->recoverStaleLocks(
                60, new \DateTimeImmutable('2026-01-02 00:00:00')
            ),
            409
        );

        Assert::same('PROCESSING', (string) $db->query(
            'SELECT STATUS FROM fiscal_queue LIMIT 1'
        )->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_STALE_PROCESSING'"
        )->fetchColumn());
        Assert::same(false, $db->inTransaction());
    }

    private function assertSingleOpen(\PDO $db, string $type): void
    {
        $query = $db->prepare(
            'SELECT e.ID, a.ACTION_TYPE, a.NEW_STATUS, a.ACTOR_ID, a.ACTOR_ROLE
             FROM errors_verifactu e
             JOIN sif_incident_action a ON a.INCIDENT_ID = e.ID
             WHERE e.TIPUS_INCIDENCIA = ?'
        );
        $query->execute([$type]);
        $rows = $query->fetchAll(\PDO::FETCH_ASSOC);

        Assert::same(1, count($rows));
        Assert::same('OPEN', $rows[0]['ACTION_TYPE']);
        Assert::same('OPEN', $rows[0]['NEW_STATUS']);
        Assert::same('sif-aeat-worker', $rows[0]['ACTOR_ID']);
        Assert::same('SYSTEM', $rows[0]['ACTOR_ROLE']);
    }

    private function processor(\PDO $db, bool $failTransport, bool $uncertain = false): FiscalQueueProcessor
    {
        $transport = new class($failTransport, $uncertain) implements AeatTransport {
            public function __construct(private bool $fail, private bool $uncertain)
            {
            }

            public function send(array $fiscalPayload): array
            {
                if ($this->uncertain) {
                    throw new AeatDeliveryUncertainException('Synthetic uncertain delivery');
                }
                if ($this->fail) {
                    throw new \Prisma\Sif\Exception\AeatNotSentException('Synthetic AEAT outage');
                }
                return ['status' => 'ACCEPTED', 'response' => []];
            }
        };

        return new FiscalQueueProcessor(
            new TransactionRunner($db),
            new FiscalQueueRepository(),
            $transport,
            1
        );
    }
}
