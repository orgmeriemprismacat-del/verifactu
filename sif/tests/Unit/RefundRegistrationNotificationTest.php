<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Unit;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Service\NotificationMailTransportInterface;
use Prisma\Sif\Service\NotificationOutboxDeliveryService;
use Prisma\Sif\Service\PayloadIdempotencyValidator;
use Prisma\Sif\Service\RefundRegistrationNotificationComposer;
use Prisma\Sif\Service\RefundRegistrationNotificationContactSource;
use Prisma\Sif\Service\RefundRegistrationNotificationService;
use Prisma\Sif\Service\RefundRegistrationNotificationWorker;
use Prisma\Sif\Tests\Support\Assert;
use Prisma\Sif\Tests\Support\RefundWorkflowPdo;

/** Real services and repositories; PDO and SMTP are explicit synthetic doubles. */
final class RefundRegistrationNotificationTest
{
    public function testQueueRequiresCallerTransactionAndAuthenticatedContext(): void
    {
        $db = new RefundNoticePdo();
        Assert::throws(\LogicException::class, fn () => (new RefundRegistrationNotificationService([]))->queue($db, $db->case, self::context()));
        $db->beginTransaction();
        Assert::throws(\Throwable::class, fn () => (new RefundRegistrationNotificationService([]))->queue($db, $db->case, []));
        Assert::same([], $db->outbox);
    }

    public function testUnconfirmedCaseCannotQueueDespiteValidContact(): void
    {
        $db = new RefundNoticePdo(); $db->case['state'] = 'PREVIEWED';
        Assert::throws(\Throwable::class, fn () => $this->queue($db));
        Assert::same([], $db->outbox);
    }

    public function testMissingContactRequiresExplicitRecoveryWithoutFinancialWrites(): void
    {
        $db = new RefundNoticePdo(); $db->case['evidence']['notification'] = null;
        $before = $db->payments;
        $result = $this->queue($db);
        Assert::same('CONTACT_REQUIRED', $result['state']);
        Assert::same([], $db->outbox); Assert::same($before, $db->payments);
    }

    public function testSignedContactQueuesMinimalPrivatePayload(): void
    {
        $db = new RefundNoticePdo(); $before = $db->payments;
        $result = $this->queue($db); $row = $db->outbox[$result['uuid_notification']];
        Assert::same('QUEUED', $result['state']); Assert::same(false, $result['idempotency_reused']);
        Assert::same('REFUND_REGISTERED', $row['TEMPLATE_CODE']); Assert::same('UC028-v1', $row['TEMPLATE_VERSION']);
        Assert::same(null, $row['UUID_FACTURA']); Assert::same($before, $db->payments);
        foreach (['PRIVATE COMPANY', 'PRIVATE PARTICIPANT', 'BANK-SECRET', 'allocations', 'destination_sha256'] as $secret) {
            Assert::same(false, str_contains($row['PAYLOAD_JSON'], $secret));
        }
        Assert::same(false, str_contains(json_encode($result), '@'));
    }

    public function testRepeatedQueueUsesSameNoticeWithNewRequestId(): void
    {
        $db = new RefundNoticePdo(); $first = $this->queue($db);
        $second = $this->queue($db, [], ['actor_id' => 'another-operator', 'request_id' => 'different-request']);
        Assert::same($first['uuid_notification'], $second['uuid_notification']);
        Assert::same(true, $second['idempotency_reused']); Assert::same(1, count($db->outbox));
    }

    public function testContactReferencesPreserveTheVerifiedUnicodeContract(): void
    {
        $db = new RefundNoticePdo();
        $db->case['evidence']['beneficiary']['ref'] = 'Entitat àmbit 1';
        $db->case['evidence']['notification']['evidence_ref'] = 'Revisió de contacte / expedient 28';
        $result = $this->queue($db);
        $payload = json_decode($db->outbox[$result['uuid_notification']]['PAYLOAD_JSON'], true, 32, JSON_THROW_ON_ERROR);
        Assert::same('Revisió de contacte / expedient 28', $payload['contact']['evidence_ref']);

        $this->withContacts(function (string $path): void {
            $db = new RefundNoticePdo(); $db->case['evidence']['notification'] = null;
            $db->case['evidence']['beneficiary']['ref'] = 'Entitat àmbit 1';
            $this->writeContacts($path, [self::contact(['beneficiary_ref' => 'Entitat àmbit 1',
                'verified_by' => 'Operador àmbit 1', 'evidence_ref' => 'Revisió de contacte / expedient 28'])]);
            Assert::same('QUEUED', $this->queue($db, self::config($path))['state']);
        });
    }

    public function testContactReferenceValidationRejectsControlsAndIdentityOverflow(): void
    {
        foreach (["ENTITY\nREF", str_repeat('à', 121)] as $reference) {
            $db = new RefundNoticePdo(); $db->case['evidence']['beneficiary']['ref'] = $reference;
            Assert::throws(\Throwable::class, fn () => $this->queue($db));
            Assert::same([], $db->outbox);
        }
        $db = new RefundNoticePdo(); $db->case['evidence']['notification']['evidence_ref'] = "CONTACT\r\nINJECTED";
        Assert::throws(\Throwable::class, fn () => $this->queue($db));
        Assert::same([], $db->outbox);
    }

