<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\LegacyCourseInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysCallbackDispatcher;
use Prisma\Sif\Service\RedsysCallbackEvidenceVerifier;
use Prisma\Sif\Service\RedsysCallbackService;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysCourseInvoiceService;
use Prisma\Sif\Service\RedsysInvoicePayloadBuilder;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysCallbackEvidenceVerifierTest
{
    public function testReconstructsProcessedAsyncFlowWithoutSensitivePayloads(): void
    {
        $db = TestDatabase::fresh();
        [$callback, $worker] = $this->circuit($db);
        $this->createIntent($db, 'UC003EVIDENCE001');

        $callback->receiveCallback(
            $db,
            $this->callbackPayload('UC003EVIDENCE001'),
            true
        );
        $processed = $worker->runOne(
            $db,
            'evidence-worker',
            new \DateTimeImmutable('2030-06-19 10:00:00')
        );

        $result = (new RedsysCallbackEvidenceVerifier())->verify(
            $db,
            'UC003EVIDENCE001'
        );

        Assert::same(true, $result['ok']);
        Assert::same('CURS', $result['source_type']);
        Assert::same(
            $processed['uuid_factura'],
            $result['evidence']['uuid_factura']
        );
        Assert::same(
            $processed['uuid_payment'],
            $result['evidence']['uuid_payment']
        );
        Assert::same('PROCESSED', $result['evidence']['queue_status']);
        Assert::same(false, $result['evidence']['invoice_before_payment_reused']);
        Assert::same(1, $result['evidence']['inscription_origin_count']);
        Assert::same(0, $result['evidence']['covered_origin_count']);
        Assert::same(true, $result['checks']['invoice_origin_set_matches_snapshot']);
        Assert::same(true, $result['evidence']['origin_set_matches_snapshot']);

        $json = json_encode($result, JSON_THROW_ON_ERROR);
        foreach ([
            'SNAPSHOT_JSON',
            'RAW_PAYLOAD_JSON',
            'payload_hash',
            'signature_version',
            'merchant_key',
        ] as $forbidden) {
            if (stripos($json, $forbidden) !== false) {
                Assert::fail(
                    'UC-003 evidence must not expose sensitive/raw payload material: '
                    . $forbidden
                );
            }
        }
    }

    public function testFailsWhenPersistedInvoiceOriginsDivergeFromFrozenSnapshot(): void
    {
        $db = TestDatabase::fresh();
        [$callback, $worker] = $this->circuit($db);
        $this->createIntent($db, 'UC003EVIDENCE002');

        $callback->receiveCallback(
            $db,
            $this->callbackPayload('UC003EVIDENCE002'),
            true
        );
        $worker->runOne(
            $db,
            'evidence-worker',
            new \DateTimeImmutable('2030-06-19 10:00:00')
        );

        $db->exec(
            "UPDATE fact_rels
             SET SOURCE_ID = 999999
             WHERE SOURCE_TYPE = 'INSCRIPCIO'
               AND RELATION_TYPE = 'ORIGIN'"
        );

        $result = (new RedsysCallbackEvidenceVerifier())->verify(
            $db,
            'UC003EVIDENCE002'
        );

        Assert::same(false, $result['ok']);
        Assert::same(
            false,
            $result['checks']['invoice_origin_set_matches_snapshot']
        );
        Assert::same(
            false,
            $result['evidence']['origin_set_matches_snapshot']
        );
        Assert::same(true, in_array(
            'invoice_origin_set_matches_snapshot',
            $result['failed'],
            true
        ));
    }

    public function testUnknownOrderReturnsFailedEvidenceWithoutMutation(): void
    {
        $db = TestDatabase::fresh();
        $before = [
            'intent' => (int) $db->query(
                'SELECT COUNT(*) FROM redsys_payment_intent'
            )->fetchColumn(),
            'notification' => (int) $db->query(
                'SELECT COUNT(*) FROM redsys_notifications'
            )->fetchColumn(),
            'queue' => (int) $db->query(
                'SELECT COUNT(*) FROM redsys_callback_queue'
            )->fetchColumn(),
        ];

        $result = (new RedsysCallbackEvidenceVerifier())->verify(
            $db,
            'UC003EVIDENCE-MISSING'
        );

        Assert::same(false, $result['ok']);
        Assert::same(false, $result['checks']['intent_present']);
        Assert::same(false, $result['checks']['job_present']);

        Assert::same($before['intent'], (int) $db->query(
            'SELECT COUNT(*) FROM redsys_payment_intent'
        )->fetchColumn());
        Assert::same($before['notification'], (int) $db->query(
            'SELECT COUNT(*) FROM redsys_notifications'
        )->fetchColumn());
        Assert::same($before['queue'], (int) $db->query(
            'SELECT COUNT(*) FROM redsys_callback_queue'
        )->fetchColumn());
    }

    public function testEvidenceScriptIsReadOnlyAndHidesExceptionMessages(): void
    {
        $source = file_get_contents(
            dirname(__DIR__, 2)
            . '/scripts/verify-redsys-callback-evidence.php'
        );
        if ($source === false) {
            Assert::fail('Could not read UC-003 evidence script');
        }

        Assert::stringContainsString(
            'new RedsysCallbackEvidenceVerifier()',
            $source
        );
        Assert::stringContainsString(
            "'verification_error' => true",
            $source
        );

        foreach ([
            'INSERT INTO',
            'UPDATE ',
            'DELETE FROM',
            '$exception->getMessage()',
            'RAW_PAYLOAD_JSON',
            'SNAPSHOT_JSON',
        ] as $forbidden) {
            if (str_contains($source, $forbidden)) {
                Assert::fail(
                    'UC-003 evidence script must remain read-only/sanitized: '
                    . $forbidden
                );
            }
        }
    }

    private function circuit(\PDO $db): array
    {
        $notifications = new RedsysNotificationRepository();
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $callback = new RedsysCallbackService(
            new RedsysPaymentIntentRepository(),
            $notifications,
            $queue,
            new IncidentRepository()
        );
        $handler = new RedsysCourseInvoiceService(
            $notifications,
            new LegacyCourseSnapshotRepository(),
            new LegacyCourseInvoicePayloadBuilder(),
            new RedsysInvoicePayloadBuilder($notifications),
            IssueInvoiceTest::serviceFor($db)
        );
        $worker = new RedsysCallbackWorker(
            $queue,
            new RedsysCallbackDispatcher([$handler]),
            new IncidentRepository(),
            5
        );

        return [$callback, $worker];
    }

    private function createIntent(\PDO $db, string $dsOrder): void
    {
        (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        ))->create($db, [
            'ds_order' => $dsOrder,
            'idpag' => 400,
            'source_type' => 'CURS',
            'source_id' => '410',
            'expected_amount' => '95.50',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => [
                'inscription' => [
                    'ID' => 410,
                    'IDPAG' => 400,
                    'ANY' => 2026,
                    'MES' => '07',
                    'CURS' => 'LM',
                    'NOM' => 'Joan',
                    'COGNOMS' => 'Mostra',
                    'DNI' => '87654321Z',
                    'A_PAGAR' => '95.50',
                    'FACTURA_RELACIONADA' => 810,
                ],
                'course' => [
                    'NOM_CURS' => 'Llenguatge musical',
                ],
                'payment' => [
                    'idpag' => 400,
                    'amount' => '95.50',
                ],
            ],
        ]);
    }

    private function callbackPayload(string $dsOrder): array
    {
        return [
            'ds_order' => $dsOrder,
            'amount' => '95.50',
            'response_code' => '0000',
            'currency_code' => '978',
            'currency' => 'EUR',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => hash('sha256', $dsOrder),
        ];
    }
}
