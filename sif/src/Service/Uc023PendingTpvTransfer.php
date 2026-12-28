<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * An abandoned checkout is not a receipt. A separately verified bank
 * transfer uses a distinct commercial event; the original checkout stays immutable.
 * Never retire the intent or manufacture a payment/notification for it.
 */
final class Uc023PendingTpvTransfer
{
    /** Pure identity check; the caller must also prove absence of TPV money. */
    public static function identity(array $op,array $intent,int $id,int $idpag,string $amount,bool $requirePrimary=true,int $maxPriorCents=0):array
    {
        $order=$intent['DS_ORDER']??null;
        $f=json_decode((string)($intent['SNAPSHOT_JSON']??''),true,64,JSON_THROW_ON_ERROR);
        $p=$f['payment']??[];$i=$f['inscription']??[];
        $price=json_decode((string)($op['PRICE_SNAPSHOT_JSON']??''),true,32,JSON_THROW_ON_ERROR);
        try{$prior=ManualLinkedSettlementPolicy::cents($price['paid_before']??null);}
        catch(\DomainException){throw SifException::conflict('UC023 prior TPV amount is invalid');}
        if($prior<0||$prior>$maxPriorCents||!is_string($order)||!preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)
            ||!is_string($intent['UUID_INTENT']??null)||$intent['UUID_INTENT']===''
            ||!is_string($op['UUID_OPERATION']??null)||$op['UUID_OPERATION']===''
            ||($requirePrimary&&($op['UUID_INTENT']??null)!==$intent['UUID_INTENT'])
            ||($op['STATUS']??null)!=='INTENT_CREATED'
            ||!in_array($intent['STATUS']??null,['CREATED','PENDING'],true)
            ||($intent['SOURCE_TYPE']??null)!=='CURS'||(string)($intent['SOURCE_ID']??'')!==(string)$id
            ||(string)($intent['IDPAG']??'')!==(string)$idpag||($intent['CURRENCY']??null)!=='EUR'
            ||($op['SOURCE_TYPE']??null)!=='CURS_PAYMENT'
            ||($op['SOURCE_ID']??null)!=='ID_INSC:'.$id.'|IDPAG:'.$idpag.'|PAID_BEFORE:'.$prior
            ||($op['CURRENCY']??null)!=='EUR'||($op['NET_AMOUNT']??null)!==$amount
            ||($intent['EXPECTED_AMOUNT']??null)!==$amount||($p['amount']??null)!==$amount
            ||($f['operation']['uuid']??null)!==($op['UUID_OPERATION']??null)
            ||(string)($i['ID']??'')!==(string)$id||(string)($p['idpag']??'')!==(string)$idpag
            ||($p['paid_before']??null)!==($price['paid_before']??null)||($p['before_payment_invoice_uuid']??null)!==null
            ||($price['source']??null)!=='legacy_pending_balance'||array_key_exists('contract_gross',$price)
            ||($p['contract_total']??null)!==($price['contract_total']??null)
            ||($p['fractional']??null)!==($price['fractional']??null)
            ||($price['requested_amount']??null)!==$amount
            ||(string)($i['CURS']??'')!==($op['PRODUCT_CODE']??null)
            ||(string)($i['ANY']??'').'/'.str_pad((string)($i['MES']??''),2,'0',STR_PAD_LEFT)!==($op['PRODUCT_EDITION']??null))
            throw SifException::conflict('UC023 prior TPV intent differs from the requested transfer');
        return ['uuid_intent'=>$intent['UUID_INTENT'],'order'=>$order,'amount'=>$amount,
            'snapshot_sha256'=>hash('sha256',$intent['SNAPSHOT_JSON'])];
    }

    /** Before fiscal preparation/commit, the owner holds the same order lock
     * used by signed ingress and its worker, across all separate commits. */
    public static function assertOrderLock(PDO $db,string $order):void
    {
        $q=$db->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
        if(!$q||!$q->execute(['sif:redsys:order:'.substr(hash('sha256',$order),0,40)])
            ||(int)$q->fetchColumn()!==1)
            throw SifException::conflict('UC023 pending TPV requires original order lock');
        $q->closeCursor();
    }

    /** No bank cancellation needed: only no captured or reserved TPV
     * evidence. Check again in the monetary transaction, not just in AJAX. */
    public static function observe(PDO $db,array $op,int $id,int $idpag,string $amount,bool $locked,?array $candidate=null):array
    {
        $lock=$locked?' FOR UPDATE':'';
        $intents=self::rows($db,"SELECT * FROM redsys_payment_intent WHERE IDPAG=? OR
            (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) LIMIT 2".$lock,[$idpag,(string)$id]);
        if(count($intents)!==1)throw SifException::conflict('UC023 ambiguous TPV intention history');
        $proof=self::identity($op,$intents[0],$id,$idpag,$amount);
        if($candidate!==null){
            $f=json_decode($intents[0]['SNAPSHOT_JSON'],true,64,JSON_THROW_ON_ERROR);
            $price=json_decode($candidate['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $tax=json_decode($candidate['TAX_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            if(substr((string)($f['course']['DATAI']??''),0,10)!==($tax['course_start_date']??null)
                ||substr((string)($f['course']['DATAF']??''),0,10)!==($tax['course_end_date']??null))
                throw SifException::conflict('UC023 prior TPV edition dates changed');
            Uc023HistoricalCommercialReconciliation::assertDiscountMatches($f['discount']??null,$price);
        }
        self::assertNoReceipt($db,$proof,$locked);
        return $proof;
    }

    private static function assertNoReceipt(PDO $db,array $proof,bool $locked):void
    {
        $lock=$locked?' FOR UPDATE':'';
        $order=$proof['order'];$uuid=$proof['uuid_intent'];
        $aliases=ManualIndependentHistoricalAuthorization::aliases($order);
        $args=ctype_digit($order)?$aliases:[strtoupper($order)];
        $where=ctype_digit($order)?'DS_ORDER IN ('.implode(',',array_fill(0,count($args),'?')).')':'UPPER(DS_ORDER)=?';
        $same=self::rows($db,"SELECT UUID_INTENT,DS_ORDER,IDPAG,EXPECTED_AMOUNT,CURRENCY,TERMINAL FROM redsys_payment_intent WHERE $where".$lock,$args);
        if(count($same)!==1||$same[0]['UUID_INTENT']!==$uuid||$same[0]['DS_ORDER']!==$order)
            throw SifException::conflict('UC023 ambiguous TPV order aliases');
        // A canonical, authenticated negative callback is an unsuccessful
        // attempt, not a CHARGE. Do not ignore authorized/unclassified ingress
        // or a conflicting signed journal, even if the intent is still PENDING.
        $notifications=self::rows($db,"SELECT DS_ORDER,IDPAG,IMPORT,CURRENCY_CODE,TERMINAL,RESPONSE_CODE,STATUS,SIGNATURE_VALID,SIGNATURE_VERSION,PAYLOAD_HASH
            FROM redsys_notifications WHERE $where LIMIT 2".$lock,$args);
        $evidence=self::rows($db,"SELECT DS_ORDER,IMPORT,RESPONSE_CODE,SIGNATURE_VERSION,PAYLOAD_HASH,STATUS
            FROM redsys_signed_callback_evidence WHERE $where LIMIT 2".$lock,$args);
        self::assertNoAuthorizedCallback($same[0],$notifications,$evidence);
        foreach(['fact_rels',
            'course_payment_fiscal_link','shared_receipt_verified_owner','invoice_payment_link',
            'manual_independent_tpv_reconciliation','manual_independent_tpv_authorization'] as $table)
            if(self::rows($db,"SELECT DS_ORDER FROM $table WHERE $where LIMIT 1".$lock,$args)!==[])
                throw SifException::conflict('UC023 prior TPV has economic or notification evidence');
        foreach(['redsys_payment_intent_revocation','redsys_verified_intent_retirement','redsys_callback_queue'] as $table)
            if(self::rows($db,"SELECT UUID_INTENT FROM $table WHERE UUID_INTENT=? LIMIT 1".$lock,[$uuid])!==[])
                throw SifException::conflict('UC023 prior TPV is already under another owner');
        $ref=str_replace('DS_ORDER','PROVIDER_REF',$where);
        $claim=str_replace('DS_ORDER','RECEIPT_VALUE',$where);
        if(self::rows($db,"SELECT UUID_PAYMENT FROM payment_transaction WHERE ($where) OR ($ref) LIMIT 1".$lock,[...$args,...$args])!==[]
            ||self::rows($db,"SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_TYPE IN ('DS_ORDER','PROVIDER_REF') AND ($claim) LIMIT 1".$lock,$args)!==[])
            throw SifException::conflict('UC023 prior TPV already has a payment claim');
        ManualExternalTpvReceipt::assertNotReserved($db,$order);
    }

    /** The ingress owner records verified responses 0000..0099 as VALIDATED
     * (or REVIEW), all other purchase responses as ERROR. Only a complete,
     * exact ERROR receipt is a negative outcome. An older canonical receipt
     * can predate the signed journal; if journal evidence exists it must agree
     * byte-for-byte by the captured payload hash and known response identity.
     * All other monetary, queue, owner and claim checks remain mandatory. */
    public static function assertNoAuthorizedCallback(array $intent,array $notifications,array $evidence):void
    {
        if($notifications===[]&&$evidence===[])return;
        if(count($notifications)!==1||count($evidence)>1)
            throw SifException::conflict('UC023 prior TPV callback evidence requires review');
        $n=$notifications[0];$response=$n['RESPONSE_CODE']??null;
        $hash=$n['PAYLOAD_HASH']??null;$version=$n['SIGNATURE_VERSION']??null;
        if(($n['STATUS']??null)!=='ERROR'||!in_array($n['SIGNATURE_VALID']??null,[1,'1'],true)
            ||!is_string($response)||!preg_match('/^[0-9]{1,4}$/D',$response)||(int)$response<=99
            ||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/D',$hash)
            ||!in_array($version,['HMAC_SHA256_V1','HMAC_SHA512_V2'],true)
            ||($n['DS_ORDER']??null)!==($intent['DS_ORDER']??null)
            ||!isset($intent['IDPAG'],$n['IDPAG'])||(string)$n['IDPAG']!==(string)$intent['IDPAG']
            ||($n['IMPORT']??null)!==($intent['EXPECTED_AMOUNT']??null)
            ||($intent['CURRENCY']??null)!=='EUR'||(string)($n['CURRENCY_CODE']??'')!=='978'
            ||!isset($intent['TERMINAL'],$n['TERMINAL'])||(string)$intent['TERMINAL']===''||(string)$n['TERMINAL']!==(string)$intent['TERMINAL'])
            throw SifException::conflict('UC023 prior TPV callback is not an authenticated negative outcome');
        if($evidence!==[]){
            $e=$evidence[0];
            if(($e['STATUS']??null)!=='CAPTURED'||($e['DS_ORDER']??null)!==$n['DS_ORDER']
                ||($e['IMPORT']??null)!==$n['IMPORT']||($e['RESPONSE_CODE']??null)!==$response
                ||($e['SIGNATURE_VERSION']??null)!==$version||($e['PAYLOAD_HASH']??null)!==$hash)
                throw SifException::conflict('UC023 prior TPV signed outcome differs from canonical denial');
        }
    }

    public const MAX_PENDING=100;

    /** A set of immutable attempts, never the amount of the transfer.
     * Each intent is checked against its OWN commercial event and each
     * original event must be completely explained by the set. */
    public static function validateSet(array $ops,array $intents,int $id,int $idpag,?array $candidate=null,int $maxPriorCents=0):array
    {
        if($ops===[]||$intents===[]||count($ops)>self::MAX_PENDING||count($intents)>self::MAX_PENDING)
            throw SifException::conflict('UC023 unresolved or excessive TPV attempt history');
        $byId=[];$primary=[];$used=[];
        foreach($ops as $op){
            $uuid=$op['UUID_OPERATION']??null;
            if(!is_string($uuid)||$uuid===''||isset($byId[$uuid])
                ||($op['STATUS']??null)!=='INTENT_CREATED'||($op['SOURCE_CHANNEL']??null)!=='WEB'||!is_string($op['UUID_INTENT']??null)
                ||$op['UUID_INTENT']===''||!in_array($op['UUID_PAYMENT']??null,[null,''],true)
                ||!in_array($op['UUID_FACTURA']??null,[null,''],true))
                throw SifException::conflict('UC023 original TPV commercial operation is not unclaimed');
            $byId[$uuid]=$op;$primary[$uuid]=$op['UUID_INTENT'];
        }
        $out=[];$orders=[];$contract=null;
        foreach($intents as $i){
            $f=json_decode((string)($i['SNAPSHOT_JSON']??''),true,64,JSON_THROW_ON_ERROR);
            $opId=$f['operation']['uuid']??null;
            $op=is_string($opId)?($byId[$opId]??null):null;
            if(!is_array($op)||!is_string($i['EXPECTED_AMOUNT']??null))
                throw SifException::conflict('UC023 pending intent lacks exact commercial origin');
            $proof=self::identity($op,$i,$id,$idpag,$i['EXPECTED_AMOUNT'],false,$maxPriorCents);
            $p=json_decode($op['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
            $key=ManualIndependentHistoricalAuthorization::orderKey($proof['order']);
            if(isset($out[$proof['uuid_intent']])||isset($orders[$key]))
                throw SifException::conflict('UC023 duplicate pending TPV identity');
            $scope=[$p['contract_total'],$p['fractional'],$op['PRODUCT_CODE'],$op['PRODUCT_EDITION']];
            (new CourseCommercialReceiptScope())->resolve($op,$id,$idpag,$i['EXPECTED_AMOUNT']);
            if($contract!==null&&$contract!==$scope)
                throw SifException::conflict('UC023 TPV attempts disagree on the original contract');
            $contract=$scope;
            if($candidate!==null){
                $price=json_decode($candidate['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                $tax=json_decode($candidate['TAX_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                if($scope!==[$price['contract_total'],$price['fractional'],$candidate['PRODUCT_CODE'],$candidate['PRODUCT_EDITION']]
                    ||substr((string)($f['course']['DATAI']??''),0,10)!==($tax['course_start_date']??null)
                    ||substr((string)($f['course']['DATAF']??''),0,10)!==($tax['course_end_date']??null))
                    throw SifException::conflict('UC023 prior TPV differs from current contract or dates');
                Uc023HistoricalCommercialReconciliation::assertDiscountMatches($f['discount']??null,$price);
            }
            $proof['uuid_operation']=$opId;
            $proof['operation_sha256']=Uc023ManualCommercialSnapshotProducer::immutableDigest($op);
            $out[$proof['uuid_intent']]=$proof;$orders[$key]=true;$used[$opId]=true;
        }
        foreach($primary as $uuid=>$pointer)
            if(!isset($used[$uuid])||($out[$pointer]['uuid_operation']??null)!==$uuid)
                throw SifException::conflict('UC023 original TPV primary pointer is not part of its verified set');
        ksort($out,SORT_STRING);
        return array_values($out);
    }

    /** Re-read complete bounded set and all receipts; never infer unpaid
     * from the intent status alone. Exclude only the exact NEW manual event,
     * when it has already been staged by this same typed command. */
    public static function observeSet(PDO $db,int $id,int $idpag,bool $locked,?array $candidate=null,
        ?array $context=null,bool $requireOrderLocks=false,bool $excludeCandidate=false,array $priorCoverage=[],int $maxPriorCents=0):array
    {
        $lock=$locked?' FOR UPDATE':'';
        $ops=self::rows($db,"SELECT * FROM commercial_operation WHERE
            (SOURCE_TYPE='CURS_PAYMENT' AND SOURCE_ID LIKE CONCAT('ID_INSC:',?,'|IDPAG:%'))
            OR (SOURCE_TYPE='CURS' AND SOURCE_ID=?) ORDER BY UUID_OPERATION LIMIT 602".$lock,[(string)$id,(string)$id]);
        if(count($ops)>self::MAX_PENDING+count($priorCoverage)+1)
            throw SifException::conflict('UC023 too many commercial sources');
        // Only earlier F1s already proven by the later-installment owner may
        // be excluded. A new or unrelated covered event is not ignored.
        if($priorCoverage!==[]){
            $prior=[];
            foreach($priorCoverage as $c){
                $claim=self::rows($db,"SELECT UUID_OPERATION,COVERED_AMOUNT FROM commercial_course_invoice_coverage
                    WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=? AND UUID_FACTURA=? LIMIT 2".$lock,
                    [(string)$id,$c['uuid_factura']]);
                if(count($claim)!==1||$claim[0]['COVERED_AMOUNT']!==$c['covered_amount']
                    ||isset($prior[$claim[0]['UUID_OPERATION']]))
                    throw SifException::conflict('UC023 previous coverage source changed');
                $prior[$claim[0]['UUID_OPERATION']]=$c['uuid_factura'];
            }
            $ops=array_values(array_filter($ops,static function(array $row)use(&$prior):bool{
                $uuid=$row['UUID_OPERATION'];
                if(!isset($prior[$uuid]))return true;
                if($row['UUID_FACTURA']!==$prior[$uuid])
                    throw SifException::conflict('UC023 previous invoice pointer changed');
                unset($prior[$uuid]);
                return false;
            }));
            if($prior!==[])throw SifException::conflict('UC023 previous commercial source missing');
        }
        if($excludeCandidate&&$candidate!==null){
            $ops=array_values(array_filter($ops,static function(array $row)use($candidate):bool{
                if($row['UUID_OPERATION']!==$candidate['UUID_OPERATION'])return true;
                if(Uc023ManualCommercialSnapshotProducer::immutableDigest($row)!==Uc023ManualCommercialSnapshotProducer::immutableDigest($candidate)
                    ||($row['STATUS']??null)!=='READY_FOR_PAYMENT'||!in_array($row['UUID_INTENT']??null,[null,''],true))
                    throw SifException::conflict('UC023 staged transfer event changed');
                return false;
            }));
        }
        $intents=self::rows($db,"SELECT * FROM redsys_payment_intent WHERE IDPAG=? OR
            (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) ORDER BY UUID_INTENT LIMIT 101".$lock,[$idpag,(string)$id]);
        $proof=self::validateSet($ops,$intents,$id,$idpag,$candidate,$maxPriorCents);
        foreach($proof as $p){
            if($requireOrderLocks)self::assertOrderLock($db,$p['order']);
            self::assertNoReceipt($db,$p,$locked);
        }
        foreach($ops as $op){
            // A prior human approval/review is a separate owner, even
            // when the commercial pointer has not yet been consumed.
            foreach(['uc023_fiscal_approval','manual_bank_human_review'] as $table)
                if(self::rows($db,"SELECT UUID_OPERATION FROM $table WHERE UUID_OPERATION=? LIMIT 1".$lock,[$op['UUID_OPERATION']])!==[])
                    throw SifException::conflict('UC023 pending TPV operation already has another fiscal owner');
            if($context!==null){
                (new CoursePaymentCommercialStager(new \Prisma\Sif\Domain\UuidGenerator()))
                    ->assertHistoricalManualGraph($db,$op,$context);
            }
        }
        return $proof;
    }

    /** Later receipt: prior coverage is supplied only by the existing
     * verified original-contract owner. Never count an unpaid intent as money. */
    public static function observeLater(PDO $db,array $scope,array $coverage,array $candidate,array $context,
        bool $requireOrderLocks=false,bool $excludeCandidate=false):array
    {
        $id=$scope['member_ids'][0];$idpag=$scope['idpag'];
        $own=!$db->inTransaction();
        if($own&&!$db->beginTransaction())throw SifException::unavailable('UC023 later TPV observation unavailable');
        try{
            $intents=self::rows($db,"SELECT UUID_INTENT FROM redsys_payment_intent WHERE IDPAG=? OR
                (SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=?) LIMIT 1 FOR UPDATE",[$idpag,(string)$id]);
            if($intents===[])return [];
            if(getenv('SIF_UC023_HISTORICAL_SNAPSHOT_RECONCILIATION_ENABLED')!=='1')
                throw SifException::unavailable('UC023 pending-set reconciliation disabled');
            return self::observeSet($db,$id,$idpag,true,$candidate,$context,$requireOrderLocks,$excludeCandidate,
                $coverage,ManualLinkedSettlementPolicy::cents($scope['paid']));
        }finally{
            if($own&&$db->inTransaction()&&!$db->rollBack())
                throw SifException::unavailable('UC023 later TPV observation rollback unavailable');
        }
    }

    /** Lock every discoverable exact course order before FLOW. A new order
     * appearing after discovery fails the locked-set recheck, not silently
     * passing the admission. Consistent sort prevents multi-order deadlocks. */
    public static function withOrders(PDO $db,int $id,callable $run):mixed
    {
        $rows=self::rows($db,"SELECT DS_ORDER FROM redsys_payment_intent
            WHERE SOURCE_TYPE='CURS' AND SOURCE_ID=? AND STATUS IN ('CREATED','PENDING')
            ORDER BY DS_ORDER LIMIT 101",[(string)$id]);
        if(count($rows)>self::MAX_PENDING)throw SifException::conflict('UC023 too many pending TPV orders');
        $orders=array_column($rows,'DS_ORDER');sort($orders,SORT_STRING);
        $locks=[];
        try{
            foreach(array_unique($orders) as $order)$locks[]=RedsysOrderCriticalSection::acquire($db,$order);
            return $run();
        }finally{
            foreach(array_reverse($locks) as $lock)RedsysOrderCriticalSection::release($db,$lock);
        }
    }

    /** The receipt is a separate event on the same enrollment scope.
     * A unique manual key prevents collision with UC014's frozen checkout. */
    public static function independentOperation(array $candidate,array $proof):array
    {
        if($proof===[])throw SifException::conflict('UC023 independent transfer requires proven pending orders');
        $price=json_decode($candidate['PRICE_SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
        $price['pending_tpv_transfer_set']=$proof;
        $candidate['PRICE_SNAPSHOT_JSON']=json_encode($price,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $candidate['IDEMPOTENCY_KEY']='UC023|MANUAL_TRANSFER|'.$candidate['SOURCE_ID'];
        return $candidate;
    }

    /** Locate the order for locking only; this read is not an admission. */
    public static function orderForAnchor(PDO $db,int $id):?string
    {
        $rows=self::rows($db,"SELECT i.DS_ORDER FROM commercial_operation o JOIN redsys_payment_intent i
            ON i.UUID_INTENT=o.UUID_INTENT WHERE o.SOURCE_TYPE='CURS_PAYMENT'
            AND o.SOURCE_ID LIKE CONCAT('ID_INSC:',?,'|IDPAG:%') AND o.STATUS='INTENT_CREATED'
            AND i.STATUS IN ('CREATED','PENDING') AND o.UUID_FACTURA IS NULL AND o.UUID_PAYMENT IS NULL LIMIT 2",[(string)$id]);
        return count($rows)===1?(string)$rows[0]['DS_ORDER']:null;
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if(!$q||!$q->execute($args))throw SifException::unavailable('UC023 pending TPV evidence unavailable');
        try{return $q->fetchAll(PDO::FETCH_ASSOC);}finally{$q->closeCursor();}
    }
}