    public function testNewRecipientCannotCreateSecondNoticeForSameRefund(): void
    {
        $db = new RefundNoticePdo(); $this->queue($db);
        $db->case['evidence']['notification']['email'] = 'another@example.invalid';
        Assert::throws(\Throwable::class, fn () => $this->queue($db)); Assert::same(1, count($db->outbox));
    }

    public function testChangedEvidenceCannotReuseTheSameNotice(): void
    {
        $db = new RefundNoticePdo(); $this->queue($db);
        $db->case['evidence']['reference'] = 'DIFFERENT-EXTERNAL-RETURN';
        Assert::throws(\Throwable::class, fn () => $this->queue($db)); Assert::same(1, count($db->outbox));
    }

    public function testDifferentPaymentAmountOrMovementCannotBeCommunicated(): void
    {
        foreach ([['IMPORT' => '90.00'], ['TIPUS_MOVIMENT' => 'CHARGE'], ['ESTAT' => 'PENDING']] as $delta) {
            $db = new RefundNoticePdo(); $db->payments[RefundNoticePdo::PAYMENT] = array_replace($db->payments[RefundNoticePdo::PAYMENT], $delta);
            Assert::throws(\Throwable::class, fn () => $this->queue($db)); Assert::same([], $db->outbox);
        }
    }

    public function testPrivateContactRequiresMatchingBeneficiaryAndProof(): void
    {
        $this->withContacts(function (string $path): void {
            $db = new RefundNoticePdo(); $db->case['evidence']['notification'] = null;
            $config = self::config($path);
            $this->writeContacts($path, [self::contact(['beneficiary_ref' => 'ANOTHER-ENTITY'])]);
            Assert::same('CONTACT_REQUIRED', $this->queue($db, $config)['state']);
            $this->writeContacts($path, [self::contact()]);
            $before = $db->payments;
            Assert::same('QUEUED', $this->queue($db, $config)['state']);
            Assert::same($before, $db->payments); Assert::same(1, count($db->outbox));
        });
    }

    public function testAmbiguousOrUnverifiedPrivateContactsFailClosed(): void
    {
        $this->withContacts(function (string $path): void {
            $db = new RefundNoticePdo(); $db->case['evidence']['notification'] = null;
            foreach ([[self::contact(), self::contact()], [self::contact(['verified_by' => ''])],
                [self::contact(['evidence_ref' => ''])], [self::contact(['verified_at' => '2999-01-01 12:00:00'])],
                [self::contact(['verified_at' => '2026-02-30 12:00:00'])],
                [self::contact(['email' => "one@example.invalid\r\nBcc: other@example.invalid"])]] as $contacts) {
                $this->writeContacts($path, $contacts);
                Assert::throws(\Throwable::class, fn () => $this->queue($db, self::config($path)));
            }
            Assert::same([], $db->outbox);
        });
    }

    public function testInactiveContactDoesNotAuthorizeMail(): void
    {
        $this->withContacts(function (string $path): void {
            $this->writeContacts($path, [self::contact(['active' => false])]);
            $db = new RefundNoticePdo(); $db->case['evidence']['notification'] = null;
            Assert::same('CONTACT_REQUIRED', $this->queue($db, self::config($path))['state']);
        });
    }

    public function testPrivateContactFileRejectsSymlinkReadablePermissionsAndPublicRoot(): void
    {
        $this->withContacts(function (string $path): void {
            $this->writeContacts($path, [self::contact()]);
            $db = new RefundNoticePdo(); $db->case['evidence']['notification'] = null;
            chmod($path, 0644);
            Assert::throws(\Throwable::class, fn () => $this->queue($db, self::config($path)));
            chmod($path, 0600); $link = dirname($path) . '/alias.json'; symlink($path, $link);
            try { Assert::throws(\Throwable::class, fn () => $this->queue($db, self::config($link))); }
            finally { unlink($link); }
            $old = $_SERVER['DOCUMENT_ROOT'] ?? null; $_SERVER['DOCUMENT_ROOT'] = dirname($path);
            try { Assert::throws(\Throwable::class, fn () => $this->queue($db, self::config($path))); }
            finally { if ($old === null) unset($_SERVER['DOCUMENT_ROOT']); else $_SERVER['DOCUMENT_ROOT'] = $old; }
            Assert::same([], $db->outbox);
        });
    }

    public function testMalformedOversizedPrivateContactsDoNotQueue(): void
    {
        $this->withContacts(function (string $path): void {
            $db = new RefundNoticePdo(); $db->case['evidence']['notification'] = null;
            foreach (['{bad json', str_repeat(' ', 1048577)] as $bytes) {
                file_put_contents($path, $bytes); chmod($path, 0600); clearstatcache();
                Assert::throws(\Throwable::class, fn () => $this->queue($db, self::config($path)));
            }
        });
    }

