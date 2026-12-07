<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\NotificationMailComposer;
use Prisma\Sif\Service\SharedRecipientPaymentIntentService;
use Prisma\Sif\Service\SharedRecipientPaymentStatusService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RecipientScopedCheckoutFixture as Fixture;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RecipientScopedReceiptNotificationTest
{
    public function testFiscalContactAndDocumentsAreScopedToEachOriginalReceipt(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $intents = new SharedRecipientPaymentIntentService();
            foreach ([[751, '120.00', '12345678Z', 'A'], [752, '80.00', '87654321X', 'B']] as [$id, $amount, $nif, $key]) {
                $request = Fixture::request($intents, $db, 'GRUP', $snapshot, [$id], $amount, $nif, 'UC088|NOTICE|' . $key);
                $intent = $intents->create($db, $request, $snapshot);
                Fixture::approvedReceipt($db, $intent['ds_order'], 950, $amount);
                Fixture::runWorker($db, $intent['ds_order']);
            }
            $rows = $db->query("SELECT * FROM notification_outbox WHERE TEMPLATE_CODE='RECIPIENT_SCOPED_RECEIPT_CONFIRMED' ORDER BY ID")
                ->fetchAll(\PDO::FETCH_ASSOC);
            Assert::same(2, count($rows));
            foreach ($rows as $index => $row) {
                $payload = json_decode($row['PAYLOAD_JSON'], true, 512, JSON_THROW_ON_ERROR);
                Assert::same('FISCAL_RECIPIENT', $row['RECIPIENT_TYPE']);
                Assert::same(hash('sha256', $index === 0 ? 'receptor-a@example.test' : 'receptor-b@example.test'), $row['RECIPIENT_HASH']);
                Assert::same([$index === 0 ? 751 : 752], $payload['inscription_ids']);
                Assert::same(1, count($payload['invoice_allocations']));
                Assert::same(false, str_contains($row['PAYLOAD_JSON'], '@example.test'));
                // Using the same SIF connection as the unused legacy argument
                // proves this template never resolves a legacy student/contact.
                $mail = (new NotificationMailComposer())->prepare($db, $db, $row, '/unconfigured-synthetic-document-root');
                Assert::same(false, $mail['ready']);
                Assert::same('WAIT_DOCUMENT', $mail['reason']);
                $forged = $row;
                $forged['RECIPIENT_HASH'] = hash('sha256', 'wrong-contact@example.test');
                Assert::throws(\RuntimeException::class,
                    fn () => (new NotificationMailComposer())->prepare($db, $db, $forged, '/unconfigured-synthetic-document-root'));
            }
            Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(2, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
        });
    }

    public function testConfirmedMoneyRemainsConfirmedBeforePostcommitWorkerProjection(): void
    {
        Fixture::withRuntime(function (): void {
            $db = TestDatabase::fresh();
            $snapshot = Fixture::groupSnapshot();
            $intents = new SharedRecipientPaymentIntentService();
            $request = Fixture::request($intents, $db, 'GRUP', $snapshot, [751], '40.00', '12345678Z', 'UC088|STATUS|COMMITTED');
            $intent = $intents->create($db, $request, $snapshot);
            $status = new SharedRecipientPaymentStatusService();
            $read = fn () => $status->status($db, $intent['ds_order'], 950, $intent['uuid_intent'], 'GRUP');
            Assert::same('PENDING', $read()['status']);
            Assert::same('40.00', $read()['receipt_amount']);
            Fixture::approvedReceipt($db, $intent['ds_order'], 950, '40.00');
            Assert::same('PROCESSING', $read()['status']);
            IssueInvoiceTest::serviceFor($db)->settleRecipientScopedConfirmedReceipt($intent['uuid_operation'], $intent['ds_order']);
            $committed = $read();
            Assert::same('CONFIRMED', $committed['status']);
            Assert::same('PENDING', $committed['projection_status']);
            Assert::same('PENDING', $committed['document_status']);
            Assert::same(1, $committed['invoice_count']);
            Fixture::runWorker($db, $intent['ds_order']);
            $completed = $read();
            Assert::same('CONFIRMED', $completed['status']);
            Assert::same('COMPLETE', $completed['projection_status']);
            Assert::same($committed['uuid_payment'], $completed['uuid_payment']);
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn());
            Assert::throws(SifException::class,
                fn () => $status->status($db, $intent['ds_order'], 951, $intent['uuid_intent'], 'GRUP'), 404);
        });
    }
}
