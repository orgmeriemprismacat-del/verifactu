<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/**
 * Candidate internal post-settlement producer. Not exposed by HTTP or wired
 * into a scheduler yet. No fiscal mutation, second worker or SMTP.
 */
final class GiftFiscalDeliveryProducer
{
    public const POLICY_ENV = 'SIF_GIFT_FISCAL_DELIVERY_POLICY';

    public static function enabled(): bool
    {
        return getenv(self::POLICY_ENV) === GiftFiscalDeliveryPlanner::POLICY
            && in_array(getenv('SIF_ENV'), ['development','preproduction'], true)
            && PrivatePaymentNotificationWorker::giftSmtpReady();
    }

    public function enqueue(\PDO $db, string $invoiceUuid, string $documentRoot): array
    {
        // Deliberately disabled by default; this candidate does not grant
        // a new permission to existing payment actors or UC049 operators.
        if (!self::enabled()) {
            return ['state'=>'POLICY_DISABLED','queued'=>false];
        }
        Uc049InvoiceMailScope::assertEnvironment(Uc049InvoiceMailScope::FISCAL, true);
        return FiscalInvoiceDeliveryFence::withLock($db, $invoiceUuid, function () use ($db, $invoiceUuid, $documentRoot): array {
            $planner = new GiftFiscalDeliveryPlanner();
            $plan = $planner->inspect($db, $invoiceUuid);
            if (($plan['state'] ?? null) !== 'CANDIDATE_REQUIRES_AUTHORIZATION') {
                return ['state'=>$plan['state'],'queued'=>false];
            }
            $message = $plan['message'];
            $payload = $message['payload'];
            $request = (new UuidGenerator())->generate();
            $this->verifyDocument($db, $documentRoot, $invoiceUuid, $payload, $request, $message['correlation_id']);

            // Re-read committed evidence and all conflicting notifications
            // under the SAME producer fence after custody I/O.
            if (!self::enabled() || $planner->inspect($db, $invoiceUuid) !== $plan) {
                throw SifException::conflict('REGAL fiscal plan changed before enqueue');
            }
            try {
                if ($db->beginTransaction() !== true) {
                    throw SifException::unavailable('REGAL fiscal enqueue BEGIN uncertain');
                }
                $outbox = new NotificationOutboxRepository(new UuidGenerator());
                $outcome = $outbox->enqueue($db, $message);
                // The lock + preflight must observe a new command. Any
                // unexpected reuse means another producer bypassed the fence.
                if (($outcome['idempotency_reused'] ?? null) !== false) {
                    throw SifException::conflict('REGAL fiscal enqueue requires reconciliation');
                }
                (new SifAuditEventRepository())->append($db, [
                    'request_id'=>$request, 'correlation_id'=>$message['correlation_id'],
                    'action'=>'REGAL_FISCAL_INVOICE_ENQUEUE', 'result'=>'SUCCEEDED',
                    'resource_type'=>'FACTURA', 'resource_id'=>$invoiceUuid,
                    'source_environment'=>strtoupper((string)getenv('SIF_ENV')),
                    'source_channel'=>'WORKER', 'actor_type'=>'SYSTEM',
                    'actor_id'=>'REGAL_FISCAL_DELIVERY_PRODUCER',
                    'reason_code'=>GiftFiscalDeliveryPlanner::POLICY,
                    'after_snapshot'=>self::auditSnapshot($message, $outcome['uuid_notification']),
                ]);
                if ($db->commit() !== true) {
                    throw SifException::unavailable('REGAL fiscal enqueue COMMIT uncertain');
                }
            } catch (\Throwable $error) {
                if ($db->inTransaction()) $db->rollBack();
                throw $error;
            }
            return ['state'=>'PENDING','queued'=>true,'uuid_notification'=>$outcome['uuid_notification']];
        });
    }

    /** Stable audit fingerprint to be revalidated by the future composer. */
    public static function auditSnapshot(array $message, string $notificationUuid): array
    {
        return [
            'uuid_notification'=>$notificationUuid,
            'idempotency_key'=>$message['idempotency_key'],
            'uuid_factura'=>$message['uuid_factura'],
            'uuid_payment'=>$message['uuid_payment'],
            'recipient_hash'=>$message['recipient_hash'],
            'payload'=>$message['payload'],
        ];
    }

    private function verifyDocument(\PDO $db, string $root, string $invoice, array $payload, string $request, string $key): void
    {
        $document = (new DocumentAccessRepository())->findById($db, $payload['document_id']);
        if (!is_array($document) || ($document['UUID_FACTURA'] ?? null) !== $invoice
            || ($document['TIPUS'] ?? null) !== 'PDF'
            || !in_array($document['ESTAT'] ?? null, ['READY','ARCHIVED'], true)
            || ($document['HASH_FITXER'] ?? null) !== $payload['document_sha256']) {
            throw SifException::conflict('REGAL fiscal document identity changed');
        }
        $access = new FiscalDocumentAccessRepository(new UuidGenerator());
        $event = [
            'document_id'=>$payload['document_id'], 'uuid_factura'=>$invoice,
            'action'=>'MAIL_PREPARE','actor_type'=>'SYSTEM',
            'actor_id'=>'REGAL_FISCAL_DELIVERY_PRODUCER','source_channel'=>'WORKER',
            'request_id'=>$request,'correlation_id'=>$key,
        ];
        // Persist REQUESTED before reading bytes, not in the outbox transaction.
        $access->append($db,$event+['result'=>'REQUESTED','reason_code'=>'BEFORE_CUSTODY']);
        try {
            $ref = $document['STORAGE_REF'] ?? null;
            if (!is_string($ref) || trim($ref)==='') $ref=$document['PATH_FITXER'] ?? null;
            if (!is_string($ref) || trim($ref)==='') throw SifException::conflict('REGAL fiscal storage reference missing');
            $bytes=(new PrivateDocumentStore($root))->readVerified($ref,$payload['document_sha256']);
            if (strlen($bytes)<10 || !str_starts_with($bytes,'%PDF-')
                || !str_contains(substr($bytes,-1024),'%%EOF')) {
                throw SifException::conflict('REGAL fiscal PDF format invalid');
            }
        } catch (\Throwable $error) {
            $access->append($db,$event+['result'=>'FAILED','reason_code'=>'PRE_SEND_DENIED']);
            throw $error;
        }
        $access->append($db,$event+['result'=>'ALLOWED','reason_code'=>'VERIFIED_PDF_NO_SEND']);
    }
}
