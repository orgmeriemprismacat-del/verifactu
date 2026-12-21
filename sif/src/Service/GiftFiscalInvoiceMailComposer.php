<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DocumentAccessRepository;
use Prisma\Sif\Repository\FiscalDocumentAccessRepository;

/** Fiscal-only REGAL mail; called twice by the existing UC058 worker. */
final class GiftFiscalInvoiceMailComposer
{
    public function prepare(\PDO $db, array $row, string $documentRoot): array
    {
        if (!GiftFiscalDeliveryProducer::enabled()) {
            throw SifException::unavailable('REGAL fiscal delivery policy disabled');
        }
        GiftFiscalDeliveryPolicy::assertRuntime($db);
        $uuid=$row['UUID_NOTIFICATION']??null;
        $invoice=$row['UUID_FACTURA']??null;
        if (!is_string($uuid) || !is_string($invoice)
            || !PrivatePaymentNotificationWorker::validNotificationUuid($uuid)
            || !PrivatePaymentNotificationWorker::validNotificationUuid($invoice)
            || $db->inTransaction()) {
            throw SifException::conflict('REGAL fiscal dispatch identity invalid');
        }
        return FiscalInvoiceDeliveryFence::withLock($db,$invoice,function () use ($db,$row,$uuid,$invoice,$documentRoot): array {
            $plan=(new GiftFiscalDeliveryPlanner())->inspect($db,$invoice,$uuid);
            if (($plan['state']??null)!=='CANDIDATE_REQUIRES_AUTHORIZATION') {
                throw SifException::conflict('REGAL fiscal dispatch requires reconciliation');
            }
            $message=$plan['message'];
            self::assertEnvelope($row,$message);
            $payload=$message['payload'];
            $auditHash=hash('sha256',json_encode(GiftFiscalDeliveryProducer::auditSnapshot($message,$uuid),
                JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION|JSON_THROW_ON_ERROR));
            $audit=$this->one($db,"SELECT REQUEST_ID, AFTER_HASH FROM sif_audit_event
                WHERE ACTION='REGAL_FISCAL_INVOICE_ENQUEUE' AND RESULT='SUCCEEDED'
                AND RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND CORRELATION_ID=?
                AND SOURCE_ENVIRONMENT=? AND SOURCE_CHANNEL='WORKER'
                AND ACTOR_TYPE='SYSTEM' AND ACTOR_ID='REGAL_FISCAL_DELIVERY_PRODUCER'
                AND REASON_CODE=? LIMIT 2",[$invoice,$message['correlation_id'],
                strtoupper((string)getenv('SIF_ENV')),GiftFiscalDeliveryPlanner::POLICY]);
            if (($audit['AFTER_HASH']??null)!==$auditHash || !is_string($audit['REQUEST_ID']??null)
                || !PrivatePaymentNotificationWorker::validNotificationUuid($audit['REQUEST_ID'])) {
                throw SifException::conflict('REGAL fiscal dispatch audit does not match');
            }
            $document=(new DocumentAccessRepository())->findById($db,$payload['document_id']);
            if (!is_array($document) || ($document['UUID_FACTURA']??null)!==$invoice
                || ($document['TIPUS']??null)!=='PDF'
                || !in_array($document['ESTAT']??null,['READY','ARCHIVED'],true)
                || ($document['HASH_FITXER']??null)!==$payload['document_sha256']) {
                throw SifException::conflict('REGAL fiscal PDF changed');
            }
            $access=new FiscalDocumentAccessRepository(new UuidGenerator());
            $event=['document_id'=>$payload['document_id'],'uuid_factura'=>$invoice,
                'action'=>'MAIL_PREPARE','actor_type'=>'SYSTEM','actor_id'=>'REGAL_FISCAL_DELIVERY_WORKER',
                'source_channel'=>'WORKER','request_id'=>(new UuidGenerator())->generate(),
                'correlation_id'=>$message['correlation_id']];
            $access->append($db,$event+['result'=>'REQUESTED','reason_code'=>'BEFORE_CUSTODY']);
            try {
                $contact=$this->one($db,'SELECT BILLING_EMAIL, NUM_VISIBLE FROM factura WHERE UUID_FACTURA=? LIMIT 2',[$invoice]);
                $email=strtolower(trim((string)($contact['BILLING_EMAIL']??'')));
                if (!filter_var($email,FILTER_VALIDATE_EMAIL)
                    || GiftFiscalDeliveryPolicy::isInternalArchive($email)
                    || !hash_equals($message['recipient_hash'],hash('sha256',$email))) {
                    throw SifException::conflict('REGAL fiscal recipient changed');
                }
                (new Uc049FiscalAttachmentRecipientGuard())->assertCanAttach($db,$invoice,$email);
                $ref=$document['STORAGE_REF']??null;
                if (!is_string($ref)||trim($ref)==='') $ref=$document['PATH_FITXER']??null;
                if (!is_string($ref)||trim($ref)==='') throw SifException::conflict('REGAL fiscal custody missing');
                $bytes=(new PrivateDocumentStore($documentRoot))->readVerified($ref,$payload['document_sha256']);
                if (!str_starts_with($bytes,'%PDF-') || !str_contains(substr($bytes,-1024),'%%EOF')) {
                    throw SifException::conflict('REGAL fiscal PDF invalid');
                }
                if (!GiftFiscalDeliveryProducer::enabled()
                    || (new GiftFiscalDeliveryPlanner())->inspect($db,$invoice,$uuid)!==$plan) {
                    throw SifException::conflict('REGAL fiscal evidence changed during composition');
                }
                $access->append($db,$event+['result'=>'ALLOWED','reason_code'=>'VERIFIED_PDF_NO_SEND']);
                $text="Bon dia,\n\nUs adjuntem la factura corresponent a la vostra compra.\n\nCordialment,\nPrisMa";
                return ['ready'=>true,
                    'to'=>getenv('SIF_ENV')==='development'?getenv('SIF_DEV_SMTP_TEST_RECIPIENT'):$email,
                    'subject'=>'Factura de PrisMa','text'=>$text,
                    'html'=>'<p>'.nl2br(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')).'</p>',
                    'attachments'=>[['name'=>'factura.pdf','bytes'=>$bytes]],
                    'archive_payment_copy'=>false];
            } catch (\Throwable $error) {
                $access->append($db,$event+['result'=>'FAILED','reason_code'=>'PRE_SEND_DENIED']);
                throw $error;
            }
        });
    }

