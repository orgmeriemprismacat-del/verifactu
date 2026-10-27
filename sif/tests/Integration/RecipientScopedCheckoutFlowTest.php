<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Service\InvoicePayloadValidator;
use Prisma\Sif\Service\SharedInstallmentFiscalLineBuilder;
use Prisma\Sif\Service\SharedRecipientPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RecipientScopedCheckoutFixture as Fixture;
use Prisma\Sif\Tests\Support\TestDatabase;

/** Runs the public intent and settlement services against isolated MySQL. */
final class RecipientScopedCheckoutFlowTest
{
    public function testTwoRecipientsUseTwoOrdersWithinOneGroupPurchase(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $first = $this->create($db, $service, 'GRUP', $snapshot, [751], '120.00', '12345678Z', 'UC088|GROUP|A');
            $settledA = $this->settle($db, $first, 950, '120.00');
            $second = $this->create($db, $service, 'GRUP', $snapshot, [752], '80.00', '87654321X', 'UC088|GROUP|B');
            $settledB = $this->settle($db, $second, 950, '80.00');

            Assert::same(false, $first['ds_order'] === $second['ds_order']);
            Assert::same(false, $settledA['uuid_payment'] === $settledB['uuid_payment']);
            Assert::same(2, $this->count($db, 'payment_transaction'));
            Assert::same(2, $this->count($db, 'factura'));
            Assert::same(1, (int) $db->query('SELECT COUNT(DISTINCT IDPAG) FROM payment_transaction')->fetchColumn());
            Assert::same('200.00', (string) $db->query('SELECT SUM(IMPORT) FROM payment_transaction')->fetchColumn());
            Assert::same(['12345678Z', '87654321X'], $db->query('SELECT BILLING_NIF_CIF FROM factura ORDER BY BILLING_NIF_CIF')->fetchAll(\PDO::FETCH_COLUMN));
            Assert::same(2, $this->count($db, 'operation_line_invoice_link'));
            Assert::same(2, $this->count($db, 'enrollment_fund_movement'));
            Assert::same(2, $this->count($db, 'fiscal_queue'));
        });
    }

    public function testOneRecipientCanPayTwoEnrollmentLinesInOneInvoiceAndCharge(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $created = $this->create($db, $service, 'GRUP', $snapshot, [751, 752], '200.00', '12345678Z', 'UC088|MULTILINE|FULL');
            $this->settle($db, $created, 950, '200.00');
            Assert::same(1, $this->count($db, 'factura'));
            Assert::same(2, $this->count($db, 'factura_linia'));
            Assert::same(1, $this->count($db, 'payment_transaction'));
            Assert::same(1, $this->count($db, 'payment_allocation'));
            Assert::same(2, $this->count($db, 'operation_line_invoice_link'));
            Assert::same(2, $this->count($db, 'enrollment_fund_movement'));
        });
    }

    public function testMultilinePartialReceiptKeepsOnlyTheRemainingEnrollmentDebt(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $first = $this->create($db, $service, 'GRUP', $snapshot, [751, 752], '150.00', '12345678Z', 'UC088|MULTILINE|PART');
            $this->settle($db, $first, 950, '150.00');
            Assert::same(1, $this->count($db, 'factura'));
            Assert::same(2, $this->count($db, 'factura_linia'));
            $second = $this->create($db, $service, 'GRUP', $snapshot, [752], '50.00', '12345678Z', 'UC088|MULTILINE|REST');
            $this->settle($db, $second, 950, '50.00');
            Assert::same(2, $this->count($db, 'factura'));
            Assert::same(2, $this->count($db, 'payment_transaction'));
            Assert::same(3, $this->count($db, 'enrollment_fund_movement'));
            Assert::same('200.00', (string) $db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
            Assert::same('200.00', (string) $db->query('SELECT SUM(IMPORT) FROM payment_transaction')->fetchColumn());
        });
    }

    public function testDiscountCentsAreNotLostOrAppliedTwiceAcrossFractions(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $snapshot = Fixture::packSnapshot();
            $snapshot['items'][0]['inscription'] = array_replace($snapshot['items'][0]['inscription'], [
                'IMPORT_BASE' => '100.01', 'DESC_IMPORT' => '20.01', 'TOTAL' => '80.00', 'A_PAGAR' => '80.00',
                'discount_origin' => 'PACK', 'discount_text' => 'Descompte pack de prova',
            ]);
            $service = new SharedRecipientPaymentIntentService();
            foreach (['0.01', '79.99'] as $index => $amount) {
                $created = $this->create($db, $service, 'PACK', $snapshot, [751], $amount, '12345678Z', 'UC088|DISCOUNT|' . $index);
                $this->settle($db, $created, 960, $amount);
            }
            Assert::same(2, $this->count($db, 'factura'));
            Assert::same('80.00', (string) $db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
            Assert::same('100.01', (string) $db->query('SELECT SUM(IMPORT_BASE) FROM factura')->fetchColumn());
            Assert::same('20.01', (string) $db->query('SELECT SUM(DESC_IMPORT) FROM factura')->fetchColumn());
            Assert::same('80.00', (string) $db->query('SELECT SUM(IMPORT) FROM payment_transaction')->fetchColumn());
            Assert::same('80.00', (string) $db->query('SELECT SUM(LINKED_AMOUNT) FROM operation_line_invoice_link')->fetchColumn());
        });
    }

    public function testPartialPackReceiptsPreservePerRecipientBalances(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::packSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            foreach ([
                [[751], '50.00', '12345678Z', 'UC088|PACK|A1'],
                [[751], '70.00', '12345678Z', 'UC088|PACK|A2'],
                [[752], '80.00', '87654321X', 'UC088|PACK|B'],
            ] as [$ids, $amount, $nif, $key]) {
                $created = $this->create($db, $service, 'PACK', $snapshot, $ids, $amount, $nif, $key);
                $this->settle($db, $created, 960, $amount);
            }
            Assert::same(3, $this->count($db, 'payment_transaction'));
            Assert::same(3, $this->count($db, 'factura'));
            Assert::same('200.00', (string) $db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
            Assert::same('200.00', (string) $db->query('SELECT SUM(IMPORT) FROM payment_transaction')->fetchColumn());
            Assert::same('200.00', (string) $db->query('SELECT SUM(LINKED_AMOUNT) FROM operation_line_invoice_link')->fetchColumn());
            Assert::throws(SifException::class, fn () => $this->create(
                $db, $service, 'PACK', $snapshot, [751], '0.01', '12345678Z', 'UC088|PACK|EXCESS'
            ), 409);
            Assert::same(3, $this->count($db, 'redsys_payment_intent'));
        });
    }

    public function testPendingRequestAndSettledRequestAreIdempotent(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $request = Fixture::request($service, $db, 'GRUP', $snapshot, [751], '40.00', '12345678Z', 'UC088|REPLAY');
            $first = $service->create($db, $request, $snapshot);
            $pendingReplay = $service->create($db, $request, $snapshot);
            Assert::same($first['ds_order'], $pendingReplay['ds_order']);
            Assert::same(1, $this->count($db, 'redsys_payment_intent'));
            $paid = $this->settle($db, $first, 950, '40.00');
            $paidReplay = IssueInvoiceTest::serviceFor($db)->settleRecipientScopedConfirmedReceipt(
                $first['uuid_operation'], $first['ds_order']
            );
            Assert::same(true, $paidReplay['idempotency_reused']);
            Assert::same($paid['uuid_payment'], $paidReplay['uuid_payment']);
            $requestReplay = $service->create($db, $request, $snapshot);
            Assert::same($first['ds_order'], $requestReplay['ds_order']);
            Assert::same(1, $this->count($db, 'redsys_payment_intent'));
            Assert::same(1, $this->count($db, 'payment_transaction'));
            Assert::same(1, $this->count($db, 'factura'));
            $this->create($db, $service, 'GRUP', $snapshot, [752], '80.00', '87654321X', 'UC088|REPLAY|OTHER-PENDING');
            $whileOtherPending = IssueInvoiceTest::serviceFor($db)->settleRecipientScopedConfirmedReceipt(
                $first['uuid_operation'], $first['ds_order']
            );
            Assert::same($paid['uuid_payment'], $whileOtherPending['uuid_payment']);
            Assert::same(true, $whileOtherPending['idempotency_reused']);
            Assert::same(2, $this->count($db, 'redsys_payment_intent'));
            Assert::same(1, $this->count($db, 'payment_transaction'));
        });
    }

    public function testPriorInvoiceIsCollectedWithoutDuplicateFiscalCoverage(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $first = $this->create($db, $service, 'GRUP', $snapshot, [751], '40.00', '12345678Z', 'UC088|PREINVOICE|FIRST');
            $this->settle($db, $first, 950, '40.00');
            $preinvoice = $this->preinvoice($db, $first['uuid_operation'], 751, '80.00');
            $second = $this->create($db, $service, 'GRUP', $snapshot, [751], '80.00', '12345678Z', 'UC088|PREINVOICE|SECOND');
            $paid = $this->settle($db, $second, 950, '80.00');
            Assert::same(2, $this->count($db, 'factura'));
            Assert::same(2, $this->count($db, 'payment_transaction'));
            Assert::same('120.00', (string) $db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
            Assert::same('120.00', (string) $db->query('SELECT SUM(LINKED_AMOUNT) FROM operation_line_invoice_link')->fetchColumn());
            $allocated = $db->prepare('SELECT IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? AND UUID_FACTURA=?');
            $allocated->execute([$paid['uuid_payment'], $preinvoice]);
            Assert::same('80.00', (string) $allocated->fetchColumn());
        });
    }

    public function testOneReceiptCanCollectOldInvoiceAndIssueOnlyUncoveredRemainder(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $first = $this->create($db, $service, 'GRUP', $snapshot, [751], '20.00', '12345678Z', 'UC088|MIXED|FIRST');
            $this->settle($db, $first, 950, '20.00');
            $preinvoice = $this->preinvoice($db, $first['uuid_operation'], 751, '30.00');
            $second = $this->create($db, $service, 'GRUP', $snapshot, [751], '100.00', '12345678Z', 'UC088|MIXED|SECOND');
            $paid = $this->settle($db, $second, 950, '100.00');
            Assert::same(2, count($paid['invoice_allocations']));
            $rows = $db->prepare('SELECT UUID_FACTURA,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA');
            $rows->execute([$paid['uuid_payment']]);
            $allocations = $rows->fetchAll(\PDO::FETCH_KEY_PAIR);
            Assert::same('30.00', $allocations[$preinvoice]);
            Assert::same('70.00', $allocations[$paid['new_invoice_uuid']]);
            Assert::same(3, $this->count($db, 'factura'));
            Assert::same(2, $this->count($db, 'payment_transaction'));
            Assert::same('120.00', (string) $db->query('SELECT SUM(TOTAL) FROM factura')->fetchColumn());
            Assert::same('120.00', (string) $db->query('SELECT SUM(IMPORT) FROM payment_transaction')->fetchColumn());
        });
    }

    public function testPostcommitProjectionFailureRetriesWithoutMintingMoneyAgain(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh(); $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $created = $this->create($db, $service, 'GRUP', $snapshot, [751], '120.00', '12345678Z', 'UC088|POSTCOMMIT');
            Fixture::approvedReceipt($db, $created['ds_order'], 950, '120.00');
            $retry = Fixture::runWorker($db, $created['ds_order'],
                static function (): void { throw new \RuntimeException('synthetic postcommit projection outage'); }, false);
            Assert::same('RETRY', $retry['status']);
            Assert::same(1, $this->count($db, 'factura'));
            Assert::same(1, $this->count($db, 'payment_transaction'));
            Assert::same(1, $this->count($db, 'notification_outbox'));
            Assert::same('SETTLED', (string) $db->query('SELECT STATUS FROM shared_recipient_payment_request')->fetchColumn());
            $replayed = Fixture::runWorker($db, $created['ds_order'], null, true, new \DateTimeImmutable('+2 minutes'));
            Assert::same(true, $replayed['idempotency_reused']);
            Assert::same(1, $this->count($db, 'factura'));
            Assert::same(1, $this->count($db, 'payment_transaction'));
            Assert::same(1, $this->count($db, 'notification_outbox'));
            Assert::same('PROCESSED', (string) $db->query('SELECT STATUS FROM redsys_callback_queue')->fetchColumn());
        });
    }

    public function testFiscalAndPaymentWritesRollBackWhenCommitHookFails(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $created = $this->create($db, $service, 'GRUP', $snapshot, [751], '120.00', '12345678Z', 'UC088|ROLLBACK');
            Fixture::approvedReceipt($db, $created['ds_order'], 950, '120.00');
            Assert::throws(\RuntimeException::class, fn () => IssueInvoiceTest::serviceFor($db)->settleRecipientScopedConfirmedReceipt(
                $created['uuid_operation'], $created['ds_order'],
                static function (): void { throw new \RuntimeException('synthetic outbox outage'); }
            ));
            foreach (['factura', 'factura_linia', 'factura_registres', 'fiscal_queue',
                'payment_transaction', 'payment_allocation', 'operation_line_invoice_link',
                'enrollment_fund_movement', 'shared_receipt_fund_ownership'] as $table) {
                Assert::same(0, $this->count($db, $table));
            }
            Assert::same(1, $this->count($db, 'redsys_payment_intent'));
            Assert::same(1, $this->count($db, 'redsys_notifications'));
            $result = IssueInvoiceTest::serviceFor($db)->settleRecipientScopedConfirmedReceipt($created['uuid_operation'], $created['ds_order']);
            Assert::same(true, $result['ok']);
            Assert::same(1, $this->count($db, 'payment_transaction'));
        });
    }

    public function testConfirmationCannotSubstituteSelectedEnrollmentOrAmount(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $request = Fixture::request($service, $db, 'GRUP', $snapshot, [751], '40.00', '12345678Z', 'UC088|BAD-SCOPE');
            foreach (['inscription_ids' => [752], 'receipt_amount' => '41.00', 'recipient_key' => 'NIF:87654321X'] as $field => $value) {
                $wrong = $request;
                $wrong['billing_confirmation']['recipient_payment_scope'][$field] = $value;
                Assert::throws(SifException::class, fn () => $service->create($db, $wrong, $snapshot), 409);
            }
            Assert::same(0, $this->count($db, 'redsys_payment_intent'));
            Assert::same(0, $this->count($db, 'payment_transaction'));
        });
    }

    public function testConfirmedRecipientCannotChangeOnLaterReceipt(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $first = $this->create($db, $service, 'GRUP', $snapshot, [751], '40.00', '12345678Z', 'UC088|BOUND|FIRST');
            $this->settle($db, $first, 950, '40.00');
            Assert::throws(SifException::class, fn () => $this->create(
                $db, $service, 'GRUP', $snapshot, [751], '80.00', '87654321X', 'UC088|BOUND|OTHER'
            ), 409);
            Assert::same(1, $this->count($db, 'redsys_payment_intent'));
            Assert::same(1, $this->count($db, 'payment_transaction'));
        });
    }

    public function testUnverifiedOrMismatchedBankEvidenceCannotIssue(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $created = $this->create($db, $service, 'GRUP', $snapshot, [751], '120.00', '12345678Z', 'UC088|BAD-BANK');
            $issuer = IssueInvoiceTest::serviceFor($db);
            Assert::throws(SifException::class, fn () => $issuer->settleRecipientScopedConfirmedReceipt($created['uuid_operation'], $created['ds_order']), 409);
            Fixture::approvedReceipt($db, $created['ds_order'], 950, '120.00');
            $db->prepare('UPDATE redsys_notifications SET IMPORT=? WHERE DS_ORDER=?')->execute(['119.99', $created['ds_order']]);
            Assert::throws(SifException::class, fn () => $issuer->settleRecipientScopedConfirmedReceipt($created['uuid_operation'], $created['ds_order']), 409);
            $db->prepare('UPDATE redsys_notifications SET IMPORT=?,SIGNATURE_VALID=0 WHERE DS_ORDER=?')->execute(['120.00', $created['ds_order']]);
            Assert::throws(SifException::class, fn () => $issuer->settleRecipientScopedConfirmedReceipt($created['uuid_operation'], $created['ds_order']), 409);
            Assert::same(0, $this->count($db, 'payment_transaction'));
            Assert::same(0, $this->count($db, 'factura'));
        });
    }

    public function testConcurrentEquivalentRequestsReserveOneBankOrder(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $request = Fixture::request($service, $db, 'GRUP', $snapshot, [751], '120.00', '12345678Z', 'UC088|RACE|SAME');
            $operation = (string) $db->query('SELECT UUID_OPERATION FROM commercial_operation')->fetchColumn();
            $command = ['action' => 'create', 'request' => $request, 'snapshot' => $snapshot];
            $results = $this->race($db, $operation, [$command, $command]);
            Assert::same(true, $results[0]['ok']);
            Assert::same(true, $results[1]['ok']);
            Assert::same($results[0]['result']['ds_order'], $results[1]['result']['ds_order']);
            Assert::same(1, $this->count($db, 'redsys_payment_intent'));
            Assert::same(1, $this->count($db, 'shared_recipient_payment_request'));
            Assert::same(0, $this->count($db, 'payment_transaction'));
        });
    }

    public function testSignedBankDeclineAllowsANewIndependentAttempt(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $first = $this->create($db, $service, 'GRUP', $snapshot, [751], '120.00', '12345678Z', 'UC088|DECLINED|FIRST');
            Fixture::declinedReceipt($db, $first['ds_order'], 950, '120.00');
            Assert::same(0, $this->count($db, 'payment_transaction'));
            Assert::same(0, $this->count($db, 'redsys_callback_queue'));
            $second = $this->create($db, $service, 'GRUP', $snapshot, [751], '120.00', '12345678Z', 'UC088|DECLINED|RETRY');
            Assert::same(false, $first['ds_order'] === $second['ds_order']);
            $this->settle($db, $second, 950, '120.00');
            Assert::same(2, $this->count($db, 'redsys_payment_intent'));
            Assert::same(1, $this->count($db, 'payment_transaction'));
            Assert::same(1, $this->count($db, 'factura'));
        });
    }

    public function testLateContradictoryBankApprovalBlocksFurtherAutomaticMoney(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $first = $this->create($db, $service, 'GRUP', $snapshot, [751], '120.00', '12345678Z', 'UC088|LATE|DECLINE');
            Fixture::declinedReceipt($db, $first['ds_order'], 950, '120.00');
            $second = $this->create($db, $service, 'GRUP', $snapshot, [751], '120.00', '12345678Z', 'UC088|LATE|RETRY');
            Assert::throws(SifException::class, fn () => Fixture::approvedReceipt($db, $first['ds_order'], 950, '120.00'), 409);
            Fixture::approvedReceipt($db, $second['ds_order'], 950, '120.00');
            Assert::throws(SifException::class, fn () => IssueInvoiceTest::serviceFor($db)->settleRecipientScopedConfirmedReceipt($second['uuid_operation'], $second['ds_order']), 409);
            Assert::same(0, $this->count($db, 'payment_transaction'));
            Assert::same(0, $this->count($db, 'factura'));
            Assert::same(3, $this->count($db, 'redsys_signed_callback_evidence'));
        });
    }

    public function testConcurrentConflictingRequestsCannotDoubleReserveOneBalance(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $request = Fixture::request($service, $db, 'GRUP', $snapshot, [751], '120.00', '12345678Z', 'UC088|RACE|FIRST');
            $other = $request;
            $other['request_key'] = hash('sha256', 'UC088|RACE|COMPETING');
            $operation = (string) $db->query('SELECT UUID_OPERATION FROM commercial_operation')->fetchColumn();
            $results = $this->race($db, $operation, [
                ['action' => 'create', 'request' => $request, 'snapshot' => $snapshot],
                ['action' => 'create', 'request' => $other, 'snapshot' => $snapshot],
            ]);
            $success = array_values(array_filter($results, static fn ($result) => $result['ok'] === true));
            $failure = array_values(array_filter($results, static fn ($result) => $result['ok'] === false));
            Assert::same(1, count($success));
            Assert::same(1, count($failure));
            Assert::same(409, $failure[0]['code']);
            Assert::same(1, $this->count($db, 'redsys_payment_intent'));
            Assert::same(1, $this->count($db, 'shared_recipient_payment_request'));
            Assert::same(0, $this->count($db, 'payment_transaction'));
        });
    }

    public function testConcurrentCallbackReplaysDoNotDuplicateFiscalOrEconomicGraph(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $service = new SharedRecipientPaymentIntentService();
            $created = $this->create($db, $service, 'GRUP', $snapshot, [751], '120.00', '12345678Z', 'UC088|RACE|SETTLE');
            Fixture::approvedReceipt($db, $created['ds_order'], 950, '120.00');
            $command = ['action' => 'settle', 'uuid_operation' => $created['uuid_operation'], 'ds_order' => $created['ds_order']];
            $results = $this->race($db, $created['uuid_operation'], [$command, $command]);
            Assert::same(true, $results[0]['ok']);
            Assert::same(true, $results[1]['ok']);
            Assert::same($results[0]['result']['uuid_payment'], $results[1]['result']['uuid_payment']);
            Assert::same($results[0]['result']['new_invoice_uuid'], $results[1]['result']['new_invoice_uuid']);
            Assert::same(1, $this->count($db, 'payment_transaction'));
            Assert::same(1, $this->count($db, 'factura'));
            Assert::same(1, $this->count($db, 'factura_registres'));
            Assert::same(1, $this->count($db, 'payment_allocation'));
            Assert::same(1, $this->count($db, 'operation_line_invoice_link'));
            Assert::same(1, $this->count($db, 'enrollment_fund_movement'));
        });
    }

    /**
     * Two native PHP processes contend on the same commercial-row lock.
     * The parent holds it until BOTH workers report readiness, then releases
     * them together. There is no sequential imitation of concurrency here.
     *
     * @return list<array<string,mixed>>
     */
    private function race(\PDO $db, string $operation, array $commands): array
    {
        if (!function_exists('proc_open')) throw new \RuntimeException('Concurrent UC088 tests require proc_open');
        $directory = sys_get_temp_dir() . '/uc088-race-' . bin2hex(random_bytes(8));
        if (!mkdir($directory, 0700)) throw new \RuntimeException('Cannot create isolated concurrent fixture');
        $bootstrap = var_export(dirname(__DIR__) . '/bootstrap.php', true);
        $worker = $directory . '/worker.php';
        file_put_contents($worker, '<?php require ' . $bootstrap . ';' . <<<'PHP'

$input=json_decode(file_get_contents($argv[1]),true,512,JSON_THROW_ON_ERROR);
try{
 $db=\Prisma\Sif\Tests\Support\TestDatabase::connect();
 echo "READY\n";flush();
 $result=\Prisma\Sif\Tests\Support\RecipientScopedCheckoutFixture::withRuntime(function()use($db,$input){
  if($input['action']==='create')return(new \Prisma\Sif\Service\SharedRecipientPaymentIntentService())->create($db,$input['request'],$input['snapshot']);
  return \Prisma\Sif\Tests\Integration\IssueInvoiceTest::serviceFor($db)->settleRecipientScopedConfirmedReceipt($input['uuid_operation'],$input['ds_order']);
 });
 echo json_encode(['ok'=>true,'result'=>$result],JSON_THROW_ON_ERROR)."\n";
}catch(\Throwable $error){echo json_encode(['ok'=>false,'code'=>$error->getCode(),'class'=>get_class($error),'message'=>$error->getMessage()],JSON_THROW_ON_ERROR)."\n";}
PHP
        );
        $workers = [];
        $deadline = microtime(true) + 25;
        try {
            $db->beginTransaction();
            $db->prepare('SELECT UUID_OPERATION FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE')->execute([$operation]);
            foreach ($commands as $index => $command) {
                $inputFile = $directory . '/input-' . $index . '.json';
                file_put_contents($inputFile, json_encode($command, JSON_THROW_ON_ERROR));
                $process = proc_open([PHP_BINARY, $worker, $inputFile], [
                    0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w'],
                ], $pipes);
                if (!is_resource($process)) throw new \RuntimeException('Cannot start concurrent native PHP');
                fclose($pipes[0]);
                stream_set_blocking($pipes[1], false); stream_set_blocking($pipes[2], false);
                $workers[] = ['process' => $process, 'out' => $pipes[1], 'err' => $pipes[2], 'stdout' => '', 'stderr' => ''];
            }
            do {
                $ready = 0;
                foreach ($workers as &$state) {
                    $state['stdout'] .= stream_get_contents($state['out']);
                    $state['stderr'] .= stream_get_contents($state['err']);
                    if (str_contains($state['stdout'], "READY\n")) ++$ready;
                }
                unset($state);
                if ($ready === count($workers)) break;
                if (microtime(true) > $deadline) throw new \RuntimeException('Concurrent workers did not become ready');
                usleep(10000);
            } while (true);
            $db->rollBack();
            do {
                $running = 0;
                foreach ($workers as &$state) {
                    $state['stdout'] .= stream_get_contents($state['out']);
                    $state['stderr'] .= stream_get_contents($state['err']);
                    if (proc_get_status($state['process'])['running']) ++$running;
                }
                unset($state);
                if ($running === 0) break;
                if (microtime(true) > $deadline) throw new \RuntimeException('Concurrent UC088 worker timed out');
                usleep(10000);
            } while (true);
            $results = [];
            foreach ($workers as &$state) {
                $state['stdout'] .= stream_get_contents($state['out']);
                $state['stderr'] .= stream_get_contents($state['err']);
                if (trim($state['stderr']) !== '') throw new \RuntimeException('Concurrent worker emitted an error: ' . $state['stderr']);
                $lines = explode("\n", trim($state['stdout']));
                $result = json_decode(end($lines), true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($result) || !is_bool($result['ok'] ?? null)) throw new \RuntimeException('Invalid concurrent worker result');
                $results[] = $result;
            }
            unset($state);
            return $results;
        } finally {
            if ($db->inTransaction()) $db->rollBack();
            foreach ($workers as $state) {
                if (proc_get_status($state['process'])['running']) proc_terminate($state['process']);
                fclose($state['out']); fclose($state['err']); proc_close($state['process']);
            }
            foreach (glob($directory . '/*') as $file) unlink($file);
            rmdir($directory);
        }
    }

    private function create(\PDO $db, SharedRecipientPaymentIntentService $service, string $sourceType,
        array $snapshot, array $ids, string $amount, string $nif, string $key): array
    {
        return $service->create($db, Fixture::request($service, $db, $sourceType, $snapshot, $ids, $amount, $nif, $key), $snapshot);
    }

    private function settle(\PDO $db, array $created, int $idpag, string $amount): array
    {
        Fixture::approvedReceipt($db, $created['ds_order'], $idpag, $amount);
        return Fixture::runWorker($db, $created['ds_order']);
    }

    private function count(\PDO $db, string $table): int
    {
        return (int) $db->query('SELECT COUNT(*) FROM ' . $table)->fetchColumn();
    }

    /** A legitimate, quantitatively linked synthetic preinvoice after first receipt. */
    private function preinvoice(\PDO $db, string $operation, int $id, string $amount): string
    {
        $db->beginTransaction();
        try {
            $db->prepare('SELECT UUID_OPERATION FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE')->execute([$operation]);
            $stmt = $db->prepare('SELECT * FROM commercial_operation_line WHERE UUID_OPERATION=? ORDER BY ORDRE FOR UPDATE');
            $stmt->execute([$operation]);
            $selected = null;
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $source = json_decode($row['SNAPSHOT_JSON'], true, 512, JSON_THROW_ON_ERROR);
                if ((int) ($source['source_id'] ?? 0) === $id) $selected = $row;
            }
            if (!is_array($selected)) throw new \RuntimeException('Missing synthetic commercial line');
            $sum = $db->prepare('SELECT COALESCE(SUM(LINKED_AMOUNT),0) FROM operation_line_invoice_link WHERE UUID_LINE=?');
            $sum->execute([$selected['UUID_LINE']]);
            $rows = [[
                'uuid_line' => $selected['UUID_LINE'], 'ordinal' => 1, 'id_insc' => $id,
                'recipient_key' => 'NIF:12345678Z', 'description' => $selected['DESCRIPTION'],
                'gross_amount' => $selected['GROSS_AMOUNT'], 'discount_amount' => $selected['DISCOUNT_AMOUNT'],
                'net_amount' => $selected['NET_AMOUNT'], 'tax_regime' => $selected['TAX_REGIME'],
                'exemption_reason' => $selected['EXEMPTION_OR_NON_SUBJECT_REASON'],
                'covered_before' => (string) $sum->fetchColumn(), 'discount_materialized_before' => '0.00',
            ]];
            $built = (new SharedInstallmentFiscalLineBuilder())->buildFromLockedCoverage($rows, $amount, 'NIF:12345678Z');
            $year = (int) date('Y');
            $payload = (new InvoicePayloadValidator())->validate([
                'idempotency_key' => 'UC088|PREINVOICE|' . $id,
                'series' => 'A', 'year' => $year, 'type' => 'F1', 'source_type' => 'GRUP',
                'source_channel' => 'INTRANET', 'created_by' => 'uc088-synthetic-test',
                'billing' => Fixture::billing(), 'totals' => $built['totals'], 'lines' => $built['lines'],
                'shared_net_line_links' => $built['shared_net_line_links'], 'uuid_operation' => $operation,
                'relations' => [['source_type' => 'INSCRIPCIO', 'source_id' => $id, 'idpag' => 950, 'visible_alumne' => 0]],
            ]);
            $repo = new InvoiceRepository(new UuidGenerator(), new HashCalculator());
            $made = $repo->createInvoiceGraph($db, $payload,
                (new FiscalSequenceRepository())->next($db, 'A', $year), $repo->lockChainState($db), true);
            $db->commit();
            return $made['uuid_factura'];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
