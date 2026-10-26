<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Aeat\{EvidenceStore, SoapTransport, XmlCodec};
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\{
    AeatSubmissionAttemptRepository,
    FiscalQueueRepository,
    IncidentRepository
};
use Prisma\Sif\Service\AeatEvidenceReconciliationService;
use Prisma\Sif\Tests\Support\{AeatFixtures, Assert, Fixtures, TestDatabase};

final class AeatEvidenceReconciliationServiceTest
{
    private function issue(\PDO $db, string $key): array
    {
        return IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => $key])
        );
    }

    public function testReconcilesUncertainAttemptFromVerifiedPrivateEvidenceWithoutResend(): void
    {
        $this->assertEvidenceResult('Correcto', 'ACCEPTED');
    }

    public function testReconciledRejectedEvidenceRetainsDeadLetterAndOpenRejectionIncident(): void
    {
        $this->assertEvidenceResult('Incorrecto', 'REJECTED');
    }

    public function testReconciledAcceptedWithErrorsEvidenceKeepsWarningIncidentOpen(): void
    {
        $this->assertEvidenceResult('AceptadoConErrores', 'ACCEPTED_WITH_ERRORS');
    }

    private function assertEvidenceResult(string $responseState, string $remoteStatus): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->issue($db, 'AEAT|EVIDENCE|RECONCILE|OK');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], $responseState);

        $attemptUuid = 'cccccccc-dddd-4eee-8fff-000000000001';
        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml,
            $responseXml,
            $attemptUuid,
            (string) $queue['UUID_FACTURA'],
            (int) $payload['fiscal_order']
        );
        try {
            $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW', LAST_ERROR = 'uncertain delivery'");
            $db->exec("INSERT INTO aeat_worker_state (ID, NEXT_SEND_AT) VALUES (1,'9999-12-31 23:59:59') ON DUPLICATE KEY UPDATE NEXT_SEND_AT=VALUES(NEXT_SEND_AT)");
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID, EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, STATUS,
                  ERROR_DETAIL, STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, ?, 'UNCERTAIN',
                         'synthetic uncertain evidence', NOW(6), NOW(6))"
            )->execute([
                $attemptUuid,
                $recordId,
                (int) $queue['ID'],
                hash('sha256', $requestXml),
                $evidenceId,
                hash('sha256', $responseXml),
                200,
            ]);

            (new IncidentRepository())->openDetailed($db, [
                'uuid_factura' => $invoice['uuid_factura'],
                'resource_type' => 'FISCAL_QUEUE',
                'resource_id' => (string) $queue['ID'],
                'source_type' => 'AEAT_WORKER',
                'source_id' => (string) $queue['ID'],
                'type' => 'AEAT_DELIVERY_UNCERTAIN',
                'message' => 'Queue ID ' . $queue['ID'] . ': synthetic uncertain evidence',
                'severity' => 'HIGH',
                'correlation_id' => 'FISCAL_QUEUE:' . $queue['ID'],
                'idempotency_key' => 'AEAT_DELIVERY_UNCERTAIN|QUEUE:' . $queue['ID'],
                'reason_code' => 'AEAT_DELIVERY_UNCERTAIN',
            ]);

            $result = (new AeatEvidenceReconciliationService(
                new TransactionRunner($db),
                new FiscalQueueRepository(),
                new IncidentRepository(),
                new AeatSubmissionAttemptRepository(),
                $dir
            ))->reconcile(
                (int) $queue['ID'],
                $attemptUuid,
                'tester',
                'AEAT_RECONCILER'
            );

            Assert::same(true, $result['ok']);
            Assert::same(true, $result['reconciled_from_verified_evidence']);
            Assert::same(true, $result['reconciled_without_resend']);
            Assert::same($remoteStatus, $result['aeat_status']);
            Assert::same('9999-12-31 23:59:59', $db->query('SELECT NEXT_SEND_AT FROM aeat_worker_state WHERE ID=1')->fetchColumn());
            $queueStatus = $remoteStatus === 'REJECTED' ? 'DEAD_LETTER' : 'SENT';
            Assert::same($queueStatus, $result['queue_status']);
            Assert::same($queueStatus, $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same($remoteStatus, $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
            Assert::same($remoteStatus, $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
            Assert::same($evidenceId, $db->query('SELECT EVIDENCE_ID FROM aeat_submission_attempt')->fetchColumn());
            Assert::same(
                'RESOLVED',
                $db->query(
                    "SELECT ESTAT FROM errors_verifactu
                     WHERE TIPUS_INCIDENCIA = 'AEAT_DELIVERY_UNCERTAIN'"
                )->fetchColumn()
            );
            Assert::same(
                1,
                (int) $db->query(
                    "SELECT COUNT(*) FROM operational_event
                     WHERE OPERATION_TYPE = 'AEAT_RECONCILE'
                       AND REASON_CODE = 'AEAT_EVIDENCE_RECONCILED'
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
            $stored = json_decode(
                (string) $db->query('SELECT RESPONSE_JSON FROM aeat_submission_attempt')->fetchColumn(),
                true
            );
            Assert::same($evidenceId, $stored['evidence_id'] ?? null);
            $snapshot = json_decode((string) $db->query(
                "SELECT AFTER_SNAPSHOT_JSON FROM operational_event WHERE OPERATION_TYPE='AEAT_RECONCILE'"
            )->fetchColumn(), true);
            Assert::same($queueStatus, $snapshot['queue_status']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM aeat_submission_attempt')->fetchColumn());
            if ($remoteStatus !== 'ACCEPTED') {
                $type = $remoteStatus === 'REJECTED' ? 'AEAT_REJECTED' : 'AEAT_ACCEPTED_WITH_ERRORS';
                $incident = $db->prepare('SELECT ESTAT FROM errors_verifactu WHERE TIPUS_INCIDENCIA=?');
                $incident->execute([$type]);
                Assert::same('OPEN', $incident->fetchColumn());
                Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE='AEAT_OPERATIONAL_ALERT'")->fetchColumn());
            }

            Assert::matchesRegularExpression(
                '/^[a-f0-9]{64}$/',
                (string) ($stored['evidence_response_sha256'] ?? '')
            );
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }

    public function testRejectsEvidenceWhoseRequestDoesNotMatchImmutableQueueSnapshot(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|EVIDENCE|RECONCILE|MISMATCH');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');

        $attemptUuid = 'dddddddd-eeee-4fff-8000-000000000002';
        [$dir, $evidenceId] = $this->createEvidence(
            '<different-request/>',
            $responseXml,
            $attemptUuid,
            (string) $queue['UUID_FACTURA'],
            (int) $payload['fiscal_order']
        );
        try {
            $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID, EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, STATUS,
                  STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, ?, 'UNCERTAIN',
                         NOW(6), NOW(6))"
            )->execute([
                $attemptUuid,
                $recordId,
                (int) $queue['ID'],
                hash('sha256', $requestXml),
                $evidenceId,
                hash('sha256', $responseXml),
                200,
            ]);

            Assert::throws(
                SifException::class,
                fn () => (new AeatEvidenceReconciliationService(
                    new TransactionRunner($db),
                    new FiscalQueueRepository(),
                    new IncidentRepository(),
                    new AeatSubmissionAttemptRepository(),
                    $dir
                ))->reconcile(
                    (int) $queue['ID'],
                    $attemptUuid,
                    'tester'
                ),
                409
            );

            Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same('UNCERTAIN', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
            Assert::same('PENDING', $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }


    public function testRejectsEvidenceWhoseTransportEnvironmentDoesNotMatchAttemptLedger(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|EVIDENCE|ENVIRONMENT|MISMATCH');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');

        $attemptUuid = 'abababab-cdcd-4efe-8a8a-000000000009';
        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml,
            $responseXml,
            $attemptUuid,
            (string) $queue['UUID_FACTURA'],
            (int) $payload['fiscal_order']
        );

        try {
            $metadataPath = $dir . '/' . $evidenceId . '/request.json';
            $metadata = json_decode((string) file_get_contents($metadataPath), true);
            $metadata['environment'] = 'production';
            $metadata['aeat_transport_mode'] = 'production';
            $metadata['endpoint'] = SoapTransport::PRODUCTION_ENDPOINT;
            $metadata['release_id'] = 'REL-20261008-MISMATCH';
            file_put_contents(
                $metadataPath,
                json_encode($metadata, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)
            );

            $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID,
                  EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, STATUS,
                  STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, ?, 'UNCERTAIN',
                         NOW(6), NOW(6))"
            )->execute([
                $attemptUuid,
                $recordId,
                (int) $queue['ID'],
                hash('sha256', $requestXml),
                $evidenceId,
                hash('sha256', $responseXml),
                200,
            ]);

            Assert::throws(
                SifException::class,
                fn () => (new AeatEvidenceReconciliationService(
                    new TransactionRunner($db),
                    new FiscalQueueRepository(),
                    new IncidentRepository(),
                    new AeatSubmissionAttemptRepository(),
                    $dir
                ))->reconcile(
                    (int) $queue['ID'],
                    $attemptUuid,
                    'tester'
                ),
                409
            );

            Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same(
                'UNCERTAIN',
                $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn()
            );
            Assert::same(
                'PENDING',
                $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn()
            );
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }

    public function testRejectsEvidenceWhenOnlyTheEndpointDiffersFromTheLedger(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|EVIDENCE|ENDPOINT|ONLY-MISMATCH');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');
        $attemptUuid = 'cececece-aaaa-4bbb-8ccc-111111111111';
        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml,
            $responseXml,
            $attemptUuid,
            (string) $queue['UUID_FACTURA'],
            (int) $payload['fiscal_order'],
            200,
            ['endpoint' => SoapTransport::PRODUCTION_ENDPOINT]
        );

        try {
            $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID,
                  EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, STATUS,
                  STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, 200,
                         'UNCERTAIN', NOW(6), NOW(6))"
            )->execute([
                $attemptUuid,
                $recordId,
                (int) $queue['ID'],
                hash('sha256', $requestXml),
                $evidenceId,
                hash('sha256', $responseXml),
            ]);

            Assert::throws(
                SifException::class,
                fn () => (new AeatEvidenceReconciliationService(
                    new TransactionRunner($db),
                    new FiscalQueueRepository(),
                    new IncidentRepository(),
                    new AeatSubmissionAttemptRepository(),
                    $dir
                ))->reconcile((int) $queue['ID'], $attemptUuid, 'tester'),
                409
            );
            Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same('UNCERTAIN', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }

    public function testRejectsEvidenceWhenAttemptChannelIsNotAeatWorker(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|EVIDENCE|CHANNEL|MISMATCH');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');
        $attemptUuid = 'abababab-cdcd-4efe-8a8a-000000000010';

        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml,
            $responseXml,
            $attemptUuid,
            (string) $queue['UUID_FACTURA'],
            (int) $payload['fiscal_order']
        );

        try {
            $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID,
                  EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, STATUS,
                  STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'OTHER_CHANNEL', ?, ?, ?, 200,
                         'UNCERTAIN', NOW(6), NOW(6))"
            )->execute([
                $attemptUuid,
                $recordId,
                (int) $queue['ID'],
                hash('sha256', $requestXml),
                $evidenceId,
                hash('sha256', $responseXml),
            ]);

            Assert::throws(
                SifException::class,
                fn () => (new AeatEvidenceReconciliationService(
                    new TransactionRunner($db),
                    new FiscalQueueRepository(),
                    new IncidentRepository(),
                    new AeatSubmissionAttemptRepository(),
                    $dir
                ))->reconcile(
                    (int) $queue['ID'],
                    $attemptUuid,
                    'tester'
                ),
                409
            );

            Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same(
                'UNCERTAIN',
                $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn()
            );
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }

    public function testProductionEvidenceRequiresReleaseIdMatchWithAttemptLedger(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|EVIDENCE|PRODUCTION|RELEASE');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');

        $attemptUuid = 'acacacac-dede-4f0f-8b8b-000000000010';
        $evidenceReleaseId = 'REL-20261008-EVIDENCE';
        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml,
            $responseXml,
            $attemptUuid,
            (string) $queue['UUID_FACTURA'],
            (int) $payload['fiscal_order'],
            200,
            [
                'environment' => 'production',
                'aeat_transport_mode' => 'production',
                'release_id' => $evidenceReleaseId,
                'endpoint' => SoapTransport::PRODUCTION_ENDPOINT,
            ]
        );

        try {
            $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, RELEASE_ID, REQUEST_HASH, EVIDENCE_ID,
                  EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, STATUS,
                  STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'production', 'AEAT_WORKER', ?, ?, ?, ?, ?, 'UNCERTAIN',
                         NOW(6), NOW(6))"
            )->execute([
                $attemptUuid,
                $recordId,
                (int) $queue['ID'],
                'REL-20261008-LEDGER',
                hash('sha256', $requestXml),
                $evidenceId,
                hash('sha256', $responseXml),
                200,
            ]);

            $service = new AeatEvidenceReconciliationService(
                new TransactionRunner($db),
                new FiscalQueueRepository(),
                new IncidentRepository(),
                new AeatSubmissionAttemptRepository(),
                $dir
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
            Assert::same(
                'UNCERTAIN',
                $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn()
            );

            $update = $db->prepare(
                'UPDATE aeat_submission_attempt SET RELEASE_ID = ? WHERE UUID_ATTEMPT = ?'
            );
            $update->execute([$evidenceReleaseId, $attemptUuid]);

            $result = $service->reconcile(
                (int) $queue['ID'],
                $attemptUuid,
                'tester',
                'AEAT_RECONCILER'
            );

            Assert::same(true, $result['ok']);
            Assert::same('ACCEPTED', $result['aeat_status']);
            Assert::same('SENT', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same(
                'ACCEPTED',
                $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn()
            );
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }

    public function testDoesNotGuessOutcomeForStartedAttemptEvenWithValidEvidence(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|EVIDENCE|STARTED|FAIL-CLOSED');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');

        $attemptUuid = 'eeeeeeee-ffff-4000-8111-000000000003';
        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml,
            $responseXml,
            $attemptUuid,
            (string) $queue['UUID_FACTURA'],
            (int) $payload['fiscal_order']
        );
        try {
            $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID, EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, STATUS, STARTED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, ?, 'STARTED', NOW(6))"
            )->execute([
                $attemptUuid,
                $recordId,
                (int) $queue['ID'],
                hash('sha256', $requestXml),
                $evidenceId,
                hash('sha256', $responseXml),
                200,
            ]);

            Assert::throws(
                SifException::class,
                fn () => (new AeatEvidenceReconciliationService(
                    new TransactionRunner($db),
                    new FiscalQueueRepository(),
                    new IncidentRepository(),
                    new AeatSubmissionAttemptRepository(),
                    $dir
                ))->reconcile(
                    (int) $queue['ID'],
                    $attemptUuid,
                    'tester'
                ),
                409
            );

            Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same('STARTED', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
            Assert::same('PENDING', $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }


    public function testRejectsValidLookingResponseEvidenceWhenHttpStatusIsNot200(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|EVIDENCE|HTTP-NON-200');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');

        $attemptUuid = 'ffffffff-0000-4111-8222-000000000004';
        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml,
            $responseXml,
            $attemptUuid,
            (string) $queue['UUID_FACTURA'],
            (int) $payload['fiscal_order'],
            503
        );
        try {
            $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID, EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, STATUS,
                  STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, ?, 'UNCERTAIN',
                         NOW(6), NOW(6))"
            )->execute([
                $attemptUuid,
                $recordId,
                (int) $queue['ID'],
                hash('sha256', $requestXml),
                $evidenceId,
                hash('sha256', $responseXml),
                503,
            ]);

            Assert::throws(
                SifException::class,
                fn () => (new AeatEvidenceReconciliationService(
                    new TransactionRunner($db),
                    new FiscalQueueRepository(),
                    new IncidentRepository(),
                    new AeatSubmissionAttemptRepository(),
                    $dir
                ))->reconcile(
                    (int) $queue['ID'],
                    $attemptUuid,
                    'tester'
                ),
                409
            );

            Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same('UNCERTAIN', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
            Assert::same('PENDING', $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }


    public function testRejectsEvidenceFromDifferentAttemptEvenWhenRequestBytesAreIdentical(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|EVIDENCE|ATTEMPT-MISMATCH');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');

        $attemptUuid = '11111111-aaaa-4bbb-8ccc-000000000005';
        $otherAttemptUuid = '22222222-bbbb-4ccc-8ddd-000000000006';
        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml,
            $responseXml,
            $otherAttemptUuid,
            (string) $queue['UUID_FACTURA'],
            (int) $payload['fiscal_order']
        );

        try {
            $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID, EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, STATUS,
                  STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, ?, 'UNCERTAIN',
                         NOW(6), NOW(6))"
            )->execute([
                $attemptUuid,
                $recordId,
                (int) $queue['ID'],
                hash('sha256', $requestXml),
                $evidenceId,
                hash('sha256', $responseXml),
                200,
            ]);

            Assert::throws(
                SifException::class,
                fn () => (new AeatEvidenceReconciliationService(
                    new TransactionRunner($db),
                    new FiscalQueueRepository(),
                    new IncidentRepository(),
                    new AeatSubmissionAttemptRepository(),
                    $dir
                ))->reconcile(
                    (int) $queue['ID'],
                    $attemptUuid,
                    'tester'
                ),
                409
            );

            Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same('UNCERTAIN', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
            Assert::same('PENDING', $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }



    public function testRejectsCompleteEvidenceWithoutIndependentDatabaseResponseAnchor(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|EVIDENCE|NO-DB-ANCHOR');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');

        $attemptUuid = '33333333-cccc-4ddd-8eee-000000000007';
        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml,
            $responseXml,
            $attemptUuid,
            (string) $queue['UUID_FACTURA'],
            (int) $payload['fiscal_order']
        );

        try {
            $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID, STATUS,
                  STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, 'UNCERTAIN',
                         NOW(6), NOW(6))"
            )->execute([
                $attemptUuid,
                $recordId,
                (int) $queue['ID'],
                hash('sha256', $requestXml),
                $evidenceId,
            ]);

            Assert::throws(
                SifException::class,
                fn () => (new AeatEvidenceReconciliationService(
                    new TransactionRunner($db),
                    new FiscalQueueRepository(),
                    new IncidentRepository(),
                    new AeatSubmissionAttemptRepository(),
                    $dir
                ))->reconcile(
                    (int) $queue['ID'],
                    $attemptUuid,
                    'tester'
                ),
                409
            );

            Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same('UNCERTAIN', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
            Assert::same(
                null,
                $db->query('SELECT EVIDENCE_RESPONSE_SHA256 FROM aeat_submission_attempt')->fetchColumn()
            );
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }

    public function testRejectsEvidenceWhenDatabaseResponseAnchorDiffersFromPrivateFile(): void
    {
        $db = TestDatabase::fresh();
        $this->issue($db, 'AEAT|EVIDENCE|DB-ANCHOR-MISMATCH');

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $recordId = (int) $db->query('SELECT ID FROM factura_registres LIMIT 1')->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');

        $attemptUuid = '44444444-dddd-4eee-8fff-000000000008';
        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml,
            $responseXml,
            $attemptUuid,
            (string) $queue['UUID_FACTURA'],
            (int) $payload['fiscal_order']
        );

        try {
            $db->exec("UPDATE fiscal_queue SET STATUS = 'REVIEW'");
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID,
                  EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS, STATUS,
                  STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, 200,
                         'UNCERTAIN', NOW(6), NOW(6))"
            )->execute([
                $attemptUuid,
                $recordId,
                (int) $queue['ID'],
                hash('sha256', $requestXml),
                $evidenceId,
                str_repeat('a', 64),
            ]);

            Assert::throws(
                SifException::class,
                fn () => (new AeatEvidenceReconciliationService(
                    new TransactionRunner($db),
                    new FiscalQueueRepository(),
                    new IncidentRepository(),
                    new AeatSubmissionAttemptRepository(),
                    $dir
                ))->reconcile(
                    (int) $queue['ID'],
                    $attemptUuid,
                    'tester'
                ),
                409
            );

            Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same('UNCERTAIN', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }

    public function testRefusesVerifiedEvidenceWhenAttemptReferencesAnotherFiscalRecord(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->issue($db, 'AEAT|EVIDENCE|RECORD-LINK|TARGET');
        $other = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|EVIDENCE|RECORD-LINK|OTHER',
            'lines' => [['source_id' => 992]],
            'relations' => [['source_id' => 992, 'idpag' => 992, 'ds_order' => '992992']],
        ]));

        $findQueue = $db->prepare('SELECT * FROM fiscal_queue WHERE UUID_FACTURA = ?');
        $findQueue->execute([$invoice['uuid_factura']]);
        $queue = $findQueue->fetch(\PDO::FETCH_ASSOC);
        $otherRecord = $db->prepare('SELECT ID FROM factura_registres WHERE UUID_FACTURA = ?');
        $otherRecord->execute([$other['uuid_factura']]);
        $otherRecordId = (int) $otherRecord->fetchColumn();
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');
        $attemptUuid = 'aabbccdd-2026-4000-8000-000000000010';

        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml, $responseXml, $attemptUuid,
            (string) $queue['UUID_FACTURA'], (int) $payload['fiscal_order']
        );

        try {
            $db->prepare("UPDATE fiscal_queue SET STATUS = 'REVIEW' WHERE ID = ?")
                ->execute([(int) $queue['ID']]);
            // Valid-looking signed response belongs to the queue invoice, but
            // the attempt FK refers to a second, valid fiscal register.
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID,
                  EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS,
                  STATUS, STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, 200,
                         'UNCERTAIN', NOW(6), NOW(6))"
            )->execute([
                $attemptUuid, $otherRecordId, (int) $queue['ID'],
                hash('sha256', $requestXml), $evidenceId, hash('sha256', $responseXml),
            ]);

            Assert::throws(SifException::class, fn () => (new AeatEvidenceReconciliationService(
                new TransactionRunner($db), new FiscalQueueRepository(),
                new IncidentRepository(), new AeatSubmissionAttemptRepository(), $dir
            ))->reconcile((int) $queue['ID'], $attemptUuid, 'tester', 'AEAT_RECONCILER'), 409);

            $status = $db->prepare('SELECT STATUS FROM fiscal_queue WHERE ID = ?');
            $status->execute([(int) $queue['ID']]);
            Assert::same('REVIEW', $status->fetchColumn());
            Assert::same('UNCERTAIN', $db->query(
                "SELECT STATUS FROM aeat_submission_attempt LIMIT 1"
            )->fetchColumn());
            $record = $db->prepare('SELECT ESTAT_AEAT FROM factura_registres WHERE UUID_FACTURA = ?');
            $record->execute([$invoice['uuid_factura']]);
            Assert::same('PENDING', $record->fetchColumn());
            Assert::same(0, (int) $db->query(
                "SELECT COUNT(*) FROM operational_event WHERE OPERATION_TYPE = 'AEAT_RECONCILE'"
            )->fetchColumn());
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }

    public function testSameAttemptNumberWithNewerDifferentRowCannotReconcileEvidence(): void
    {
        $db = TestDatabase::fresh();
        $invoice = $this->issue($db, 'AEAT|EVIDENCE|LATEST-TIE|TARGET');
        $other = IssueInvoiceTest::serviceFor($db)->issueInvoice(Fixtures::invoicePayload([
            'idempotency_key' => 'AEAT|EVIDENCE|LATEST-TIE|OTHER',
            'lines' => [['source_id' => 1992]],
            'relations' => [['source_id' => 1992, 'idpag' => 1992, 'ds_order' => '19921992']],
        ]));

        $queueStmt = $db->prepare('SELECT * FROM fiscal_queue WHERE UUID_FACTURA = ?');
        $queueStmt->execute([$invoice['uuid_factura']]);
        $queue = $queueStmt->fetch(\PDO::FETCH_ASSOC);
        $recordStmt = $db->prepare('SELECT ID FROM factura_registres WHERE UUID_FACTURA = ?');
        $recordStmt->execute([$invoice['uuid_factura']]);
        $recordId = (int) $recordStmt->fetchColumn();
        $recordStmt->execute([$other['uuid_factura']]);
        $otherRecordId = (int) $recordStmt->fetchColumn();

        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $requestXml = (new XmlCodec())->request($payload['aeat']);
        $responseXml = AeatFixtures::response($payload['aeat'], 'Correcto');
        $originalAttemptUuid = 'cccccccc-2026-4000-8000-000000000125';
        $laterAttemptUuid = 'dddddddd-2026-4000-8000-000000000126';

        [$dir, $evidenceId] = $this->createEvidence(
            $requestXml, $responseXml, $originalAttemptUuid,
            (string) $queue['UUID_FACTURA'], (int) $payload['fiscal_order']
        );
        try {
            $db->prepare("UPDATE fiscal_queue SET STATUS = 'REVIEW' WHERE ID = ?")
                ->execute([(int) $queue['ID']]);
            $requestHash = hash('sha256', $requestXml);
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH, EVIDENCE_ID,
                  EVIDENCE_RESPONSE_SHA256, EVIDENCE_HTTP_STATUS,
                  STATUS, STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, ?, ?, 200,
                         'UNCERTAIN', NOW(6), NOW(6))"
            )->execute([
                $originalAttemptUuid, $recordId, (int) $queue['ID'],
                $requestHash, $evidenceId, hash('sha256', $responseXml),
            ]);
            $db->prepare(
                "INSERT INTO aeat_submission_attempt
                 (UUID_ATTEMPT, FACTURA_REGISTRE_ID, FISCAL_QUEUE_ID, ATTEMPT_NO,
                  ENVIRONMENT, ENDPOINT_CODE, REQUEST_HASH,
                  STATUS, STARTED_AT, FINISHED_AT)
                 VALUES (?, ?, ?, 1, 'preproduction', 'AEAT_WORKER', ?, 'STARTED', NOW(6), NOW(6))"
            )->execute([$laterAttemptUuid, $otherRecordId, (int) $queue['ID'], $requestHash]);

            Assert::throws(SifException::class, fn () => (new AeatEvidenceReconciliationService(
                new TransactionRunner($db), new FiscalQueueRepository(),
                new IncidentRepository(), new AeatSubmissionAttemptRepository(), $dir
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
        } finally {
            $this->removeEvidence($dir, $evidenceId);
        }
    }

    private function createEvidence(
        string $requestXml,
        string $responseXml,
        string $attemptUuid,
        string $uuidFactura,
        int $fiscalOrder,
        int $httpStatus = 200,
        array $metadataOverrides = []
    ): array
    {
        $dir = (getenv('SIF_TEST_WORK_ROOT') ?: sys_get_temp_dir()) . '/aeat-evidence-reconcile-' . bin2hex(random_bytes(12));
        mkdir($dir, 0700);
        $store = new EvidenceStore($dir);
        $metadata = array_merge([
            'environment' => 'preproduction',
            'aeat_transport_mode' => 'test',
            'release_id' => null,
            'endpoint' => SoapTransport::TEST_ENDPOINT,
            'submission_attempt_uuid' => $attemptUuid,
            'uuid_factura' => $uuidFactura,
            'fiscal_order' => $fiscalOrder,
        ], $metadataOverrides);
        $id = $store->begin($requestXml, $metadata);
        $store->response($id, $responseXml, $httpStatus);

        return [$dir, $id];
    }

    private function removeEvidence(string $dir, string $id): void
    {
        foreach (['request.xml', 'request.json', 'response.xml', 'response.json', 'failure.json'] as $name) {
            if (is_file($dir . '/' . $id . '/' . $name)) {
                unlink($dir . '/' . $id . '/' . $name);
            }
        }
        if (is_dir($dir . '/' . $id)) {
            rmdir($dir . '/' . $id);
        }
        if (is_dir($dir)) {
            rmdir($dir);
        }
    }
}
