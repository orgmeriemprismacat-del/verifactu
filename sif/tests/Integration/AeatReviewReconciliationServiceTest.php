<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Aeat\XmlCodec;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{FiscalQueueRepository, IncidentRepository};
use Prisma\Sif\Service\AeatReviewReconciliationService;
use Prisma\Sif\Tests\Support\{AeatFixtures, Assert, Fixtures, TestDatabase};

final class AeatReviewReconciliationServiceTest
{
    private function issue(\PDO $db, string $key): array
    {
        return IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => $key])
        );
    }

    public function testReconcilesPersistedRemoteResultWithoutSecondTransportCall(): void
    {
        $this->assertTerminalReconciliation('ACCEPTED');
    }

    public function testReconciledRejectionStaysDeadLetterWithItsNewIncidentOpen(): void
    {
        $this->assertTerminalReconciliation('REJECTED');
    }

    private function assertTerminalReconciliation(string $status): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->issue($db, 'AEAT|RECONCILE|OK');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $record = $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestHash = hash('sha256', (new XmlCodec())->request($payload['aeat']));
        $evidenceId = '20261008T120000Z-aaaaaaaaaaaaaaaaaaaaaaaa';
        $evidenceHash = str_repeat('e', 64);
        $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW', LAST_ERROR = 'remote result pending local commit'");
        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO, ENVIRONMENT,
              ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID, EVIDENCE_RESPONSE_SHA256,
              EVIDENCE_HTTP_STATUS, RESPONSE_CSV, RESPONSE_JSON, STATUS, STARTED_AT, FINISHED_AT)
             VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, 200, ?, ?, ?, NOW(6), NOW(6))"
        )->execute([
            '11111111-2222-4333-8444-555555555555',
            (int) $record,
            (int) $queue['ID'],
            $requestHash,
            $evidenceId,
            $evidenceHash,
            'CSV-RECONCILED',
            json_encode([
                'csv' => 'CSV-RECONCILED',
                'flow_wait_seconds' => 60,
                'evidence_id' => $evidenceId,
                'response_sha256' => $evidenceHash,
                'evidence_http_status' => 200,
            ]),
            $status,
        ]);
        (new IncidentRepository())->open(
            $db,
            $invoice['uuid_factura'],
            'AEAT_REMOTE_RESULT_PENDING_LOCAL_COMMIT',
            'Queue ID ' . $queue['ID'] . ': synthetic reconciliation test'
        );

        $result = (new AeatReviewReconciliationService(
            new TransactionRunner($db),
            new FiscalQueueRepository(),
            new IncidentRepository()
        ))->reconcile(
            (int) $queue['ID'],
            '11111111-2222-4333-8444-555555555555',
            'tester',
            'AEAT_RECONCILER'
        );

        Assert::same(true, $result['ok']);
        Assert::same(true, $result['reconciled_without_resend']);
        Assert::same($status === 'REJECTED' ? 'DEAD_LETTER' : 'SENT', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same($status, $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
        Assert::same($status, $db->query('SELECT ESTAT_AEAT FROM factura')->fetchColumn());
        Assert::same('CSV-RECONCILED', $db->query('SELECT AEAT_CSV FROM fiscal_queue')->fetchColumn());
        Assert::same(
            'RESOLVED',
            $db->query(
                "SELECT ESTAT FROM errors_verifactu
                 WHERE TIPUS_INCIDENCIA = 'AEAT_REMOTE_RESULT_PENDING_LOCAL_COMMIT'"
            )->fetchColumn()
        );
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_RECONCILED'"
            )->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM operational_event
                 WHERE OPERATION_TYPE = 'AEAT_RECONCILE'
                   AND REASON_CODE = 'AEAT_RECONCILED'
                   AND STATUS = 'COMPLETED'"
            )->fetchColumn()
        );
        Assert::same(
            'AEAT_RECONCILER',
            $db->query(
                "SELECT ACTOR_ROLE FROM operational_event
                 WHERE OPERATION_TYPE = 'AEAT_RECONCILE'
                 ORDER BY ID DESC LIMIT 1"
            )->fetchColumn()
        );
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM aeat_submission_attempt')->fetchColumn());
        if ($status === 'REJECTED') {
            Assert::same('OPEN', $db->query("SELECT ESTAT FROM errors_verifactu WHERE TIPUS_INCIDENCIA='AEAT_REJECTED'")->fetchColumn());
            Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'")->fetchColumn());
        }
    }

    public function testDoesNotReconcileUncertainAttempt(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|RECONCILE|UNCERTAIN');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $record = $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO, ENVIRONMENT,
              ENDPOINT_CODE, REQUEST_HASH, STATUS, STARTED_AT, FINISHED_AT)
             VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, 'UNCERTAIN', NOW(6), NOW(6))"
        )->execute([
            'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
            (int) $record,
            (int) $queue['ID'],
            str_repeat('b', 64),
        ]);

        Assert::throws(
            SifException::class,
            fn () => (new AeatReviewReconciliationService(
                new TransactionRunner($db),
                new FiscalQueueRepository(),
                new IncidentRepository()
            ))->reconcile(
                (int) $queue['ID'],
                'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee',
                'tester'
            ),
            409
        );

        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same('PENDING', $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
    }

    public function testRejectsTerminalAttemptWhoseRequestHashDoesNotMatchSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|RECONCILE|HASH-MISMATCH');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $record = $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
        $evidenceId = '20261008T120100Z-bbbbbbbbbbbbbbbbbbbbbbbb';
        $evidenceHash = str_repeat('d', 64);
        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO, ENVIRONMENT,
              ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID, EVIDENCE_RESPONSE_SHA256,
              EVIDENCE_HTTP_STATUS, RESPONSE_JSON, STATUS, STARTED_AT, FINISHED_AT)
             VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, 200, ?, 'ACCEPTED', NOW(6), NOW(6))"
        )->execute([
            'bbbbbbbb-cccc-4ddd-8eee-ffffffffffff',
            (int) $record,
            (int) $queue['ID'],
            str_repeat('f', 64),
            $evidenceId,
            $evidenceHash,
            json_encode([
                'csv' => 'WRONG-HASH',
                'evidence_id' => $evidenceId,
                'response_sha256' => $evidenceHash,
                'evidence_http_status' => 200,
            ]),
        ]);

        Assert::throws(
            SifException::class,
            fn () => (new AeatReviewReconciliationService(
                new TransactionRunner($db),
                new FiscalQueueRepository(),
                new IncidentRepository()
            ))->reconcile(
                (int) $queue['ID'],
                'bbbbbbbb-cccc-4ddd-8eee-ffffffffffff',
                'tester'
            ),
            409
        );

        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
    }


    public function testRejectsTerminalAttemptWithoutAnchoredEvidence(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|RECONCILE|NO-EVIDENCE-ANCHOR');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $record = $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestHash = hash('sha256', (new XmlCodec())->request($payload['aeat']));
        $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
        $attemptUuid = 'dddddddd-eeee-4fff-8000-222222222222';

        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO, ENVIRONMENT,
              ENDPOINT_CODE, REQUEST_HASH, RESPONSE_JSON, STATUS, STARTED_AT, FINISHED_AT)
             VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, 'ACCEPTED', NOW(6), NOW(6))"
        )->execute([
            $attemptUuid,
            (int) $record,
            (int) $queue['ID'],
            $requestHash,
            json_encode(['csv' => 'CSV-WITHOUT-ANCHOR']),
        ]);

        Assert::throws(
            SifException::class,
            fn () => (new AeatReviewReconciliationService(
                new TransactionRunner($db),
                new FiscalQueueRepository(),
                new IncidentRepository()
            ))->reconcile(
                (int) $queue['ID'],
                $attemptUuid,
                'tester',
                'AEAT_RECONCILER'
            ),
            409
        );

        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
    }

    public function testProductionTerminalReconciliationRequiresValidReleaseId(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|RECONCILE|PRODUCTION-RELEASE');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $record = $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestHash = hash('sha256', (new XmlCodec())->request($payload['aeat']));
        $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
        $attemptUuid = 'cccccccc-dddd-4eee-8fff-111111111111';
        $evidenceId = '20261008T120200Z-cccccccccccccccccccccccc';
        $evidenceHash = str_repeat('c', 64);

        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO, ENVIRONMENT,
              ENDPOINT_CODE, RELEASE_ID, REQUEST_HASH, EVIDENCE_ID, EVIDENCE_RESPONSE_SHA256,
              EVIDENCE_HTTP_STATUS, RESPONSE_JSON, STATUS, STARTED_AT, FINISHED_AT)
             VALUES (?, ?, ?, 1, 'production', 'AEAT_WORKER', NULL, ?, ?, ?, 200, ?, 'ACCEPTED', NOW(6), NOW(6))"
        )->execute([
            $attemptUuid,
            (int) $record,
            (int) $queue['ID'],
            $requestHash,
            $evidenceId,
            $evidenceHash,
            json_encode([
                'csv' => 'CSV-PRODUCTION-RECONCILE',
                'flow_wait_seconds' => 60,
                'evidence_id' => $evidenceId,
                'response_sha256' => $evidenceHash,
                'evidence_http_status' => 200,
            ]),
        ]);

        $service = new AeatReviewReconciliationService(
            new TransactionRunner($db),
            new FiscalQueueRepository(),
            new IncidentRepository()
        );

        Assert::throws(
            SifException::class,
            fn () => $service->reconcile(
                (int) $queue['ID'],
                $attemptUuid,
                'tester',
                'AEAT_RECONCILER'
            ),
            409
        );
        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());

        $db->prepare(
            'UPDATE aeat_submission_attempt SET RELEASE_ID = ? WHERE UUID_ATTEMPT = ?'
        )->execute(['REL-20261008-TERMINAL', $attemptUuid]);

        $result = $service->reconcile(
            (int) $queue['ID'],
            $attemptUuid,
            'tester',
            'AEAT_RECONCILER'
        );

        Assert::same(true, $result['ok']);
        Assert::same('SENT', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same(
            'REL-20261008-TERMINAL',
            $db->query(
                "SELECT JSON_UNQUOTE(JSON_EXTRACT(BEFORE_SNAPSHOT_JSON, '$.release_id'))
                 FROM operational_event
                 WHERE OPERATION_TYPE = 'AEAT_RECONCILE'
                 ORDER BY ID DESC LIMIT 1"
            )->fetchColumn()
        );
    }

    public function testRejectsContradictoryTerminalResponseBeforeFiscalStateUpdate(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|RECONCILE|LINE-STATE-MISMATCH');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestHash = hash('sha256', (new XmlCodec())->request($payload['aeat']));
        $attemptUuid = 'd34db33f-2222-4333-8444-555555555555';
        $evidenceId = '20261016T160000Z-abcdefabcdefabcdefabcdef';
        $evidenceHash = str_repeat('f', 64);

        $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
              ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID,
              EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS,
              RESPONSE_CODE, RESPONSE_CSV, RESPONSE_JSON, STATUS, STARTED_AT, FINISHED_AT)
             VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, 200,
                     'Incorrecto', 'CSV-REJECTED', ?, 'ACCEPTED', NOW(6), NOW(6))"
        )->execute([
            $attemptUuid,
            $recordId,
            (int) $queue['ID'],
            $requestHash,
            $evidenceId,
            $evidenceHash,
            json_encode([
                'estado_registro' => 'Incorrecto',
                'csv' => 'CSV-REJECTED',
                'evidence_id' => $evidenceId,
                'response_sha256' => $evidenceHash,
                'evidence_http_status' => 200,
            ], JSON_THROW_ON_ERROR),
        ]);

        Assert::throws(
            SifException::class,
            fn () => (new AeatReviewReconciliationService(
                new TransactionRunner($db),
                new FiscalQueueRepository(),
                new IncidentRepository()
            ))->reconcile(
                (int) $queue['ID'],
                $attemptUuid,
                'tester',
                'AEAT_RECONCILER'
            ),
            409
        );

        // Historic RESPONSE_JSON may omit estado_registro; RESPONSE_CODE and
        // RESPONSE_CSV must still contradict neither status nor saved JSON.
        $legacyResponse = json_encode([
            'csv' => 'CSV-REJECTED',
            'evidence_id' => $evidenceId,
            'response_sha256' => $evidenceHash,
            'evidence_http_status' => 200,
        ], JSON_THROW_ON_ERROR);
        $db->prepare('UPDATE aeat_submission_attempt SET RESPONSE_JSON = ? WHERE UUID_ATTEMPT = ?')
            ->execute([$legacyResponse, $attemptUuid]);
        Assert::throws(
            SifException::class,
            fn () => (new AeatReviewReconciliationService(
                new TransactionRunner($db), new FiscalQueueRepository(), new IncidentRepository()
            ))->reconcile((int) $queue['ID'], $attemptUuid, 'tester', 'AEAT_RECONCILER'),
            409
        );

        $db->prepare(
            "UPDATE aeat_submission_attempt
             SET RESPONSE_CODE = 'Correcto', RESPONSE_CSV = 'CSV-DIFFERENT'
             WHERE UUID_ATTEMPT = ?"
        )->execute([$attemptUuid]);
        Assert::throws(
            SifException::class,
            fn () => (new AeatReviewReconciliationService(
                new TransactionRunner($db), new FiscalQueueRepository(), new IncidentRepository()
            ))->reconcile((int) $queue['ID'], $attemptUuid, 'tester', 'AEAT_RECONCILER'),
            409
        );


        // The persisted remote line/status/CSV are internally consistent.
        // A forged/suppressed review flag must independently fail before any
        // SENT/fiscal-state/audit update.
        foreach ([
            ['REJECTED', 'Incorrecto', false, false],
            ['ACCEPTED', 'Correcto', true, false],
        ] as [$state, $lineState, $isDuplicate, $reviewFlag]) {
            $coherentButUnsafe = json_encode([
                'estado_registro' => $lineState,
                'csv' => 'CSV-REJECTED',
                'duplicate' => $isDuplicate,
                'requires_review' => $reviewFlag,
                'evidence_id' => $evidenceId,
                'response_sha256' => $evidenceHash,
                'evidence_http_status' => 200,
            ], JSON_THROW_ON_ERROR);
            $db->prepare(
                'UPDATE aeat_submission_attempt
                 SET STATUS = ?, RESPONSE_CODE = ?, RESPONSE_CSV = ?, RESPONSE_JSON = ?
                 WHERE UUID_ATTEMPT = ?'
            )->execute([$state, $lineState, 'CSV-REJECTED', $coherentButUnsafe, $attemptUuid]);
            Assert::throws(
                SifException::class,
                fn () => (new AeatReviewReconciliationService(
                    new TransactionRunner($db), new FiscalQueueRepository(), new IncidentRepository()
                ))->reconcile((int) $queue['ID'], $attemptUuid, 'tester', 'AEAT_RECONCILER'),
                409
            );
        }

        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same('PENDING', $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE = 'AEAT_RECONCILE'"
            )->fetchColumn()
        );
    }

    public function testRefusesTerminalAttemptBoundToAnotherValidFiscalRecord(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->issue($db, 'AEAT|RECONCILE|RECORD-LINK|TARGET');
        $other = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|RECONCILE|RECORD-LINK|OTHER',
            'lines' => [['source_id' => 991]],
            'relations' => [['source_id' => 991, 'idpag' => 991, 'ds_order' => '991991']],
        ]));

        $findQueue = $db->prepare('SELECT * FROM fiscal_queue WHERE UUID_FACTURA = ?');
        $findQueue->execute([$invoice['uuid_factura']]);
        $queue = $findQueue->fetch(\PDO::FETCH_ASSOC);
        $otherRecord = $db->prepare('SELECT ID FROM factura_registres WHERE UUID_FACTURA = ?');
        $otherRecord->execute([$other['uuid_factura']]);
        $otherRecordId = (int) $otherRecord->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestHash = hash('sha256', (new XmlCodec())->request($payload['aeat']));
        $attemptUuid = 'aabbccdd-2026-4000-8000-000000000009';
        $evidenceId = '20261017T090500Z-abcdefabcdefabcdefabcdef';
        $evidenceHash = str_repeat('c', 64);
        $db->prepare("UPDATE fiscal_queue SET STATUS = 'REVIEW' WHERE ID = ?")
            ->execute([(int) $queue['ID']]);

        // Both FK references exist, the remote status and request hash are
        // internally coherent, but they point to DIFFERENT fiscal records.
        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
              ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID,
              EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS,
              RESPONSE_CODE, RESPONSE_CSV, RESPONSE_JSON, STATUS, STARTED_AT, FINISHED_AT)
             VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, 200,
                     'Correcto', 'CSV-LINK', ?, 'ACCEPTED', NOW(6), NOW(6))"
        )->execute([
            $attemptUuid, $otherRecordId, (int) $queue['ID'], $requestHash,
            $evidenceId, $evidenceHash,
            json_encode([
                'estado_registro' => 'Correcto',
                'csv' => 'CSV-LINK',
                'evidence_id' => $evidenceId,
                'response_sha256' => $evidenceHash,
                'evidence_http_status' => 200,
            ], JSON_THROW_ON_ERROR),
        ]);

        Assert::throws(SifException::class, fn () => (new AeatReviewReconciliationService(
            new TransactionRunner($db), new FiscalQueueRepository(), new IncidentRepository()
        ))->reconcile((int) $queue['ID'], $attemptUuid, 'tester', 'AEAT_RECONCILER'), 409);

        $check = $db->prepare('SELECT STATUS FROM fiscal_queue WHERE ID = ?');
        $check->execute([(int) $queue['ID']]);
        Assert::same('REVIEW', $check->fetchColumn());

        $record = $db->prepare('SELECT ESTAT_AEAT FROM factura_registres WHERE UUID_FACTURA = ?');
        $record->execute([$invoice['uuid_factura']]);
        Assert::same('PENDING', $record->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE = 'AEAT_RECONCILE'"
        )->fetchColumn());
    }

    public function testRefusesTerminalReconciliationIfFrozenFiscalChainChanged(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->issue($db, 'AEAT|RECONCILE|FROZEN-CHAIN');
        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $record = $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestHash = hash('sha256', (new XmlCodec())->request($payload['aeat']));
        $attemptUuid = 'aabbccdd-2026-4000-8000-000000000011';
        $evidenceId = '20261017T090900Z-abcdefabcdefabcdefabcdef';
        $evidenceHash = str_repeat('b', 64);

        $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
        $db->exec("UPDATE factura_registres SET HASH_FACT = REPEAT('0', 64)");
        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
              ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID,
              EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, RESPONSE_CODE,
              RESPONSE_CSV, RESPONSE_JSON, STATUS, STARTED_AT, FINISHED_AT)
             VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, 200,
                     'Correcto', 'CSV-FROZEN', ?, 'ACCEPTED', NOW(6), NOW(6))"
        )->execute([
            $attemptUuid, (int) $record, (int) $queue['ID'], $requestHash,
            $evidenceId, $evidenceHash,
            json_encode([
                'estado_registro' => 'Correcto',
                'csv' => 'CSV-FROZEN',
                'evidence_id' => $evidenceId,
                'response_sha256' => $evidenceHash,
                'evidence_http_status' => 200,
            ], JSON_THROW_ON_ERROR),
        ]);

        // A correct attempt/queue/response tuple alone is insufficient:
        // REVIEW cannot become SENT if the frozen hash-chain has changed.
        Assert::throws(SifException::class, fn () => (new AeatReviewReconciliationService(
            new TransactionRunner($db), new FiscalQueueRepository(), new IncidentRepository()
        ))->reconcile((int) $queue['ID'], $attemptUuid, 'tester', 'AEAT_RECONCILER'), 409);
        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same('PENDING', $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE = 'AEAT_RECONCILE'"
        )->fetchColumn());
    }

    public function testSameAttemptNumberWithNewerDifferentRowCannotReconcileTerminal(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->issue($db, 'AEAT|RECONCILE|LATEST-TIE|TARGET');
        $other = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|RECONCILE|LATEST-TIE|OTHER',
            'lines' => [['source_id' => 1991]],
            'relations' => [['source_id' => 1991, 'idpag' => 1991, 'ds_order' => '19911991']],
        ]));

        $stmt = $db->prepare('SELECT * FROM fiscal_queue WHERE UUID_FACTURA = ?');
        $stmt->execute([$invoice['uuid_factura']]);
        $queue = $stmt->fetch(\PDO::FETCH_ASSOC);
        $recordStmt = $db->prepare('SELECT ID FROM factura_registres WHERE UUID_FACTURA = ?');
        $recordStmt->execute([$invoice['uuid_factura']]);
        $recordId = (int) $recordStmt->fetchColumn();
        $recordStmt->execute([$other['uuid_factura']]);
        $otherRecordId = (int) $recordStmt->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestHash = hash('sha256', (new XmlCodec())->request($payload['aeat']));
        $db->prepare("UPDATE fiscal_queue SET STATUS = 'REVIEW' WHERE ID = ?")
            ->execute([(int) $queue['ID']]);

        $originalAttemptUuid = 'aaaaaaaa-2026-4000-8000-000000000123';
        $laterAttemptUuid = 'bbbbbbbb-2026-4000-8000-000000000124';
        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
              ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, STATUS, STARTED_AT, FINISHED_AT)
             VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, NOW(6), NOW(6))"
        )->execute([$originalAttemptUuid, $recordId, (int) $queue['ID'], $requestHash, 'ACCEPTED']);
        // The ledger permits the same ATTEMPT_NO on a second fiscal register.
        // Both rows belong to the *same queue*; the second has the higher ID.
        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
              ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, STATUS, STARTED_AT, FINISHED_AT)
             VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, 'UNCERTAIN', NOW(6), NOW(6))"
        )->execute([$laterAttemptUuid, $otherRecordId, (int) $queue['ID'], $requestHash]);

        Assert::throws(SifException::class, fn () => (new AeatReviewReconciliationService(
            new TransactionRunner($db), new FiscalQueueRepository(), new IncidentRepository()
        ))->reconcile((int) $queue['ID'], $originalAttemptUuid, 'tester', 'AEAT_RECONCILER'), 409);

        $stmt = $db->prepare('SELECT STATUS FROM fiscal_queue WHERE ID = ?');
        $stmt->execute([(int) $queue['ID']]);
        Assert::same('REVIEW', $stmt->fetchColumn());
        $stmt = $db->prepare('SELECT ESTAT_AEAT FROM factura_registres WHERE ID = ?');
        $stmt->execute([$recordId]);
        Assert::same('PENDING', $stmt->fetchColumn());
        Assert::same(0, (int) $db->query(
            "SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE = 'AEAT_RECONCILE'"
        )->fetchColumn());
    }

    public function testRejectsMalformedAttemptUuidBeforeDatabaseReconciliation(): void
    {
        $db = TestDatabase::fresh();

        Assert::throws(
            SifException::class,
            fn () => (new AeatReviewReconciliationService(
                new TransactionRunner($db),
                new FiscalQueueRepository(),
                new IncidentRepository()
            ))->reconcile(
                1,
                '------------------------------------',
                'tester'
            ),
            422
        );
    }

}
