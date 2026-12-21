<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\{PaymentStatusCalculator,UuidGenerator};
use Prisma\Sif\Repository\{EnrollmentPaymentFlowLockRepository,PaymentRepository,
    RedsysNotificationRepository,RedsysPaymentIntentRepository};

/**
 * Private #2008 -> FAC044 bridge, only for an individually reconciled original
 * CURS receipt. Custody of a signed authorization is NOT a settled CHARGE,
 * an excess, a duplicate, a refund approval or a new debt authorization.
 */
final class CancellationLateReceiptHandoff
{
    private static function valid(bool $ok):void
    {
        if (!$ok) throw new \DomainException('REVIEW: late cancellation receipt evidence differs');
    }

    private static function uuid(mixed $v):bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$v)===1;
    }

    private static function cents(mixed $v):int
    {
        self::valid(is_string($v) && preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D',$v,$m)===1);
        return (int)$m[1]*100+(int)$m[2];
    }

    private static function one(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        $q->execute($args);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        self::valid(count($rows)===1);
        return $rows[0];
    }

    /** Inspect exact canonical receipt under the same locks as admission.
     * Read-only outcome: no durable FLOW insert, no incidence change.
     */
    public function inspect(PDO $sif,PDO $web,int $enrollment,string $order):array
    {
        return $this->run($sif,$web,$enrollment,$order,null);
    }

    /** Private owner entry. Caller MUST use its independently authorized
     * request reader and receipt/protection readers; never HTTP fields.
     * The canonical FAC044 writer owns all reservation/idempotency logic.
     */
    public function reserve(PDO $sif,PDO $web,int $enrollment,string $order,string $actor,string $name,
        \Closure $readApproved,\Closure $protection,\Closure $receiptApproval):array
    {
        if (getenv('SIF_CANCELLATION_2008_LATE_HANDOFF')!=='1'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || trim($actor)==='' || trim($name)==='') {
            throw new \LogicException('Late receipt handoff disabled or actor absent');
        }
        return $this->run($sif,$web,$enrollment,$order,
            static function(array $proof,\Closure $checkpoint) use($sif,$web,$enrollment,$actor,$name,
                $readApproved,$protection,$receiptApproval):array {
                if ($proof['status']!=='RECONCILED_CHARGE_REQUIRES_DECISION') return $proof;
                $payment=$proof['uuid_payment'];
                $verify=static function(PDO $db,PDO $legacy,int $id,string $uuid,string $operator)
                    use($sif,$web,$enrollment,$payment,$actor,$proof,$readApproved,$checkpoint):array {
                    self::valid($db===$sif && $legacy===$web && $id===$enrollment
                        && $uuid===$payment && $operator===$actor);
                    $checkpoint();
                    $request=$readApproved($db,$legacy,$id,$uuid,$operator);
                    $checkpoint();
                    self::assertApprovedBinding($proof,$request,$id,$operator);
                    return $request;
                };
                $id=(new PendingRefundCases($sif))->reserveApprovedDirectRequest(
                    $web,$enrollment,$payment,$actor,$name,$verify,
                    self::checkedReader($protection,$checkpoint),self::checkedReader($receiptApproval,$checkpoint));
                return $proof+['fac044_case_id'=>$id];
            });
    }

    private static function checkedReader(\Closure $read,\Closure $checkpoint):\Closure
    {
        return static function(...$args) use($read,$checkpoint) {
            $checkpoint();
            $result=$read(...$args);
            $checkpoint();
            return $result;
        };
    }

    private function run(PDO $sif,PDO $web,int $id,string $order,?\Closure $admit):array
    {
        self::valid($id>0 && $id<=2147483647 && preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)===1);
        if ($sif===$web || $sif->inTransaction() || $web->inTransaction()
            || getenv('SIF_ENV')!=='development') throw new \LogicException('Dedicated DEV sessions required');
        foreach ([$sif,$web] as $db) {
            if ($db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
                || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)) {
                throw new \LogicException('Dedicated nonpersistent exception-mode sessions required');
            }
        }
        $sessions=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $orderLock=RedsysOrderCriticalSection::acquire($sif,$order);
        $webLock='intra-cancel-2008:'.$id;
        $webLocked=false;$primary=null;
        try {
            $q=$web->prepare('SELECT GET_LOCK(?,2)');
            $q->execute([$webLock]);
            if ((int)$q->fetchColumn()!==1) throw new \RuntimeException('Cancellation WEB lock unavailable');
            $webLocked=true;
            if (!$web->beginTransaction()) throw new \RuntimeException('WEB transaction unavailable');
            $checkpoint=static function() use($sif,$web,$sessions,$orderLock,$webLock):void {
                if (!$sif->inTransaction() || !$web->inTransaction()) {
                    throw new \LogicException('Late receipt transaction ownership lost');
                }
                PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$sessions);
                foreach ([[$sif,$orderLock],[$web,$webLock]] as [$db,$lock]) {
                    $q=$db->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
                    $q->execute([$lock]);
                    if ((int)$q->fetchColumn()!==1) throw new \LogicException('Late receipt advisory lock lost');
                }
            };
            $work=function() use($sif,$web,$id,$order,$admit,$checkpoint):array {
                $checkpoint();
                (new EnrollmentPaymentFlowLockRepository())->lockInscription($sif,$id);
                $proof=$this->readLocked($sif,$web,$id,$order);
                $result=$admit===null?$proof:$admit($proof,$checkpoint);
                $checkpoint();
                return $result;
            };
            if ($admit!==null) return (new TransactionRunner($sif))->run($work);
            if (!$sif->beginTransaction()) throw new \RuntimeException('SIF transaction unavailable');
            return $work();
        } catch (\Throwable $e) {
            $primary=$e;
            throw $e;
        } finally {
            // Always try both rollbacks and both releases, even when one
            // cleanup fails. Never report success with uncertain ownership.
            $cleanup=null;
            foreach ([$sif,$web] as $db) {
                try {
                    if ($db->inTransaction() && !$db->rollBack()) throw new \RuntimeException('Rollback failed');
                } catch (\Throwable $e) {$cleanup??=$e;}
            }
            if ($webLocked) {
                try {
                    $q=$web->prepare('SELECT RELEASE_LOCK(?)');
                    $q->execute([$webLock]);
                    if ((int)$q->fetchColumn()!==1) throw new \RuntimeException('WEB lock release failed');
                } catch (\Throwable $e) {$cleanup??=$e;}
            }
            try {RedsysOrderCriticalSection::release($sif,$orderLock);}
            catch (\Throwable $e) {$cleanup??=$e;}
            if ($cleanup!==null) throw new \RuntimeException(
                'Late receipt ownership uncertain; discard sessions and reconcile original receipt',0,$primary??$cleanup);
        }
    }

    private function readLocked(PDO $sif,PDO $web,int $id,string $order):array
    {
        $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
        $journal=self::one($web,"SELECT j.request_id,j.phase FROM intra_course_cancellation_2008 j
            JOIN inscripcions i ON i.ID=j.enrollment_id
            WHERE j.enrollment_id=? AND j.phase='COMPLETE' AND i.TIPUS_INSC='I'
            AND i.TIPUS_DESC<>4 AND COALESCE(i.USOC_PAYMENT_MODEL,'')=''
            AND NOT EXISTS (SELECT 1 FROM regal g WHERE g.USAT=i.ID)
            AND COALESCE(CAST(i.DATA_BAIXA AS CHAR),'') NOT IN ('','0000-00-00','0000-00-00 00:00:00')
            LIMIT 2 FOR UPDATE",[$id]);
        $case=self::one($sif,"SELECT REQUEST_ID,ENROLLMENT_ID,STATE,CREATED_AT FROM enrollment_cancellation_case
            WHERE ENROLLMENT_ID=? AND STATE IN ('ECONOMIC_FISCAL_APPLIED','ACADEMIC_REVIEW_REQUIRED',
            'ACADEMIC_APPLIED','COMMUNICATION_QUEUED','COMPLETED') LIMIT 2 FOR UPDATE",[$id]);
        $intent=(new RedsysPaymentIntentRepository())->findByDsOrder($sif,$order,true);
        $notification=(new RedsysNotificationRepository())->findByDsOrder($sif,$order,true);
        $evidence=self::one($sif,'SELECT * FROM redsys_signed_callback_evidence
            WHERE DS_ORDER=? AND BINARY DS_ORDER=BINARY ? LIMIT 2 FOR UPDATE',[$order,$order]);
        self::valid($intent!==null && $notification!==null);
        $late=null;
        if ($notification['STATUS']==='REVIEW') {
            $late=self::one($sif,'SELECT SOURCE_TYPE,SOURCE_ID,TIPUS_INCIDENCIA,DETAILS FROM errors_verifactu
                WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE',['INCIDENT|REDSYS_LATE_AUTHORIZED|ORDER:'.$order]);
        } elseif ($notification['STATUS']==='VALIDATED') {
            $late=self::one($sif,'SELECT NOTIFICATION_ID,UUID_INTENT,STATUS,LAST_ERROR FROM redsys_callback_queue
                WHERE NOTIFICATION_ID=? LIMIT 2 FOR UPDATE',[$notification['ID']]);
        }
        self::valid($late!==null);
        $payment=(new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()))
            ->findByExternalReceipt($sif,['ds_order'=>$order],true);
        return self::prove($id,$order,$source,$journal,$case,$intent,$notification,$evidence,$late,$payment);
    }

    /** Pure validation also exercised with negative fixtures. No input here
     * can create money; the only caller that admits reads locked DB rows.
     */
    public static function prove(int $id,string $order,array $source,array $journal,array $case,
        array $intent,array $notification,array $evidence,array $late,?array $payment):array
    {
        $idpag=$source['idpag']??null;$request=$journal['request_id']??null;
        $hash=$evidence['PAYLOAD_HASH']??null;$response=$evidence['RESPONSE_CODE']??null;
        $snapshot=json_decode((string)($intent['SNAPSHOT_JSON']??''),true);
        $signed=json_decode((string)($evidence['SIGNED_PAYLOAD_JSON']??''),true);
        self::valid($id>0 && ($source['enrollment_id']??null)===$id && ($source['state']??null)==='X'
            && is_int($idpag) && $idpag>0 && ($journal['phase']??null)==='COMPLETE'
            && is_string($request) && preg_match('/^CANCEL-[a-f0-9]{32}$/D',$request)===1
            && ($case['REQUEST_ID']??null)===$request && (string)($case['ENROLLMENT_ID']??'')===(string)$id
            && ($case['STATE']??null)==='COMPLETED' && ($intent['SOURCE_TYPE']??null)==='CURS'
            && (string)($intent['SOURCE_ID']??'')===(string)$id && self::uuid($intent['UUID_INTENT']??null)
            && (string)($intent['IDPAG']??'')===(string)$idpag
            && (string)($snapshot['inscription']['ID']??'')===(string)$id
            && (string)($snapshot['payment']['idpag']??'')===(string)$idpag
            && ($intent['DS_ORDER']??null)===$order && ($notification['DS_ORDER']??null)===$order
            && ($evidence['DS_ORDER']??null)===$order && (string)($notification['IDPAG']??'')===(string)$idpag
            && ($intent['CURRENCY']??null)==='EUR' && (string)($notification['CURRENCY_CODE']??'')==='978'
            && (string)($notification['SIGNATURE_VALID']??'')==='1'
            && is_string($response) && preg_match('/^[0-9]{1,4}$/D',$response)===1 && (int)$response<=99
            && ($notification['RESPONSE_CODE']??null)===$response
            && is_string($hash) && preg_match('/^[a-f0-9]{64}$/D',$hash)===1
            && ($notification['PAYLOAD_HASH']??null)===$hash
            && in_array($evidence['STATUS']??null,['CAPTURED','REVIEW_REQUIRED'],true)
            && ($signed['schema']??null)==='REDSYS_SIGNED_CALLBACK/1' && ($signed['ds_order']??null)===$order
            && ($signed['signed_parameters_sha256']??null)===$hash
            && is_string($signed['merchant_parameters']??null) && $signed['merchant_parameters']!==''
            && is_string($signed['merchant_code']??null) && $signed['merchant_code']!==''
            && is_string($signed['received_signature']??null) && $signed['received_signature']!==''
            && hash_equals($hash,hash('sha256',$signed['merchant_parameters']))
            && ($signed['currency']??null)==='EUR' && ($signed['response_code']??null)===$response
            && is_string($signed['terminal']??null) && $signed['terminal']!==''
            && ($signed['terminal']??null)===(string)($intent['TERMINAL']??'')
            && ($signed['terminal']??null)===(string)($notification['TERMINAL']??'')
            && in_array($signed['signature_version']??null,['HMAC_SHA256_V1','HMAC_SHA512_V2'],true)
            && ($signed['signature_version']??null)===($evidence['SIGNATURE_VERSION']??null)
            && ($signed['signature_version']??null)===($notification['SIGNATURE_VERSION']??null));
        $cents=self::cents($evidence['IMPORT']??null);
        self::valid($cents>0 && $cents===self::cents($intent['EXPECTED_AMOUNT']??null)
            && $cents===self::cents($notification['IMPORT']??null) && $cents===self::cents($signed['amount']??null));
        if (($notification['STATUS']??null)==='REVIEW') {
            $detail=json_decode((string)($late['DETAILS']??''),true);
            // Generic expired/revoked intent incidents predating the start
            // of this withdrawal are not automatically withdrawal receipts.
            $created=$evidence['CREATED_AT']??null;$started=$case['CREATED_AT']??null;
            self::valid(is_string($created) && is_string($started) && $created!=='' && $started!==''
                && strcmp($created,$started)>=0 && ($late['TIPUS_INCIDENCIA']??null)==='REDSYS_CALLBACK_LATE_AUTHORIZED'
                && ($late['SOURCE_TYPE']??null)==='CURS' && (string)($late['SOURCE_ID']??'')===(string)$id
                && ($detail['ds_order']??null)===$order && ($detail['uuid_intent']??null)===$intent['UUID_INTENT']
                && ($detail['source_type']??null)==='CURS' && (string)($detail['source_id']??'')===(string)$id);
        } else {
            self::valid(($notification['STATUS']??null)==='VALIDATED' && ($late['STATUS']??null)==='INCIDENT'
                && isset($notification['ID']) && (string)($late['NOTIFICATION_ID']??'')===(string)$notification['ID']
                && ($late['UUID_INTENT']??null)===$intent['UUID_INTENT']
                && is_string($late['LAST_ERROR']??null)
                && preg_match('/^REDSYS_CALLBACK_(?:DURING|AFTER)_WITHDRAWAL:/D',$late['LAST_ERROR'])===1);
        }
        $status='SIGNED_RECEIPT_NOT_RECONCILED';
        if ($payment!==null) {
            self::valid(($payment['TIPUS_MOVIMENT']??null)==='CHARGE' && ($payment['METODE']??null)==='REDSYS'
                && ($payment['ESTAT']??null)==='CONFIRMED' && ($payment['DS_ORDER']??null)===$order
                && (string)($payment['IDPAG']??'')===(string)$idpag && self::uuid($payment['UUID_PAYMENT']??null)
                && $cents===self::cents($payment['IMPORT']??null));
            $status='RECONCILED_CHARGE_REQUIRES_DECISION';
        }
        return ['status'=>$status,'enrollment_id'=>$id,'idpag'=>$idpag,'cancellation_request_id'=>$request,
            'ds_order'=>$order,'payload_hash'=>$hash,'amount_cents'=>$cents,'uuid_payment'=>$payment['UUID_PAYMENT']??null];
    }

    public static function assertApprovedBinding(array $proof,mixed $request,int $id,string $actor):void
    {
        self::valid(($proof['status']??null)==='RECONCILED_CHARGE_REQUIRES_DECISION'
            && is_array($request) && ($request['enrollment_id']??null)===$id
            && ($request['uuid_payment']??null)===$proof['uuid_payment']
            && ($request['actor_id']??null)===$actor && ($request['request_verified']??null)===true
            && ($request['cancellation_request_id']??null)===$proof['cancellation_request_id']
            && ($request['late_ds_order']??null)===$proof['ds_order']
            && ($request['late_payload_hash']??null)===$proof['payload_hash']
            && is_int($request['eligible_cents']??null) && $request['eligible_cents']<=$proof['amount_cents']);
        // The shared normalizer checks exact case, amount, kind, grants,
        // invoice/line and original lots. This bridge adds only late binding.
        PendingRefundDirectRequest::normalize($request,$id,$proof['uuid_payment'],$actor);
    }
}
