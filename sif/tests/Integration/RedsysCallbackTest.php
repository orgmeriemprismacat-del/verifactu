<?php

namespace Prisma\Sif\Tests\Integration;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Repository\RedsysNotificationRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysCallbackService;
use Prisma\Sif\Service\RedsysPaymentIntentService;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\TestDatabase;

final class RedsysCallbackTest
{
    public function testAuthorizedCallbackCreatesOneJobWithoutIssuingInvoice(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000101', 'CURS', '80.00');
        $service = $this->callbackService();

        $result = $service->receiveCallback($db, [
            'ds_order' => '063000000101',
            'amount' => '80.00',
            'response_code' => '0000',
            'currency' => 'EUR',
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => str_repeat('a', 64),
        ], true);

        Assert::same('QUEUED', $result['queue_status']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
    }

    public function testDuplicateAuthorizedCallbackKeepsOneJob(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000103', 'CURS', '80.00');
        $service = $this->callbackService();
        $payload = [
            'ds_order' => '063000000103',
            'amount' => '80.00',
            'response_code' => '0000',
            'currency' => 'EUR',
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => str_repeat('c', 64),
        ];

        $first = $service->receiveCallback($db, $payload, true);
        $second = $service->receiveCallback($db, $payload, true);

        Assert::same($first['uuid_job'], $second['uuid_job']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
    }

    public function testContradictoryDuplicateCallbackConflictsAndKeepsOneJob(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000104', 'CURS', '80.00');
        $service = $this->callbackService();
        $payload = [
            'ds_order' => '063000000104',
            'amount' => '80.00',
            'response_code' => '0000',
            'currency' => 'EUR',
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => str_repeat('1', 64),
        ];
        $service->receiveCallback($db, $payload, true);

        $contradictory = $payload;
        $contradictory['response_code'] = '0101';
        $contradictory['payload_hash'] = str_repeat('2', 64);

        Assert::throws(SifException::class, static function () use ($db, $service, $contradictory): void {
            $service->receiveCallback($db, $contradictory, true);
        }, 409);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
    }

    public function testUnknownOrderIsRejectedBeforeNotificationAndJob(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->callbackService();

        $payload = [
            'ds_order' => '063000000105',
            'amount' => '80.00',
            'response_code' => '0000',
            'currency' => 'EUR',
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA512_V2',
            'payload_hash' => str_repeat('8', 64),
        ];

        Assert::throws(SifException::class, static function () use ($db, $service, $payload): void {
            $service->receiveCallback($db, $payload, true);
        }, 422);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());
    }

    public function testMismatchedAmountRollsBackNotificationAndJob(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000106', 'CURS', '80.00');
        $service = $this->callbackService();
        $payload = [
            'ds_order' => '063000000106',
            'amount' => '81.00',
            'response_code' => '0000',
            'currency' => 'EUR',
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => str_repeat('e', 64),
        ];

        Assert::throws(SifException::class, static function () use ($db, $service, $payload): void {
            $service->receiveCallback($db, $payload, true);
        }, 422);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
    }

    public function testCallbackIgnoresExternalIdpagAndUsesIntent(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000107', 'CURS', '80.00');
        $service = $this->callbackService();

        $service->receiveCallback($db, [
            'ds_order' => '063000000107',
            'idpag' => 999,
            'amount' => '80.00',
            'response_code' => '0000',
            'currency' => 'EUR',
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => str_repeat('f', 64),
        ], true);

        $idpag = $db->query(
            "SELECT IDPAG FROM redsys_notifications WHERE DS_ORDER = '063000000107'"
        )->fetchColumn();
        Assert::same(700, (int) $idpag);
    }

    public function testCallbackAcceptsCurrentSignatureValidatorPayloadShape(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000108', 'CURS', '80.00');
        $service = $this->callbackService();

        $result = $service->receiveCallback($db, [
            'ds_order' => '063000000108',
            'amount' => '80.00',
            'response_code' => '0000',
            'redsys' => [
                'decoded' => [
                    'Ds_Currency' => '978',
                    'Ds_Terminal' => '1',
                ],
            ],
        ], true);

        Assert::same('QUEUED', $result['queue_status']);
    }

    public function testSmallCentAmountIsPersistedExactly(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000109', 'CURS', '0.10');
        $service = $this->callbackService();

        $service->receiveCallback($db, [
            'ds_order' => '063000000109',
            'amount' => '0.10',
            'response_code' => '0000',
            'currency' => 'EUR',
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => str_repeat('7', 64),
        ], true);

        $stored = $db->query("SELECT IMPORT FROM redsys_notifications WHERE DS_ORDER='063000000109'")
            ->fetchColumn();
        Assert::same('0.10', number_format((float) $stored, 2, '.', ''));
    }

    public function testDuplicateDsOrderDoesNotCreateSecondNotification(): void
    {
        $db = TestDatabase::fresh();
        $repo = new RedsysNotificationRepository();

        $first = $repo->recordReceived($db, '063000000110', 123, '120.00', '0000', true, ['source' => 'test']);
        $second = $repo->recordReceived($db, '063000000110', 123, '120.00', '0000', true, ['source' => 'test']);

        Assert::same(false, $first['duplicate']);
        Assert::same(true, $second['duplicate']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
    }

    public function testUnsignedCallbackIsRejectedBeforeRecording(): void
    {
        $db = TestDatabase::fresh();
        $service = $this->callbackService();

        Assert::throws(SifException::class, function () use ($db, $service): void {
            $service->receiveCallback($db, [
                'ds_order' => '063000000111',
                'idpag' => 124,
                'amount' => '80.00',
                'response_code' => '0000',
            ]);
        }, 422);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
    }

    public function testAuthorizedCallbackValidatesNotificationAndQueuesFiscalWork(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000112', 'CURS', '60.00');
        $service = $this->callbackService();

        $result = $service->receiveCallback($db, [
            'ds_order' => '063000000112',
            'amount' => '60.00',
            'response_code' => '0000',
            'currency' => 'EUR',
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => str_repeat('d', 64),
        ], true);

        Assert::same(true, $result['ok']);
        Assert::same(false, $result['duplicate']);
        Assert::same('063000000112', $result['ds_order']);
        Assert::same('VALIDATED', $result['status']);
        Assert::same('QUEUED', $result['queue_status']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());

        $stmt = $db->prepare('SELECT STATUS, SIGNATURE_VALID FROM redsys_notifications WHERE DS_ORDER = ?');
        $stmt->execute(['063000000112']);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        Assert::same('VALIDATED', $row['STATUS']);
        Assert::same(1, (int) $row['SIGNATURE_VALID']);
    }

    public function testMalformedResponseCodeIsRejectedBeforeRecording(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000113', 'CURS', '60.00');
        $service = $this->callbackService();

        Assert::throws(SifException::class, static function () use ($db, $service): void {
            $service->receiveCallback($db, [
                'ds_order' => '063000000113',
                'amount' => '60.00',
                'response_code' => 'ABCD',
                'currency' => 'EUR',
                'currency_code' => '978',
                'terminal' => '1',
                'signature_version' => 'HMAC_SHA256_V1',
                'payload_hash' => str_repeat('9', 64),
            ], true);
        }, 422);

        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
    }

    public function testDeniedCallbackRecordsErrorWithoutFiscalOrPaymentEffects(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000114', 'CURS', '60.00');
        $service = $this->callbackService();

        $result = $service->receiveCallback($db, [
            'ds_order' => '063000000114',
            'amount' => '60.00',
            'response_code' => '0101',
            'currency' => 'EUR',
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA256_V1',
            'payload_hash' => str_repeat('b', 64),
        ], true);

        Assert::same(true, $result['ok']);
        Assert::same(false, $result['duplicate']);
        Assert::same('063000000114', $result['ds_order']);
        Assert::same('ERROR', $result['status']);
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM factura')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM payment_transaction')->fetchColumn());

        $stmt = $db->prepare('SELECT STATUS, RESPONSE_CODE, SIGNATURE_VALID FROM redsys_notifications WHERE DS_ORDER = ?');
        $stmt->execute(['063000000114']);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        Assert::same('ERROR', $row['STATUS']);
        Assert::same('0101', $row['RESPONSE_CODE']);
        Assert::same(1, (int) $row['SIGNATURE_VALID']);
    }

