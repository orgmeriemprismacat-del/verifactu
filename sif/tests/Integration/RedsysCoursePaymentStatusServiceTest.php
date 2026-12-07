<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCoursePaymentStatusService;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysCoursePaymentStatusServiceTest
{
    public function testPendingBeforeServerCallback(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000501', 701);

        $result = $this->service()->status($db, '063000000501', 701);

        Assert::same('PENDING', $result['status']);
        Assert::same(null, $result['queue_status']);
        Assert::same(null, $result['uuid_factura']);
        Assert::same(null, $result['uuid_payment']);
    }

    public function testRejectedNotificationIsAuthoritative(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000502', 702);
        (new RedsysNotificationRepository())->recordReceived(
            $db,
            '063000000502',
            702,
            '50.00',
            '0190',
            true,
            $this->rawPayload('063000000502'),
            'ERROR'
        );

        $result = $this->service()->status($db, '063000000502', 702);

        Assert::same('REJECTED', $result['status']);
        Assert::same(null, $result['queue_status']);
    }

    public function testValidatedQueuedAndProcessedStates(): void
    {
        $db = TestDatabase::fresh();
        $intent = $this->createIntent($db, '063000000503', 703);
        $notifications = new RedsysNotificationRepository();
        $record = $notifications->recordReceived(
            $db,
            '063000000503',
            703,
            '50.00',
            '0000',
            true,
            $this->rawPayload('063000000503'),
            'VALIDATED'
        );
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $job = $queue->enqueue($db, (int) $record['notification_id'], (string) $intent['UUID_INTENT']);

        $processing = $this->service()->status($db, '063000000503', 703);
        Assert::same('PROCESSING', $processing['status']);
        Assert::same('QUEUED', $processing['queue_status']);

        $db->prepare(
            "UPDATE redsys_callback_queue
             SET STATUS = 'PROCESSED', UUID_FACTURA = ?, UUID_PAYMENT = ?, RESULT_JSON = ?, PROCESSED_AT = NOW()
             WHERE ID = ?"
        )->execute([
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            '{"ok":true,"uuid_factura":"11111111-1111-4111-8111-111111111111","uuid_payment":"22222222-2222-4222-8222-222222222222"}', 
            $job['ID'],
        ]);

        $confirmed = $this->service()->status($db, '063000000503', 703);
        Assert::same('CONFIRMED', $confirmed['status']);
        Assert::same('PROCESSED', $confirmed['queue_status']);
        Assert::same('11111111-1111-4111-8111-111111111111', $confirmed['uuid_factura']);
        Assert::same('22222222-2222-4222-8222-222222222222', $confirmed['uuid_payment']);
    }

    public function testProcessedWithoutInvoiceOrPaymentIsReview(): void
    {
        $db = TestDatabase::fresh();
        $intent = $this->createIntent($db, '063000000506', 706);
        $record = (new RedsysNotificationRepository())->recordReceived(
            $db,
            '063000000506',
            706,
            '50.00',
            '0000',
            true,
            $this->rawPayload('063000000506'),
            'VALIDATED'
        );
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $job = $queue->enqueue($db, (int) $record['notification_id'], (string) $intent['UUID_INTENT']);
        $db->prepare("UPDATE redsys_callback_queue SET STATUS = 'PROCESSED', PROCESSED_AT = NOW() WHERE ID = ?")
            ->execute([$job['ID']]);

        $result = $this->service()->status($db, '063000000506', 706);

        Assert::same('REVIEW', $result['status']);
        Assert::same('PROCESSED', $result['queue_status']);
        Assert::same(null, $result['uuid_factura']);
        Assert::same(null, $result['uuid_payment']);
    }

    public function testIncidentIsPresentedAsReview(): void
    {
        $db = TestDatabase::fresh();
        $intent = $this->createIntent($db, '063000000504', 704);
        $record = (new RedsysNotificationRepository())->recordReceived(
            $db,
            '063000000504',
            704,
            '50.00',
            '0000',
            true,
            $this->rawPayload('063000000504'),
            'VALIDATED'
        );
        $queue = new RedsysCallbackQueueRepository(new UuidGenerator());
        $job = $queue->enqueue($db, (int) $record['notification_id'], (string) $intent['UUID_INTENT']);
        $db->prepare("UPDATE redsys_callback_queue SET STATUS = 'INCIDENT' WHERE ID = ?")
            ->execute([$job['ID']]);

        $result = $this->service()->status($db, '063000000504', 704);

        Assert::same('REVIEW', $result['status']);
        Assert::same('INCIDENT', $result['queue_status']);
    }

    public function testOrderAndIdpagMustBelongToSameCourseIntent(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000505', 705);

        Assert::throws(SifException::class, function () use ($db): void {
            $this->service()->status($db, '063000000505', 999);
        }, 404);
    }

    public function testCancelledIntentWithoutCallbackNeverAppearsPending(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000507', 707);
        $db->prepare("UPDATE redsys_payment_intent SET STATUS = 'CANCELLED' WHERE DS_ORDER = ?")
            ->execute(['063000000507']);

        $result = $this->service()->status($db, '063000000507', 707);
        Assert::same('CANCELLED', $result['status']);
        Assert::same(null, $result['uuid_factura']);
        Assert::same(null, $result['uuid_payment']);
    }

    public function testReviewIntentWithoutCallbackNeverAppearsPending(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000508', 708);
        $db->prepare("UPDATE redsys_payment_intent SET STATUS = 'REVIEW' WHERE DS_ORDER = ?")
            ->execute(['063000000508']);

        Assert::same('REVIEW', $this->service()->status($db, '063000000508', 708)['status']);
    }

    public function testLateAuthorizedCallbackAfterCancellationIsReview(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000509', 709);
        $db->prepare("UPDATE redsys_payment_intent SET STATUS = 'CANCELLED' WHERE DS_ORDER = ?")
            ->execute(['063000000509']);
        (new RedsysNotificationRepository())->recordReceived(
            $db, '063000000509', 709, '50.00', '0000', true,
            $this->rawPayload('063000000509'), 'REVIEW'
        );

        $result = $this->service()->status($db, '063000000509', 709);
        Assert::same('REVIEW', $result['status']);
        Assert::same(null, $result['uuid_factura']);
        Assert::same(null, $result['uuid_payment']);
    }

    public function testExpiredUnnotifiedIntentRequiresReviewWithoutChangingIntent(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '112000000601', 801);
        $db->prepare('UPDATE redsys_payment_intent SET EXPIRES_AT = ? WHERE DS_ORDER = ?')
            ->execute(['2000-01-01 00:00:00', '112000000601']);
        $before = (new RedsysPaymentIntentRepository())->findByDsOrder($db, '112000000601');

        $result = $this->service()->status($db, '112000000601', 801);

        Assert::same('REVIEW', $result['status']);
        Assert::same(null, $result['uuid_factura']);
        Assert::same(null, $result['uuid_payment']);
        Assert::same($before, (new RedsysPaymentIntentRepository())->findByDsOrder($db, '112000000601'));
    }

    public function testCaseInsensitiveLookupCannotReturnAnotherOrderStatus(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '1120StatusA', 802);
        Assert::throws(SifException::class,
            fn () => $this->service()->status($db, '1120Statusa', 802), 404);
    }

    public function testValidatedReceiptKeepsProcessingAfterIntentExpiry(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '112000000603', 803);
        (new RedsysNotificationRepository())->recordReceived(
            $db, '112000000603', 803, '50.00', '0000', true,
            $this->rawPayload('112000000603'), 'VALIDATED'
        );
        $db->prepare('UPDATE redsys_payment_intent SET EXPIRES_AT = ? WHERE DS_ORDER = ?')
            ->execute(['2000-01-01 00:00:00', '112000000603']);
        Assert::same('PROCESSING', $this->service()->status($db, '112000000603', 803)['status']);
    }

    public function testExpiredUnnotifiedIntentIsReviewWithoutMutatingStoredIntent(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '106000000010', 710);
        // Only the test changes the expiry. The reader must never cancel or renew it.
        $db->prepare('UPDATE redsys_payment_intent SET EXPIRES_AT = ? WHERE DS_ORDER = ?')
            ->execute(['2000-01-01 00:00:00', '106000000010']);

        $result = $this->service()->status($db, '106000000010', 710);
        Assert::same('REVIEW', $result['status']);
        Assert::same(null, $result['uuid_factura']);
        Assert::same(null, $result['uuid_payment']);
        $stored = (new RedsysPaymentIntentRepository())->findByDsOrder($db, '106000000010');
        Assert::same('PENDING', $stored['STATUS']);
        Assert::same('2000-01-01 00:00:00', $stored['EXPIRES_AT']);
    }

    /**
     * Old receipts without journal rows are accepted only when the original
     * server callback still carries a valid signature. A PROCESSED queue row
     * cannot turn unsigned evidence into a bank-confirmed payment.
     */
    public function testUnsignedHistoricalNotificationCannotConfirm(): void
    {
        $db = TestDatabase::fresh();
        $intent = $this->createIntent($db, '063000000851', 851);
        $notification = (new RedsysNotificationRepository())->recordReceived(
            $db, '063000000851', 851, '50.00', '0000', true,
            $this->rawPayload('063000000851'), 'VALIDATED'
        );
        $job = (new RedsysCallbackQueueRepository(new UuidGenerator()))
            ->enqueue($db, (int) $notification['notification_id'], (string) $intent['UUID_INTENT']);
        $db->prepare(
            "UPDATE redsys_callback_queue SET STATUS = 'PROCESSED',
             UUID_FACTURA = ?, UUID_PAYMENT = ?, RESULT_JSON = ?, PROCESSED_AT = NOW() WHERE ID = ?"
        )->execute([
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222', '{"ok":true,"uuid_factura":"11111111-1111-4111-8111-111111111111","uuid_payment":"22222222-2222-4222-8222-222222222222"}',  $job['ID']
        ]);

        // This intentionally mutates only the disposable test schema.
        $db->prepare('UPDATE redsys_notifications SET SIGNATURE_VALID = 0 WHERE DS_ORDER = ?')
            ->execute(['063000000851']);
        $result = $this->service()->status($db, '063000000851', 851);
        Assert::same('REVIEW', $result['status']);
        Assert::same(null, $result['uuid_factura']);
        Assert::same(null, $result['uuid_payment']);
    }

    public function testContradictoryNotificationIdpagCannotConfirm(): void
    {
        $db = TestDatabase::fresh();
        $intent = $this->createIntent($db, '063000000852', 852);
        $notification = (new RedsysNotificationRepository())->recordReceived(
            $db, '063000000852', 852, '50.00', '0000', true,
            $this->rawPayload('063000000852'), 'VALIDATED'
        );
        $job = (new RedsysCallbackQueueRepository(new UuidGenerator()))
            ->enqueue($db, (int) $notification['notification_id'], (string) $intent['UUID_INTENT']);
        $db->prepare(
            "UPDATE redsys_callback_queue SET STATUS = 'PROCESSED',
             UUID_FACTURA = ?, UUID_PAYMENT = ?, RESULT_JSON = ?, PROCESSED_AT = NOW() WHERE ID = ?"
        )->execute([
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222', '{"ok":true,"uuid_factura":"11111111-1111-4111-8111-111111111111","uuid_payment":"22222222-2222-4222-8222-222222222222"}',  $job['ID']
        ]);

        $db->prepare('UPDATE redsys_notifications SET IDPAG = ? WHERE DS_ORDER = ?')
            ->execute([853, '063000000852']);
        $result = $this->service()->status($db, '063000000852', 852);
        Assert::same('REVIEW', $result['status']);
        Assert::same(null, $result['uuid_factura']);
        Assert::same(null, $result['uuid_payment']);
    }

    public function testProcessedQueueFromDifferentIntentCannotConfirm(): void
    {
        $db = TestDatabase::fresh();
        $intent = $this->createIntent($db, '063000000853', 853);
        $otherIntent = $this->createIntent($db, '063000000854', 854);
        $notification = (new RedsysNotificationRepository())->recordReceived(
            $db, '063000000853', 853, '50.00', '0000', true,
            $this->rawPayload('063000000853'), 'VALIDATED'
        );
        $job = (new RedsysCallbackQueueRepository(new UuidGenerator()))
            ->enqueue($db, (int) $notification['notification_id'], (string) $intent['UUID_INTENT']);

        // Deliberately corrupt only this disposable database fixture with
        // another existing intent UUID that satisfies the reference FK.
        $db->prepare(
            "UPDATE redsys_callback_queue SET STATUS = 'PROCESSED',
             UUID_INTENT = ?, UUID_FACTURA = ?, UUID_PAYMENT = ?, RESULT_JSON = ?, PROCESSED_AT = NOW()
             WHERE ID = ?"
        )->execute([
            $otherIntent['UUID_INTENT'],
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222', '{"ok":true,"uuid_factura":"11111111-1111-4111-8111-111111111111","uuid_payment":"22222222-2222-4222-8222-222222222222"}',  $job['ID']
        ]);
        $result = $this->service()->status($db, '063000000853', 853);
        Assert::same('REVIEW', $result['status']);
        Assert::same(null, $result['uuid_factura']);
        Assert::same(null, $result['uuid_payment']);
    }

    public function testStoredSignedAmountDifferentFromFrozenIntentCannotConfirm(): void
    {
        $db = TestDatabase::fresh();
        $intent = $this->createIntent($db, '063000000855', 855);
        $notification = (new RedsysNotificationRepository())->recordReceived(
            $db, '063000000855', 855, '50.00', '0000', true,
            $this->rawPayload('063000000855'), 'VALIDATED'
        );
        $job = (new RedsysCallbackQueueRepository(new UuidGenerator()))
            ->enqueue($db, (int) $notification['notification_id'], (string) $intent['UUID_INTENT']);
        $db->prepare(
            "UPDATE redsys_callback_queue SET STATUS = 'PROCESSED',
             UUID_FACTURA = ?, UUID_PAYMENT = ?, RESULT_JSON = ?, PROCESSED_AT = NOW() WHERE ID = ?"
        )->execute([
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222', '{"ok":true,"uuid_factura":"11111111-1111-4111-8111-111111111111","uuid_payment":"22222222-2222-4222-8222-222222222222"}',  $job['ID']
        ]);
        // Synthetic corruption only in the resettable sif_test* database.
        $db->prepare('UPDATE redsys_notifications SET IMPORT = ? WHERE DS_ORDER = ?')
            ->execute(['49.99', '063000000855']);
        $status = $this->service()->status($db, '063000000855', 855);
        Assert::same('REVIEW', $status['status']);
        Assert::same(null, $status['uuid_payment']);
        Assert::same(null, $status['uuid_factura']);
    }

    public function testSignedBankDeclineWithWrongCurrencyRequiresReview(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000856', 856);
        (new RedsysNotificationRepository())->recordReceived(
            $db, '063000000856', 856, '50.00', '0190', true,
            $this->rawPayload('063000000856'), 'ERROR'
        );
        $db->prepare('UPDATE redsys_notifications SET CURRENCY_CODE = ? WHERE DS_ORDER = ?')
            ->execute(['840', '063000000856']);
        $status = $this->service()->status($db, '063000000856', 856);
        Assert::same('REVIEW', $status['status']);
        Assert::same(null, $status['uuid_payment']);
    }

    public function testProcessedResultJsonWithWrongPaymentCannotConfirm(): void
    {
        $db = TestDatabase::fresh();
        $intent = $this->createIntent($db, '063000000857', 857);
        $notification = (new RedsysNotificationRepository())->recordReceived(
            $db, '063000000857', 857, '50.00', '0000', true,
            $this->rawPayload('063000000857'), 'VALIDATED'
        );
        $job = (new RedsysCallbackQueueRepository(new UuidGenerator()))
            ->enqueue($db, (int) $notification['notification_id'], (string) $intent['UUID_INTENT']);
        $db->prepare(
            "UPDATE redsys_callback_queue SET STATUS = 'PROCESSED',
             UUID_FACTURA = ?, UUID_PAYMENT = ?, RESULT_JSON = ?, PROCESSED_AT = NOW()
             WHERE ID = ?"
        )->execute([
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            '{"ok":true,"uuid_factura":"11111111-1111-4111-8111-111111111111","uuid_payment":"33333333-3333-4333-8333-333333333333"}',
            $job['ID'],
        ]);
        $status = $this->service()->status($db, '063000000857', 857);
        Assert::same('REVIEW', $status['status']);
        Assert::same(null, $status['uuid_factura']);
        Assert::same(null, $status['uuid_payment']);
    }

    public function testUnknownSignedNotificationStatusIsReview(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000858', 858);
        (new RedsysNotificationRepository())->recordReceived(
            $db, '063000000858', 858, '50.00', '0000', true,
            $this->rawPayload('063000000858'), 'VALIDATED'
        );
        // The corrupt state is intentionally written only to sif_test*.
        $db->prepare('UPDATE redsys_notifications SET STATUS = ? WHERE DS_ORDER = ?')
            ->execute(['UNKNOWN', '063000000858']);
        $result = $this->service()->status($db, '063000000858', 858);
        Assert::same('REVIEW', $result['status']);
        Assert::same(null, $result['uuid_payment']);
        Assert::same(null, $result['uuid_factura']);
    }

    public function testUnknownQueueStatusIsReviewNotProcessing(): void
    {
        $db = TestDatabase::fresh();
        $intent = $this->createIntent($db, '063000000859', 859);
        $receipt = (new RedsysNotificationRepository())->recordReceived(
            $db, '063000000859', 859, '50.00', '0000', true,
            $this->rawPayload('063000000859'), 'VALIDATED'
        );
        $job = (new RedsysCallbackQueueRepository(new UuidGenerator()))
            ->enqueue($db, (int) $receipt['notification_id'], (string) $intent['UUID_INTENT']);
        $db->prepare('UPDATE redsys_callback_queue SET STATUS = ? WHERE ID = ?')
            ->execute(['UNKNOWN', $job['ID']]);
        $result = $this->service()->status($db, '063000000859', 859);
        Assert::same('REVIEW', $result['status']);
        Assert::same('UNKNOWN', $result['queue_status']);
        Assert::same(null, $result['uuid_payment']);
        Assert::same(null, $result['uuid_factura']);
    }

    private function service(): RedsysCoursePaymentStatusService
    {
        return new RedsysCoursePaymentStatusService(
            new RedsysPaymentIntentRepository(),
            new RedsysNotificationRepository(),
            new RedsysCallbackQueueRepository(new UuidGenerator())
        );
    }

    private function createIntent(\PDO $db, string $dsOrder, int $idpag): array
    {
        (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        ))->create($db, [
            'ds_order' => $dsOrder,
            'idpag' => $idpag,
            'source_type' => 'CURS',
            'source_id' => (string) $idpag,
            'expected_amount' => '50.00',
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => [
                'inscription' => [
                    'ID' => $idpag,
                    'IDPAG' => $idpag,
                    'ANY' => 2026,
                    'MES' => '10',
                    'CURS' => 'RET',
                    'NOM' => 'Test',
                    'DNI' => '00000000T',
                    'A_PAGAR' => '50.00',
                ],
                'course' => ['NOM_CURS' => 'Retorn autoritatiu'],
                'payment' => ['idpag' => $idpag, 'amount' => '50.00'],
            ],
        ]);

        return (new RedsysPaymentIntentRepository())->findByDsOrder($db, $dsOrder)
            ?? throw new \RuntimeException('Intent was not created');
    }

    private function rawPayload(string $dsOrder): array
    {
        return [
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => hash('sha256', $dsOrder),
        ];
    }
}
