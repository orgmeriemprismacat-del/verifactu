<?php
declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\StaleRedsysJobClaimException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\RedsysSignedCallbackEvidenceRepository;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysJobProcessor;
use Prisma\Sif\Service\RedsysOrderCriticalSection;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

/** Real MySQL tests. Run only against the isolated TestDatabase schema. */
final class RedsysIngressRecoveryTest
{
    public function testRetiredKeyQuarantineIsVisibleAtFirstCommit(): void
    {
        $db = TestDatabase::fresh();
        $journal = new RedsysSignedCallbackEvidenceRepository();
        $receipt = $this->receipt();
        $first = $journal->archiveVerified($db, $receipt, true);
        Assert::same(true, $first['review_required']);
        // No markReview/incident call: another connection must already see review.
        $other = TestDatabase::connect();
        Assert::same('REVIEW_REQUIRED', $other->query(
            'SELECT STATUS FROM redsys_signed_callback_evidence LIMIT 1'
        )->fetchColumn());
        $replay = $journal->archiveVerified($other, $receipt);
        Assert::same(true, $replay['duplicate']);
        Assert::same(true, $replay['review_required']);
        Assert::same(0, (int) $other->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $other->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testRetiredKeyReplayEscalatesWithoutOverwritingSignedBytes(): void
    {
        $db = TestDatabase::fresh();
        $journal = new RedsysSignedCallbackEvidenceRepository();
        $receipt = $this->receipt();
        $journal->archiveVerified($db, $receipt);
        $before = $db->query('SELECT SIGNED_PAYLOAD_JSON FROM redsys_signed_callback_evidence')->fetchColumn();
        $result = $journal->archiveVerified($db, $receipt, true);
        Assert::same(true, $result['duplicate']);
        Assert::same(true, $result['review_required']);
        Assert::same(true, $journal->archiveVerified($db, $receipt)['review_required']);
        Assert::same($before, $db->query('SELECT SIGNED_PAYLOAD_JSON FROM redsys_signed_callback_evidence')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_signed_callback_evidence')->fetchColumn());
    }

    public function testBothReapersRespectLiveOrderLockAndRecoverAfterRelease(): void
    {
        $db = TestDatabase::fresh();
        $other = TestDatabase::connect();
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $this->queuedJob($db, '1234LEASE901');
        $now = new \DateTimeImmutable('2030-06-19T10:00:00Z');
        $claim = $queue->claimByDsOrder($db, '1234LEASE901', 'worker-live', $now->modify('-1 hour'));
        $lock = RedsysOrderCriticalSection::acquire($db, '1234LEASE901', 0);
        try {
            Assert::same(0, $queue->recoverStaleLockByDsOrder($other, '1234LEASE901', $now));
            Assert::same(0, $queue->recoverStaleLocks($other, $now));
            $queue->assertClaimOwned($db, (int) $claim['ID'], 'worker-live', 1);
            Assert::same('PROCESSING', $queue->findByNotificationId($other, (int) $claim['NOTIFICATION_ID'])['STATUS']);
        } finally {
            RedsysOrderCriticalSection::release($db, $lock);
        }
        Assert::same(1, $queue->recoverStaleLocks($other, $now));
        Assert::same('RETRY', $queue->findByNotificationId($db, (int) $claim['NOTIFICATION_ID'])['STATUS']);
    }

    public function testResumedSupersededWorkerNeverInvokesProcessor(): void
    {
        $db = TestDatabase::fresh();
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $this->queuedJob($db, '1234LEASE902');
        $now = new \DateTimeImmutable('2030-06-19T10:00:00Z');
        $old = $queue->claimByDsOrder($db, '1234LEASE902', 'worker-reused', $now->modify('-1 hour'));
        Assert::same(1, $queue->recoverStaleLockByDsOrder($db, '1234LEASE902', $now));
        $current = $queue->claimByDsOrder($db, '1234LEASE902', 'worker-reused', $now);
        $processor = new class implements RedsysJobProcessor {
            public int $calls = 0;
            public function process(\PDO $sifDb, array $job): array
            {
                $this->calls++;
                return ['ok' => true,
                    'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                    'uuid_payment' => '22222222-2222-4222-8222-222222222222'];
            }
        };
        $worker = new RedsysCallbackWorker($queue, $processor, new IncidentRepository(), 5);
        // Simulate resuming AFTER another worker recovered/reclaimed the job.
        Assert::throws(StaleRedsysJobClaimException::class, static function () use ($worker, $db, $old, $now): void {
            (new \ReflectionMethod($worker, 'processClaimedJob'))->invoke($worker, $db, $old, $now);
        });
        Assert::same(0, $processor->calls);
        $queue->assertClaimOwned($db, (int) $current['ID'], 'worker-reused', 2);
        Assert::same('PROCESSING', $queue->findByNotificationId($db, (int) $current['NOTIFICATION_ID'])['STATUS']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testSharedReviewEvidenceBlocksProcessorBeforeAnyFiscalOrEconomicWrite(): void
    {
        $db = TestDatabase::fresh();
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $order = '1234PACK901';
        $this->queuedSharedJob($db, $order, 'PACK');
        $receipt = $this->receiptFor($order);
        (new RedsysSignedCallbackEvidenceRepository())->archiveVerified($db, $receipt, true);

        $processor = new class implements RedsysJobProcessor {
            public int $calls = 0;
            public function process(\PDO $sifDb, array $job): array
            {
                $this->calls++;
                return ['ok' => true,
                    'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                    'uuid_payment' => '22222222-2222-4222-8222-222222222222'];
            }
        };
        $worker = new RedsysCallbackWorker($queue, $processor, new IncidentRepository(), 5);
        $result = $worker->runOneForDsOrder(
            $db, $order, 'worker-shared-review', new \DateTimeImmutable('2030-06-19T10:00:00Z')
        );

        Assert::same(0, $processor->calls);
        Assert::same('INCIDENT', $result['status']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testSharedRevokedIntentBlocksProcessorBeforeAnyFiscalOrEconomicWrite(): void
    {
        $db = TestDatabase::fresh();
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $order = '1234GRUP902';
        $intent = $this->queuedSharedJob($db, $order, 'GRUP');
        $receipt = $this->receiptFor($order);
        (new RedsysSignedCallbackEvidenceRepository())->archiveVerified($db, $receipt);
        $db->prepare(
            'INSERT INTO redsys_payment_intent_revocation
                (UUID_INTENT, DS_ORDER, IDPAG, SOURCE_TYPE, SOURCE_ID,
                 REASON_CODE, ACTOR_ID, REVOKED_AT)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(6))'
        )->execute([
            $intent['uuid_intent'], $order, 700, 'GRUP', '700',
            'ADMIN_INVALIDATION', 'integration-test',
        ]);

        $processor = new class implements RedsysJobProcessor {
            public int $calls = 0;
            public function process(\PDO $sifDb, array $job): array
            {
                $this->calls++;
                return ['ok' => true,
                    'uuid_factura' => '11111111-1111-4111-8111-111111111111',
                    'uuid_payment' => '22222222-2222-4222-8222-222222222222'];
            }
        };
        $worker = new RedsysCallbackWorker($queue, $processor, new IncidentRepository(), 5);
        $result = $worker->runOneForDsOrder(
            $db, $order, 'worker-shared-revoked', new \DateTimeImmutable('2030-06-19T10:00:00Z')
        );

        Assert::same(0, $processor->calls);
        Assert::same('INCIDENT', $result['status']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    private function receipt(): array
    {
        // Fixture at the already-verified repository boundary, not a MAC test.
        $parameters = base64_encode('{"Ds_Order":"1234OLD901","Ds_Amount":"1990"}');
        return [
            'ds_order' => '1234OLD901', 'amount' => '19.90', 'response_code' => '0000',
            'signature_version' => 'HMAC_SHA256_V1', 'payload_hash' => hash('sha256', $parameters),
            'currency' => 'EUR', 'terminal' => '1', 'merchant_code' => '123456789',
            'redsys' => ['merchant_parameters' => $parameters, 'received_signature' => 'fixture-mac'],
        ];
    }

    private function receiptFor(string $order): array
    {
        $receipt = $this->receipt();
        $parameters = base64_encode(json_encode([
            'Ds_Order' => $order,
            'Ds_Amount' => '8000',
            'Ds_Response' => '0000',
        ], JSON_THROW_ON_ERROR));
        $receipt['ds_order'] = $order;
        $receipt['amount'] = '80.00';
        $receipt['payload_hash'] = hash('sha256', $parameters);
        $receipt['redsys']['merchant_parameters'] = $parameters;
        return $receipt;
    }

    private function queuedSharedJob(\PDO $db, string $order, string $source): array
    {
        $intent = (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(), new UuidGenerator()
        ))->create($db, [
            'ds_order' => $order, 'idpag' => 700,
            'source_type' => $source, 'source_id' => '700',
            'expected_amount' => '80.00', 'currency' => 'EUR', 'terminal' => '1',
            'snapshot' => [
                'operation' => ['uuid' => '11111111-1111-4111-8111-111111111111'],
                'payment' => ['idpag' => 700, 'amount' => '80.00'],
            ],
        ]);
        $receipt = $this->receiptFor($order);
        $notification = (new RedsysNotificationRepository())->recordReceived(
            $db, $order, 700, '80.00', '0000', true,
            [
                'source' => 'shared-worker-guard-test',
                'signature_version' => 'HMAC_SHA256_V1',
                'payload_hash' => $receipt['payload_hash'],
            ],
            'VALIDATED'
        );
        (new RedsysCallbackQueueRepository(new UuidGenerator()))->enqueue(
            $db, (int) $notification['notification_id'], $intent['uuid_intent']
        );
        return $intent;
    }

    private function queuedJob(\PDO $db, string $order): void
    {
        $intent = (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(), new UuidGenerator()
        ))->create($db, [
            'ds_order' => $order, 'idpag' => 700, 'source_type' => 'CURS', 'source_id' => '700',
            'expected_amount' => '80.00', 'currency' => 'EUR', 'terminal' => '1',
            'snapshot' => [
                'inscription' => ['ID' => 700, 'IDPAG' => 700, 'ANY' => 2026, 'MES' => '10',
                    'CURS' => 'ABC', 'NOM' => 'Maria', 'COGNOMS' => 'Exemple',
                    'DNI' => '12345678Z', 'A_PAGAR' => '80.00'],
                'course' => ['NOM_CURS' => 'Curs de prova'], 'payment' => ['amount' => '80.00'],
            ],
        ]);
        $notification = (new RedsysNotificationRepository())->recordReceived(
            $db, $order, 700, '80.00', '0000', true, ['source' => 'test'], 'VALIDATED'
        );
        (new RedsysCallbackQueueRepository(new UuidGenerator()))->enqueue(
            $db, (int) $notification['notification_id'], $intent['uuid_intent']
        );
    }
}
