<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Aeat\{SerialWorker, XmlCodec};
use Prisma\Sif\Contract\AeatTransport;
use Prisma\Sif\Exception\AeatDeliveryUncertainException;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Repository\{AeatSubmissionAttemptRepository, FiscalRecordRepository, ManualPaymentInvoiceRepository};
use Prisma\Sif\Service\{FiscalRecordService, FiscalRecordPayloadBuilder, FiscalRecordLegacyTestAuthorization};
use Prisma\Sif\Tests\Support\{Assert, Fixtures, AeatFixtures, TestDatabase};

final class AeatWorkflowTest
{
    private function payload(string $key = 'AEAT-TEST'): array
    {
        return Fixtures::invoicePayload(['idempotency_key' => $key]);
    }

    private function service(\PDO $db): FiscalRecordService
    {
        return new FiscalRecordService(new TransactionRunner($db), new ManualPaymentInvoiceRepository(),
            new FiscalRecordRepository(new HashCalculator()), new FiscalRecordPayloadBuilder(),
            null, null, FiscalRecordLegacyTestAuthorization::forIsolatedTest(
                'test',
                (string) ((require dirname(__DIR__, 2) . '/config/sif.php')['db']['dsn'] ?? '')
            ));
    }

    public function testIssueSubsanateCancelWithPersistedXmlAndGlobalChain(): void
    {
        $db = TestDatabase::fresh();
        $first = IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload());
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-SECOND'));
        $rows = $db->query('SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER')->fetchAll(\PDO::FETCH_COLUMN);
        $original = json_decode($rows[0], true)['aeat'];
        $last = json_decode($rows[1], true)['aeat'];
        $fields = $original['record'];
        $fields['DescripcionOperacion'] = 'Correccio de descripcio del registre';
        // Both altas are still local PENDING records with zero delivery attempts.
        // The only truthful AEAT correction mode at this point is X: the
        // corrected record is known locally but has not been registered at AEAT.
        $input = ['reason' => 'REGISTRE_INCORRECTE', 'reference' => 'CORRECT-1',
            'subsanation_kind' => 'SIN_REGISTRO_PREVIO', 'corrected_fields' => $fields];
        $service = $this->service($db);
        $correction = $service->createSubsanationByUuid($first['uuid_factura'], $input);
        Assert::same(true, $service->createSubsanationByUuid($first['uuid_factura'], $input)['idempotency_reused']);
        $stored = json_decode($db->query('SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1')->fetchColumn(), true);
        Assert::same($last['record']['Huella'], $stored['aeat']['record']['Encadenamiento']['RegistroAnterior']['Huella']);
        Assert::same('S', $stored['aeat']['record']['Subsanacion']);
        Assert::same('X', $stored['aeat']['record']['RechazoPrevio']);
        Assert::stringContainsString('RegistroAlta', (new XmlCodec())->request($stored['aeat']));
        $service->createCancellationByUuid($first['uuid_factura'], [
            'reason' => 'ERROR',
            'reference' => 'CANCEL-1',
            'cancellation_mode' => 'SIN_REGISTRO_PREVIO',
        ]);
        $stored = json_decode($db->query('SELECT PAYLOAD_JSON FROM factura_registres ORDER BY FISCAL_ORDER DESC LIMIT 1')->fetchColumn(), true);
        Assert::stringContainsString('RegistroAnulacion', (new XmlCodec())->request($stored['aeat']));
        Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(4, (int) $db->query('SELECT COUNT(*) FROM factura_registres')->fetchColumn());
    }

    public function testAllInvoicesUseCentralAeatSnapshotAndReferenceCannotBeReusedForAnotherInvoice(): void
    {
        $db = TestDatabase::fresh();
        $first = IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload());
        $plain = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            Fixtures::invoicePayload(['idempotency_key' => 'AEAT-CENTRAL-PLAIN'])
        );
        Assert::notSame($first['uuid_factura'], $plain['uuid_factura']);
        $second = IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-OTHER'));
        $input = ['reference' => 'SAME-REFERENCE', 'reason' => 'ERROR'];
        $this->service($db)->createCancellationByUuid($first['uuid_factura'], $input);
        Assert::throws(\Prisma\Sif\Exception\SifException::class,
            fn () => $this->service($db)->createCancellationByUuid($second['uuid_factura'], $input), 409);
    }

    public function testPersistedFlowHoldBlocksOtherWorkersEvenAfterOld60SecondDeadline(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('FLOW-HOLD-ONE'));
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('FLOW-HOLD-TWO'));
        $db->exec("INSERT INTO aeat_worker_state (ID, NEXT_SEND_AT)
            VALUES (1, '9999-12-31 23:59:59')
            ON DUPLICATE KEY UPDATE NEXT_SEND_AT = '9999-12-31 23:59:59'");
        $transport = new class implements AeatTransport {
            public int $calls = 0;
            public function send(array $payload): array {
                ++$this->calls;
                throw new \RuntimeException('HOLD must prevent sending');
            }
        };
        $first = (new SerialWorker($db, $transport))->runOnce();
        $second = (new SerialWorker(TestDatabase::connect(), $transport))->runOnce();
        Assert::same('FLOW_CONTROL_HOLD_REQUIRES_REVIEW', $first['reason']);
        Assert::same('FLOW_CONTROL_HOLD_REQUIRES_REVIEW', $second['reason']);
        Assert::same(0, $transport->calls);
        Assert::same(2, (int) $db->query(
            "SELECT COUNT(*) FROM fiscal_queue WHERE STATUS = 'PENDING'"
        )->fetchColumn());
    }

    public function testWorkerPersistsResponseAndHonoursGlobalWait(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload());
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-SECOND'));
        $transport = new class implements AeatTransport {
            public int $calls = 0;
            public function send(array $payload): array {
                $this->calls++;
                return [
                    'status' => 'ACCEPTED',
                    'response' => [
                        'flow_wait_seconds' => 120,
                        'evidence_id' => (string) ($payload['_sif_submission_attempt']['evidence_id'] ?? ''),
                        'response_sha256' => hash('sha256', 'synthetic-worker-wait'),
                        'evidence_http_status' => 200,
                    ],
                    'request_xml' => (new XmlCodec())->request($payload['aeat']),
                ];
            }
        };
        $worker = new SerialWorker($db, $transport);
        Assert::same('ACCEPTED', $worker->runOnce()['aeat_status']);
        Assert::same('WAIT', $worker->runOnce()['reason']);
        Assert::same(1, $transport->calls);
        Assert::stringContainsString('RegistroAlta', $db->query('SELECT XML_PAYLOAD FROM factura_registres ORDER BY FISCAL_ORDER LIMIT 1')->fetchColumn());
        Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_RESPONSE_REVIEW'")->fetchColumn());
    }

    public function testAcceptedResponseWithReviewFlagCreatesIncidentWithoutResending(): void
    {
        foreach (['requires_review', 'duplicate'] as $flag) {
            $db = TestDatabase::fresh();
            IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload());
            $transport = new class($flag) implements AeatTransport {
                public int $calls = 0;
                public function __construct(private string $flag) {}
                public function send(array $payload): array {
                    $this->calls++;
                    return [
                        'status' => 'ACCEPTED',
                        'response' => [
                            $this->flag => true,
                            'evidence_id' => (string) ($payload['_sif_submission_attempt']['evidence_id'] ?? ''),
                            'response_sha256' => hash('sha256', 'synthetic-review-' . $this->flag),
                            'evidence_http_status' => 200,
                        ],
                        'request_xml' => (new XmlCodec())->request($payload['aeat']),
                    ];
                }
            };
            $worker = new SerialWorker($db, $transport);
            $result = $worker->runOnce();
            Assert::same('ACCEPTED', $result['aeat_status']);
            Assert::same(true, $result['requires_review']);
            Assert::same('SENT', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_RESPONSE_REVIEW'")->fetchColumn());
            Assert::same('EMPTY', $worker->runOnce()['reason']);
            Assert::same(1, $transport->calls);
            Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_RESPONSE_REVIEW'")->fetchColumn());
        }
    }

    public function testRetriesSameSnapshotThenDeadLettersAndBlocksFollowingRecords(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload());
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-SECOND'));
        $transport = new class implements AeatTransport {
            public array $requests = [];
            public function send(array $payload): array {
                $this->requests[] = (new XmlCodec())->request($payload['aeat']);
                throw new \Prisma\Sif\Exception\AeatNotSentException('Synthetic pre-send failure');
            }
        };
        $worker = new SerialWorker($db, $transport);
        for ($i = 0; $i < 3; $i++) {
            $db->exec('UPDATE fiscal_queue SET NEXT_RETRY_AT = NULL');
            $db->exec('UPDATE aeat_worker_state SET NEXT_SEND_AT = NULL');
            $result = $worker->runOnce();
        }
        Assert::same('DEAD_LETTER', $result['queue_status']);
        Assert::same(1, count(array_unique($transport->requests)));
        Assert::same('HEAD_REQUIRES_REVIEW', $worker->runOnce()['reason']);
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_DEAD_LETTER'")->fetchColumn());
    }

    public function testCertifiedPreSendFailureKeepsOrdinaryWaitAndRetry(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-CERTIFIED-NOT-SENT'));
        $transport = new class implements AeatTransport {
            public function send(array $payload): array {
                throw new \Prisma\Sif\Exception\AeatNotSentException('Synthetic certified pre-send failure');
            }
        };
        $worker = new SerialWorker($db, $transport);
        Assert::same('RETRY', $worker->runOnce()['queue_status']);
        $seconds = (int) $db->query('SELECT TIMESTAMPDIFF(SECOND,NOW(),NEXT_SEND_AT) FROM aeat_worker_state WHERE ID=1')->fetchColumn();
        Assert::same(true, $seconds >= 55 && $seconds <= 60);
        Assert::same('FAILED', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
        Assert::same('WAIT', $worker->runOnce()['reason']);
    }

    public function testExplicitUncertainTransportFailureRetainsHoldAndUncertainAttempt(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-EXPLICIT-UNCERTAIN-HOLD'));
        $transport = new class implements AeatTransport {
            public function send(array $payload): array {
                throw new \Prisma\Sif\Exception\AeatDeliveryUncertainException('Synthetic uncertain transport');
            }
        };
        Assert::same('REVIEW', (new SerialWorker($db, $transport))->runOnce()['queue_status']);
        Assert::same('9999-12-31 23:59:59', $db->query('SELECT NEXT_SEND_AT FROM aeat_worker_state WHERE ID=1')->fetchColumn());
        Assert::same('UNCERTAIN', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
    }

    public function testInvalidRemoteResultCannotReleaseTheDurableFlowHold(): void
    {
        foreach ([
            ['status' => 'ACCEPTED', 'response' => 'invalid-response'],
            ['status' => 'UNKNOWN', 'response' => ['flow_wait_seconds' => 60]],
        ] as $index => $invalidResult) {
            $db = TestDatabase::fresh();
            IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-INVALID-RESULT-HOLD-' . $index));
            $transport = new class($invalidResult) implements AeatTransport {
                public function __construct(private array $result) {}
                public function send(array $payload): array { return $this->result; }
            };
            Assert::same('REVIEW', (new SerialWorker($db, $transport))->runOnce()['queue_status']);
            Assert::same('9999-12-31 23:59:59', $db->query('SELECT NEXT_SEND_AT FROM aeat_worker_state WHERE ID=1')->fetchColumn());
            Assert::same('UNCERTAIN', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
        }
    }

    public function testUnknownDeliveryRetainsDurableHoldAndBlocksRestart(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload());
        $transport = new class($db) implements AeatTransport {
            public int $calls = 0;
            public function __construct(private \PDO $db) {}
            public function send(array $payload): array {
                $this->calls++;
                // Simulate the initial deadline expiring during network I/O, without sleeping.
                $this->db->exec('UPDATE aeat_worker_state SET NEXT_SEND_AT = DATE_SUB(NOW(), INTERVAL 1 SECOND)');
                throw new \RuntimeException('Synthetic timeout');
            }
        };

        $result = (new SerialWorker($db, $transport))->runOnce();

        Assert::same('REVIEW', $result['queue_status']);
        Assert::same('Synthetic timeout', $result['error']);
        Assert::same('9999-12-31 23:59:59', $db->query('SELECT NEXT_SEND_AT FROM aeat_worker_state WHERE ID=1')->fetchColumn());
        $db->exec('UPDATE fiscal_queue SET NEXT_RETRY_AT = NULL');
        Assert::same('HEAD_REQUIRES_REVIEW', (new SerialWorker($db, $transport))->runOnce()['reason']);
        Assert::same(1, $transport->calls);
        Assert::same(1, (int) $db->query('SELECT ATTEMPTS FROM fiscal_queue')->fetchColumn());
    }

    public function testInvalidRemoteFlowWaitKeepsTerminalResultAndRequiresReviewWithoutResend(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload());
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-FLOW-FOLLOWING'));
        $transport = new class($db) implements AeatTransport {
            public int $calls = 0;
            public function __construct(private \PDO $db) {}
            public function send(array $payload): array {
                $this->calls++;
                $this->db->exec('UPDATE aeat_worker_state SET NEXT_SEND_AT = DATE_SUB(NOW(), INTERVAL 1 SECOND)');
                return [
                    'status' => 'ACCEPTED',
                    'response' => [
                        'flow_wait_seconds' => -1,
                        'evidence_id' => (string) ($payload['_sif_submission_attempt']['evidence_id'] ?? ''),
                        'response_sha256' => hash('sha256', 'synthetic-invalid-flow-wait'),
                        'evidence_http_status' => 200,
                    ],
                    'request_xml' => (new XmlCodec())->request($payload['aeat']),
                ];
            }
        };

        $worker = new SerialWorker($db, $transport);
        $result = $worker->runOnce();

        Assert::same(true, $result['ok']);
        Assert::same('ACCEPTED', $result['aeat_status']);
        Assert::same(true, $result['requires_review']);
        Assert::same('SENT', $db->query('SELECT STATUS FROM fiscal_queue ORDER BY ID LIMIT 1')->fetchColumn());
        Assert::same(
            'ACCEPTED',
            $db->query('SELECT ESTAT_AEAT FROM factura_registres ORDER BY FISCAL_ORDER LIMIT 1')->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_RESPONSE_REVIEW'"
            )->fetchColumn()
        );
        Assert::same('9999-12-31 23:59:59', $db->query('SELECT NEXT_SEND_AT FROM aeat_worker_state WHERE ID=1')->fetchColumn());
        Assert::same('FLOW_CONTROL_HOLD_REQUIRES_REVIEW', $worker->runOnce()['reason']);
        Assert::same(1, $transport->calls);
        Assert::same('PENDING', $db->query('SELECT STATUS FROM fiscal_queue ORDER BY ID DESC LIMIT 1')->fetchColumn());
    }

    public function testResponseProjectionKeepsFullUnicodeEvidenceInRecord(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload());
        $transport = new class implements AeatTransport {
            public function send(array $payload): array {
                return [
                    'status' => 'ACCEPTED_WITH_ERRORS',
                    'response' => [
                        'csv' => 'SYNTHETIC-CSV',
                        'error_code' => 'TEST',
                        'error_message' => str_repeat('ó', 600),
                        'flow_wait_seconds' => 90,
                        'evidence_id' => (string) ($payload['_sif_submission_attempt']['evidence_id'] ?? ''),
                        'response_sha256' => hash('sha256', 'synthetic-unicode-response'),
                        'evidence_http_status' => 200,
                    ],
                    'request_xml' => (new XmlCodec())->request($payload['aeat']),
                ];
            }
        };
        Assert::same('ACCEPTED_WITH_ERRORS', (new SerialWorker($db, $transport))->runOnce()['aeat_status']);
        $queue = $db->query('SELECT * FROM fiscal_queue')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('SYNTHETIC-CSV', $queue['AEAT_CSV']);
        Assert::same('TEST', $queue['AEAT_ERROR_CODE']);
        Assert::same(str_repeat('ó', 500), $queue['AEAT_ERROR_MESSAGE']);
        Assert::same(90, (int) $queue['FLOW_WAIT_SECONDS']);
        $response = json_decode($db->query('SELECT AEAT_RESPONSE_JSON FROM factura_registres')->fetchColumn(), true);
        Assert::same(str_repeat('ó', 600), $response['error_message']);
    }

    public function testCompetingWorkerCannotClaimOrRecoverWhileLockIsHeld(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload());
        $db->exec("UPDATE fiscal_queue SET STATUS = 'PROCESSING', ATTEMPTS = 1,
            LOCKED_AT = DATE_SUB(NOW(), INTERVAL 30 MINUTE)");
        $owner = TestDatabase::connect();
        $lock = 'prisma-aeat-' . substr(hash('sha256', (string) $db->query('SELECT DATABASE()')->fetchColumn()), 0, 40);
        $acquire = $owner->prepare('SELECT GET_LOCK(?, 0)');
        $acquire->execute([$lock]);
        Assert::same(1, (int) $acquire->fetchColumn());
        $transport = new class implements AeatTransport {
            public int $calls = 0;
            public function send(array $payload): array {
                $this->calls++;
                return ['status' => 'ACCEPTED', 'response' => []];
            }
        };
        try {
            Assert::same('WORKER_BUSY', (new SerialWorker($db, $transport))->runOnce(true)['reason']);
            Assert::same('PROCESSING', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT ATTEMPTS FROM fiscal_queue')->fetchColumn());
            Assert::same(0, $transport->calls);
        } finally {
            $release = $owner->prepare('SELECT RELEASE_LOCK(?)');
            $release->execute([$lock]);
        }
        Assert::same('HEAD_REQUIRES_REVIEW', (new SerialWorker($db, $transport))->runOnce(true)['reason']);
        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same(0, $transport->calls);
        Assert::same(1, (int) $db->query('SELECT ATTEMPTS FROM fiscal_queue')->fetchColumn());
        Assert::same(
            1,
            (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_STALE_PROCESSING'")
                ->fetchColumn()
        );
    }


    public function testStaleStartedAttemptBecomesUncertainWithSamePreassignedEvidenceId(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->payload('AEAT-STALE-STARTED-EVIDENCE')
        );

        $db->exec(
            "UPDATE fiscal_queue
             SET STATUS = 'PROCESSING', ATTEMPTS = 1,
                 LOCKED_AT = DATE_SUB(NOW(), INTERVAL 30 MINUTE)"
        );
        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $context = (new AeatSubmissionAttemptRepository())->begin($db, $queue, $payload);

        $transport = new class implements AeatTransport {
            public int $calls = 0;

            public function send(array $payload): array
            {
                $this->calls++;
                throw new \RuntimeException('Transport must not run during stale recovery review.');
            }
        };

        $worker = new SerialWorker($db, $transport);
        $result = $worker->runOnce(true);

        Assert::same('HEAD_REQUIRES_REVIEW', $result['reason']);
        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same(
            'UNCERTAIN',
            $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn()
        );
        Assert::same(
            $context['evidence_id'],
            $db->query('SELECT EVIDENCE_ID FROM aeat_submission_attempt')->fetchColumn()
        );
        Assert::same(0, $transport->calls);
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu
                 WHERE TIPUS_INCIDENCIA = 'AEAT_STALE_PROCESSING'"
            )->fetchColumn()
        );
    }

    public function testRecoveredExhaustedAttemptRequiresReviewAndBlocksFollowingRecordWithoutDelivery(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload());
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-FOLLOWING'));
        $db->exec("UPDATE fiscal_queue SET STATUS = 'PROCESSING', ATTEMPTS = 3,
            LOCKED_AT = DATE_SUB(NOW(), INTERVAL 30 MINUTE) ORDER BY ID LIMIT 1");
        $transport = new class implements AeatTransport {
            public int $calls = 0;
            public function send(array $payload): array {
                $this->calls++;
                throw new \RuntimeException('Unexpected delivery');
            }
        };
        $worker = new SerialWorker($db, $transport);
        Assert::same('HEAD_REQUIRES_REVIEW', $worker->runOnce()['reason']);
        Assert::same('PROCESSING', $db->query('SELECT STATUS FROM fiscal_queue ORDER BY ID LIMIT 1')->fetchColumn());
        Assert::same('HEAD_REQUIRES_REVIEW', $worker->runOnce(true)['reason']);
        $rows = $db->query('SELECT STATUS, ATTEMPTS, LOCKED_AT FROM fiscal_queue ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same('REVIEW', $rows[0]['STATUS']);
        Assert::same(3, (int) $rows[0]['ATTEMPTS']);
        Assert::same(null, $rows[0]['LOCKED_AT']);
        Assert::same('PENDING', $rows[1]['STATUS']);
        Assert::same(0, (int) $rows[1]['ATTEMPTS']);
        Assert::same('HEAD_REQUIRES_REVIEW', $worker->runOnce(true)['reason']);
        Assert::same(0, $transport->calls);
        Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_DEAD_LETTER'")->fetchColumn());
        Assert::same(1, (int) $db->query("SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_STALE_PROCESSING'")->fetchColumn());
        Assert::same('PENDING', $db->query('SELECT ESTAT_AEAT FROM factura_registres ORDER BY FISCAL_ORDER LIMIT 1')->fetchColumn());
    }


    public function testWorkerPassesPreassignedAttemptAndEvidenceContextToTransport(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->payload('AEAT-PREASSIGNED-EVIDENCE-CONTEXT')
        );

        $transport = new class implements AeatTransport {
            public array $context = [];

            public function send(array $payload): array
            {
                $this->context = (array) ($payload['_sif_submission_attempt'] ?? []);

                return [
                    'status' => 'ACCEPTED',
                    'response' => [
                        'csv' => 'PREASSIGNED-CONTEXT',
                        'flow_wait_seconds' => 60,
                        'evidence_id' => $this->context['evidence_id'] ?? null,
                        'response_sha256' => hash('sha256', 'synthetic-preassigned-context'),
                        'evidence_http_status' => 200,
                    ],
                    'request_xml' => (new XmlCodec())->request($payload['aeat']),
                ];
            }
        };

        $result = (new SerialWorker($db, $transport))->runOnce();
        $attempt = $db->query(
            'SELECT UUID_ATTEMPT, EVIDENCE_ID, STATUS FROM aeat_submission_attempt LIMIT 1'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same('ACCEPTED', $result['aeat_status']);
        Assert::same((string) $attempt['UUID_ATTEMPT'], (string) ($transport->context['uuid_attempt'] ?? ''));
        Assert::same((string) $attempt['EVIDENCE_ID'], (string) ($transport->context['evidence_id'] ?? ''));
        Assert::matchesRegularExpression(
            '/^\d{8}T\d{6}Z-[a-f0-9]{24}$/',
            (string) $attempt['EVIDENCE_ID']
        );
        Assert::same('ACCEPTED', $attempt['STATUS']);
    }


    public function testMismatchedTransportEvidenceReferenceIsQuarantinedWithoutReplacingPreassignedId(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->payload('AEAT-EVIDENCE-REFERENCE-MISMATCH')
        );
        $differentEvidenceId = '20261004T010000Z-abcdefabcdefabcdefabcdef';

        $transport = new class($differentEvidenceId) implements AeatTransport {
            public int $calls = 0;

            public function __construct(private string $differentEvidenceId) {}

            public function send(array $payload): array
            {
                $this->calls++;

                return [
                    'status' => 'ACCEPTED',
                    'response' => [
                        'csv' => 'MUST-NOT-COMMIT',
                        'flow_wait_seconds' => 60,
                        'evidence_id' => $this->differentEvidenceId,
                    ],
                    'request_xml' => (new XmlCodec())->request($payload['aeat']),
                ];
            }
        };

        $worker = new SerialWorker($db, $transport);
        $result = $worker->runOnce();
        $attempt = $db->query(
            'SELECT STATUS, EVIDENCE_ID FROM aeat_submission_attempt LIMIT 1'
        )->fetch(\PDO::FETCH_ASSOC);

        Assert::same(false, $result['ok']);
        Assert::same('REVIEW', $result['queue_status']);
        Assert::same('UNCERTAIN', $attempt['STATUS']);
        Assert::same(false, hash_equals($differentEvidenceId, (string) $attempt['EVIDENCE_ID']));
        Assert::matchesRegularExpression(
            '/^\d{8}T\d{6}Z-[a-f0-9]{24}$/',
            (string) $attempt['EVIDENCE_ID']
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu
                 WHERE TIPUS_INCIDENCIA = 'AEAT_EVIDENCE_REFERENCE_MISMATCH'"
            )->fetchColumn()
        );
        Assert::same('PENDING', $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn());
        Assert::same('HEAD_REQUIRES_REVIEW', $worker->runOnce()['reason']);
        Assert::same(1, $transport->calls);
    }

    public function testTerminalResultWithoutEvidenceAnchorMovesToReviewWithoutResend(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->payload('AEAT-TERMINAL-WITHOUT-EVIDENCE-ANCHOR')
        );

        $transport = new class implements AeatTransport {
            public int $calls = 0;

            public function send(array $payload): array
            {
                $this->calls++;
                return [
                    'status' => 'ACCEPTED',
                    'response' => [
                        'csv' => 'MUST-NOT-COMMIT',
                        'flow_wait_seconds' => 60,
                    ],
                    'request_xml' => (new XmlCodec())->request($payload['aeat']),
                ];
            }
        };

        $worker = new SerialWorker($db, $transport);
        $result = $worker->runOnce();

        Assert::same(false, $result['ok']);
        Assert::same('REVIEW', $result['queue_status']);
        Assert::same(true, $result['requires_review']);
        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same(
            'UNCERTAIN',
            $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn()
        );
        Assert::same(
            null,
            $db->query('SELECT EVIDENCE_RESPONSE_SHA256 FROM aeat_submission_attempt')->fetchColumn()
        );
        Assert::same(
            'PENDING',
            $db->query('SELECT ESTAT_AEAT FROM factura_registres')->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu
                 WHERE TIPUS_INCIDENCIA = 'AEAT_REMOTE_RESULT_NOT_PERSISTED'"
            )->fetchColumn()
        );

        Assert::same('HEAD_REQUIRES_REVIEW', $worker->runOnce()['reason']);
        Assert::same(1, $transport->calls);
    }

    public function testAttemptRepositoryRejectsTerminalResponseThatDoesNotMatchAnchoredHash(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->payload('AEAT-LEDGER-ANCHOR-MISMATCH')
        );

        $queue = $db->query('SELECT * FROM fiscal_queue LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        $payload = json_decode((string) $queue['PAYLOAD_JSON'], true);
        $attempts = new AeatSubmissionAttemptRepository();
        $context = $attempts->begin($db, $queue, $payload);

        $uuid = (string) $context['uuid_attempt'];
        $evidenceId = (string) $context['evidence_id'];
        $anchored = hash('sha256', 'anchored-response');
        $different = hash('sha256', 'different-response');

        $attempts->anchorEvidenceResponse(
            $db,
            $uuid,
            $evidenceId,
            $anchored,
            200
        );

        Assert::throws(
            \RuntimeException::class,
            fn () => $attempts->complete(
                $db,
                $uuid,
                'ACCEPTED',
                [
                    'csv' => 'MUST-NOT-COMMIT',
                    'evidence_id' => $evidenceId,
                    'response_sha256' => $different,
                    'evidence_http_status' => 200,
                ]
            )
        );

        Assert::same(
            'STARTED',
            $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn()
        );
        Assert::same(
            $anchored,
            $db->query('SELECT EVIDENCE_RESPONSE_SHA256 FROM aeat_submission_attempt')->fetchColumn()
        );
    }

    public function testPersistsSubmissionAttemptBeforeAndAfterAcceptedDelivery(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-ATTEMPT-LEDGER'));
        $transport = new class implements AeatTransport {
            public function send(array $payload): array {
                return [
                    'status' => 'ACCEPTED',
                    'response' => [
                        'csv' => 'LEDGER-CSV',
                        'flow_wait_seconds' => 60,
                        'evidence_id' => (string) ($payload['_sif_submission_attempt']['evidence_id'] ?? ''),
                        'response_sha256' => hash('sha256', 'synthetic-ledger-response'),
                        'evidence_http_status' => 200,
                    ],
                    'request_xml' => (new XmlCodec())->request($payload['aeat']),
                ];
            }
        };

        $result = (new SerialWorker($db, $transport))->runOnce();

        Assert::same('ACCEPTED', $result['aeat_status']);
        Assert::matchesRegularExpression('/^[a-f0-9-]{36}$/', (string) $result['attempt_uuid']);
        $attempt = $db->query('SELECT * FROM aeat_submission_attempt')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('ACCEPTED', $attempt['STATUS']);
        Assert::same('LEDGER-CSV', $attempt['RESPONSE_CSV']);
        Assert::matchesRegularExpression('/^[a-f0-9]{64}$/', $attempt['REQUEST_HASH']);
        Assert::same(1, (int) $attempt['ATTEMPT_NO']);
        Assert::same('preproduction', $attempt['ENVIRONMENT']);
        Assert::same(null, $attempt['RELEASE_ID']);
    }

    public function testWorkerPersistsConfiguredAeatTargetEnvironmentOnSubmissionAttempt(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->payload('AEAT-PRODUCTION-ENVIRONMENT-LEDGER')
        );
        $transport = new class implements AeatTransport {
            public function send(array $payload): array
            {
                return [
                    'status' => 'ACCEPTED',
                    'response' => [
                        'csv' => 'PRODUCTION-ENV-CSV',
                        'flow_wait_seconds' => 60,
                        'evidence_id' => (string) ($payload['_sif_submission_attempt']['evidence_id'] ?? ''),
                        'response_sha256' => hash('sha256', 'synthetic-production-environment-response'),
                        'evidence_http_status' => 200,
                    ],
                    'request_xml' => (new XmlCodec())->request($payload['aeat']),
                ];
            }
        };

        $result = (new SerialWorker(
            $db,
            $transport,
            3,
            60,
            3600,
            'production',
            'REL-20261008-TEST'
        ))->runOnce();

        Assert::same('ACCEPTED', $result['aeat_status']);
        $attempt = $db->query(
            'SELECT ENVIRONMENT, RELEASE_ID FROM aeat_submission_attempt'
        )->fetch(\PDO::FETCH_ASSOC);
        Assert::same('production', $attempt['ENVIRONMENT']);
        Assert::same('REL-20261008-TEST', $attempt['RELEASE_ID']);
    }

    public function testSubmissionAttemptRepositoryRejectsInvalidReleaseContext(): void
    {
        Assert::throws(
            \InvalidArgumentException::class,
            static fn () => new AeatSubmissionAttemptRepository('production')
        );
        Assert::throws(
            \InvalidArgumentException::class,
            static fn () => new AeatSubmissionAttemptRepository(
                'preproduction',
                'REL-20261008-NOT-ALLOWED'
            )
        );
    }

    public function testUncertainDeliveryMovesQueueToReviewAndNeverBlindlyRetries(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-UNCERTAIN'));
        $transport = new class implements AeatTransport {
            public int $calls = 0;
            public string $evidenceId = '';

            public function send(array $payload): array
            {
                $this->calls++;
                $this->evidenceId = (string) (
                    $payload['_sif_submission_attempt']['evidence_id'] ?? ''
                );
                throw new AeatDeliveryUncertainException(
                    'Synthetic remote outcome uncertain; evidence=' . $this->evidenceId,
                    0,
                    null,
                    $this->evidenceId,
                    hash('sha256', 'synthetic-remote-response'),
                    200
                );
            }
        };
        $worker = new SerialWorker($db, $transport);

        $result = $worker->runOnce();

        Assert::same(false, $result['ok']);
        Assert::same('REVIEW', $result['queue_status']);
        Assert::same(true, $result['requires_review']);
        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same('UNCERTAIN', $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn());
        Assert::matchesRegularExpression(
            '/^\d{8}T\d{6}Z-[a-f0-9]{24}$/',
            $transport->evidenceId
        );
        Assert::same(
            $transport->evidenceId,
            $db->query('SELECT EVIDENCE_ID FROM aeat_submission_attempt')->fetchColumn()
        );
        Assert::same(
            hash('sha256', 'synthetic-remote-response'),
            $db->query('SELECT EVIDENCE_RESPONSE_SHA256 FROM aeat_submission_attempt')->fetchColumn()
        );
        Assert::same(
            200,
            (int) $db->query('SELECT EVIDENCE_HTTP_STATUS FROM aeat_submission_attempt')->fetchColumn()
        );
        Assert::same(1, (int) $db->query(
            "SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_DELIVERY_UNCERTAIN'"
        )->fetchColumn());
        Assert::same($result['incident_id'], (int) $db->query(
            "SELECT ID FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_DELIVERY_UNCERTAIN'"
        )->fetchColumn());
        Assert::matchesRegularExpression('/^[a-f0-9-]{36}$/', (string) $result['uuid_incident']);
        Assert::same('FISCAL_QUEUE:1', (string) $db->query(
            "SELECT CORRELATION_ID FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_DELIVERY_UNCERTAIN'"
        )->fetchColumn());

        Assert::same('HEAD_REQUIRES_REVIEW', $worker->runOnce()['reason']);
        Assert::same(1, $transport->calls);
        Assert::same(1, (int) $db->query('SELECT ATTEMPTS FROM fiscal_queue')->fetchColumn());
    }


    public function testPostResponsePersistenceFailureKeepsEvidenceReferenceAndBlocksResend(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice(
            $this->payload('AEAT-REMOTE-RESULT-PERSISTENCE-FAIL')
        );
        $transport = new class implements AeatTransport {
            public int $calls = 0;
            public string $evidenceId = '';

            public function send(array $payload): array
            {
                $this->calls++;
                $this->evidenceId = (string) (
                    $payload['_sif_submission_attempt']['evidence_id'] ?? ''
                );

                return [
                    'status' => 'ACCEPTED',
                    'response' => [
                        'csv' => 'REMOTE-RESULT-EXISTS',
                        'flow_wait_seconds' => 60,
                        'evidence_id' => $this->evidenceId,
                        'response_sha256' => hash('sha256', 'synthetic-remote-response'),
                        'evidence_http_status' => 200,
                        // Deliberately invalid UTF-8: attempt JSON persistence fails
                        // after the remote result has already been returned.
                        'error_message' => "\xB1\x31",
                    ],
                    'request_xml' => (new XmlCodec())->request($payload['aeat']),
                ];
            }
        };

        $worker = new SerialWorker($db, $transport);
        $result = $worker->runOnce();

        Assert::same(false, $result['ok']);
        Assert::same('REVIEW', $result['queue_status']);
        Assert::same('REVIEW', $db->query('SELECT STATUS FROM fiscal_queue')->fetchColumn());
        Assert::same(
            'UNCERTAIN',
            $db->query('SELECT STATUS FROM aeat_submission_attempt')->fetchColumn()
        );
        Assert::matchesRegularExpression(
            '/^\d{8}T\d{6}Z-[a-f0-9]{24}$/',
            $transport->evidenceId
        );
        Assert::same(
            $transport->evidenceId,
            $db->query('SELECT EVIDENCE_ID FROM aeat_submission_attempt')->fetchColumn()
        );
        Assert::same(
            1,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu
                 WHERE TIPUS_INCIDENCIA = 'AEAT_REMOTE_RESULT_NOT_PERSISTED'"
            )->fetchColumn()
        );

        Assert::same('HEAD_REQUIRES_REVIEW', $worker->runOnce()['reason']);
        Assert::same(1, $transport->calls);
    }

    public function testAcceptedTimestamp2004PreservesAeatEvidenceAndAdvancesQueue(): void
    {
        $db = TestDatabase::fresh();
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-2004-ISOLATED-1'));
        IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-2004-ISOLATED-2'));

        $transport = new class implements AeatTransport {
            public int $calls = 0;

            public function send(array $payload): array
            {
                ++$this->calls;
                $warning = $this->calls === 1;
                $response = [
                    'estado_envio' => $warning ? 'ParcialmenteCorrecto' : 'Correcto',
                    'estado_registro' => $warning ? 'AceptadoConErrores' : 'Correcto',
                    'csv' => 'SYNTHETIC-CSV-' . $this->calls,
                    'error_code' => $warning ? '2004' : '',
                    'duplicate' => false,
                    'requires_review' => false,
                    'flow_wait_seconds' => 60,
                    'evidence_id' => (string) ($payload['_sif_submission_attempt']['evidence_id'] ?? ''),
                    'response_sha256' => hash('sha256', 'synthetic-aeat-2004-' . $this->calls),
                    'evidence_http_status' => 200,
                ];
                return [
                    'status' => $warning ? 'ACCEPTED_WITH_ERRORS' : 'ACCEPTED',
                    'response' => $response,
                    'request_xml' => (new XmlCodec())->request($payload['aeat']),
                ];
            }
        };

        $worker = new SerialWorker($db, $transport);
        $first = $worker->runOnce();
        Assert::same('ACCEPTED_WITH_ERRORS', $first['aeat_status']);
        Assert::same('SENT', $first['queue_status']);
        Assert::same(false, $first['requires_review']);
        $queue = $db->query('SELECT * FROM fiscal_queue ORDER BY ID LIMIT 1')->fetch(\PDO::FETCH_ASSOC);
        Assert::same('2004', $queue['AEAT_ERROR_CODE']);
        Assert::same('SYNTHETIC-CSV-1', $queue['AEAT_CSV']);
        Assert::same(
            'ACCEPTED_WITH_ERRORS',
            $db->query('SELECT ESTAT_AEAT FROM factura_registres ORDER BY FISCAL_ORDER LIMIT 1')->fetchColumn()
        );
        $remoteEvidence = json_decode(
            $db->query('SELECT AEAT_RESPONSE_JSON FROM factura_registres ORDER BY FISCAL_ORDER LIMIT 1')->fetchColumn(),
            true
        );
        Assert::same('2004', $remoteEvidence['error_code']);
        Assert::same('AceptadoConErrores', $remoteEvidence['estado_registro']);
        Assert::same(
            0,
            (int) $db->query(
                "SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_ACCEPTED_WITH_ERRORS'"
            )->fetchColumn()
        );

        // Only the synthetic test clock advances; production flow control is untouched.
        $db->exec('UPDATE aeat_worker_state SET NEXT_SEND_AT = DATE_SUB(NOW(), INTERVAL 1 SECOND)');
        $second = $worker->runOnce();
        Assert::same('ACCEPTED', $second['aeat_status']);
        Assert::same('SENT', $second['queue_status']);
        Assert::same(2, $transport->calls);
        Assert::same(2, (int) $db->query("SELECT COUNT(*) FROM fiscal_queue WHERE STATUS = 'SENT'")->fetchColumn());
    }

    public function testOtherAcceptedErrorAndDuplicate2004StillCreateIncidents(): void
    {
        foreach ([['2003', false], ['2004', true]] as [$errorCode, $duplicate]) {
            $db = TestDatabase::fresh();
            IssueInvoiceTest::serviceFor($db)->issueInvoice($this->payload('AEAT-2004-NEG-' . $errorCode . '-' . (int) $duplicate));
            $transport = new class($errorCode, $duplicate) implements AeatTransport {
                public function __construct(private string $code, private bool $duplicate) {}

                public function send(array $payload): array
                {
                    return [
                        'status' => 'ACCEPTED_WITH_ERRORS',
                        'response' => [
                            'estado_envio' => 'ParcialmenteCorrecto',
                            'estado_registro' => 'AceptadoConErrores',
                            'csv' => 'SYNTHETIC-CSV',
                            'error_code' => $this->code,
                            'duplicate' => $this->duplicate,
                            'requires_review' => true,
                            'flow_wait_seconds' => 60,
                            'evidence_id' => (string) ($payload['_sif_submission_attempt']['evidence_id'] ?? ''),
                            'response_sha256' => hash('sha256', 'synthetic-aeat-other-' . $this->code),
                            'evidence_http_status' => 200,
                        ],
                        'request_xml' => (new XmlCodec())->request($payload['aeat']),
                    ];
                }
            };

            $result = (new SerialWorker($db, $transport))->runOnce();
            Assert::same(true, $result['requires_review']);
            Assert::same('SENT', $result['queue_status']);
            Assert::same(
                1,
                (int) $db->query(
                    "SELECT COUNT(*) FROM errors_verifactu WHERE TIPUS_INCIDENCIA = 'AEAT_ACCEPTED_WITH_ERRORS'"
                )->fetchColumn()
            );
        }
    }

}