    public function testTemplateDisclosesOnlyOwnRefundFacts(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db);
        $message = (new RefundRegistrationNotificationComposer([]))->prepare($db, $db->outbox[$queued['uuid_notification']]);
        Assert::same('recipient@example.invalid', $message['to']); Assert::same([], $message['attachments']);
        Assert::stringContainsString('40,00 EUR', $message['text']); Assert::stringContainsString('26/10/2026', $message['text']);
        foreach (['PRIVATE COMPANY', 'PRIVATE PARTICIPANT', 'BANK-SECRET', 'ENTITY-REF-1', 'CONTACT:SIGNED-1'] as $private) {
            Assert::same(false, str_contains($message['text'], $private)); Assert::same(false, str_contains($message['html'], $private));
        }
    }

    public function testTemplateRejectsInvalidAddressDateAndApproximateMoney(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $payload = json_decode($db->outbox[$queued['uuid_notification']]['PAYLOAD_JSON'], true);
        foreach ([['amount' => '40.001'], ['settled_at' => '2026-02-30 12:00:00'],
            ['contact' => ['email' => 'recipient@example.invalid,other@example.invalid']]] as $delta) {
            Assert::throws(\Throwable::class, fn () => RefundRegistrationNotificationComposer::render(array_replace($payload, $delta)));
        }
    }

    public function testComposerRechecksJournalIntegrityAndPersistentPayment(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $row = $db->outbox[$queued['uuid_notification']];
        $db->journalHash = str_repeat('0', 64);
        Assert::throws(\Throwable::class, fn () => (new RefundRegistrationNotificationComposer([]))->prepare($db, $row));
        $db->journalHash = null; $db->case['result']['uuid_payment'] = '00000000-0000-4000-8000-000000000099';
        Assert::throws(\Throwable::class, fn () => (new RefundRegistrationNotificationComposer([]))->prepare($db, $row));
    }

    public function testAlteredOutboxRecipientOrAdditionalPayloadCannotBeSent(): void
    {
        foreach (['address', 'extra'] as $variant) {
            $db = new RefundNoticePdo(); $queued = $this->queue($db); $id = $queued['uuid_notification'];
            $payload = json_decode($db->outbox[$id]['PAYLOAD_JSON'], true);
            if ($variant === 'address') $payload['contact']['email'] = 'attacker@example.invalid';
            else $payload['participants'] = ['PRIVATE PARTICIPANT'];
            $db->outbox[$id]['PAYLOAD_JSON'] = json_encode($payload);
            $transport = new RefundNoticeTransport();
            Assert::same('REVIEW_REQUIRED', $this->worker($transport)->processOne($db, $id, true)['status']);
            Assert::same(0, $transport->sends); Assert::same('PENDING', $db->outbox[$id]['STATUS']);
        }
    }

    public function testDryRunDoesNotClaimOrExposeAddress(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $before = [$db->outbox, $db->attempts, $db->payments];
        $result = $this->worker()->processOne($db, $queued['uuid_notification']);
        Assert::same('READY', $result['status']); Assert::same($before, [$db->outbox, $db->attempts, $db->payments]);
        Assert::same(false, str_contains(json_encode($result), '@'));
    }

    public function testWorkerCannotRunInsideTheEconomicTransaction(): void
    {
        $db = new RefundNoticePdo(); $db->beginTransaction();
        Assert::throws(\LogicException::class, fn () => $this->worker()->runBatch($db)); Assert::same(0, $db->queries);
    }

    public function testMissingTransportFailsBeforeAnyLookup(): void
    {
        $db = new RefundNoticePdo();
        Assert::throws(\LogicException::class, fn () => $this->worker()->processOne($db, RefundNoticePdo::PAYMENT, true));
        Assert::same(0, $db->queries);
    }

    public function testBatchAndDirectEntryNeverClaimOtherTemplates(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $id = $queued['uuid_notification'];
        $db->outbox[$id]['TEMPLATE_CODE'] = 'COURSE_PAYMENT_CONFIRMED';
        Assert::same([], $this->worker()->runBatch($db));
        Assert::same('UNSUPPORTED_TEMPLATE_REVIEW', $this->worker()->processOne($db, $id)['status']);
        Assert::same([], $db->attempts); Assert::same('PENDING', $db->outbox[$id]['STATUS']);
    }

    public function testSuccessfulTransportUsesOneClaimAndNeverRepeatsEconomy(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $before = $db->payments; $transport = new RefundNoticeTransport();
        $transport->db = $db;
        $result = $this->worker($transport)->processOne($db, $queued['uuid_notification'], true);
        Assert::same('SENT', $result['status']); Assert::same(true, $result['sent']); Assert::same(1, $transport->sends);
        Assert::same(false, $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['sent']);
        Assert::same(1, $transport->sends); Assert::same($before, $db->payments); Assert::same(1, count($db->attempts));
        Assert::same('SENT', $this->queue($db)['state']);
    }

    public function testTimeoutRetainsAmbiguityAndDoesNotResend(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $id = $queued['uuid_notification'];
        $transport = new RefundNoticeTransport(); $transport->fail = true;
        Assert::same('AMBIGUOUS_REVIEW', $this->worker($transport)->processOne($db, $id, true)['status']);
        Assert::same('SENDING', $db->outbox[$id]['STATUS']);
        Assert::same('SENDING', $this->worker($transport)->processOne($db, $id, true)['status']);
        Assert::same(1, $transport->sends);
        Assert::throws(\Throwable::class, fn () => $this->worker()->requeuePreSend($db, $id, 'operator-1', 'REVIEWED'));
    }

    public function testPostclaimMutationStopsSmtpAndSupportsSafeNotificationOnlyRetry(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $id = $queued['uuid_notification']; $original = $db->outbox[$id]['PAYLOAD_JSON'];
        $db->afterCommit = function () use ($db, $id): void { $db->outbox[$id]['PAYLOAD_JSON'] = '{}'; };
        $transport = new RefundNoticeTransport();
        Assert::same('FAILED_PRE_SEND', $this->worker($transport)->processOne($db, $id, true)['status']);
        Assert::same(0, $transport->sends); Assert::same('FAILED', $db->outbox[$id]['STATUS']);
        // Synthetic repair restores the original immutable row, not a new recipient.
        $db->outbox[$id]['PAYLOAD_JSON'] = $original; $before = $db->payments;
        Assert::same(true, $this->worker()->requeuePreSend($db, $id, 'operator-1', 'RESTORED_SOURCE')['requeued']);
        Assert::same('SENT', $this->worker($transport)->processOne($db, $id, true)['status']);
        Assert::same(1, $transport->sends); Assert::same($before, $db->payments);
    }

    public function testClaimCommitAckLossNeverReachesTransport(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $db->failCommitState = 'SENDING';
        $transport = new RefundNoticeTransport();
        Assert::throws(\Throwable::class, fn () => $this->worker($transport)->processOne($db, $queued['uuid_notification'], true));
        Assert::same(0, $transport->sends); Assert::same('SENDING', $db->outbox[$queued['uuid_notification']]['STATUS']);
    }

    public function testAcceptedMessageWithLostPersistenceAckDoesNotResend(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $db->failCommitState = 'SENT';
        $transport = new RefundNoticeTransport();
        Assert::same('ACCEPTED_UNRECORDED_REVIEW', $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['status']);
        Assert::same(1, $transport->sends); Assert::same('SENT', $db->outbox[$queued['uuid_notification']]['STATUS']);
        $this->worker($transport)->processOne($db, $queued['uuid_notification'], true); Assert::same(1, $transport->sends);
    }

    public function testManualProviderAcceptanceReconciliationSendsNoSecondMail(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $id = $queued['uuid_notification'];
        $transport = new RefundNoticeTransport(); $transport->fail = true;
        $this->worker($transport)->processOne($db, $id, true); $before = $db->payments;
        $attempt = array_key_first($db->attempts);
        $result = $this->worker()->reconcileAccepted($db, $id, $attempt, 'operator-1', 'SMTP-ACCEPTED-1', 'SMTP:EVIDENCE-1');
        Assert::same('SENT', $result['status']); Assert::same(false, $result['sent_another_email']);
        Assert::same(1, $transport->sends); Assert::same($before, $db->payments);
    }

    public function testDivergentCompletedSourceBindingsPreventClaimAndTransport(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $before = $db->payments;
        $db->case['source_binding_hashes'] = [RefundWorkflowPdo::INVOICE . '|28|DIRECT' =>
            ['UC071|credit:' . RefundWorkflowPdo::CREDIT => str_repeat('f', 64)]];
        $transport = new RefundNoticeTransport();
        Assert::same('REVIEW_REQUIRED', $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['status']);
        Assert::same(0, $transport->sends); Assert::same([], $db->attempts);
        Assert::same($before, $db->payments); Assert::same('COMPLETED', $db->case['state']);
        Assert::same(RefundNoticePdo::PAYMENT, $db->case['result']['uuid_payment']);
    }

    public function testRecordedRefundWithMissingProvenanceCannotBeSent(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $before = $db->payments;
        $db->finance->state['provenance'] = [];
        $transport = new RefundNoticeTransport();
        Assert::same('REVIEW_REQUIRED', $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['status']);
        Assert::same(0, $transport->sends); Assert::same([], $db->attempts); Assert::same($before, $db->payments);
    }

    public function testUnconfirmedReadCommitNeverAuthorizesNotificationClaim(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $db->failCommitAt = $db->commits + 1;
        $transport = new RefundNoticeTransport();
        Assert::same('REVIEW_REQUIRED', $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['status']);
        Assert::same(0, $transport->sends); Assert::same([], $db->attempts);
        Assert::same('PENDING', $db->outbox[$queued['uuid_notification']]['STATUS']);
    }

    public function testSourceBindingDriftAfterClaimStopsBeforeSmtp(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $before = $db->payments;
        $db->afterCommit = function () use ($db): void {
            $db->case['source_binding_hashes'] = [RefundWorkflowPdo::INVOICE . '|28|DIRECT' =>
                ['UC071|transfer:' . RefundWorkflowPdo::SOURCE_ONE => str_repeat('e', 64)]];
        };
        $transport = new RefundNoticeTransport();
        Assert::same('FAILED_PRE_SEND', $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['status']);
        Assert::same(0, $transport->sends); Assert::same($before, $db->payments);
        Assert::same('FAILED', $db->outbox[$queued['uuid_notification']]['STATUS']);
        $db->case['source_binding_hashes'] = [];
        Assert::same(true, $this->worker()->requeuePreSend($db, $queued['uuid_notification'], 'operator-1', 'RECONCILED_SOURCE')['requeued']);
        Assert::same('SENT', $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['status']);
        Assert::same(1, $transport->sends); Assert::same($before, $db->payments);
    }

    public function testRefundReceiptMetadataChangesBlockTransport(): void
    {
        foreach (['METODE' => 'MANUAL', 'DATA_MOVIMENT' => '2026-10-25 12:30:00',
            'PROVIDER_REF' => 'OTHER-RETURN', 'REFERENCIA_BANCARIA' => 'OTHER-REFERENCE',
            'BANK_NAME' => 'OTHER-BANK', 'DS_ORDER' => 'ORIGINAL-CHARGE-ORDER'] as $field => $value) {
            $db = new RefundNoticePdo(); $queued = $this->queue($db);
            $db->payments[RefundNoticePdo::PAYMENT][$field] = $value; $before = $db->payments;
            $transport = new RefundNoticeTransport();
            Assert::same('REVIEW_REQUIRED', $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['status']);
            Assert::same(0, $transport->sends); Assert::same([], $db->attempts); Assert::same($before, $db->payments);
        }
    }

    public function testMissingOrExtraRefundInvoiceAllocationsBlockTransport(): void
    {
        foreach (['missing', 'extra'] as $mutation) {
            $db = new RefundNoticePdo(); $queued = $this->queue($db);
            if ($mutation === 'missing') {
                $db->finance->state['allocations'] = array_values(array_filter($db->finance->state['allocations'],
                    fn ($row) => $row['UUID_PAYMENT'] !== RefundNoticePdo::PAYMENT));
            } else {
                $db->finance->state['allocations'][] = ['ID' => 4, 'UUID_PAYMENT' => RefundNoticePdo::PAYMENT,
                    'UUID_FACTURA' => RefundWorkflowPdo::INVOICE_TWO, 'IMPORT_ASSIGNAT' => '1.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_REFUND'];
            }
            $transport = new RefundNoticeTransport();
            Assert::same('REVIEW_REQUIRED', $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['status']);
            Assert::same(0, $transport->sends); Assert::same([], $db->attempts);
        }
    }

    public function testMissingOrForeignExternalReceiptClaimsBlockTransport(): void
    {
        foreach (['missing', 'foreign'] as $mutation) {
            $db = new RefundNoticePdo(); $queued = $this->queue($db);
            if ($mutation === 'missing') unset($db->finance->state['claims']['PROVIDER_REF|SYNTHETIC-RETURN-28']);
            else $db->finance->state['claims']['PROVIDER_REF|SYNTHETIC-RETURN-28']['UUID_PAYMENT'] = RefundWorkflowPdo::CHARGE;
            $transport = new RefundNoticeTransport();
            Assert::same('REVIEW_REQUIRED', $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['status']);
            Assert::same(0, $transport->sends); Assert::same([], $db->attempts);
        }
    }

    public function testPostclaimReceiptMutationStopsAndRecoversTheSameNotice(): void
    {
        $db = new RefundNoticePdo(); $queued = $this->queue($db); $original = $db->payments[RefundNoticePdo::PAYMENT]['PROVIDER_REF'];
        $db->afterCommit = function () use ($db): void { $db->payments[RefundNoticePdo::PAYMENT]['PROVIDER_REF'] = 'SUBSTITUTED-AFTER-CLAIM'; };
        $transport = new RefundNoticeTransport();
        Assert::same('FAILED_PRE_SEND', $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['status']);
        Assert::same(0, $transport->sends);
        $db->payments[RefundNoticePdo::PAYMENT]['PROVIDER_REF'] = $original;
        Assert::same(true, $this->worker()->requeuePreSend($db, $queued['uuid_notification'], 'operator-1', 'RECONCILED_RECEIPT')['requeued']);
        Assert::same('SENT', $this->worker($transport)->processOne($db, $queued['uuid_notification'], true)['status']);
        Assert::same(1, $transport->sends); Assert::same(1, count($db->outbox));
    }

    public function testRevokedPrivateContactPreventsDeliveryWithoutChangingMoney(): void
    {
        $this->withContacts(function (string $path): void {
            $this->writeContacts($path, [self::contact()]); $db = new RefundNoticePdo(); $db->case['evidence']['notification'] = null;
            $config = self::config($path); $queued = $this->queue($db, $config);
            $this->writeContacts($path, [self::contact(['active' => false])]); $transport = new RefundNoticeTransport();
            Assert::same('REVIEW_REQUIRED', $this->worker($transport, $config)->processOne($db, $queued['uuid_notification'], true)['status']);
            Assert::same(0, $transport->sends); Assert::same([], $db->attempts);
        });
    }

    public function testSilentOutboxInsertFailureCannotBecomeQueued(): void
    {
        $db = new RefundNoticePdo(); $db->failInsert = true;
        Assert::throws(\Throwable::class, fn () => $this->queue($db)); Assert::same([], $db->outbox);
    }

    public function testInvalidCliScopeIsRejectedBeforeRuntimeConfiguration(): void
    {
        $script = dirname(__DIR__, 2) . '/scripts/run-refund-notifications.php';
        foreach ([['--send-real', '--dry-run'], ['--limit=0'], ['--uuid=not-a-uuid'], ['--dry-run', '--requeue-pre-send=' . RefundNoticePdo::PAYMENT]] as $args) {
            $pipes = []; $process = proc_open([PHP_BINARY, $script, ...$args], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($process)) throw new \RuntimeException('CLI test process unavailable');
            fclose($pipes[0]); $out = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
            Assert::same(2, proc_close($process)); Assert::same('', $out); Assert::same(false, str_contains($error, 'configuration'));
        }
    }

    private function queue(RefundNoticePdo $db, array $config = [], ?array $context = null): array
    {
        $db->beginTransaction();
        try { $result = (new RefundRegistrationNotificationService($config))->queue($db, $db->case, $context ?? self::context()); $db->commit(); return $result; }
        catch (\Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
    }

    private function worker(?NotificationMailTransportInterface $transport = null, array $config = []): RefundRegistrationNotificationWorker
    {
        return new RefundRegistrationNotificationWorker(new NotificationOutboxDeliveryService(new UuidGenerator()), new RefundRegistrationNotificationComposer($config), $transport);
    }

    private static function context(): array { return ['actor_id' => 'operator-1', 'request_id' => 'request-1']; }
    private static function config(string $path): array { return ['refund_registration' => ['notification_contacts_file' => $path]]; }
    private static function contact(array $delta = []): array
    {
        return array_replace(['active' => true, 'beneficiary_type' => 'ENTITY', 'beneficiary_ref' => 'ENTITY-REF-1',
            'email' => 'recipient@example.invalid', 'evidence_ref' => 'CONTACT:PRIVATE-1', 'verified_by' => 'operator-1',
            'verified_at' => '2020-01-01 12:00:00'], $delta);
    }

    private function withContacts(callable $run): void
    {
        $dir = sys_get_temp_dir() . '/uc028-notice-' . bin2hex(random_bytes(8)); mkdir($dir, 0700);
        $path = $dir . '/contacts.json';
        try { $run($path); } finally { if (is_file($path)) unlink($path); rmdir($dir); }
    }
    private function writeContacts(string $path, array $contacts): void
    {
        file_put_contents($path, json_encode(['schema' => 'UC028_VERIFIED_CONTACTS_V1', 'contacts' => $contacts], JSON_THROW_ON_ERROR));
        chmod($path, 0600); clearstatcache();
    }
}

