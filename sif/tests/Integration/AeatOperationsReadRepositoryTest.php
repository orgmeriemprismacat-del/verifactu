<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Repository\{AeatOperationsReadRepository, IncidentRepository};
use Prisma\Sif\Tests\Support\{Assert, Fixtures, TestDatabase};

final class AeatOperationsReadRepositoryTest
{
    public function testReturnsSummaryQueueListAndDetailWithoutProtectedXml(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|OPS|READ',
        ]));
        $repository = new AeatOperationsReadRepository();

        $summary = $repository->summary($db);
        Assert::same(1, $summary['queue']['counts']['PENDING']);
        Assert::same(0, $summary['queue']['counts']['REVIEW']);

        $list = $repository->listQueue($db, 'PENDING', 20);
        Assert::same(1, count($list));
        Assert::same('PENDING', $list[0]['STATUS']);
        Assert::same('string', get_debug_type($list[0]['ID']));
        Assert::same(null, $list[0]['LAST_ERROR']);

        $detail = $repository->detail($db, (int) $list[0]['ID']);
        Assert::same($list[0]['UUID_FACTURA'], $detail['queue']['UUID_FACTURA']);
        Assert::same('string', get_debug_type($detail['queue']['ID']));
        Assert::same([], $detail['attempts']);
        Assert::same([], $detail['incidents']);
        if (array_key_exists('XML_PAYLOAD', $detail['record'] ?? [])) {
            Assert::fail('AEAT operations projection must not expose protected XML payloads.');
        }
        if (array_key_exists('PAYLOAD_JSON', $detail['queue'])) {
            Assert::fail('AEAT operations projection must not expose fiscal queue payloads.');
        }
    }


    public function testDetailExposesOnlyEvidenceReconciliationCapabilityNotDatabaseAnchor(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|OPS|EVIDENCE-CAPABILITY',
        ]));

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
              ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID,
              EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, STATUS, STARTED_AT, FINISHED_AT)
             VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, 200,
                     'UNCERTAIN', NOW(6), NOW(6))"
        )->execute([
            '55555555-eeee-4fff-8000-000000000009',
            $recordId,
            (int) $queue['ID'],
            str_repeat('b', 64),
            '20261004T010000Z-0123456789abcdef01234567',
            str_repeat('c', 64),
        ]);

        $detail = (new AeatOperationsReadRepository())->detail($db, (int) $queue['ID']);
        Assert::same(1, count($detail['attempts']));
        Assert::same(1, (int) $detail['attempts'][0]['EVIDENCE_RECONCILABLE']);
        if (array_key_exists('EVIDENCE_RESPONSE_SHA256', $detail['attempts'][0])
            || array_key_exists('EVIDENCE_HTTP_STATUS', $detail['attempts'][0])
        ) {
            Assert::fail('AEAT panel must not expose the private response anchor details.');
        }
    }

    public function testDetailExposesAeatTargetEnvironmentAndReleaseId(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|OPS|TARGET-ENV',
        ]));

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $releaseId = 'REL-20261008-OPSREAD';
        $db->prepare(
            "INSERT INTO aeat_submission_attempt
             (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
              ENVIRONMENT, ENDPOINT_CODE, RELEASE_ID, REQUEST_HASH, STATUS, STARTED_AT)
             VALUES (?, ?, ?, 1, 'production', 'AEAT_WORKER', ?, ?, 'STARTED', NOW(6))"
        )->execute([
            '55555555-eeee-4fff-8000-000000000010',
            $recordId,
            (int) $queue['ID'],
            $releaseId,
            str_repeat('d', 64),
        ]);

        $detail = (new AeatOperationsReadRepository())->detail($db, (int) $queue['ID']);
        Assert::same('production', $detail['attempts'][0]['ENVIRONMENT']);
        Assert::same($releaseId, $detail['attempts'][0]['RELEASE_ID']);
        if (array_key_exists('RELEASE_GATE_FILE', $detail['attempts'][0])) {
            Assert::fail('AEAT operations projection must never expose private release gate paths.');
        }
    }

    public function testWorkerSourceHoldsAndIntegrityConflictsAreVisibleWithoutUnrelatedIncidents(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'UC077|ALL-WORKER-INCIDENTS|READ',
        ]));
        $queueId = (int) $db->query('SELECT ID FROM fiscal_queue')->fetchColumn();
        $incidents = new \Prisma\Sif\Repository\IncidentRepository();
        $expected = ['AEAT_DEAD_LETTER', 'FISCAL_PAYLOAD_CONFLICT', 'UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED'];
        foreach (array_merge($expected, ['UNRELATED_COMMERCIAL_INCIDENT']) as $type) {
            $worker = $type !== 'UNRELATED_COMMERCIAL_INCIDENT';
            $incidents->openDetailedWithJournal($db, [
                'uuid_factura' => $invoice['uuid_factura'],
                'resource_type' => $worker ? 'FISCAL_QUEUE' : 'INVOICE',
                'resource_id' => $worker ? (string) $queueId : $invoice['uuid_factura'],
                'source_type' => $worker ? 'AEAT_WORKER' : 'INTRANET',
                'source_id' => $worker ? (string) $queueId : 'synthetic-commercial-source',
                'type' => $type, 'message' => 'Synthetic projection test',
                'severity' => 'HIGH', 'correlation_id' => 'UC077-READ',
                'idempotency_key' => 'UC077|READ|' . $type, 'reason_code' => $type,
            ]);
        }
        $repository = new AeatOperationsReadRepository();
        Assert::same(3, $repository->summary($db)['open_incidents']);
        $types = array_column($repository->detail($db, $queueId)['incidents'], 'TIPUS_INCIDENCIA');
        sort($types); sort($expected);
        Assert::same($expected, $types);
        Assert::same(0, (int) $db->query('SELECT ATTEMPTS FROM fiscal_queue')->fetchColumn());
    }

    public function testRejectsUnknownStatusAndMissingQueueItem(): void
    {
        $db = TestDatabase::fresh();
        $repository = new AeatOperationsReadRepository();

        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $repository->listQueue($db, 'UNKNOWN', 20),
            422
        );
        Assert::throws(
            \Prisma\Sif\Exception\SifException::class,
            fn () => $repository->detail($db, 999999),
            404
        );
    }

    public function testFiscalPayloadIntegrityConflictIsVisibleAlongsideAeatDeadLetter(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|OPS|UC077-INTEGRITY',
        ]));
        $queue = $db->query('SELECT ID, UUID_FACTURA FROM fiscal_queue LIMIT 1')
            ->fetch(\PDO::FETCH_ASSOC);
        $queueId = (int) $queue['ID'];
        $uuidFactura = (string) $queue['UUID_FACTURA'];

        // The worker emits this type on a frozen-payload/hash-chain mismatch.
        (new IncidentRepository())->openDetailedWithJournal($db, [
            'uuid_factura' => $uuidFactura,
            'resource_type' => 'FISCAL_QUEUE',
            'resource_id' => (string) $queueId,
            'source_type' => 'AEAT_WORKER',
            'source_id' => (string) $queueId,
            'type' => 'FISCAL_PAYLOAD_CONFLICT',
            'message' => 'Queue ID ' . $queueId . ': immutable payload mismatch',
            'severity' => 'CRITICAL',
            'correlation_id' => 'FISCAL_QUEUE:' . $queueId,
            'idempotency_key' => 'FISCAL_PAYLOAD_CONFLICT|QUEUE:' . $queueId,
            'reason_code' => 'IMMUTABLE_PAYLOAD_MISMATCH',
        ], ['actor_id' => 'sif-aeat-worker', 'actor_role' => 'SYSTEM']);
        (new IncidentRepository())->open(
            $db,
            $uuidFactura,
            'AEAT_DEAD_LETTER',
            'Queue ID ' . $queueId . ': retries exhausted'
        );

        $repository = new AeatOperationsReadRepository();
        Assert::same(2, $repository->summary($db)['open_incidents']);

        $detail = $repository->detail($db, $queueId);
        $types = array_column($detail['incidents'], 'TIPUS_INCIDENCIA');
        sort($types);
        Assert::same(['AEAT_DEAD_LETTER', 'FISCAL_PAYLOAD_CONFLICT'], $types);
        Assert::same($uuidFactura, $detail['queue']['UUID_FACTURA']);
        Assert::same([], $detail['attempts']);
    }


    public function testWorkerUc005BlockingReviewIncidentsRemainVisibleAndUnrelatedTypesDoNot(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|OPS|UC005-BLOCKS-READ',
        ]));
        $queue = $db->query('SELECT ID, UUID_FACTURA FROM fiscal_queue LIMIT 1')
            ->fetch(\PDO::FETCH_ASSOC);
        $queueId = (int) $queue['ID'];
        $invoiceUuid = (string) $queue['UUID_FACTURA'];
        $types = [
            'UC005_RECTIFICATION_SOURCE_AEAT_NOT_ACCEPTED',
            'UC005_SOURCE_PREFLIGHT_TECHNICAL_FAILURE',
        ];

        foreach ($types as $type) {
            (new IncidentRepository())->openDetailedWithJournal($db, [
                'uuid_factura' => $invoiceUuid,
                'resource_type' => 'FISCAL_QUEUE',
                'resource_id' => (string) $queueId,
                'source_type' => 'AEAT_WORKER',
                'source_id' => (string) $queueId,
                'type' => $type,
                'message' => 'Queue ID ' . $queueId . ': synthetic pre-send hold',
                'severity' => 'HIGH',
                'correlation_id' => 'FISCAL_QUEUE:' . $queueId,
                'idempotency_key' => $type . '|QUEUE:' . $queueId,
                'reason_code' => $type,
            ], ['actor_id' => 'sif-aeat-worker', 'actor_role' => 'SYSTEM']);
        }

        // Avoid widening the authorized AEAT projection to every UC005 incident.
        (new IncidentRepository())->open(
            $db, $invoiceUuid, 'UC005_UNRELATED',
            'Synthetic non-AEAT issue that must not enter the AEAT read model'
        );

        $reader = new AeatOperationsReadRepository();
        Assert::same(2, $reader->summary($db)['open_incidents']);
        $detail = $reader->detail($db, $queueId);
        $actual = array_column($detail['incidents'], 'TIPUS_INCIDENCIA');
        sort($actual);
        sort($types);
        Assert::same($types, $actual);
        Assert::same([], $detail['attempts']);
        Assert::same($invoiceUuid, $detail['queue']['UUID_FACTURA']);
    }

}
