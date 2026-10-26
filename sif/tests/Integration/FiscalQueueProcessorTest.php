<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Repository\AeatSubmissionAttemptRepository;
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Service\FiscalQueueProcessor;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\Fixtures;
use Prisma\Sif\Tests\Support\TestDatabase;

final class FiscalQueueProcessorTest
{
    public function testRetryDeadlineUsesDatabaseClockAcrossPhpTimezone(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload(['idempotency_key' => 'UC077|RETRY|DB-CLOCK']));
        $db->exec("SET time_zone = '+00:00'");
        $previous = date_default_timezone_get();
        try {
            date_default_timezone_set('Pacific/Honolulu');
            $transport = new class implements AeatTransport {
                public function send(array $payload): array
                {
                    throw new \Prisma\Sif\Exception\AeatNotSentException('Synthetic pre-send failure');
                }
            };
            $result = $this->processor($db, $transport)->processNext();
            Assert::same('RETRY', $result['queue_status']);
            Assert::same($result['next_retry_at'], $db->query('SELECT NEXT_RETRY_AT FROM fiscal_queue')->fetchColumn());
            $remaining = (int) $db->query('SELECT TIMESTAMPDIFF(SECOND, NOW(), NEXT_RETRY_AT) FROM fiscal_queue')->fetchColumn();
            Assert::same(true, $remaining >= 55 && $remaining <= 60);
            Assert::same(false, $this->processor($db, $transport)->processNext()['processed']);
        } finally {
            date_default_timezone_set($previous);
        }
    }

    public function testSecondRejectedOriginalBlocksBeforeHttpAndAttempt(): void
    {
        $this->assertSecondOriginalBlocks('REJECTED');
    }

    public function testSecondAlteredOriginalBlocksBeforeHttpAndAttempt(): void
    {
        $this->assertSecondOriginalBlocks('ALTERED');
    }

    private function assertSecondOriginalBlocks(string $mutation): void
    {
        $db = TestDatabase::fresh();
        $service = IssueInvoiceTest::serviceFor($db);
        $sources = [];
        for ($i = 0; $i < 2; ++$i) {
            $sources[] = $service->issueInvoice(Fixtures::invoicePayload([
                'idempotency_key' => 'MULTI|SOURCE|' . $i,
            ]))['uuid_factura'];
        }
        sort($sources); // The altered original must be the SECOND one read by the guard.
        $db->exec("UPDATE factura SET ESTAT_AEAT = 'ACCEPTED'");
        $db->exec("UPDATE factura_registres SET ESTAT_AEAT = 'ACCEPTED'");
        $db->exec("UPDATE fiscal_queue SET STATUS = 'SENT'");
        $rectification = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'MULTI|RECTIFICATION',
        ]));
        $db->beginTransaction();
        try {
            foreach ($sources as $uuid) {
                $db->prepare("INSERT INTO factura_rectificacio
                    (UUID_FACTURA_RECTIFICATIVA, UUID_FACTURA_RECTIFICADA, MOTIU, MODE_RECTIFICACIO)
                    VALUES (?, ?, 'TEST', 'DIFERENCIES')")
                    ->execute([$rectification['uuid_factura'], $uuid]);
            }
            $classification = (new \Prisma\Sif\Service\RectificationConfirmationSourceEvidence())
                ->capture($db, $rectification['uuid_factura']);
            (new \Prisma\Sif\Repository\SifAuditEventRepository(new \Prisma\Sif\Domain\UuidGenerator()))
                ->append($db, [
                    'request_id' => 'multi-original-confirm',
                    'correlation_id' => 'multi-original-confirm',
                    'action' => 'RECTIFICATION_CONFIRM', 'result' => 'SUCCEEDED',
                    'resource_type' => 'FACTURA', 'resource_id' => $rectification['uuid_factura'],
                    'source_environment' => 'TEST', 'source_channel' => 'INTERNAL_API',
                    'actor_type' => 'INTERNAL_USER', 'actor_id' => 'operator-test',
                    'actor_role' => 'FACTURACIO', 'reason_code' => 'TEST',
                    'changeset' => ['classification' => $classification],
                ]);
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        if ($mutation === 'REJECTED') {
            $db->prepare("UPDATE factura SET ESTAT_AEAT = 'REJECTED' WHERE UUID_FACTURA = ?")
                ->execute([$sources[1]]);
            $db->prepare("UPDATE factura_registres SET ESTAT_AEAT = 'REJECTED' WHERE UUID_FACTURA = ?")
                ->execute([$sources[1]]);
        } else {
            $db->prepare('UPDATE factura SET BILLING_NOM_RAO = ? WHERE UUID_FACTURA = ?')
                ->execute(['Altered after confirmation', $sources[1]]);
        }
        $transport = new class implements AeatTransport {
            public int $calls = 0;
            public function send(array $fiscalPayload): array
            {
                ++$this->calls;
                throw new \RuntimeException('Blocked source reached HTTP');
            }
        };
        $result = $this->processor($db, $transport, true)->processNext();
        Assert::same('REVIEW', $result['queue_status']);
        Assert::same(0, $transport->calls);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM aeat_submission_attempt')->fetchColumn());
    }

    public function testPersistsAcceptedResponseAndRequestXml(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload());
        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array
            {
                return [
                    'status' => 'ACCEPTED',
                    'request_xml' => '<test-request fiscal-order="' . $fiscalPayload['fiscal_order'] . '"/>',
                    'response' => ['csv' => 'TEST-CSV-001', 'status' => 'Accepted'],
                ];
            }
        };

        $result = $this->processor($db, $transport)->processNext();

        Assert::same(true, $result['ok']);
        Assert::same(true, $result['processed']);
        Assert::same('ACCEPTED', $result['aeat_status']);
        Assert::same('SENT', (string) $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT ATTEMPTS FROM fiscal_queue')->fetchColumn());
        Assert::same('ACCEPTED', (string) $db->query('SELECT ESTAT_AEAT FROM factura')->fetchColumn());

        $record = $db->query('SELECT ESTAT_AEAT, XML_PAYLOAD, AEAT_RESPONSE_JSON FROM factura_registres')
            ->fetch(\PDO::FETCH_ASSOC);
        Assert::same('ACCEPTED', $record['ESTAT_AEAT']);
        Assert::stringContainsString('<test-request', $record['XML_PAYLOAD']);
        Assert::same('TEST-CSV-001', json_decode($record['AEAT_RESPONSE_JSON'], true)['csv']);

        $empty = $this->processor($db, $transport)->processNext();
        Assert::same(false, $empty['processed']);
    }

    public function testRemoteRejectedResponseIsPersistedAsTerminalOutcomeNotLocalFailure(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|REMOTE|REJECTED',
        ]));
        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array
            {
                return [
                    'status' => 'REJECTED',
                    'request_xml' => '<test-request/>',
                    'response' => [
                        'error_code' => 'AEAT_TEST_REJECT',
                        'error_message' => 'Synthetic remote rejection',
                    ],
                ];
            }
        };

        $result = $this->processor($db, $transport)->processNext();

        Assert::same(true, $result['ok']);
        Assert::same(true, $result['processed']);
        Assert::same('REJECTED', $result['aeat_status']);
        Assert::same('DEAD_LETTER', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same('REJECTED', $db->query('SELECT ESTAT_AEAT FROM factura')->fetchColumn());
        Assert::same('REJECTED', $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
        Assert::same('AEAT_TEST_REJECT', $db->query('SELECT AEAT_ERROR_CODE FROM fiscal_queue')->fetchColumn());
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu
                 WHERE TIPUS_INCIDENCIA IN ('AEAT_REJECTED')"
            )->fetchColumn()
        );
    }

    public function testRectificationIsHeldForReviewWhenOriginalWasRejected(): void
    {
        $db = TestDatabase::fresh();
        $service = IssueInvoiceTest::serviceFor($db);

        $original = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|RECTIFICATION-SOURCE|ORIGINAL',
        ]));
        $rectification = $service->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|RECTIFICATION-SOURCE|R',
        ]));

        $db->prepare(
            "INSERT INTO factura_rectificacio (
                UUID_FACTURA_RECTIFICATIVA,
                UUID_FACTURA_RECTIFICADA,
                MOTIU,
                MODE_RECTIFICACIO
             ) VALUES (?, ?, 'TEST', 'DIFERENCIES')"
        )->execute([
            $rectification['uuid_factura'],
            $original['uuid_factura'],
        ]);

        $transport = new class implements AeatTransport {
            public int $calls = 0;

            public function send(array $fiscalPayload): array
            {
                $this->calls++;

                return [
                    'status' => 'REJECTED',
                    'request_xml' => '<test-request/>',
                    'response' => [
                        'error_code' => 'ORIGINAL_REJECTED',
                        'error_message' => 'Synthetic rejection',
                    ],
                ];
            }
        };

        $processor = $this->processor($db, $transport);
        $first = $processor->processNext();
        Assert::same('REJECTED', $first['aeat_status']);
        Assert::same(1, $transport->calls);

        $second = $processor->processNext();

        Assert::same(true, $second['ok']);
        Assert::same(false, $second['processed']);
        Assert::same(1, $transport->calls);
        Assert::same(
            'PENDING',
            (string) $db->query(
                "SELECT STATUS FROM fiscal_queue
                 WHERE UUID_FACTURA = " . $db->quote($rectification['uuid_factura'])
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu
                 WHERE TIPUS_INCIDENCIA = 'UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED'"
            )->fetchColumn()
        );
    }

    public function testOrphanRectificativeNeverReachesAeatTransport(): void
    {
        $db = TestDatabase::fresh();
        $issued = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload([
                'idempotency_key' => 'AEAT|UC005|ORPHAN-R-WORKER',
            ])
        );

        // Simulate an incomplete/corrupted SIF rectification: an R1 invoice
        // without a required factura_rectificacio relationship.
        $stmt = $db->prepare(
            "UPDATE factura SET TIPUS_FACTURA = 'R1' WHERE UUID_FACTURA = ?"
        );
        $stmt->execute([$issued['uuid_factura']]);

        $transport = new class implements AeatTransport {
            public int $calls = 0;

            public function send(array $fiscalPayload): array
            {
                ++$this->calls;
                throw new \RuntimeException('Orphan R must never reach AEAT transport');
            }
        };

        $result = $this->processor($db, $transport, true)->processNext();
        Assert::same(false, $result['ok']);
        Assert::same(true, $result['processed']);
        Assert::same('REVIEW', $result['queue_status']);
        Assert::same(0, $transport->calls);

        // This processor instance has the real AEAT attempt repository.
        // No transport attempt may be persisted for an orphan R1 held in REVIEW.
        Assert::same(
            0,
            (int) $db->query(
                'SELECT COUNT(*) FROM aeat_submission_attempt WHERE FISCAL_QUEUE_ID IN '
                . '(SELECT ID FROM fiscal_queue WHERE UUID_FACTURA = '
                . $db->quote($issued['uuid_factura']) . ')'
            )->fetchColumn()
        );

        Assert::same(
            'REVIEW',
            (string) $db->query(
                'SELECT STATUS FROM fiscal_queue WHERE UUID_FACTURA = '
                . $db->quote($issued['uuid_factura'])
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu
                 WHERE TIPUS_INCIDENCIA = 'UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED'"
            )->fetchColumn()
        );
    }

    public function testRetriesAndMovesPermanentTransportFailureToDeadLetter(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'TRANSPORT|FAILURE',
        ]));
        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array
            {
                throw new \Prisma\Sif\Exception\AeatNotSentException('AEAT test transport unavailable');
            }
        };
        $processor = $this->processor($db, $transport);

        $first = $processor->processNext();
        $this->makeRetryDue($db);
        $second = $processor->processNext();
        $this->makeRetryDue($db);
        $third = $processor->processNext();

        Assert::same('RETRY', $first['queue_status']);
        Assert::same('RETRY', $second['queue_status']);
        Assert::same('DEAD_LETTER', $third['queue_status']);
        Assert::notSame($first['next_retry_at'], $second['next_retry_at']);
        Assert::same(null, $third['next_retry_at']);
        Assert::same(3, $third['attempts']);
        Assert::same('DEAD_LETTER', (string) $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same('ERROR', (string) $db->query('SELECT ESTAT_AEAT FROM factura')->fetchColumn());
        Assert::same('ERROR', (string) $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_DEAD_LETTER'")->fetchColumn());
        Assert::same($third['incident_id'], (int) $db->query("SELECT ID FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_DEAD_LETTER'")->fetchColumn());
        Assert::stringContainsString(
            'AEAT test transport unavailable',
            (string) $db->query('SELECT LAST_ERROR FROM fiscal_queue')->fetchColumn()
        );
    }

    public function testProcessesBoundedBatchAndPersistsAcceptedWithErrors(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATCH|ONE',
        ]));
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATCH|TWO',
        ]));
        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array
            {
                return [
                    'status' => 'ACCEPTED_WITH_ERRORS',
                    'response' => ['warning' => 'TEST_WARNING'],
                ];
            }
        };
        $processor = $this->processor($db, $transport);

        $firstBatch = $processor->processBatch(1);
        $secondBatch = $processor->processBatch(100);

        Assert::same(1, $firstBatch['processed']);
        Assert::same(1, $secondBatch['processed']);
        Assert::same(2, (int) $db->query("SELECT COUNT(*) FROM fiscal_queue WHERE STATUS = 'SENT'")->fetchColumn());
        Assert::same(
            2,
            (int) $db->query("SELECT COUNT(*) FROM factura_registres WHERE ESTAT_AEAT = 'ACCEPTED_WITH_ERRORS'")
                ->fetchColumn()
        );
    }

    public function testRecoversOnlyExpiredProcessingLocks(): void
    {
        $db = TestDatabase::fresh();
        // Fixed DATETIME fixture and injected instants share an explicit clock.
        $db->exec("SET time_zone = '+00:00'");
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'STALE|LOCK',
        ]));
        $db->exec("UPDATE fiscal_queue SET STATUS = 'PROCESSING', LOCKED_AT = '2026-09-16 10:00:00'");
        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array
            {
                return ['status' => 'ACCEPTED', 'response' => []];
            }
        };
        $processor = $this->processor($db, $transport);

        $notRecovered = $processor->recoverStaleLocks(
            3600,
            new \DateTimeImmutable('2026-09-16T10:30:00Z')
        );
        $recovered = $processor->recoverStaleLocks(
            3600,
            new \DateTimeImmutable('2026-09-16T12:00:01Z')
        );

        Assert::same(0, $notRecovered);
        Assert::same(1, $recovered);
        Assert::same('REVIEW', (string) $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same(null, $db->query('SELECT LOCKED_AT FROM fiscal_queue')->fetchColumn());
        Assert::same(null, $db->query('SELECT NEXT_RETRY_AT FROM fiscal_queue')->fetchColumn());
        Assert::stringContainsString(
            'delivery outcome requires review before resend',
            (string) $db->query('SELECT LAST_ERROR FROM fiscal_queue')->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_STALE_PROCESSING'")
                ->fetchColumn()
        );
    }

    public function testBatchStopsAfterFirstTransportFailure(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'BATCH|FAIL|ONCE',
        ]));
        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array
            {
                throw new \Prisma\Sif\Exception\AeatNotSentException('Temporary AEAT failure');
            }
        };

        $result = $this->processor($db, $transport)->processBatch(100);

        Assert::same(false, $result['ok']);
        Assert::same(1, $result['processed']);
        Assert::same(1, (int) $db->query('SELECT ATTEMPTS FROM fiscal_queue')->fetchColumn());
        Assert::same('RETRY', (string) $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same($result['results'][0]['next_retry_at'], (string) $db->query('SELECT NEXT_RETRY_AT FROM fiscal_queue')->fetchColumn());
        Assert::same(false, $this->processor($db, $transport)->processNext()['processed']);
    }


    public function testRepeatedDeadLetterForSameQueueReusesSingleIncident(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|DEADLETTER|DEDUP',
        ]));
        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array
            {
                throw new \Prisma\Sif\Exception\AeatNotSentException('Synthetic AEAT outage');
            }
        };
        $processor = $this->processor($db, $transport);

        $processor->processNext();
        $this->makeRetryDue($db);
        $processor->processNext();
        $this->makeRetryDue($db);
        $first = $processor->processNext();

        Assert::same('DEAD_LETTER', $first['queue_status']);
        $firstIncidentId = $first['incident_id'];

        $db->exec(
            "UPDATE fiscal_queue
             SET STATUS = 'RETRY', ATTEMPTS = 2, NEXT_RETRY_AT = '2000-01-01 00:00:00',
                 LOCKED_AT = NULL, CLAIM_TOKEN = NULL"
        );

        $second = $processor->processNext();

        Assert::same('DEAD_LETTER', $second['queue_status']);
        Assert::same($firstIncidentId, $second['incident_id']);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu
                 WHERE TIPUS_INCIDENCIA = 'AEAT_DEAD_LETTER'"
            )->fetchColumn()
        );
    }

    public function testObsoleteClaimCannotCompleteFiscalQueueItem(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'CLAIM|FENCING',
        ]));
        $repo = new FiscalQueueRepository();
        $runner = new TransactionRunner($db);
        $item = $runner->run(fn (\PDO $tx): ?array => $repo->claimNext($tx, 3));
        Assert::notSame(null, $item);

        $replacementToken = '11111111-2222-4333-8444-555555555555';
        $stmt = $db->prepare('UPDATE fiscal_queue SET CLAIM_TOKEN = ? WHERE ID = ?');
        $stmt->execute([$replacementToken, $item['ID']]);

        Assert::throws(\RuntimeException::class, function () use ($runner, $repo, $item): void {
            $runner->run(function (\PDO $tx) use ($repo, $item): void {
                $repo->complete($tx, $item, 'ACCEPTED', [], null);
            });
        });
        Assert::same('PROCESSING', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same($replacementToken, $db->query('SELECT CLAIM_TOKEN FROM fiscal_queue')->fetchColumn());
    }

    /** MySQL integration regression; execute only on an authorized ephemeral test DB. */
    public function testStaleRecoveryUsesDatabaseClockAcrossPhpAndSessionTimezones(): void
    {
        $db = TestDatabase::fresh();
        foreach (['OLD', 'RECENT'] as $suffix) {
            IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
                'idempotency_key' => 'RECOVERY|DB-CLOCK|' . $suffix,
            ]));
        }
        $ids = $db->query('SELECT ID FROM fiscal_queue ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN);
        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array
            {
                throw new \LogicException('Recovery must not send SOAP');
            }
        };
        $previousTimezone = date_default_timezone_get();
        try {
            foreach (['+00:00', '+05:30'] as $sessionTimezone) {
                $db->exec("SET time_zone = '" . $sessionTimezone . "'");
                $db->prepare("UPDATE fiscal_queue SET STATUS = 'PROCESSING',
                    LOCKED_AT = DATE_SUB(NOW(), INTERVAL ? SECOND) WHERE ID = ?")
                    ->execute([3600, $ids[0]]);
                $db->prepare("UPDATE fiscal_queue SET STATUS = 'PROCESSING',
                    LOCKED_AT = DATE_SUB(NOW(), INTERVAL ? SECOND) WHERE ID = ?")
                    ->execute([60, $ids[1]]);
                date_default_timezone_set('Pacific/Honolulu');
                Assert::same(1, $this->processor($db, $transport)->recoverStaleLocks(900));
                Assert::same(['REVIEW', 'PROCESSING'], $db->query(
                    'SELECT STATUS FROM fiscal_queue ORDER BY ID'
                )->fetchAll(\PDO::FETCH_COLUMN));
            }
        } finally {
            date_default_timezone_set($previousTimezone);
        }
    }

    /** Written only; execution remains deferred with the MySQL suite. */
    public function testRetryDeadlineUsesDatabaseSessionClock(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'RETRY|DB-CLOCK',
        ]));
        $db->exec("SET time_zone = '+05:30'");
        $transport = new class implements AeatTransport {
            public function send(array $fiscalPayload): array
            {
                throw new \Prisma\Sif\Exception\AeatNotSentException('Synthetic retryable failure before remote delivery');
            }
        };
        $previousTimezone = date_default_timezone_get();
        try {
            date_default_timezone_set('Pacific/Honolulu');
            $result = $this->processor($db, $transport)->processNext();
            Assert::same('RETRY', $result['queue_status']);
            $remaining = (int) $db->query(
                'SELECT TIMESTAMPDIFF(SECOND, NOW(), NEXT_RETRY_AT) FROM fiscal_queue LIMIT 1'
            )->fetchColumn();
            Assert::same(true, $remaining >= 50 && $remaining <= 60);
            Assert::same($result['next_retry_at'], $db->query(
                'SELECT NEXT_RETRY_AT FROM fiscal_queue LIMIT 1'
            )->fetchColumn());
        } finally {
            date_default_timezone_set($previousTimezone);
        }
    }

    private function processor(
        \PDO $db,
        AeatTransport $transport,
        bool $withAttemptLedger = false
    ): FiscalQueueProcessor {
        return new FiscalQueueProcessor(
            new TransactionRunner($db),
            new FiscalQueueRepository(),
            $transport,
            3,
            60,
            3600,
            $withAttemptLedger ? new AeatSubmissionAttemptRepository() : null
        );
    }

    private function makeRetryDue(\PDO $db): void
    {
        $db->exec("UPDATE fiscal_queue SET NEXT_RETRY_AT = '2000-01-01 00:00:00' WHERE STATUS = 'RETRY'");
    }
}