    public function testExistingReviewIntentFirstAuthorizationCannotQueueFiscalWork(): void
    {
        foreach (['CURS', 'PACK', 'GRUP', 'REGAL', 'USOC_ALUMNE'] as $sourceType) {
            foreach ([null, '2099-01-01 00:00:00'] as $expiresAt) {
                $db = TestDatabase::fresh();
                // REVIEW must block even with a future deadline or legacy NULL expiry.
                $this->createIntent($db, '063000000115', $sourceType, '80.00', $expiresAt, $this->reviewSnapshot($sourceType));
                $db->exec("UPDATE redsys_payment_intent SET STATUS='REVIEW' WHERE DS_ORDER='063000000115'");
                $service = $this->callbackService();
                $payload = [
                    'ds_order' => '063000000115',
                    'amount' => '80.00',
                    'response_code' => '0000',
                    'currency' => 'EUR',
                    'terminal' => '1',
                    'signature_version' => 'HMAC_SHA512_V2',
                    'payload_hash' => str_repeat('8', 64),
                ];

                $first = $service->receiveCallback($db, $payload, true);
                $repeat = $service->receiveCallback($db, $payload, true);

                Assert::same('REVIEW', $first['status']);
                Assert::same('REVIEW', $repeat['status']);
                Assert::same(false, $first['duplicate']);
                Assert::same(true, $repeat['duplicate']);
                Assert::same(null, $first['uuid_job']);
                Assert::same(null, $repeat['uuid_job']);
                Assert::same(null, $first['queue_status']);
                Assert::same(null, $repeat['queue_status']);
                $notice = $db->query('SELECT SIGNATURE_VALID, RAW_PAYLOAD_JSON, PAYLOAD_HASH FROM redsys_notifications')->fetch(\PDO::FETCH_ASSOC);
                Assert::same(1, (int) $notice['SIGNATURE_VALID']);
                $storedPayload = json_decode($notice['RAW_PAYLOAD_JSON'], true);
                $expectedPayload = $payload;
                ksort($storedPayload);
                ksort($expectedPayload);
                Assert::same($expectedPayload, $storedPayload);
                Assert::same($payload['payload_hash'], $notice['PAYLOAD_HASH']);
                Assert::same('REVIEW', $db->query('SELECT STATUS FROM redsys_payment_intent')->fetchColumn());
                Assert::same('REVIEW', $db->query('SELECT STATUS FROM redsys_notifications')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
                Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
                foreach (['redsys_callback_queue', 'factura', 'payment_transaction', 'payment_allocation', 'fiscal_queue'] as $table) {
                    Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn());
                }
            }
        }
    }