final class RefundNoticeTransport implements NotificationMailTransportInterface
{
    public int $sends = 0;
    public bool $fail = false;
    public ?\PDO $db = null;
    public function send(array $message, string $messageKey): string
    {
        ++$this->sends;
        if ($this->db !== null) Assert::same(false, $this->db->inTransaction());
        Assert::same('recipient@example.invalid', $message['to']); Assert::same([], $message['attachments']);
        if ($this->fail) throw new \RuntimeException('Synthetic transport timeout; no network used');
        return 'SYNTHETIC-MESSAGE-ID';
    }
}

/** A strict in-memory state model. Unknown SQL fails; no economic UPDATE exists. */
final class RefundNoticePdo extends \PDO
{
    public const PAYMENT = '00000000-0000-4000-8000-000000000028';
    public const EXIT = '99999999-9999-4999-8999-999999999928';
    public RefundWorkflowPdo $finance;
    public array $payments;
    public array $outbox = [];
    public array $attempts = [];
    public array $case;
    public ?string $journalHash = null;
    public int $queries = 0;
    public int $commits = 0;
    public int $failCommitAt = -1;
    public ?string $failCommitState = null;
    public bool $failInsert = false;
    public ?\Closure $afterCommit = null;
    private bool $active = false;
    private array $snapshot = [];

