<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\PaymentActionEventRepository;
use Prisma\Sif\Repository\PaymentActionEventWriter;
use Prisma\Sif\Repository\PaymentActionTraceRepository;
use Prisma\Sif\Repository\TpvReconciliationRepository;
use Prisma\Sif\Service\PaymentActionGateway;
use Prisma\Sif\Service\PaymentActionReconciliationService;
use Prisma\Sif\Service\TpvReconciliationService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class PaymentActionReconciliationTest
{
    public function testRepeatedRequestIdsRemainUnambiguouslyPaired(): void
    {
        $db = TestDatabase::fresh();
        $gateway = $this->gateway($db);
        $gateway->run($this->context(), static fn () => ['payment_audit_changeset' => ['count' => 2]]);
        $gateway->run($this->context(), static fn () => ['idempotency_reused' => true]);
        $this->age($db);
        $report = $this->reconciler($db)->run(0, 100, 60, true);
        Assert::same(['COMPLETE', 'COMPLETE'], array_column($report['items'], 'classification'));
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        $rows = $db->query('SELECT UUID_EVENT, CHANGESET_JSON FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_ASSOC);
        Assert::same($rows[0]['UUID_EVENT'], json_decode($rows[1]['CHANGESET_JSON'], true)['_uc086']['request_event_uuid']);
        Assert::same(2, json_decode($rows[1]['CHANGESET_JSON'], true)['count']);
        Assert::same($rows[2]['UUID_EVENT'], json_decode($rows[3]['CHANGESET_JSON'], true)['_uc086']['request_event_uuid']);
    }

    public function testAnotherRetryCannotHideAnOrphanAndIncidentIsIdempotent(): void
    {
        $db = TestDatabase::fresh();
        $writer = new class implements PaymentActionEventWriter {
            public function append(\PDO $db, array $event): string {
                if ($event['is_terminal']) { throw new \RuntimeException('terminal storage offline'); }
                return (new PaymentActionEventRepository(new UuidGenerator()))->append($db, $event);
            }
        };
        Assert::throws(\RuntimeException::class, fn () => $this->gateway($db, $writer)->run(
            $this->context(), static fn () => []
        ));
        $this->gateway($db)->run($this->context(), static fn () => []);
        $this->age($db);
        $inspect = $this->reconciler($db)->run(0, 100, 60);
        Assert::same(['MISSING_TERMINAL', 'COMPLETE'], array_column($inspect['items'], 'classification'));
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        $first = $this->reconciler($db)->run(0, 100, 60, true);
        $second = $this->reconciler($db)->run(0, 100, 60, true);
        Assert::same(false, $first['items'][0]['incident_reused']);
        Assert::same(true, $second['items'][0]['incident_reused']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
        Assert::same(3, (int) $db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testGracePeriodAndKeysetPagination(): void
    {
        $db = TestDatabase::fresh();
        $gateway = $this->gateway($db);
        for ($i = 0; $i < 3; $i++) { $gateway->run($this->context(), static fn () => []); }
        Assert::same(0, $this->reconciler($db)->run(0, 1, 900)['count']);
        $this->age($db);
        $one = $this->reconciler($db)->run(0, 1, 60);
        Assert::same(true, $one['has_more']);
        $two = $this->reconciler($db)->run($one['next_after_id'], 1, 60);
        Assert::notSame($one['items'][0]['request_event_uuid'], $two['items'][0]['request_event_uuid']);
        $three = $this->reconciler($db)->run($two['next_after_id'], 1, 60);
        Assert::same(false, $three['has_more']);
        Assert::same(0, $this->reconciler($db)->run($three['next_after_id'], 1, 60)['count']);
    }

    public function testLegacyAmbiguityNeverInventsSuccess(): void
    {
        $db = TestDatabase::fresh();
        $writer = new PaymentActionEventRepository(new UuidGenerator());
        $writer->append($db, $this->context() + ['result' => 'REQUESTED', 'is_terminal' => false]);
        $writer->append($db, $this->context() + ['result' => 'SUCCEEDED', 'is_terminal' => true]);
        $this->age($db);
        Assert::same('LEGACY_MATCHED', $this->reconciler($db)->run(0, 100, 60)['items'][0]['classification']);
        $writer->append($db, $this->context() + ['result' => 'REQUESTED', 'is_terminal' => false]);
        $this->age($db);
        Assert::same(['AMBIGUOUS', 'AMBIGUOUS'], array_column($this->reconciler($db)->run(0, 100, 60)['items'], 'classification'));
    }

    public function testNewTerminalCannotCloseLegacyRequest(): void
    {
        $db = TestDatabase::fresh();
        (new PaymentActionEventRepository(new UuidGenerator()))->append(
            $db, $this->context() + ['result' => 'REQUESTED', 'is_terminal' => false]
        );
        $this->gateway($db)->run($this->context(), static fn () => []);
        $this->age($db);
        Assert::same(['MISSING_TERMINAL', 'COMPLETE'], array_column($this->reconciler($db)->run(0, 100, 60)['items'], 'classification'));
    }

    public function testLinkedRetryDoesNotMakeAnExistingLegacyPairAmbiguous(): void
    {
        $db = TestDatabase::fresh();
        $writer = new PaymentActionEventRepository(new UuidGenerator());
        $writer->append($db, $this->context() + ['result' => 'REQUESTED', 'is_terminal' => false]);
        $writer->append($db, $this->context() + ['result' => 'SUCCEEDED', 'is_terminal' => true]);
        $this->gateway($db)->run($this->context(), static fn () => []);
        $this->age($db);
        Assert::same(['LEGACY_MATCHED', 'COMPLETE'], array_column(
            $this->reconciler($db)->run(0, 100, 60)['items'], 'classification'
        ));
    }

    public function testTerminalFailureRollsBackTpvRunAndKeepsRequestedFailurePair(): void
    {
        $db = TestDatabase::fresh();
        $writer = new class implements PaymentActionEventWriter {
            public function append(\PDO $db, array $event): string {
                if ($event['result'] === 'SUCCEEDED') { throw new \RuntimeException('terminal unavailable'); }
                return (new PaymentActionEventRepository(new UuidGenerator()))->append($db, $event);
            }
        };
        $service = new TpvReconciliationService(new TransactionRunner($db), new TpvReconciliationRepository(new UuidGenerator()));
        $error = Assert::throws(\RuntimeException::class, fn () => $this->gateway($db, $writer)->run(
            $this->context(), static fn (\PDO $db) => $service->reconcileInTransaction(
                $db, str_repeat('a', 64), 'uc086-tpv', 'test-actor', 'uc086-test',
                [['ds_order' => '063000000301', 'amount' => '80.00', 'movement_type' => 'CHARGE']]
            )
        ));
        Assert::same('terminal unavailable', $error->getMessage());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM reconciliation_run')->fetchColumn());
        Assert::same(['REQUESTED', 'FAILED'], $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN));
        $this->age($db);
        Assert::same('COMPLETE', $this->reconciler($db)->run(0, 100, 60)['items'][0]['classification']);
    }

    public function testBoundsAndOuterTransactionAreRejected(): void
    {
        $db = TestDatabase::fresh();
        foreach ([[-1, 100, 60], [0, 501, 60], [0, 100, 59]] as $args) {
            Assert::throws(\Prisma\Sif\Exception\SifException::class, fn () => $this->reconciler($db)->run(...$args));
        }
        $db->beginTransaction();
        Assert::throws(\Prisma\Sif\Exception\SifException::class, fn () => $this->reconciler($db)->run());
        Assert::same(true, $db->inTransaction());
        $db->rollBack();
    }

    public function testTerminalOutageRollsBackRealChargeAndAllocation(): void
    {
        $db = TestDatabase::fresh();
        $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
            \Prisma\Sif\Tests\Support\Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
        );
        $service = new \Prisma\Sif\Service\ManualPaymentService(
            new \Prisma\Sif\Repository\ManualPaymentInvoiceRepository(),
            new \Prisma\Sif\Service\ManualPaymentPayloadBuilder(),
            new \Prisma\Sif\Service\PaymentService(new TransactionRunner($db),
                new \Prisma\Sif\Service\PaymentPayloadValidator(),
                new \Prisma\Sif\Repository\PaymentRepository(new UuidGenerator(),
                    new \Prisma\Sif\Domain\PaymentStatusCalculator()))
        );
        $error = Assert::throws(\RuntimeException::class, fn () => $this->gateway($db, $this->failSuccessWriter())->run(
            $this->context(), static fn (\PDO $db) => $service->registerByUuidInTransaction(
                $db, $invoice['uuid_factura'], ['amount' => '60.00', 'movement_date' => '2026-10-26',
                    'reference' => 'UC086-ROLLBACK', 'bank' => 'SYNTHETIC']
            )
        ));
        Assert::same('terminal unavailable', $error->getMessage());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        Assert::same('PENDING', $db->query('SELECT ESTAT_COBRAMENT FROM factura')->fetchColumn());
        Assert::same(['REQUESTED', 'FAILED'], $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testTerminalOutageRollsBackCallbackAndQueue(): void
    {
        $db = TestDatabase::fresh();
        (new \Prisma\Sif\Service\RedsysPaymentIntentService(
            new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(), new UuidGenerator()
        ))->create($db, ['ds_order' => '063000000399', 'idpag' => 700, 'source_type' => 'CURS',
            'source_id' => '700', 'expected_amount' => '80.00', 'currency' => 'EUR', 'terminal' => '1',
            'snapshot' => ['inscription' => ['ID' => 700, 'IDPAG' => 700, 'ANY' => 2026,
                'MES' => '10', 'CURS' => 'ABC', 'NOM' => 'Maria', 'COGNOMS' => 'Exemple',
                'DNI' => '12345678Z', 'A_PAGAR' => '80.00'],
                'course' => ['NOM_CURS' => 'Curs de prova'], 'payment' => ['amount' => '80.00']]]);
        $service = new \Prisma\Sif\Service\RedsysCallbackService(
            new \Prisma\Sif\Repository\RedsysPaymentIntentRepository(),
            new \Prisma\Sif\Repository\RedsysNotificationRepository(),
            new \Prisma\Sif\Repository\RedsysCallbackQueueRepository(new UuidGenerator()), new IncidentRepository()
        );
        $error = Assert::throws(\RuntimeException::class, fn () => $this->gateway($db, $this->failSuccessWriter())->run(
            $this->context(), static fn (\PDO $db) => $service->receiveAuthorizedCallbackInTransaction($db, [
                'ds_order' => '063000000399', 'amount' => '80.00', 'response_code' => '0000',
                'currency' => 'EUR', 'terminal' => '1', 'signature_version' => 'HMAC_SHA256_V1',
                'payload_hash' => str_repeat('a', 64)
            ])
        ));
        Assert::same('terminal unavailable', $error->getMessage());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(['REQUESTED', 'FAILED'], $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN));
    }

    private function failSuccessWriter(): PaymentActionEventWriter
    {
        return new class implements PaymentActionEventWriter {
            public function append(\PDO $db, array $event): string {
                if ($event['result'] === 'SUCCEEDED') { throw new \RuntimeException('terminal unavailable'); }
                return (new PaymentActionEventRepository(new UuidGenerator()))->append($db, $event);
            }
        };
    }

    public function testManualAndClaimCliPersistTraceOnSuccessReuseAndConflict(): void
    {
        foreach (['process-manual-payment.php', 'process-claim-payment.php'] as $script) {
            $db = TestDatabase::fresh();
            $invoice = IssueInvoiceTest::serviceFor($db)->issueInvoice(
                \Prisma\Sif\Tests\Support\Fixtures::invoicePayload(['emesa_abans_cobrament' => 1])
            );
            foreach (['30.00', '30.00', '31.00'] as $index => $amount) {
                $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/scripts/' . $script,
                    '--uuid-factura=' . $invoice['uuid_factura'], $amount, '2026-10-26',
                    '--reference=UC086-CLI-RECEIPT', '--bank=SYNTHETIC'],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                if (!is_resource($process)) { throw new \RuntimeException('CLI launch failed'); }
                fclose($pipes[0]);
                $output = stream_get_contents($pipes[1]);
                $error = stream_get_contents($pipes[2]);
                fclose($pipes[1]); fclose($pipes[2]);
                Assert::same($index === 2 ? 1 : 0, proc_close($process));
                Assert::same('', $error);
                $result = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
                Assert::same($index !== 2, $result['ok']);
                if ($index === 1) { Assert::same(true, $result['idempotency_reused']); }
            }
            Assert::same(['REQUESTED', 'SUCCEEDED', 'REQUESTED', 'REUSED', 'REQUESTED', 'REJECTED'],
                $db->query('SELECT RESULT FROM payment_action_event ORDER BY ID')->fetchAll(\PDO::FETCH_COLUMN));
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_allocation')->fetchColumn());
        }
    }

    public function testConcurrentReconcilersCreateOneIncidentAndJournal(): void
    {
        $db = TestDatabase::fresh();
        (new PaymentActionEventRepository(new UuidGenerator()))->append($db,
            $this->context() + ['result' => 'REQUESTED', 'is_terminal' => false,
                'changeset' => ['_uc086' => ['version' => 1, 'request_event_uuid' => null]]]
        );
        $this->age($db);
        $children = [];
        try {
            for ($i = 0; $i < 2; $i++) {
                $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/scripts/reconcile-payment-actions.php',
                    '--apply', '--minimum-age-seconds=60'],
                    [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
                if (!is_resource($process)) { throw new \RuntimeException('Could not launch reconciler'); }
                fclose($pipes[0]);
                $children[] = [$process, $pipes];
            }
            $ids = [];
            foreach ($children as [$process, $pipes]) {
                $output = stream_get_contents($pipes[1]);
                $error = stream_get_contents($pipes[2]);
                fclose($pipes[1]); fclose($pipes[2]);
                Assert::same(0, proc_close($process));
                Assert::same('', $error);
                $report = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
                Assert::same(true, $report['ok']);
                $ids[] = $report['items'][0]['incident_id'];
            }
            Assert::same($ids[0], $ids[1]);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM sif_incident_action')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_action_event')->fetchColumn());
        } finally {
            foreach ($children as [$process, $pipes]) {
                if (is_resource($process)) { proc_terminate($process); proc_close($process); }
                foreach ($pipes as $pipe) { if (is_resource($pipe)) { fclose($pipe); } }
            }
        }
    }

    private function context(): array
    {
        return ['request_id' => 'uc086-same-request', 'correlation_id' => 'uc086-test',
            'action' => 'RECONCILE', 'source_environment' => 'TEST', 'source_channel' => 'CLI',
            'actor_type' => 'PROCESS', 'actor_id' => 'test-actor', 'actor_role' => 'SYSTEM',
            'reason_code' => 'UC086_TEST', 'occurred_at' => gmdate('Y-m-d H:i:s')];
    }

    private function gateway(\PDO $db, ?PaymentActionEventWriter $writer = null): PaymentActionGateway
    {
        return new PaymentActionGateway($db, new TransactionRunner($db), $writer ?? new PaymentActionEventRepository(new UuidGenerator()));
    }

    private function reconciler(\PDO $db): PaymentActionReconciliationService
    {
        return new PaymentActionReconciliationService($db, new PaymentActionTraceRepository(), new IncidentRepository());
    }

    private function age(\PDO $db): void
    {
        // Only synthetic fixtures in sif_test*: emulate old server recording time.
        $db->exec('UPDATE payment_action_event SET RECORDED_AT = DATE_SUB(CURRENT_TIMESTAMP(6), INTERVAL 1 HOUR)');
    }
}