    public function testExpiredAuthorizationIsReviewAndReplayHasNoAutomaticEffects(): void
    {
        foreach (['CURS', 'GRUP', 'USOC_ALUMNE'] as $sourceType) {
            $db = TestDatabase::fresh();
            $this->createExpiredIntent($db, '063000000118', $sourceType, '80.00');
            $service = $this->callbackService();
            $payload = $this->latePayload();
            $first = $service->receiveCallback($db, $payload, true);
            $second = $service->receiveCallback($db, $payload, true);
            Assert::same('REVIEW', $first['status']);
            Assert::same(false, $first['duplicate']);
            Assert::same('REVIEW', $second['status']);
            Assert::same(true, $second['duplicate']);
            Assert::same(null, $first['uuid_job']);
            Assert::same(null, $second['uuid_job']);
            Assert::same('REVIEW', $db->query('SELECT STATUS FROM redsys_payment_intent')->fetchColumn());
            Assert::same('REVIEW', $db->query('SELECT STATUS FROM redsys_notifications')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
            $row = $db->query('SELECT SIGNATURE_VALID, RAW_PAYLOAD_JSON, PAYLOAD_HASH FROM redsys_notifications')->fetch(\PDO::FETCH_ASSOC);
            Assert::same(1, (int) $row['SIGNATURE_VALID']);
            // MySQL JSON storage can reorder object keys; compare their values.
            $storedPayload = json_decode($row['RAW_PAYLOAD_JSON'], true);
            $expectedPayload = $payload;
            ksort($storedPayload);
            ksort($expectedPayload);
            Assert::same($expectedPayload, $storedPayload);
            Assert::same($payload['payload_hash'], $row['PAYLOAD_HASH']);
            foreach (['redsys_callback_queue', 'factura', 'payment_transaction', 'fiscal_queue'] as $table) {
                Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn());
            }
        }
    }