    public function __construct()
    {
        $this->finance = new RefundWorkflowPdo();
        $this->payments =& $this->finance->state['payments'];
        $this->payments[self::PAYMENT] = ['UUID_PAYMENT' => self::PAYMENT, 'IDEMPOTENCY_KEY' => 'REFUND|REF:UC028-EXTERNAL-1',
            'TIPUS_MOVIMENT' => 'REFUND', 'IMPORT' => '40.00', 'ESTAT' => 'CONFIRMED', 'METODE' => 'TRANSFERENCIA',
            'DATA_MOVIMENT' => '2026-10-26 12:30:00', 'PROVIDER_REF' => 'SYNTHETIC-RETURN-28',
            'REFERENCIA_BANCARIA' => 'BANK-SECRET', 'BANK_NAME' => 'SYNTHETIC-BANK', 'DS_ORDER' => null];
        foreach (['PROVIDER_REF|SYNTHETIC-RETURN-28', 'BANK_REFERENCE|BANK-SECRET'] as $key) {
            $this->finance->state['claims'][$key] = ['RECEIPT_KEY' => $key, 'UUID_PAYMENT' => self::PAYMENT];
        }
        $this->finance->state['allocations'][] = ['ID' => 3, 'UUID_PAYMENT' => self::PAYMENT,
            'UUID_FACTURA' => RefundWorkflowPdo::INVOICE, 'IMPORT_ASSIGNAT' => '40.00', 'TIPUS_ASSIGNACIO' => 'INVOICE_REFUND'];
        $this->finance->state['funds'][self::EXIT] = array_replace($this->finance->state['funds'][RefundWorkflowPdo::SOURCE_ONE], [
            'ID' => 4, 'UUID_MOVEMENT' => self::EXIT, 'IDEMPOTENCY_KEY' => 'UC028|REFUND_EXIT|' . str_repeat('a', 64) . '|0',
            'MOVEMENT_TYPE' => 'REFUND_EXIT', 'UUID_PAYMENT' => self::PAYMENT, 'ID_INSC_ORIGEN' => 28,
            'ID_INSC_DESTI' => null, 'IMPORT' => '40.00', 'CORRELATION_ID' => str_repeat('a', 64)]);
        foreach ([RefundWorkflowPdo::SOURCE_ONE, RefundWorkflowPdo::SOURCE_TWO] as $i => $source) {
            $this->finance->state['provenance'][] = ['ID' => $i + 1, 'UUID_MOVEMENT' => self::EXIT,
                'UUID_SOURCE_MOVEMENT' => $source, 'RELATION_TYPE' => 'CONSUMES', 'ORDRE' => $i + 1, 'IMPORT' => '20.00'];
        }
        $this->case = ['state' => 'COMPLETED', 'case_id' => str_repeat('a', 64),
            'evidence' => ['version' => 'UC028-EXTERNAL-REFUND-v1', 'status' => 'SETTLED', 'method' => 'TRANSFERENCIA',
                'external_refund_id' => 'SYNTHETIC-RETURN-28', 'bank' => 'SYNTHETIC-BANK',
                'amount' => '40.00', 'currency' => 'EUR', 'settled_at' => '2026-10-26 12:30:00',
                'reference' => 'BANK-SECRET', 'beneficiary' => ['type' => 'ENTITY', 'ref' => 'ENTITY-REF-1',
                    'name' => 'PRIVATE COMPANY', 'destination_sha256' => str_repeat('d', 64)],
                'notification' => ['email' => 'recipient@example.invalid', 'evidence_ref' => 'CONTACT:SIGNED-1'],
                'allocations' => [['uuid_factura' => RefundWorkflowPdo::INVOICE, 'source_enrollment_id' => 28,
                    'amount' => '40.00', 'origin_payment_uuids' => [RefundWorkflowPdo::CHARGE],
                    'owner_type' => 'ENTITY', 'owner_ref' => 'ENTITY-REF-1', 'ownership_basis' => 'DIRECT',
                    'ownership_evidence_ref' => 'PRIVATE-RIGHT', 'consent_evidence_ref' => null,
                    'uuid_credit' => null, 'private_label' => 'PRIVATE PARTICIPANT']]],
            'result' => ['uuid_payment' => self::PAYMENT, 'payment_idempotency_key' => 'REFUND|REF:UC028-EXTERNAL-1']];
    }
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool
    {
        if ($this->active) throw new \LogicException('Nested test transaction');
        $this->snapshot = [$this->payments, $this->outbox, $this->attempts]; $this->active = true; return true;
    }
    public function commit(): bool
    {
        if (!$this->active) throw new \LogicException('No test transaction');
        $this->active = false; ++$this->commits;
        $mutated = $this->outbox !== $this->snapshot[1] || $this->attempts !== $this->snapshot[2];
        $failState = $mutated && $this->failCommitState !== null
            && count(array_filter($this->outbox, fn ($row) => $row['STATUS'] === $this->failCommitState)) > 0;
        if ($mutated && $this->afterCommit !== null) { $hook = $this->afterCommit; $this->afterCommit = null; $hook(); }
        return $this->commits !== $this->failCommitAt && !$failState;
    }
    public function rollBack(): bool
    {
        if (!$this->active) throw new \LogicException('No test transaction');
        [$this->payments, $this->outbox, $this->attempts] = $this->snapshot; $this->active = false; return true;
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false { return new RefundNoticeStatement($this, $query); }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        $statement = $this->prepare($query);
        $statement->execute();
        return $statement;
    }