    /** Compare every envelope field and semantic JSON against fresh proof. */
    public static function assertEnvelope(array $row,array $message): void
    {
        foreach (['IDEMPOTENCY_KEY','TEMPLATE_CODE','TEMPLATE_VERSION','RECIPIENT_TYPE',
            'RECIPIENT_HASH','UUID_FACTURA','UUID_PAYMENT','CORRELATION_ID'] as $field) {
            if (($row[$field]??null)!==($message[strtolower($field)]??null)) {
                throw SifException::conflict('REGAL fiscal dispatch envelope changed');
            }
        }
        try {
            $payload=json_decode((string)($row['PAYLOAD_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('REGAL fiscal dispatch JSON invalid');
        }
        if (!is_array($payload)) throw SifException::conflict('REGAL fiscal dispatch payload missing');
        $expected=$message['payload'];
        ksort($payload,SORT_STRING);
        ksort($expected,SORT_STRING);
        if ($payload!==$expected) throw SifException::conflict('REGAL fiscal dispatch payload changed');
    }

    private function one(\PDO $db,string $sql,array $args): array
    {
        $stmt=$db->prepare($sql);
        if (!$stmt||$stmt->execute($args)!==true) throw SifException::unavailable('REGAL fiscal lookup failed');
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows)!==1||!is_array($rows[0])||$stmt->errorCode()!=='00000') {
            throw SifException::conflict('REGAL fiscal lookup ambiguous');
        }
        return $rows[0];
    }
}