    public function testProcessedDuplicateAfterExpiryKeepsSettlementAndCreatesNothing(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000118', 'CURS', '80.00', '2099-01-01 00:00:00');
        $service = $this->callbackService();
        $payload = $this->latePayload();
        $first = $service->receiveCallback($db, $payload, true);
        // Fixture represents the worker's terminal state, not a real fiscal E2E.
        $invoice = (new UuidGenerator())->generate();
        $payment = (new UuidGenerator())->generate();
        $db->prepare("UPDATE redsys_callback_queue SET STATUS='PROCESSED', UUID_FACTURA=?, UUID_PAYMENT=?")->execute([$invoice, $payment]);
        $db->exec("UPDATE redsys_payment_intent SET EXPIRES_AT='2000-01-01 00:00:00'");
        $replay = $service->receiveCallback($db, $payload, true);
        Assert::same('DUPLICATE', $replay['status']);
        Assert::same(true, $replay['duplicate']);
        Assert::same('PROCESSED', $replay['queue_status']);
        Assert::same($first['uuid_job'], $replay['uuid_job']);
        $job = $db->query('SELECT * FROM redsys_callback_queue')->fetch(\PDO::FETCH_ASSOC);
        Assert::same($invoice, $job['UUID_FACTURA']);
        Assert::same($payment, $job['UUID_PAYMENT']);
        Assert::same('VALIDATED', $db->query('SELECT STATUS FROM redsys_notifications')->fetchColumn());
        Assert::same('PENDING', $db->query('SELECT STATUS FROM redsys_payment_intent')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
    }

    public function testQueuedDuplicateAfterExpiryIsNotDowngradedToReview(): void
    {
        $db = TestDatabase::fresh();
        $this->createIntent($db, '063000000118', 'CURS', '80.00', '2099-01-01 00:00:00');
        $service = $this->callbackService();
        $payload = $this->latePayload();
        $first = $service->receiveCallback($db, $payload, true);
        $db->exec("UPDATE redsys_payment_intent SET EXPIRES_AT='2000-01-01 00:00:00'");
        $replay = $service->receiveCallback($db, $payload, true);
        Assert::same('DUPLICATE', $replay['status']);
        Assert::same('QUEUED', $replay['queue_status']);
        Assert::same($first['uuid_job'], $replay['uuid_job']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
    }

    public function testExpiredDeniedCallbackStaysError(): void
    {
        $db = TestDatabase::fresh();
        $this->createExpiredIntent($db, '063000000118', 'CURS', '80.00');
        $payload = $this->latePayload();
        $payload['response_code'] = '0101';
        $result = $this->callbackService()->receiveCallback($db, $payload, true);
        Assert::same('ERROR', $result['status']);
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM errors_verifactu')->fetchColumn());
    }

    public function testContradictoryReviewReplayIsRejectedAndCannotQueue(): void
    {
        $db = TestDatabase::fresh();
        $this->createExpiredIntent($db, '063000000118', 'CURS', '80.00');
        $service = $this->callbackService();
        $payload = $this->latePayload();
        $service->receiveCallback($db, $payload, true);
        $payload['payload_hash'] = str_repeat('9', 64);
        Assert::throws(SifException::class, static function () use ($db, $service, $payload): void {
            $service->receiveCallback($db, $payload, true);
        }, 409);
        Assert::same('REVIEW', $db->query('SELECT STATUS FROM redsys_notifications')->fetchColumn());
        Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
        Assert::same(0, (int) $db->query('SELECT COUNT(*) FROM redsys_callback_queue')->fetchColumn());
    }

    public function testPreExistingReviewIntentDeniedCallbackCannotQueue(): void
    {
        foreach (['CURS', 'PACK', 'GRUP', 'REGAL', 'USOC_ALUMNE'] as $sourceType) {
            $db = TestDatabase::fresh();
            $this->createIntent($db, '063000000116', $sourceType, '80.00', null, $this->reviewSnapshot($sourceType));
            $db->exec("UPDATE redsys_payment_intent SET STATUS='REVIEW'");
            $payload = $this->latePayload();
            $payload['ds_order'] = '063000000116';
            $payload['response_code'] = '0101';
            $service = $this->callbackService();

            $first = $service->receiveCallback($db, $payload, true);
            $repeat = $service->receiveCallback($db, $payload, true);
            Assert::same('ERROR', $first['status']);
            Assert::same(true, $repeat['duplicate']);
            Assert::same('REVIEW', $db->query('SELECT STATUS FROM redsys_payment_intent')->fetchColumn());
            Assert::same('ERROR', $db->query('SELECT STATUS FROM redsys_notifications')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
            foreach ([$first, $repeat] as $result) {
                Assert::same(null, $result['uuid_job']);
                Assert::same(null, $result['queue_status']);
            }
            foreach (['redsys_callback_queue', 'factura', 'payment_transaction', 'payment_allocation', 'fiscal_queue'] as $table) {
                Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn());
            }
        }
    }

    public function testPreExistingReviewIntentContradictoryReplayCannotQueue(): void
    {
        foreach (['CURS', 'PACK', 'GRUP', 'REGAL', 'USOC_ALUMNE'] as $sourceType) {
            $db = TestDatabase::fresh();
            $this->createIntent($db, '063000000117', $sourceType, '80.00', '2099-01-01 00:00:00', $this->reviewSnapshot($sourceType));
            $db->exec("UPDATE redsys_payment_intent SET STATUS='REVIEW'");
            $payload = $this->latePayload();
            $payload['ds_order'] = '063000000117';
            $service = $this->callbackService();
            $service->receiveCallback($db, $payload, true);
            $payload['payload_hash'] = str_repeat('9', 64);

            Assert::throws(SifException::class, static function () use ($db, $service, $payload): void {
                $service->receiveCallback($db, $payload, true);
            }, 409);
            Assert::same('REVIEW', $db->query('SELECT STATUS FROM redsys_payment_intent')->fetchColumn());
            Assert::same('REVIEW', $db->query('SELECT STATUS FROM redsys_notifications')->fetchColumn());
            Assert::same(str_repeat('6', 64), $db->query('SELECT PAYLOAD_HASH FROM redsys_notifications')->fetchColumn());
            Assert::same(1, (int) $db->query('SELECT COUNT(*) FROM redsys_notifications')->fetchColumn());
            foreach (['redsys_callback_queue', 'factura', 'payment_transaction', 'payment_allocation', 'fiscal_queue'] as $table) {
                Assert::same(0, (int) $db->query("SELECT COUNT(*) FROM {$table}")->fetchColumn());
            }
        }
    }

    /** Valid commercial fixtures for the 80.00 callback scenarios above. */
    private function reviewSnapshot(string $sourceType): ?array
    {
        if ($sourceType === 'REGAL') {
            return ['gift' => ['ID' => 700, 'IMPORT' => '80.00', 'CODI' => 'REVIEW-GIFT-700', 'FACT_REL' => null]];
        }
        if ($sourceType !== 'PACK') {
            return null;
        }

        $items = [];
        foreach ([1, 2] as $ordinal) {
            $items[] = [
                'ordinal' => $ordinal,
                'inscription' => [
                    'ID' => 700 + $ordinal,
                    'IDPAG' => 700,
                    'ANY' => 2026,
                    'MES' => '10',
                    'NOM' => 'Participant de prova',
                    'DNI' => '12345678Z',
                    'A_PAGAR' => '40.00',
                ],
                'course' => ['NOM_CURS' => 'Curs de prova ' . $ordinal],
            ];
        }
        return ['pack' => ['ID_PACK' => 700], 'items' => $items];
    }

    private function latePayload(): array
    {
        return [
            'ds_order' => '063000000118',
            'amount' => '80.00',
            'response_code' => '0000',
            'currency' => 'EUR',
            'currency_code' => '978',
            'terminal' => '1',
            'signature_version' => 'HMAC_SHA512_V2',
            'payload_hash' => str_repeat('6', 64),
        ];
    }

    /** Create a once-valid intent, then simulate time passing in the test DB.
     * The production creator correctly refuses a brand-new expired intent.
     */
    private function createExpiredIntent(\PDO $db, string $order, string $type, string $amount): void
    {
        $this->createIntent($db, $order, $type, $amount, '2099-01-01 00:00:00');
        $statement = $db->prepare('UPDATE redsys_payment_intent SET EXPIRES_AT = ? WHERE DS_ORDER = ?');
        $statement->execute(['2000-01-01 00:00:00', $order]);
    }

    private function createIntent(\PDO $db, string $dsOrder, string $sourceType, string $amount, ?string $expiresAt = null, ?array $snapshot = null): array
    {
        return (new RedsysPaymentIntentService(
            new RedsysPaymentIntentRepository(),
            new UuidGenerator()
        ))->create($db, [
            'ds_order' => $dsOrder,
            'idpag' => $sourceType === 'REGAL' ? null : 700,
            'source_type' => $sourceType,
            'source_id' => '700',
            'expected_amount' => $amount,
            'expires_at' => $expiresAt,
            'currency' => 'EUR',
            'terminal' => '1',
            'snapshot' => $snapshot ?? ($sourceType === 'CURS'
                ? [
                    'inscription' => [
                        'ID' => 700,
                        'IDPAG' => 700,
                        'ANY' => 2026,
                        'MES' => '10',
                        'CURS' => 'ABC',
                        'NOM' => 'Maria',
                        'COGNOMS' => 'Exemple',
                        'DNI' => '12345678Z',
                        'A_PAGAR' => $amount,
                    ],
                    'course' => ['NOM_CURS' => 'Curs de prova'],
                    'payment' => ['amount' => $amount],
                ]
                : ['billing' => ['tax_id' => '12345678Z']]),
        ]);
    }

    private function callbackService(): RedsysCallbackService
    {
        return new RedsysCallbackService(
            new RedsysPaymentIntentRepository(),
            new RedsysNotificationRepository(),
            new RedsysCallbackQueueRepository(new UuidGenerator()),
            new IncidentRepository()
        );
    }
}