    public function run(string $raw, array $p): array
    {
        ++$this->queries; $sql = preg_replace('/\s+/', ' ', trim($raw));
        if (str_starts_with($sql, 'SELECT') && str_contains($sql, 'FROM payment_transaction WHERE UUID_PAYMENT')) return [isset($this->payments[$p[0]]) ? [$this->payments[$p[0]]] : [], 0];
        if (str_contains($sql, 'FROM sif_audit_event')) {
            $data = ['schema_version' => 1, 'case' => $this->case, 'case_sha256' => $this->journalHash ?? (new PayloadIdempotencyValidator())->calculateHash($this->case)];
            return [$p[0] === $this->case['case_id'] ? [['CHANGESET_JSON' => json_encode($data)]] : [], 0];
        }
        if (str_contains($sql, 'FROM novice_secretary_decision_journal')) return [[], 0];
        if (str_starts_with($sql, 'INSERT INTO notification_outbox')) {
            $row = array_combine(['UUID_NOTIFICATION', 'IDEMPOTENCY_KEY', 'TEMPLATE_CODE', 'TEMPLATE_VERSION', 'RECIPIENT_TYPE',
                'RECIPIENT_HASH', 'PAYLOAD_JSON', 'UUID_FACTURA', 'UUID_PAYMENT', 'CORRELATION_ID'], $p);
            $row += ['STATUS' => 'PENDING', 'NEXT_ATTEMPT_AT' => null]; $this->outbox[$p[0]] = $row; return [[], 1];
        }
        if (str_starts_with($sql, 'SELECT') && str_contains($sql, 'FROM notification_outbox')) {
            if (str_contains($sql, 'WHERE UUID_NOTIFICATION = ?')) $rows = isset($this->outbox[$p[0]]) ? [$this->outbox[$p[0]]] : [];
            elseif (str_contains($sql, 'WHERE IDEMPOTENCY_KEY = ?')) $rows = array_values(array_filter($this->outbox, fn ($r) => $r['IDEMPOTENCY_KEY'] === $p[0]));
            elseif (str_contains($sql, 'AND UUID_PAYMENT = ?')) $rows = array_values(array_filter($this->outbox, fn ($r) => $r['TEMPLATE_CODE'] === $p[0] && $r['UUID_PAYMENT'] === $p[1] && $r['CORRELATION_ID'] === $p[2]));
            elseif (str_contains($sql, 'TEMPLATE_VERSION = ?')) $rows = array_values(array_filter($this->outbox, fn ($r) => $r['TEMPLATE_CODE'] === $p[0] && $r['TEMPLATE_VERSION'] === $p[1] && $r['STATUS'] === 'PENDING'));
            else throw new \LogicException('Unsupported outbox test SELECT');
            if (str_starts_with($sql, 'SELECT STATUS')) $rows = array_map(fn ($r) => ['STATUS' => $r['STATUS']], $rows);
            return [$rows, 0];
        }
        if (str_starts_with($sql, 'INSERT INTO notification_delivery_attempt')) {
            $this->attempts[$p[0]] = ['UUID_DELIVERY_ATTEMPT' => $p[0], 'UUID_NOTIFICATION' => $p[1], 'ATTEMPT_NO' => $p[2],
                'CHANNEL' => $p[3], 'STATUS' => $p[4], 'ERROR_CODE' => null, 'STALE_FOR_REVIEW' => 1]; return [[], 1];
        }
        if (str_starts_with($sql, 'SELECT') && str_contains($sql, 'FROM notification_delivery_attempt')) {
            if (str_contains($sql, 'MAX(ATTEMPT_NO)')) {
                $rows = array_filter($this->attempts, fn ($r) => $r['UUID_NOTIFICATION'] === $p[0]);
                return [[[1 + max([0, ...array_column($rows, 'ATTEMPT_NO')])]], 0];
            }
            if (str_contains($sql, 'COUNT(*)')) {
                return [[[count(array_filter($this->attempts, fn ($r) => $r['UUID_NOTIFICATION'] === $p[0]
                    && ($r['STATUS'] !== 'FAILED' || $r['ERROR_CODE'] !== 'PRE_SEND_CONFLICT')))]], 0];
            }
            if (str_contains($sql, 'WHERE UUID_DELIVERY_ATTEMPT = ?')) $rows = isset($this->attempts[$p[0]]) && $this->attempts[$p[0]]['UUID_NOTIFICATION'] === $p[1] ? [$this->attempts[$p[0]]] : [];
            else { $rows = array_values(array_filter($this->attempts, fn ($r) => $r['UUID_NOTIFICATION'] === $p[0])); usort($rows, fn ($a, $b) => $b['ATTEMPT_NO'] <=> $a['ATTEMPT_NO']); $rows = array_slice($rows, 0, 1); }
            if (str_starts_with($sql, 'SELECT STATUS FROM')) $rows = array_map(fn ($r) => ['STATUS' => $r['STATUS']], $rows);
            return [$rows, 0];
        }
        if (str_starts_with($sql, 'UPDATE notification_outbox')) {
            $id = $p[0]; if (!isset($this->outbox[$id])) return [[], 0];
            if (str_contains($sql, "SET STATUS = 'SENDING'")) $state = 'SENDING';
            elseif (str_contains($sql, "SET STATUS = 'SENT'")) $state = 'SENT';
            elseif (str_contains($sql, "SET STATUS = 'FAILED'")) $state = 'FAILED';
            elseif (str_contains($sql, "SET STATUS = 'PENDING'")) $state = 'PENDING';
            else throw new \LogicException('Unsupported outbox mutation');
            $this->outbox[$id]['STATUS'] = $state; return [[], 1];
        }
        if (str_starts_with($sql, 'UPDATE notification_delivery_attempt')) {
            if (str_contains($sql, 'SET STATUS = ?')) {
                if (!isset($this->attempts[$p[3]])) return [[], 0];
                $this->attempts[$p[3]] = array_replace($this->attempts[$p[3]], ['STATUS' => $p[0], 'PROVIDER_REF' => $p[1], 'ERROR_CODE' => $p[2]]);
            } elseif (str_contains($sql, 'SET ERROR_DETAIL = CONCAT')) {
                if (!isset($this->attempts[$p[2]])) return [[], 0]; $this->attempts[$p[2]]['ERROR_DETAIL'] = $p[0] . ':' . $p[1];
            } elseif (str_contains($sql, "SET STATUS = 'SENT'")) {
                if (!isset($this->attempts[$p[2]])) return [[], 0];
                $this->attempts[$p[2]] = array_replace($this->attempts[$p[2]], ['STATUS' => 'SENT', 'PROVIDER_REF' => $p[0], 'ERROR_DETAIL' => $p[1]]);
            } else throw new \LogicException('Unsupported attempt mutation');
            return [[], 1];
        }
        if (str_starts_with($sql, 'SELECT TABLE_NAME FROM information_schema.')
            || str_starts_with($sql, 'SELECT') && preg_match('/FROM (?:factura|factura_linia|payment_transaction|payment_allocation|payment_external_receipt_claim|enrollment_fund_movement|enrollment_fund_movement_provenance|credit_balance)\b/', $sql)) {
            return [$this->finance->executeSql($sql, $p), 0];
        }
        throw new \LogicException('Unexpected SQL in notification-only test: ' . $sql);
    }
}

final class RefundNoticeStatement extends \PDOStatement
{
    private array $rows = [];
    private int $affected = 0;
    private string $state = '00000';
    public function __construct(private RefundNoticePdo $db, private string $query) {}
    public function execute(?array $params = null): bool
    {
        if ($this->db->failInsert && str_contains($this->query, 'INSERT INTO notification_outbox')) { $this->state = 'HY000'; return false; }
        [$this->rows, $this->affected] = $this->db->run($this->query, $params ?? []); return true;
    }
    public function closeCursor(): bool { $this->rows = []; return true; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed { return array_shift($this->rows) ?? false; }
    public function fetchColumn(int $column = 0): mixed { $row = array_shift($this->rows); return is_array($row) ? (array_values($row)[$column] ?? false) : false; }
    public function rowCount(): int { return $this->affected; }
    public function errorCode(): ?string { return $this->state; }
}
